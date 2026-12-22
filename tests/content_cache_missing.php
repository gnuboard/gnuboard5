<?php
// 실행: php tests/content_cache_missing.php (DB·웹서버 없이 실행)
// get_content_db()가 없는 co_id와 대소문자만 다른 표기를 파일 캐시에 저장하지 않는지 확인한다.
if (PHP_SAPI !== 'cli') exit;
define('_GNUBOARD_', true);
require dirname(dirname(__FILE__)).'/lib/Cache/obj.class.php';

$GLOBALS['g5'] = array('content_table' => 'g5_content');
$GLOBALS['g5_object'] = new G5_object_cache();
$GLOBALS['test_rows'] = array('company' => array('co_id' => 'company', 'co_subject' => '회사소개'));
$GLOBALS['test_files'] = array();
$GLOBALS['test_queries'] = 0;

function g5_cache_secret_key() { return 'abcdef'; }
function g5_get_cache($key, $expired_time = 0) {
    return array_key_exists($key, $GLOBALS['test_files']) ? $GLOBALS['test_files'][$key] : false;
}
function g5_set_cache($key, $save_data, $ttl = null) { $GLOBALS['test_files'][$key] = $save_data; }
function sql_fetch($sql) {
    $GLOBALS['test_queries']++;
    if (!preg_match("/where co_id = '([^']*)'/", $sql, $m)) return null;
    // MySQL 기본 정렬 규칙처럼 대소문자 구분 없이 찾는다.
    $id = strtolower($m[1]);
    return isset($GLOBALS['test_rows'][$id]) ? $GLOBALS['test_rows'][$id] : null;
}

require dirname(dirname(__FILE__)).'/lib/get_data.lib.php';

function expect_content($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "실패: ".$message."\n");
        exit(1);
    }
    echo "통과: ".$message."\n";
}
function reset_request() {
    $GLOBALS['g5_object'] = new G5_object_cache();
    $GLOBALS['test_queries'] = 0;
}

// 제보된 형태의 공격 문자열은 필터 뒤 없는 ID가 된다.
$attacks = array(
    "company' AND (SELECT 1 FROM (SELECT SLEEP(5))a)-- -",
    "company' UNION ALL SELECT NULL,NULL-- -",
    "company'; WAITFOR DELAY '0:0:5'--",
    "company' ORDER BY 1-- -",
    '',
);
foreach ($attacks as $attack) {
    reset_request();
    $co = get_content_db($attack);
    expect_content(!isset($co['co_id']), '없는 ID 조회 결과 없음: '.var_export($attack, true));
}
expect_content(count($GLOBALS['test_files']) === 0, '없는 ID는 캐시 파일을 만들지 않음');

reset_request();
$co = get_content_db('company');
expect_content(isset($co['co_id']) && $co['co_id'] === 'company', '있는 ID 조회');
expect_content(array_keys($GLOBALS['test_files']) === array('content-company-abcdef'), '있는 ID만 캐시 파일 생성');

reset_request();
$co = get_content_db('company');
expect_content($co['co_subject'] === '회사소개' && $GLOBALS['test_queries'] === 0, '두 번째 요청은 DB 조회 없이 캐시 사용');

foreach (array('COMPANY', 'Company') as $variant) {
    reset_request();
    $co = get_content_db($variant);
    expect_content(isset($co['co_id']) && $co['co_id'] === 'company', '대소문자 다른 표기도 내용 표시: '.$variant);
}
expect_content(count($GLOBALS['test_files']) === 1, '대소문자 다른 표기는 캐시 파일을 만들지 않음');

echo "모든 검사 통과\n";
