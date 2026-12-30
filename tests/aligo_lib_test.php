<?php
// 알리고 연동 단위 검사: php tests/aligo_lib_test.php
// 대역 API 서버(tests/aligo_http_stub.php)를 127.0.0.1 임의 포트로 띄워 실제 cURL 요청으로 검사한다.
if (PHP_SAPI !== 'cli') exit;
if (!extension_loaded('curl')) { fwrite(STDERR, "curl extension required\n"); exit(1); }

$root = dirname(dirname(__FILE__));
$tmp = sys_get_temp_dir().'/g5-aligo-'.bin2hex(random_bytes(6));
mkdir($tmp, 0700);
$state_file = $tmp.'/state.json';

// 비어 있는 포트를 고른다.
$sock = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);

$env = array('ALIGO_STUB_STATE' => $state_file, 'PATH' => getenv('PATH'));
$server = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:'.$port, $root.'/tests/aligo_http_stub.php'),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('file', $tmp.'/server.log', 'w'), 2 => array('file', $tmp.'/server.log', 'a')),
    $pipes, $root, $env);

register_shutdown_function(function () use ($server, $tmp) {
    proc_terminate($server);
    proc_close($server);
    foreach (glob($tmp.'/*') as $f) unlink($f);
    rmdir($tmp);
});

for ($i = 0; $i < 50; $i++) {
    $c = @fsockopen('127.0.0.1', $port);
    if ($c) { fclose($c); break; }
    usleep(100000);
}

define('_GNUBOARD_', true);
define('G5_TABLE_PREFIX', 'g5_');
function sql_insert_id() { return 0; }
define('G5_LIB_PATH', $root.'/lib');
define('G5_TIME_YMDHIS', date('Y-m-d H:i:s'));
define('G5_ALIGO_API_URL', 'http://127.0.0.1:'.$port);
define('G5_ALIGO_KAKAO_API_URL', 'http://127.0.0.1:'.$port);

// 그누보드 함수 대역
$replace_hook = null;
function run_replace($tag, $value) { global $replace_hook; return ($tag === 'aligo_send_request' && $replace_hook) ? call_user_func($replace_hook, $value) : $value; }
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
function get_hp($hp, $hyphen = 1) { $hp = preg_replace('/[^0-9]/', '', $hp); return $hyphen ? preg_replace('/^(\d{3})(\d{3,4})(\d{4})$/', '$1-$2-$3', $hp) : $hp; }

$config = array(
    'cf_sms_use' => 'aligo',
    'cf_sms_type' => 'LMS',
    'cf_aligo_user_id' => 'aligouser',
    'cf_aligo_api_key' => 'aligo-key',
);
$g5 = array('sms5_history_table' => 'g5_sms5_history');

// lib/common.lib.php의 문자 업체 등록부(실제 코드를 잘라 불러온다)
$common_src = file_get_contents($root.'/lib/common.lib.php');
$registry_start = strpos($common_src, "/**\n * 문자 업체 등록부.");
$registry_end = strpos($common_src, 'function is_use_email_certify(');
if ($registry_start === false || $registry_end === false) { fwrite(STDERR, "FAIL: 문자 업체 등록부를 찾지 못함\n"); exit(1); }
eval(substr($common_src, $registry_start, $registry_end - $registry_start));
unset($common_src, $registry_start, $registry_end);

require $root.'/lib/sms.lib.php';

$count = 0;
function verify($ok, $label)
{
    global $count;
    if (!$ok) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    $count++;
}
function stub_state()
{
    global $state_file;
    return is_file($state_file) ? json_decode(file_get_contents($state_file), true) : array();
}
function stub_set($key, $value)
{
    global $state_file;
    $state = stub_state();
    $state[$key] = $value;
    file_put_contents($state_file, json_encode($state));
}
function last_request()
{
    $state = stub_state();
    return end($state['requests']);
}

// 1. EUC-KR 기준 길이 계산과 자르기
verify(g5_sms_byte_length('가나다') === 6, 'hangul bytes');
verify(g5_sms_byte_length("ab\nc") === 4, 'ascii bytes');
verify(g5_sms_byte_length('똠방각하') === 8, 'cp949 extended hangul');
verify(g5_sms_cut_bytes(str_repeat('가', 50), 90) === str_repeat('가', 45), 'cut hangul at 90');
verify(g5_sms_cut_bytes('a'.str_repeat('가', 50), 90) === 'a'.str_repeat('가', 44), 'cut does not split a character');
verify(g5_sms_cut_bytes('짧은 문장', 90) === '짧은 문장', 'short message untouched');

// 2. 발송 유형 결정과 요청 값
$req = aligo_build_request('01012345678', '0212345678', str_repeat('가', 45));
verify($req['msg_type'] === 'SMS' && $req['msg'] === str_repeat('가', 45), '90 bytes is SMS');
verify($req['sender'] === '0212345678' && $req['receiver'] === '01012345678', 'sender and receiver');
verify(!isset($req['title']) && !isset($req['testmode_yn']) && !isset($req['rdate']), 'no optional fields');
$req = aligo_build_request('01012345678', '0212345678', str_repeat('가', 46));
verify($req['msg_type'] === 'LMS' && !isset($req['title']), '92 bytes is LMS when LMS type');
$req = aligo_build_request('01012345678', '0212345678', str_repeat('가', 46), array('allow_lms' => false));
verify($req['msg_type'] === 'SMS' && g5_sms_byte_length($req['msg']) === 90, 'SMS type truncates to 90');
$req = aligo_build_request('01012345678', '0212345678', str_repeat('가', 1200), array('subject' => str_repeat('제', 30)));
verify(g5_sms_byte_length($req['msg']) === 2000, 'LMS truncates to 2000');
verify(g5_sms_byte_length($req['title']) === 44, 'title truncates to 44');
$req = aligo_build_request('01012345678', '0212345678', 'x', array('subject' => '제목'));
verify(!isset($req['title']), 'title only for LMS');
$req = aligo_build_request('01012345678', '0212345678', "a\r\nb");
verify($req['msg'] === "a\nb", 'newline normalized');
$req = aligo_build_request('01012345678', '0212345678', 'x', array('sendtime' => time() - 10));
verify(!isset($req['rdate']) && !isset($req['rtime']), 'past sendtime ignored');
$future = time() + 3600;
$req = aligo_build_request('01012345678', '0212345678', 'x', array('sendtime' => $future));
verify($req['rdate'] === date('Ymd', $future) && $req['rtime'] === date('Hi', $future), 'future sendtime to rdate/rtime');

// 3. 발송 성공
$r = g5_sms_send('010-1234-5678', '02-123-4567', '안녕하세요');
verify($r['success'] === true && $r['code'] === '1', 'send success');
verify($r['messagekey'] === '123456789' && $r['type'] === 'sms', 'msg_id returned');
verify($r['message'] === '알리고에 발송 요청이 접수되었습니다.', 'success message');
$last = last_request();
verify($last['path'] === '/send/', 'send path');
verify(strpos($last['content_type'], 'application/x-www-form-urlencoded') === 0, 'form content type');
verify($last['post']['key'] === 'aligo-key' && $last['post']['user_id'] === 'aligouser', 'credentials posted');
verify($last['post']['receiver'] === '01012345678' && $last['post']['sender'] === '021234567', 'numbers stripped');
verify($last['post']['msg'] === '안녕하세요' && $last['post']['msg_type'] === 'SMS', 'utf-8 message posted');
verify(count($events) === 1 && $events[0][0] === 'g5_sms_send_after' && $events[0][6] === 'aligo', 'after event fired');

$r = g5_sms_send('01012345678', '0212345678', str_repeat('나', 100), array('subject' => '공지'));
$last = last_request();
verify($r['success'] && $r['type'] === 'lms' && $last['post']['msg_type'] === 'LMS' && $last['post']['title'] === '공지', 'lms posted with title');

// 4. 요청 변경 훅
$replace_hook = function ($request) { $request['msg'] = '[광고] '.$request['msg']; return $request; };
g5_sms_send('01012345678', '0212345678', '훅');
$last = last_request();
verify($last['post']['msg'] === '[광고] 훅', 'aligo_send_request hook applied');
$replace_hook = null;

// 5. 실패 응답
$config['cf_aligo_api_key'] = 'wrong';
$r = g5_sms_send('01012345678', '0212345678', 'x');
verify($r['success'] === false && $r['code'] === '-101', 'auth error code');
verify($r['message'] === '인증오류입니다.(코드 -101)', 'auth error message from aligo');
$config['cf_aligo_api_key'] = 'aligo-key';

stub_set('mode', 'no_point');
$r = g5_sms_send('01012345678', '0212345678', 'x');
verify($r['success'] === false && $r['code'] === '-201' && strpos($r['message'], '잔여포인트') === 0, 'negative code with message');

stub_set('mode', 'receiver_error');
$r = g5_sms_send('01012345678', '0212345678', 'x');
verify($r['success'] === false && $r['code'] === 'E_RECEIVER', 'zero success_cnt is failure');

stub_set('mode', 'broken');
$r = g5_sms_send('01012345678', '0212345678', 'x');
verify($r['success'] === false && $r['code'] === 'E_RESPONSE', 'non json response');
stub_set('mode', '');

$before = count(stub_state()['requests']);
$r = g5_sms_send('', '0212345678', 'x');
verify($r['code'] === 'E_PARAM', 'empty receiver');
$r = g5_sms_send('01012345678', '', 'x');
verify($r['code'] === 'E_PARAM', 'empty sender');
$r = g5_sms_send('01012345678', '0212345678', '   ');
verify($r['code'] === 'E_PARAM', 'blank message');
$r = g5_sms_send(str_repeat('1', 17), '0212345678', 'x');
verify($r['code'] === 'E_PARAM', 'too long receiver');
$saved = $config['cf_aligo_user_id'];
$config['cf_aligo_user_id'] = '';
$r = g5_sms_send('01012345678', '0212345678', 'x');
verify($r['code'] === 'E_CONFIG' && $r['message'] === '알리고 아이디 또는 API Key 설정이 없습니다.', 'not configured');
$config['cf_aligo_user_id'] = $saved;
verify(count(stub_state()['requests']) === $before, 'invalid input not sent');

// 6. 등록된 문자 업체가 아니면 공통 함수로 보내지 않는다
foreach (array('', 'unknown') as $provider) {
    $config['cf_sms_use'] = $provider;
    $r = g5_sms_send('01012345678', '0212345678', 'x');
    verify($r['code'] === 'E_PROVIDER' && !g5_sms_is_enabled(), "'{$provider}' not handled");
}
$config['cf_sms_use'] = 'aligo';
verify(g5_sms_is_api_provider() && g5_sms_is_enabled(), 'aligo enabled');
verify(!g5_sms_is_api_provider('unknown') && !g5_sms_is_api_provider(''), 'provider check');
verify(!in_array('unknown', g5_sms_providers(), true), 'unknown is not selectable');
$_POST = array('cf_sms_use' => 'unknown');
g5_sms_admin_check_provider();
verify($_POST['cf_sms_use'] === '', 'unknown posted value cleared');
$_POST = array();

// 7. 데모 사이트는 보내지 않는다
$before = count(stub_state()['requests']);
$g5['sms5_demo_send'] = true;
$r = g5_sms_send('01012345678', '0212345678', 'x');
verify($r['success'] && count(stub_state()['requests']) === $before, 'demo send skipped');
unset($g5['sms5_demo_send']);

// 8. 발송 가능 건수와 캐시
$r = aligo_remain();
verify($r['success'] && $r['sms'] === 5555 && $r['lms'] === 1930 && $r['mms'] === 833, 'remain counts');
$before = count(stub_state()['requests']);
$r = aligo_remain();
verify($r['success'] && count(stub_state()['requests']) === $before, 'remain cached');
$r = aligo_remain(true);
verify($r['success'] && count(stub_state()['requests']) === $before + 1, 'remain refresh');
$cache = array();
$config['cf_aligo_api_key'] = 'wrong';
$r = aligo_remain();
verify(!$r['success'] && $r['message'] === '인증오류입니다.(코드 -101)' && empty($cache), 'remain failure not cached');
$config['cf_aligo_api_key'] = 'aligo-key';

// 9. 관리자 설정 저장 SQL
$ori = array('cf_aligo_user_id' => 'old', 'cf_aligo_api_key' => 'oldkey');
$_POST = array('cf_sms_use' => 'aligo', 'cf_aligo_user_id' => "ali'go<user>", 'cf_aligo_api_key' => '');
$sql = aligo_admin_config_sql($ori);
verify($sql === ", cf_aligo_user_id = 'aligouser'", 'user id sanitized, empty key kept');
$_POST = array('cf_sms_use' => 'aligo', 'cf_aligo_user_id' => 'u', 'cf_aligo_api_key' => " ab c\n'd ");
$sql = aligo_admin_config_sql($ori);
verify($sql === ", cf_aligo_user_id = 'u', cf_aligo_api_key = 'abc\\'d'", 'api key whitespace removed and escaped');
$_POST = array('cf_sms_use' => 'aligo', 'cf_aligo_user_id' => 'u', 'cf_aligo_api_key' => 'new', 'cf_aligo_api_key_delete' => '1');
$sql = aligo_admin_config_sql($ori);
verify($sql === ", cf_aligo_user_id = 'u', cf_aligo_api_key = ''", 'delete wins');
$_POST = array('cf_sms_use' => 'aligo');
verify(aligo_admin_config_sql($ori) === '', 'no input field keeps account');
$_POST = array('cf_sms_use' => 'evil', 'cf_aligo_user_id' => 'u');
aligo_admin_config_sql($ori);
verify($_POST['cf_sms_use'] === '', 'unknown provider reset');
$_POST = array('cf_sms_use' => 'aligo', 'cf_aligo_user_id' => 'u');
try {
    aligo_admin_config_sql(array());
    verify(false, 'missing columns must alert');
} catch (AlertException $e) {
    verify(strpos($e->getMessage(), 'DB업그레이드') !== false, 'missing columns alert');
}
$_POST = array('cf_sms_use' => 'bizppurio', 'cf_aligo_user_id' => 'u');
verify(aligo_admin_config_sql(array()) === '', 'missing columns ignored for other provider');
$_POST = array();

// 10. SMS 관리 목록 발송과 내역 기록
$queries = array();
$list = array(
    array('bk_hp' => '01011112222', 'bk_name' => '홍길동', 'bg_no' => 1, 'mb_id' => 'hong', 'bk_no' => 3),
    array('bk_hp' => '', 'bk_name' => '번호없음', 'bg_no' => 1, 'mb_id' => '', 'bk_no' => 4),
);
list($ok, $fail) = g5_sms5_send_list($list, '0212345678', '{이름}님 안녕하세요', 7, 0, 0);
verify($ok === 1 && $fail === 1, 'list success and failure counted');
verify(count($queries) === 2, 'history rows inserted');
verify(strpos($queries[0], "hs_flag = '1'") !== false && strpos($queries[0], '\\"messagekey\\":\\"123456789\\"') !== false, 'history success row with msg_id');
verify(strpos($queries[0], "hs_hp = '010-1111-2222'") !== false, 'history hp hyphenated');
verify(strpos($queries[1], "hs_flag = '0'") !== false && strpos($queries[1], "hs_code = 'E_PARAM'") !== false, 'history failure row');
$last = last_request();
verify($last['post']['msg'] === '홍길동님 안녕하세요', 'name replaced');

// 11. 예약 시각
$err = '';
verify(g5_sms5_booking_time('', $err) === 0 && $err === '', 'no booking');
verify(g5_sms5_booking_time('2026-13-01 10:00', $err) === -1 && $err === '예약 일시가 올바르지 않습니다.', 'invalid booking');
verify(g5_sms5_booking_time(date('Y-m-d H:i', time() - 120), $err) === -1 && $err === '예약 일시가 지났습니다.', 'past booking');
verify(g5_sms5_booking_time(date('Y-m-d H:i', time() + 300), $err) === -1 && strpos($err, '10분') !== false, 'booking within 10 minutes');
$t = date('Y-m-d H:i', time() + 3600);
verify(g5_sms5_booking_time($t, $err) === strtotime($t.':00'), 'valid booking');
list($ok, $fail) = g5_sms5_send_list(array($list[0]), '0212345678', 'x', 8, 0, strtotime($t.':00'));
$last = last_request();
verify($ok === 1 && $last['post']['rdate'] === date('Ymd', strtotime($t.':00')) && $last['post']['rtime'] === date('Hi', strtotime($t.':00')), 'booking posted');

// 12. 알림톡 요청 값
$at = array('senderkey' => 'sk1234567890', 'templatecode' => 'TA_0001', 'name' => '주문 완료', 'message' => "홍길동님\r\n주문", 'title' => '25,000원',
    'button' => array(array('name' => '주문 조회', 'type' => 'WL', 'url_mobile' => 'https://example.com/o?id=1', 'url_pc' => 'https://example.com/p')));
$req = aligo_alimtalk_build_request('01012345678', '0212345678', '대체 문자', array('alimtalk' => $at));
verify($req['senderkey'] === 'sk1234567890' && $req['tpl_code'] === 'TA_0001' && $req['receiver_1'] === '01012345678' && $req['sender'] === '0212345678', 'at request ids');
verify($req['subject_1'] === '주문 완료' && $req['message_1'] === "홍길동님\n주문" && $req['emtitle_1'] === '25,000원', 'at subject, message, emphasis title');
$btn = json_decode($req['button_1'], true);
verify($btn['button'][0] === array('name' => '주문 조회', 'linkType' => 'WL', 'linkTypeName' => '웹링크', 'linkMo' => 'https://example.com/o?id=1', 'linkPc' => 'https://example.com/p', 'linkIos' => '', 'linkAnd' => ''), 'at button converted');
verify($req['failover'] === 'Y' && $req['fmessage_1'] === '대체 문자' && $req['fsubject_1'] === '주문 완료', 'at failover sms with required subject(template name)');
$at_noname = $at; $at_noname['name'] = '';
$req = aligo_alimtalk_build_request('01012345678', '0212345678', '대체 문자', array('alimtalk' => $at_noname));
verify($req['fsubject_1'] === '알림', 'at failover subject default when no name or site title');
$config['cf_title'] = '그누상사';
$req = aligo_alimtalk_build_request('01012345678', '0212345678', '대체 문자', array('alimtalk' => $at_noname));
verify($req['fsubject_1'] === '그누상사', 'at failover subject falls back to site title');
unset($config['cf_title']);
$req = aligo_alimtalk_build_request('01012345678', '0212345678', '대체 문자', array('alimtalk' => $at));
verify(!isset($req['senddate']) && !isset($req['testMode']), 'at no optional fields');
$req = aligo_alimtalk_build_request('01012345678', '0212345678', str_repeat('가', 46), array('alimtalk' => $at, 'subject' => '주문'));
verify(g5_sms_byte_length($req['fmessage_1']) === 92 && $req['fsubject_1'] === '주문', 'at failover lms with subject');
$req = aligo_alimtalk_build_request('01012345678', '0212345678', str_repeat('가', 46), array('alimtalk' => $at, 'allow_lms' => false));
verify(g5_sms_byte_length($req['fmessage_1']) === 90, 'at failover cut to sms');
$req = aligo_alimtalk_build_request('01012345678', '0212345678', '대체', array('alimtalk' => $at + array('resend' => false)));
verify(!isset($req['failover']) && !isset($req['fmessage_1']), 'at resend off');
$req = aligo_alimtalk_build_request('01012345678', '0212345678', '', array('alimtalk' => array('name' => '', 'title' => '', 'button' => array()) + $at));
verify($req['subject_1'] === '알림톡' && !isset($req['emtitle_1']) && !isset($req['button_1']) && !isset($req['failover']), 'at minimal request');
$future = time() + 3600;
$req = aligo_alimtalk_build_request('01012345678', '0212345678', 'x', array('alimtalk' => $at, 'sendtime' => $future));
verify($req['senddate'] === date('YmdHis', $future), 'at senddate');
verify(aligo_alimtalk_build_request('01012345678', '0212345678', 'x', array('alimtalk' => array('button' => array(array('name' => '전화', 'type' => 'TN', 'tel_number' => '1'))) + $at)) === null, 'at unsupported button type');
verify(g5_alimtalk_button_types('aligo') === array('WL', 'AL', 'DS', 'BK', 'MD', 'AC') && in_array('TN', g5_alimtalk_button_types('bizppurio'), true), 'button types per provider');

// 13. 알림톡 발송(알림 연결)
$tpl = array('templatecode' => 'TA_0001', 'name' => '주문 완료', 'title' => '#{주문금액}원', 'message' => "#{이름}님 주문(#{주문번호})\n#{회사명}",
    'button' => array(array('name' => '주문 조회', 'type' => 'WL', 'url_mobile' => 'https://example.com/o?id=#{주문번호}')));
$config['cf_alimtalk_senderkey'] = 'sk1234567890';
$config['cf_alimtalk'] = g5_alimtalk_settings_json(array('templates' => array('TA_0001' => $tpl), 'events' => array('shop_order' => 'TA_0001')));
verify(g5_alimtalk_is_enabled(), 'alimtalk enabled for aligo');
$vars = array('이름' => 'O\'Neil', '주문번호' => '2026121700000001', '주문금액' => '25,000', '회사명' => '그누상사', '보낸분' => '', '받는분' => '', '회원아이디' => '');
$events = array();
$r = g5_sms_send('010-1234-5678', '02-123-4567', '대체 문자', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => array('이름' => "O\\'Neil") + $vars));
$last = last_request();
verify($r['success'] && $r['code'] === '0' && $r['type'] === 'at' && $r['messagekey'] === '987654321', 'alimtalk sent');
verify($r['message'] === '알리고에 발송 요청이 접수되었습니다.', 'alimtalk success message');
verify($last['path'] === '/akv10/alimtalk/send/' && $last['post']['apikey'] === 'aligo-key' && $last['post']['userid'] === 'aligouser' && !isset($last['post']['key']), 'alimtalk credentials');
verify($last['post']['message_1'] === "O'Neil님 주문(2026121700000001)\n그누상사" && $last['post']['emtitle_1'] === '25,000원', 'alimtalk vars filled and unslashed');
verify(json_decode($last['post']['button_1'], true)['button'][0]['linkMo'] === 'https://example.com/o?id=2026121700000001', 'alimtalk button var filled');
verify($last['post']['fmessage_1'] === '대체 문자' && $last['post']['failover'] === 'Y' && $last['post']['receiver_1'] === '01012345678', 'alimtalk failover posted');
verify($events[0][0] === 'g5_sms_send_after' && $events[0][6] === 'aligo', 'alimtalk after event');

$r = g5_sms_send('01012345678', '0212345678', '입금 문자', array('alimtalk_event' => 'shop_deposit', 'alimtalk_vars' => $vars));
verify($r['type'] === 'sms' && last_request()['path'] === '/send/', 'unlinked event sent as sms');
$events = array();
$r = g5_sms_send('01012345678', '0212345678', '주문 문자', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => array('이름' => '홍길동')));
verify($r['type'] === 'sms' && last_request()['path'] === '/send/' && $events[0][0] === 'g5_alimtalk_build_failed', 'missing var falls back to sms');
$config['cf_alimtalk_senderkey'] = '';
$r = g5_sms_send('01012345678', '0212345678', '주문 문자', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => $vars));
verify($r['type'] === 'sms', 'no senderkey sends sms');
$config['cf_alimtalk_senderkey'] = 'sk1234567890';

stub_set('mode', 'at_no_point');
$r = g5_sms_send('01012345678', '0212345678', 'x', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => $vars));
verify($r['success'] && $r['type'] === 'sms' && $r['alimtalk_code'] === '-99' && $r['alimtalk_message'] === '포인트가 부족합니다.(코드 -99)', 'rejected alimtalk is sent as sms');
verify(last_request()['path'] === '/send/' && last_request()['post']['msg'] === 'x', 'fallback uses the sms text');
$r = g5_sms_send('01012345678', '0212345678', 'x', array('alimtalk' => $at, 'alimtalk_fallback' => false));
verify(!$r['success'] && $r['code'] === '-99' && $r['message'] === '포인트가 부족합니다.(코드 -99)' && $r['type'] === 'at', 'alimtalk failure message without fallback');
stub_set('mode', 'at_receiver_error');
$r = g5_sms_send('01012345678', '0212345678', 'x', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => $vars));
verify(!$r['success'] && $r['code'] === 'E_RECEIVER', 'alimtalk receiver not accepted');
stub_set('mode', '');
$r = aligo_send('01012345678', '0212345678', 'x', array('alimtalk' => array('button' => array(array('name' => '전화', 'type' => 'TN'))) + $at));
verify(!$r['success'] && $r['code'] === 'E_AT_BUTTON' && $r['type'] === 'at', 'unsupported button rejected before request');
$r = aligo_send('01012345678', '0212345678', 'x', array('alimtalk' => array('senderkey' => '') + $at));
verify(!$r['success'] && $r['code'] === 'E_PARAM', 'alimtalk without senderkey rejected');

// 14. 카카오채널·템플릿 불러오기
$cache = array();
$p = aligo_alimtalk_profiles();
verify($p['success'] && count($p['list']) === 1 && $p['list'][0]['senderKey'] === 'sk1234567890' && $p['list'][0]['name'] === '그누상사', 'profiles listed');
$n = count(stub_state()['requests']);
aligo_alimtalk_profiles();
verify(count(stub_state()['requests']) === $n, 'profiles cached');
$t = aligo_alimtalk_remote_templates('wrong');
verify(!$t['success'] && strpos($t['message'], '발신 프로파일 키') === 0, 'remote templates error');
verify(!aligo_alimtalk_remote_templates('')['success'], 'remote templates need senderkey');
$t = aligo_alimtalk_remote_templates('sk1234567890');
verify($t['success'] && count($t['templates']) === 2 && $t['skipped'] === 3, 'approved templates only');
verify($t['templates'][0] === array('templatecode' => 'TA_0001', 'name' => '주문 완료', 'title' => '#{주문금액}원', 'message' => "#{이름}님 주문(#{주문번호})이 접수되었습니다.\n#{회사명}",
    'button' => array(array('name' => '주문 조회', 'type' => 'WL', 'url_mobile' => 'https://example.com/o?id=#{주문번호}'))), 'remote template converted');
verify($t['templates'][1]['title'] === '' && $t['templates'][1]['button'] === array(array('name' => '배송 조회', 'type' => 'DS')), 'non-emphasis title dropped');
$settings = g5_alimtalk_settings();
$imp = g5_alimtalk_import_templates($settings, $t['templates']);
verify($imp['added'] === 1 && $imp['updated'] === 1 && $imp['unlinked'] === array() && $imp['over'] === 0, 'import counts');
verify(array_keys($imp['settings']['templates']) === array('TA_0001', 'TA_0004') && $imp['settings']['events'] === array('shop_order' => 'TA_0001'), 'import keeps link');
$changed = $t['templates'];
$changed[0]['message'] = '#{쿠폰명} 안내';
$imp = g5_alimtalk_import_templates($imp['settings'], $changed);
verify($imp['updated'] === 1 && $imp['unlinked'] === array('주문 완료') && !isset($imp['settings']['events']['shop_order']), 'import unlinks unfillable event');
$imp2 = g5_alimtalk_import_templates($imp['settings'], $changed);
verify($imp2['added'] === 0 && $imp2['updated'] === 0, 'import is idempotent');

// 15. 시험 모드 상수는 별도 프로세스에서 확인한다
$code = 'define("_GNUBOARD_", true); define("G5_LIB_PATH", '.var_export($root.'/lib', true).'); define("G5_ALIGO_TESTMODE", true);'
    .' function run_replace($t, $v) { return $v; } $config = array("cf_sms_type" => "");'
    .' require G5_LIB_PATH."/sms.lib.php"; $r = aligo_build_request("01012345678", "0212345678", "x");'
    .' $a = aligo_alimtalk_build_request("01012345678", "0212345678", "", array("alimtalk" => array("senderkey" => "k", "templatecode" => "t", "message" => "m"))); echo $r["testmode_yn"].$a["testMode"];';
verify(trim(shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code))) === 'YY', 'testmode adds testmode_yn and testMode');

echo "aligo lib checks passed: $count\n";
