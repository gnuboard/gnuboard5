<?php
// G5_MYSQLI_USE 값과 관계없이 DB 함수가 mysqli로 동작하는지, sql_free_result()가 결과를 해제하는지 검사한다.
// 실행: php tests/mysqli_only_db.php /path/to/isolated/mysql.sock
// root/빈 비밀번호인 격리 DB만 사용하며 임시 DB를 삭제한다.
if (PHP_SAPI !== 'cli' || !isset($argv[1])) exit(1);

if (!isset($argv[2])) {
    $failed = 0;
    foreach (array('true', 'false', 'undefined') as $mode) {
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($argv[1]).' '.$mode, $code);
        if ($code !== 0) $failed = 1;
    }
    exit($failed);
}

$mode = $argv[2];
$db = 'g5_mysqli_only_'.getmypid();
if ($mode !== 'undefined') define('G5_MYSQLI_USE', $mode === 'true');
define('_GNUBOARD_', true);
define('G5_MYSQL_HOST', 'localhost');
define('G5_MYSQL_USER', 'root');
define('G5_MYSQL_PASSWORD', '');
define('G5_MYSQL_DB', $db);
define('G5_DISPLAY_SQL_ERROR', false);
define('G5_COLLECT_QUERY', true);
ini_set('mysqli.default_socket', $argv[1]);
require dirname(__DIR__).'/lib/hook.lib.php';
require dirname(__DIR__).'/lib/sql_rows.lib.php';
require dirname(__DIR__).'/lib/common.lib.php';
require dirname(__DIR__).'/lib/abuse_rate.lib.php';

$checks = 0;
function expect($ok, $name)
{
    global $checks, $mode;
    if (!$ok) { fwrite(STDERR, "실패({$mode}): {$name}\n"); exit(1); }
    $checks++;
}
// common.php에 있는 함수라 검사에서는 디버그 꺼짐으로 대신한다.
if (!function_exists('get_permission_debug_show')) {
    function get_permission_debug_show() { return false; }
}

mysqli_report(MYSQLI_REPORT_OFF);
$admin = mysqli_connect('localhost', 'root', '');
if (!$admin || !mysqli_query($admin, "CREATE DATABASE `{$db}`")) exit(1);
register_shutdown_function(function () use ($admin, $db) { mysqli_query($admin, "DROP DATABASE `{$db}`"); });

$g5 = array('connect_db' => sql_connect('localhost', 'root', ''));
$g5_debug = array('sql' => array());
$is_admin = '';
$member = array('mb_id' => '');
expect($g5['connect_db'] instanceof mysqli, 'mysqli 연결');
expect(sql_select_db($db, $g5['connect_db']), 'DB 선택');
sql_set_charset('utf8', $g5['connect_db']);
expect(mysqli_character_set_name($g5['connect_db']) !== 'latin1', '문자셋');
expect(sql_query('CREATE TABLE t (id int auto_increment primary key, v varchar(50)) DEFAULT CHARSET=utf8'), '테이블 생성');
$value = "한글'\\";
expect(sql_query("INSERT INTO t (v) VALUES ('".sql_real_escape_string($value)."'), ('b')"), '이스케이프 후 입력');
expect(sql_insert_id() === 1 && get_sql_affected_rows() === 2, '입력 번호·영향 행 수');
expect(sql_field_names('t') === array('id', 'v'), '필드 이름');
expect(sql_query('SELECT * FROM missing', false) === false && strpos(sql_error_info(), '1146') === 0, '오류 정보');
$result = sql_query('SELECT * FROM t ORDER BY id');
expect(sql_num_rows($result) === 2, '행 수');
$row = sql_fetch_array($result);
sql_data_seek($result, 0);
expect($row['v'] === $value && sql_fetch_array($result) === $row, '조회·위치 이동');

// 해제된 결과는 다시 읽을 수 없다. PHP 8은 Error, PHP 7은 경고와 false/null로 알린다.
sql_free_result($result);
$freed = false;
try { $freed = !@mysqli_num_rows($result); } catch (Throwable $e) { $freed = true; }
expect($freed, '결과 해제');
sql_free_result($result);
sql_free_result(true);
sql_free_result(false);
sql_free_result(null);
expect(true, '중복 해제·결과가 아닌 값');
$rows = new G5_sql_rows(array(array('a' => 1)));
sql_free_result($rows);
expect(sql_num_rows($rows) === 0, '배열 결과 해제');

$connection = g5_abuse_rate_connection();
expect($connection && $connection['link'] !== $g5['connect_db'], '요청 제한 전용 연결');
$row = g5_abuse_rate_row($connection, g5_abuse_rate_query($connection, 'SELECT COUNT(*) AS cnt FROM t'));
expect((int)$row['cnt'] === 2, '요청 제한 전용 조회');
echo 'PHP '.PHP_VERSION." G5_MYSQLI_USE={$mode} 검사 {$checks}건 통과\n";
