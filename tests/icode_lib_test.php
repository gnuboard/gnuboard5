<?php
// 아이코드 연동과 알림톡 제한 단위 검사: php tests/icode_lib_test.php
// 대역 서버(tests/icode_socket_stub.php)를 띄워 실제 소켓 요청으로 검사한다. 구버전 포트가 고정이라 127.0.0.77을 쓴다.
if (PHP_SAPI !== 'cli') exit;
if (!extension_loaded('curl')) { fwrite(STDERR, "curl extension required\n"); exit(1); }

$root = dirname(dirname(__FILE__));
$tmp = sys_get_temp_dir().'/g5-icode-'.bin2hex(random_bytes(6));
mkdir($tmp, 0700);
$host = '127.0.0.77';
$server = proc_open(array(PHP_BINARY, $root.'/tests/icode_socket_stub.php', $tmp, $host, '9201,7295,7296,6295,6291,8200,8300'),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('file', $tmp.'/server.log', 'w'), 2 => array('file', $tmp.'/server.log', 'a')), $pipes);
register_shutdown_function(function () use ($server, $tmp) {
    proc_terminate($server);
    proc_close($server);
    foreach (glob($tmp.'/*') as $f) unlink($f);
    rmdir($tmp);
});
for ($i = 0; $i < 50 && !is_file($tmp.'/ready'); $i++) usleep(100000);
if (!is_file($tmp.'/ready')) { fwrite(STDERR, file_get_contents($tmp.'/server.log')); exit(1); }

define('_GNUBOARD_', true);
define('G5_TABLE_PREFIX', 'g5_');
function sql_insert_id() { return 0; }
define('G5_LIB_PATH', $root.'/lib');
define('G5_ADMIN_PATH', $root.'/adm');
define('G5_TIME_YMDHIS', date('Y-m-d H:i:s'));
define('G5_ICODE_TIMEOUT', 1);
define('ICODE_JSON_SOCKET_HOST', $host);
define('ICODE_JSON_SOCKET_PORT', '9201');
define('G5_ICODE_USERINFO_URL', 'http://'.$host.':9201/res/userinfo.php');

function run_replace($tag, $value) { return $value; }
$events = array();
function run_event($tag) { $GLOBALS['events'][] = func_get_args(); }
$cache = array();
function g5_get_cache($key) { global $cache; return isset($cache[$key]) ? $cache[$key] : false; }
function g5_set_cache($key, $data, $ttl = null) { global $cache; $cache[$key] = $data; }
class AlertException extends Exception {}
function alert($msg) { throw new AlertException($msg); }
$queries = array();
function sql_query($sql, $error = true) { $GLOBALS['queries'][] = $sql; return true; }
function sql_real_escape_string($str) { return addslashes($str); }
function get_hp($hp, $hyphen = 1) { return $hp; }
function help($str) { return '<span>'.$str.'</span>'; }
function iconv_utf8($str) { return iconv('euc-kr', 'utf-8', $str); }
function get_text($str) { return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8'); }
function get_sanitize_input($str) { return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8'); }
function get_selected($a, $b) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }

$config = array(
    'cf_sms_use' => 'icode', 'cf_sms_type' => 'LMS', 'cf_sms_provider_config' => '',
    'cf_icode_token_key' => 'TOKEN-KEY', 'cf_icode_id' => '', 'cf_icode_pw' => '',
    'cf_icode_server_ip' => $host, 'cf_icode_server_port' => '7295',
    'cf_alimtalk_senderkey' => 'SENDER',
    'cf_alimtalk' => json_encode(array(
        'templates' => array(array('templatecode' => 'T1', 'name' => 'n', 'title' => '', 'message' => '#{이름}님 가입', 'button' => array())),
        'events' => array('member_register' => 'T1'))),
);
$g5 = array('sms5_history_table' => 'g5_sms5_history');

$common_src = file_get_contents($root.'/lib/common.lib.php');
$start = strpos($common_src, "/**\n * 문자 업체 등록부.");
$end = strpos($common_src, 'function is_use_email_certify(');
if ($start === false || $end === false) { fwrite(STDERR, "FAIL: 문자 업체 등록부를 찾지 못함\n"); exit(1); }
eval(substr($common_src, $start, $end - $start));
require $root.'/lib/sms.lib.php';

$count = 0;
function verify($ok, $name) {
    if (!$ok) { fwrite(STDERR, "FAIL: {$name}\n"); exit(1); }
    $GLOBALS['count']++;
}
function requests() {
    global $tmp;
    $f = $tmp.'/requests.jsonl';
    return is_file($f) ? array_map(function ($l) { return json_decode($l, true); }, file($f, FILE_IGNORE_NEW_LINES)) : array();
}
function last_request() { $r = requests(); return end($r); }
function mode($mode) { file_put_contents($GLOBALS['tmp'].'/mode', $mode); }
function euc($s) { return mb_convert_encoding($s, 'CP949', 'UTF-8'); }

// 1. 토큰키 방식
verify(g5_sms_is_enabled() && is_sms_send() && g5_sms_provider_name() === '아이코드', '아이코드 선택·설정 확인');
$r = g5_sms_send('010-1234-5678', '02-1234-5678', "안녕\r\n\"인용\"/끝", array('subject' => '제목'));
$q = last_request();
verify($r['success'] && $r['code'] === '00' && $r['type'] === 'sms' && $r['messagekey'] === '12345678901', '토큰키 SMS 접수');
verify($q['port'] === 9201 && $q['json'] === array('key' => 'TOKEN-KEY', 'tel' => '01012345678', 'cb' => '0212345678 ', 'msg' => "안녕\n\"인용\"/끝", 'title' => '', 'date' => ''), '토큰키 SMS 전문');

$long = str_repeat('가', 1200);
$r = g5_sms_send('01012345678', '0212345678', $long, array('subject' => "<제목>\n".str_repeat('나', 30)));
$q = last_request();
verify($r['success'] && $r['type'] === 'lms' && $q['json']['msg'] === str_repeat('가', 1000), 'LMS 2000바이트에서 자름');
verify(strpos($q['json']['title'], '[제목] ') === 0 && strlen(euc($q['json']['title'])) <= 30 && preg_match('//u', $q['json']['title']), 'LMS 제목 정리·한글 단위로 자름');
$r = g5_sms_send('01012345678', '0212345678', str_repeat('가', 45));
verify($r['type'] === 'sms' && last_request()['json']['msg'] === str_repeat('가', 45), '90바이트는 SMS');
$r = g5_sms_send('01012345678', '0212345678', $long, array('allow_lms' => false, 'subject' => '제목'));
verify($r['type'] === 'sms' && last_request()['json']['msg'] === str_repeat('가', 45) && last_request()['json']['title'] === '', '전송유형 SMS는 90바이트에서 자름');
$time = time() + 7200;
g5_sms_send('01012345678', '0212345678', '예약', array('sendtime' => $time));
verify(last_request()['json']['date'] === date('YmdHi', $time), '예약 일시');
g5_sms_send('01012345678', '0212345678', '예약', array('sendtime' => time() - 60));
verify(last_request()['json']['date'] === '', '지난 시각은 즉시 발송');

// 2. 오류와 비정상 응답
foreach (array('97' => '코인', '99' => '인증', '85' => '결과코드 85') as $code => $text) {
    mode($code);
    $r = g5_sms_send('01012345678', '0212345678', 'x');
    verify(!$r['success'] && $r['code'] === (string) $code && strpos($r['message'], $text) !== false && $r['messagekey'] === '', "오류 {$code}");
}
mode('split');
verify(g5_sms_send('01012345678', '0212345678', 'x')['messagekey'] === '12345678901', '나뉘어 온 응답');
foreach (array('close', 'garbage', 'hang') as $m) {
    mode($m);
    $t = microtime(true);
    $r = g5_sms_send('01012345678', '0212345678', 'x');
    verify(!$r['success'] && $r['code'] === 'E_RESPONSE' && microtime(true) - $t < 1.8, "응답 이상({$m})은 제한 시간 안에 끝남");
}
usleep(1200000);
mode('');
$before = count(requests());
foreach (array(array('0212345678', '0212345678', 'x'), array('', '0212345678', 'x'), array('01012345678', '', 'x'), array('01012345678', '0212345678', " \n"), array('01012345678', '0212345678', "\xb0\xa1")) as $a) {
    verify(g5_sms_send($a[0], $a[1], $a[2])['code'] === 'E_PARAM', '잘못된 입력');
}
verify(count(requests()) === $before, '잘못된 입력은 보내지 않음');

// 3. 알림톡 제한
verify(!g5_sms_provider_has(null, 'alimtalk') && !g5_sms_provider_has(null, 'alimtalk_templates') && !g5_sms_provider_has(null, 'alimtalk_profiles') && !g5_alimtalk_is_enabled(), '알림톡 미지원');
$events = array();
$r = g5_sms_send('01012345678', '0212345678', '문자 문구', array('alimtalk_event' => 'member_register', 'alimtalk_vars' => array('이름' => '홍')));
verify($r['success'] && $r['type'] === 'sms' && last_request()['json']['msg'] === '문자 문구', '템플릿이 연결된 알림도 문자로 발송');
verify(array_filter($events, function ($e) { return $e[0] === 'g5_alimtalk_build_failed'; }) === array(), '알림톡 생성 시도 없음');
$r = g5_sms_send('01012345678', '0212345678', '문자 문구', array('alimtalk' => array('senderkey' => 'S', 'templatecode' => 'T1', 'message' => 'AT')));
verify($r['type'] === 'sms' && last_request()['json']['msg'] === '문자 문구', '알림톡을 직접 넘겨도 문자로 발송');
$g5['sms5_demo_send'] = true;
$before = count(requests());
$r = g5_sms_send('01012345678', '0212345678', '데모', array('alimtalk_event' => 'member_register', 'alimtalk_vars' => array('이름' => '홍')));
verify($r['success'] && $r['code'] === '00' && $r['type'] === 'sms' && count(requests()) === $before, '데모는 보내지 않고 문자로 기록');
unset($g5['sms5_demo_send']);
foreach (array('aligo', 'bizppurio', 'solapi') as $p) verify(g5_sms_provider_has($p, 'alimtalk'), $p.' 알림톡은 그대로');
foreach (array('alimtalk_update.php', 'alimtalk_template_form.php', 'alimtalk_template_update.php') as $f) {
    $body = file_get_contents($root.'/adm/sms_admin/'.$f);
    $guard = strpos($body, "if (!g5_sms_provider_has(null, 'alimtalk')) {\n    alert(");
    verify($guard !== false && ($f === 'alimtalk_template_form.php' || $guard < strpos($body, 'sql_query(')), $f.' 저장 전에 차단');
}

// 4. 구버전(아이디·비밀번호)
$config['cf_icode_token_key'] = '';
$config['cf_icode_id'] = 'myid';
$config['cf_icode_pw'] = 'p&w';
file_put_contents($tmp.'/userinfo', '0;12345;16;A');
verify(icode_remain_text() === '잔액 12,345원', '충전제 잔액');
verify(strpos(last_request()['http'], 'userid=myid&userpw=p%26w ') !== false, '조회 값 URL 인코딩');
$before = count(requests());
$head = str_pad('myid', 10).str_pad('p&w', 10).'01012345678'.'0212345678 ';
$cases = array(
    array('', $long, 'A', 7295, $head.str_pad('myid', 10).str_repeat(' ', 12).str_repeat(euc('가'), 40)),
    array('LMS', '짧은 글', 'A', 6295, $head.str_pad('myid', 10).str_repeat(' ', 12).str_pad(euc('짧은 글'), 90)),
    array('LMS', $long, 'A', 8200, $head.str_pad(euc('제목'), 30).str_repeat(' ', 12).str_repeat(euc('가'), 750)),
    array('', '짧은 글', 'C', 7296, $head.str_pad('myid', 10).str_repeat(' ', 12).str_pad(euc('짧은 글'), 80)),
    array('LMS', '짧은 글', 'C', 6291, $head.str_pad('myid', 10).str_repeat(' ', 12).str_pad(euc('짧은 글'), 90)),
    array('LMS', $long, 'C', 8300, $head.str_pad(euc('제목'), 30).str_repeat(' ', 12).str_repeat(euc('가'), 750)),
);
foreach ($cases as $c) {
    if ($c[2] === 'C') { $config['cf_icode_pw'] = 'flat'; file_put_contents($tmp.'/userinfo', '0;0;0;C'); }
    $expect = $c[2] === 'C' ? str_replace('p&w ', 'flat', $c[4]) : $c[4];
    $config['cf_sms_type'] = $c[0];
    $r = g5_sms_send('01012345678', '0212345678', $c[1], array('subject' => '제목'));
    $q = last_request();
    verify($r['success'] && $r['messagekey'] === '1234567890' && $q['port'] === $c[3] && $q['head'] === '01144 ' && base64_decode($q['old']) === $expect && $q['extra'] === 0, '구버전 전문 '.$c[3]);
}
verify(count(array_filter(array_slice(requests(), $before), function ($q) { return isset($q['http']); })) === 1, '요금제 조회는 계정마다 한 번만');
verify(icode_remain_text() === '정액제', '정액제 표시');
$config['cf_icode_pw'] = 'bad';
file_put_contents($tmp.'/userinfo', '');
verify(icode_remain_text() === '조회 실패' && !icode_is_flat_rate(), '조회 실패');
$config['cf_icode_server_port'] = '7296';
verify(icode_is_flat_rate(), '조회 실패 시 저장된 포트로 판단');
$config['cf_icode_server_ip'] = '127.0.0.78';
verify(g5_sms_send('01012345678', '0212345678', 'x')['code'] === 'E_CONNECT', '연결 실패');
$config['cf_icode_id'] = '';
verify(g5_sms_send('01012345678', '0212345678', 'x')['code'] === 'E_CONFIG' && !is_sms_send() && icode_remain_text() === '아이코드 사이트에서 확인', '계정 없음');

// 5. 설정 저장
$ori = array('cf_icode_id' => 'a', 'cf_icode_pw' => 'b', 'cf_icode_token_key' => 'c', 'cf_icode_server_ip' => '', 'cf_icode_server_port' => '');
$_POST = array('cf_sms_use' => 'icode', 'cf_icode_id' => "my'id", 'cf_icode_pw' => '', 'cf_icode_token_key' => addslashes("to'k\r\n"));
$sql = icode_admin_config_sql($ori);
verify($sql === ", cf_icode_id = 'myid', cf_icode_token_key = 'to\\'k', cf_icode_server_ip = '211.172.232.124', cf_icode_server_port = '7295'", '저장 SQL');
$_POST = array('cf_sms_use' => 'aligo', 'cf_icode_id' => 'a', 'cf_icode_pw' => '', 'cf_icode_token_key' => '', 'cf_icode_token_key_delete' => '1', 'cf_icode_server_ip' => 'evil');
verify(icode_admin_config_sql($ori) === ", cf_icode_id = 'a', cf_icode_token_key = ''", '삭제 체크, 접속 주소는 입력으로 바꿀 수 없음');
$_POST = array('cf_sms_use' => 'icode');
verify(icode_admin_config_sql($ori) === '', '입력란이 없으면 유지');
g5_sms_admin_check_provider();
verify($_POST['cf_sms_use'] === 'icode', '아이코드 선택 값 허용');
try { icode_admin_config_sql(array()); verify(false, '컬럼 없음'); } catch (AlertException $e) { verify(strpos($e->getMessage(), 'DB업그레이드') !== false, '컬럼 없음 안내'); }
$_POST = array();

// 6. 설정 화면
$config = array_merge($config, array('cf_icode_id' => 'a"b', 'cf_icode_pw' => 'PWSECRET', 'cf_icode_token_key' => 'TKSECRET', 'cf_aligo_user_id' => '', 'cf_aligo_api_key' => '', 'cf_bizppurio_account' => '', 'cf_bizppurio_password' => ''));
ob_start();
include $root.'/adm/sms_provider_rows.inc.php';
$html = ob_get_clean();
verify(strpos($html, '<option value="icode"  selected="selected">아이코드</option>') !== false, '업체 선택에 아이코드');
verify(strpos($html, 'PWSECRET') === false && strpos($html, 'TKSECRET') === false && strpos($html, 'value="a&quot;b"') !== false, '비밀값 미출력·이스케이프');
verify(strpos($html, '알림톡을 사용할 수 없습니다') !== false && strpos($html, '서비스가 종료') === false, '알림톡 제한 안내');
verify(substr_count($html, 'icode_provider_fld">') === 4, '아이코드 행 표시');

// 7. 예전 스킨이 쓰는 클래스
define('G5_ICODE_LMS_MAX_LENGTH', 1500);
define('G5_ICODE_JSON_MAX_LENGTH', 2000);
require $root.'/lib/icode.sms.lib.php';
$sms = new SMS;
$config['cf_icode_token_key'] = 'TOKEN-KEY';
$sms->SMS_con($host, 'myid', 'pw', '7295');
$sms->Add('01012345678', '0212345678', 'myid', euc('안녕'), '');
verify($sms->Send() && count($sms->Result) === 1 && last_request()['json']['tel'] === '01012345678', 'SMS 클래스 호환');

echo "icode lib checks passed: {$count}\n";
