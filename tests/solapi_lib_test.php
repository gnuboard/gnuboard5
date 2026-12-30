<?php
// 솔라피 연동 단위 검사: php tests/solapi_lib_test.php
// 대역 API 서버(tests/solapi_http_stub.php)를 127.0.0.1 임의 포트로 띄워 실제 cURL 요청으로 검사한다.
if (PHP_SAPI !== 'cli') exit;
if (!extension_loaded('curl')) { fwrite(STDERR, "curl extension required\n"); exit(1); }

$root = dirname(dirname(__FILE__));
$tmp = sys_get_temp_dir().'/g5-solapi-'.bin2hex(random_bytes(6));
mkdir($tmp, 0700);
$state_file = $tmp.'/state.json';

// 비어 있는 포트를 고른다.
$sock = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);

$env = array('SOLAPI_STUB_STATE' => $state_file, 'PATH' => getenv('PATH'));
$server = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:'.$port, $root.'/tests/solapi_http_stub.php'),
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
define('G5_SOLAPI_TIMEOUT', 3);
define('G5_SOLAPI_API_URL', 'http://127.0.0.1:'.$port);

// 그누보드 함수 대역
$replace_hook = null;
function run_replace($tag, $value) { global $replace_hook; return ($tag === 'solapi_send_request' && $replace_hook) ? call_user_func($replace_hook, $value) : $value; }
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
    'cf_sms_use' => 'solapi',
    'cf_sms_type' => 'LMS',
    'cf_sms_provider_config' => json_encode(array('solapi' => array('api_key' => 'solapi-key', 'api_secret' => 'solapi-secret'))),
    'cf_alimtalk_senderkey' => 'KA01PF1',
    'cf_alimtalk' => '',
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

function last_message()
{
    $last = last_request();
    return $last['json']['messages'][0];
}
function set_account($key, $secret)
{
    global $config;
    $config['cf_sms_provider_config'] = json_encode(array('solapi' => array('api_key' => $key, 'api_secret' => $secret)));
}
$R = '01012345678';
$S = '0212345678';

// 1. 등록과 계정 설정
verify(g5_sms_provider_name('solapi') === '솔라피' && g5_sms_is_configured(), 'provider registered and configured');
set_account('solapi-key', '');
$r = g5_sms_send($R, $S, 'x');
verify(!g5_sms_is_configured() && $r['code'] === 'E_CONFIG' && !stub_state(), 'no request without secret');
$r = solapi_balance(true);
verify(!$r['success'] && $r['message'] === solapi_code_message('E_CONFIG'), 'balance without secret');
set_account('solapi-key', 'solapi-secret');

// 2. 서명(솔라피 문서 규칙: HMAC-SHA256(date+salt, secret))
verify(solapi_authorization('K', 'S', '2019-07-01T00:41:48Z', 'jqsba2jxjnrjor') === 'HMAC-SHA256 apiKey=K, date=2019-07-01T00:41:48Z, salt=jqsba2jxjnrjor, signature='.hash_hmac('sha256', '2019-07-01T00:41:48Zjqsba2jxjnrjor', 'S'), 'authorization format');
verify(solapi_authorization('K', 'S') !== solapi_authorization('K', 'S'), 'salt changes every request');

// 3. 문자 유형과 길이
$m = solapi_text_message($R, $S, str_repeat('가', 45));
verify($m === array('to' => $R, 'from' => $S, 'type' => 'SMS', 'text' => str_repeat('가', 45)), '90 bytes is SMS');
$m = solapi_text_message($R, $S, str_repeat('가', 46), array('subject' => str_repeat('제', 30)));
verify($m['type'] === 'LMS' && g5_sms_byte_length($m['subject']) === 40, 'LMS and subject 40 bytes');
$m = solapi_text_message($R, $S, str_repeat('가', 1200));
verify(g5_sms_byte_length($m['text']) === 2000 && !isset($m['subject']), 'LMS truncates to 2000');
$m = solapi_text_message($R, $S, str_repeat('가', 46), array('allow_lms' => false, 'subject' => '제목'));
verify($m['type'] === 'SMS' && g5_sms_byte_length($m['text']) === 90 && !isset($m['subject']), 'SMS type truncates, no subject');
$m = solapi_text_message($R, $S, "a\r\nb");
verify($m['text'] === "a\nb", 'newline normalized');

// 4. 문자 발송
$r = g5_sms_send('010-1234-5678', '02-1234-5678', '안녕하세요');
verify($r['success'] === true && $r['code'] === '2000' && $r['type'] === 'sms', 'send success');
verify($r['messagekey'] === 'M4V-ok' && $r['refkey'] === 'G4V-test', 'message and group ids');
$last = last_request();
verify($last['method'] === 'POST' && $last['path'] === '/messages/v4/send-many/detail' && strpos($last['content_type'], 'application/json') === 0, 'send endpoint');
verify($last['json']['messages'] === array(array('to' => $R, 'from' => $S, 'type' => 'SMS', 'text' => '안녕하세요')), 'message payload');
verify($last['json']['showMessageList'] === true && !isset($last['json']['scheduledDate']), 'no schedule by default');
$r = g5_sms_send($R, $S, str_repeat('가', 60), array('subject' => '제목'));
$m = last_message();
verify($r['type'] === 'lms' && $m['subject'] === '제목', 'LMS sent');
$future = time() + 3600;
g5_sms_send($R, $S, 'x', array('sendtime' => $future));
$last = last_request();
verify(strtotime($last['json']['scheduledDate']) === $future && substr($last['json']['scheduledDate'], -1) === 'Z', 'scheduled in UTC');
g5_sms_send($R, $S, 'x', array('sendtime' => time() - 10));
$last = last_request();
verify(!isset($last['json']['scheduledDate']), 'past sendtime ignored');
$replace_hook = function ($request) { $request['messages'][0]['text'] = '훅'; return $request; };
g5_sms_send($R, $S, 'x');
$m = last_message();
verify($m['text'] === '훅', 'request hook');
$replace_hook = null;

// 5. 입력 오류는 요청하지 않는다
$before = count(stub_state()['requests']);
foreach (array(array('', $S, 'x'), array($R, '', 'x'), array($R, $S, '  '), array('12345678901234567', $S, 'x')) as $i => $args) {
    $r = g5_sms_send($args[0], $args[1], $args[2]);
    verify(!$r['success'] && $r['code'] === 'E_PARAM', 'invalid input '.$i);
}
verify(count(stub_state()['requests']) === $before, 'invalid input sends nothing');

// 6. 접수 실패와 응답 오류
foreach (array('sender' => '1062', 'balance' => '1030', 'other' => '1099', 'odd' => 'E_RECEIVER', 'none' => 'E_RECEIVER', 'broken' => 'E_RESPONSE', 'empty' => 'E_RESPONSE', 'rate' => 'TooManyRequests') as $mode => $code) {
    stub_set('mode', $mode);
    $r = g5_sms_send($R, $S, 'x');
    verify($r['success'] === false && $r['code'] === $code && $r['message'] !== '', 'failure mode '.$mode);
}
stub_set('mode', 'other');
$r = g5_sms_send($R, $S, 'x');
verify($r['message'] === '새 오류(코드 1099)' && $r['messagekey'] === 'M4V-fail', 'unknown code keeps solapi message');
stub_set('mode', '');
set_account('wrong-key', 'solapi-secret');
$r = g5_sms_send($R, $S, 'x');
verify(!$r['success'] && $r['code'] === 'InvalidApiKey' && $r['message'] === '솔라피 API Key가 올바르지 않습니다.', 'wrong key');
set_account('solapi-key', 'wrong-secret');
$r = g5_sms_send($R, $S, 'x');
verify(!$r['success'] && $r['code'] === 'SignatureDoesNotMatch' && strpos(json_encode($r), 'wrong-secret') === false, 'wrong secret, not leaked');
set_account('solapi-key', 'solapi-secret');

// 7. 채널과 템플릿 불러오기
$p = solapi_alimtalk_profiles();
verify($p['success'] && count($p['list']) === 2, 'channels without id skipped');
verify($p['list'][0] === array('senderKey' => 'KA01PF1', 'uuid' => '@gnu', 'name' => '그누상사', 'status' => 'A', 'profileStat' => ''), 'channel mapping');
verify($p['list'][1]['name'] === '@noname' && $p['list'][1]['uuid'] === '', 'channel name falls back to search id');
$n = count(stub_state()['requests']);
solapi_alimtalk_profiles();
verify(count(stub_state()['requests']) === $n, 'channels cached');
$cache = array();
stub_set('mode', 'no_channel');
$p = solapi_alimtalk_profiles();
verify($p['success'] && $p['list'] === array() && !$cache, 'empty channel list not cached');
stub_set('mode', 'rate');
$p = solapi_alimtalk_profiles();
verify(!$p['success'] && $p['message'] !== '', 'channel list error');
$t = solapi_alimtalk_remote_templates('KA01PF1');
verify(!$t['success'] && $t['templates'] === array(), 'template list error');
stub_set('mode', '');
$n = count(stub_state()['requests']);
$t = solapi_alimtalk_remote_templates('');
verify(!$t['success'] && count(stub_state()['requests']) === $n, 'channel id required');
$t = g5_sms_provider_call(null, 'alimtalk_templates', array('KA01PF1'));
$last = last_request();
verify($last['method'] === 'GET' && $last['path'] === '/kakao/v2/templates/sendable' && $last['query'] === array('channelId' => 'KA01PF1'), 'template request');
verify($t['success'] && count($t['templates']) === 2 && $t['skipped'] === 6, 'unsupported templates skipped');
$code = 'KA01TP2301260109382045fWJtLZUIab';
verify($t['templates'][0] === array('templatecode' => $code, 'name' => '주문 완료', 'title' => '#{주문금액}원', 'message' => "#{이름}님 주문(#{주문번호})이 접수되었습니다.\n#{회사명}",
    'button' => array(array('name' => '주문 조회', 'type' => 'WL', 'url_mobile' => 'https://example.com/o?id=#{주문번호}'))), 'template mapping');
$import = g5_alimtalk_import_templates(array('templates' => array(), 'events' => array()), $t['templates']);
verify($import['added'] === 2 && $import['invalid'] === 0, 'imported by common rules (32 char id)');

// 8. 알림톡 발송: 불러온 템플릿을 알림에 연결해 보낸다
$settings = $import['settings'];
$settings['events'] = array('shop_order' => $code);
$config['cf_alimtalk'] = g5_alimtalk_settings_json($settings);
$vars = array('이름' => "홍\\'길동", '주문번호' => '20261228', '주문금액' => '25,000', '회사명' => '그누상사', '받는분' => '미사용');
$r = g5_sms_send($R, $S, str_repeat('대', 60), array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => $vars, 'subject' => '주문'));
$m = last_message();
verify($r['success'] && $r['type'] === 'at', 'alimtalk success');
verify($m['type'] === 'ATA' && $m['kakaoOptions']['pfId'] === 'KA01PF1' && $m['kakaoOptions']['templateId'] === $code, 'channel and template');
verify($m['kakaoOptions']['variables'] == array('#{이름}' => "홍'길동", '#{주문번호}' => '20261228', '#{주문금액}' => '25,000', '#{회사명}' => '그누상사'), 'only template variables, unescaped');
verify($m['kakaoOptions']['disableSms'] === false && $m['replacements'] === array(array('to' => $R, 'from' => $S, 'type' => 'LMS', 'text' => str_repeat('대', 60), 'subject' => '주문')), 'fallback text');
verify(!isset($m['text']), 'template body is not sent');

$config['cf_sms_type'] = '';
g5_sms_send($R, $S, str_repeat('대', 60), array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => $vars));
$m = last_message();
verify($m['replacements'][0]['type'] === 'SMS' && g5_sms_byte_length($m['replacements'][0]['text']) === 90, 'fallback SMS when type is SMS');
$config['cf_sms_type'] = 'LMS';

g5_sms_send($R, $S, '', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => $vars));
$m = last_message();
verify($m['kakaoOptions']['disableSms'] === true && !isset($m['replacements']), 'no fallback without text');
$error = '';
$at = g5_alimtalk_build('shop_order', $vars, $error);
g5_sms_send($R, $S, '대체', array('alimtalk' => array('resend' => false) + $at));
$m = last_message();
verify($m['kakaoOptions']['disableSms'] === true && !isset($m['replacements']), 'resend false disables fallback');
g5_sms_send($R, $S, '대체', array('alimtalk' => array('senderkey' => 'KA01PF1', 'templatecode' => 'T')));
$m = last_message();
verify(!isset($m['kakaoOptions']['variables']), 'no variables key when template has none');
$r = g5_sms_send($R, $S, '대체', array('alimtalk' => array('senderkey' => '', 'templatecode' => 'T')));
verify($r['code'] === 'E_PARAM', 'channel id required to send');

// 9. 1000자 한도(제목 포함)를 넘으면 문자로 보낸다
$events = array();
$long = array('message' => str_repeat('가', 995), 'title' => '여섯글자제목') + $at;
$r = g5_sms_send($R, $S, '대체 문자', array('alimtalk' => $long));
$m = last_message();
verify($r['success'] && $r['type'] === 'sms' && $m['text'] === '대체 문자' && !isset($m['kakaoOptions']), 'over 1000 chars goes as text');
verify($events[0][0] === 'g5_alimtalk_build_failed', 'length event');
$r = g5_sms_send($R, $S, '', array('alimtalk' => $long));
verify(!$r['success'] && $r['code'] === 'E_AT_LENGTH' && $r['type'] === 'at', 'over limit without text fails');
$r = g5_sms_send($R, $S, '대체 문자', array('alimtalk' => array('title' => '제목다섯자') + $long));
verify($r['type'] === 'at', 'exactly 1000 chars is alimtalk');

// 10. 잔액
$b = solapi_balance();
verify($b['success'] && $b['balance'] == 240000 && $b['point'] == 300, 'balance');
$n = count(stub_state()['requests']);
verify(g5_sms_provider_call(null, 'remain', array(), '') === '잔액 240,000원, 포인트 300원' && count(stub_state()['requests']) === $n, 'remain text from cache');
$cache = array();
stub_set('mode', 'empty');
verify(solapi_remain_text() === '조회 실패' && !$cache, 'balance failure not cached');
stub_set('mode', '');

// 11. SMS 관리 전송내역
$queries = array();
$res = g5_sms5_send_list(array(array('bk_name' => '홍길동', 'bk_hp' => '010-1234-5678', 'bk_no' => 1)), $S, '{이름}님', 1, 0);
$m = last_message();
verify($res === array(1, 0) && $m['text'] === '홍길동님', 'sms5 send list');
verify(strpos($queries[0], 'solapi') !== false && strpos($queries[0], 'M4V-ok') !== false && strpos($queries[0], "hs_code = '2000'") !== false, 'sms5 history');

// 12. 관리자 설정 저장(API Secret은 비워 두면 유지)
$_POST = array('cf_sms_use' => 'solapi', 'sms_provider_config' => array('solapi' => array('api_key' => ' NCSNEW ', 'api_secret' => '')));
$sql = g5_sms_admin_config_sql(array('cf_sms_provider_config' => $config['cf_sms_provider_config'], 'cf_aligo_user_id' => '', 'cf_aligo_api_key' => '', 'cf_bizppurio_account' => '', 'cf_bizppurio_password' => ''));
preg_match("/cf_sms_provider_config = '(.*)'$/s", $sql, $mm);
$saved = json_decode(stripslashes($mm[1]), true);
verify($saved['solapi'] === array('api_key' => 'NCSNEW', 'api_secret' => 'solapi-secret'), 'admin save keeps secret');
$_POST = array();

// 13. 연결 실패(대역 서버 종료 뒤)
proc_terminate($server);
for ($i = 0; $i < 50 && ($st = proc_get_status($server)) && $st['running']; $i++) usleep(20000);
$r = g5_sms_send($R, $S, 'x');
verify(!$r['success'] && $r['code'] === 'E_HTTP', 'connection failure');

echo "solapi lib checks passed: {$count}\n";
