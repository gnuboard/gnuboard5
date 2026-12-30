<?php
// 비즈뿌리오 연동 단위 검사: php tests/bizppurio_lib_test.php
// 대역 API 서버(tests/bizppurio_http_stub.php)를 127.0.0.1 임의 포트로 띄워 실제 cURL 요청으로 검사한다.
if (PHP_SAPI !== 'cli') exit;
if (!extension_loaded('curl')) { fwrite(STDERR, "curl extension required\n"); exit(1); }

$root = dirname(dirname(__FILE__));
$tmp = sys_get_temp_dir().'/g5-bizppurio-'.bin2hex(random_bytes(6));
mkdir($tmp, 0700);
$state_file = $tmp.'/state.json';

// 비어 있는 포트를 고른다.
$sock = stream_socket_server('tcp://127.0.0.1:0');
$port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);

$env = array('BIZPPURIO_STUB_STATE' => $state_file, 'PATH' => getenv('PATH'));
$server = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:'.$port, $root.'/tests/bizppurio_http_stub.php'),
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
define('G5_BIZPPURIO_API_URL', 'http://127.0.0.1:'.$port);

// 그누보드 함수 대역
function run_replace($tag, $value) { return $value; }
function run_event() {}
$cache = array();
function g5_get_cache($key) { global $cache; return isset($cache[$key]) ? $cache[$key] : false; }
function g5_set_cache($key, $data, $ttl = null) { global $cache; $cache[$key] = $data; }
function g5_delete_cache($key) { global $cache; unset($cache[$key]); }
class AlertException extends Exception {}
function alert($msg) { throw new AlertException($msg); }
$queries = array();
function sql_query($sql, $error = true) { $GLOBALS['queries'][] = $sql; return true; }
function sql_real_escape_string($str) { return addslashes($str); }
function get_hp($hp, $hyphen = 1) { $hp = preg_replace('/[^0-9]/', '', $hp); return $hyphen ? preg_replace('/^(\d{3})(\d{3,4})(\d{4})$/', '$1-$2-$3', $hp) : $hp; }

$config = array(
    'cf_sms_use' => 'bizppurio',
    'cf_sms_type' => 'LMS',
    'cf_bizppurio_account' => 'bizuser',
    'cf_bizppurio_password' => 'p@ss:word',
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

// 1. EUC-KR 기준 길이 계산과 자르기
verify(bizppurio_byte_length('가나다') === 6, 'hangul bytes');
verify(bizppurio_byte_length("ab\nc") === 4, 'ascii bytes');
verify(bizppurio_byte_length('똠방각하') === 8, 'cp949 extended hangul');
verify(bizppurio_cut_bytes(str_repeat('가', 50), 90) === str_repeat('가', 45), 'cut hangul at 90');
verify(bizppurio_cut_bytes('a'.str_repeat('가', 50), 90) === 'a'.str_repeat('가', 44), 'cut does not split a character');
verify(bizppurio_cut_bytes('짧은 문장', 90) === '짧은 문장', 'short message untouched');

// 2. 발송 유형 결정
$req = bizppurio_build_message('01012345678', '0212345678', str_repeat('가', 45));
verify($req['type'] === 'sms' && $req['content']['sms']['message'] === str_repeat('가', 45), '90 bytes is sms');
verify(strlen($req['refkey']) === 32 && ctype_xdigit($req['refkey']), 'refkey 32 hex');
$req = bizppurio_build_message('01012345678', '0212345678', str_repeat('가', 46));
verify($req['type'] === 'lms' && !isset($req['content']['lms']['subject']), '92 bytes is lms when LMS type');
$req = bizppurio_build_message('01012345678', '0212345678', str_repeat('가', 46), array('allow_lms' => false));
verify($req['type'] === 'sms' && bizppurio_byte_length($req['content']['sms']['message']) === 90, 'sms type truncates to 90');
$req = bizppurio_build_message('01012345678', '0212345678', str_repeat('가', 1200), array('subject' => str_repeat('제', 40)));
verify(bizppurio_byte_length($req['content']['lms']['message']) === 2000, 'lms truncates to 2000');
verify(bizppurio_byte_length($req['content']['lms']['subject']) === 64, 'subject truncates to 64');
$req = bizppurio_build_message('01012345678', '0212345678', "a\r\nb");
verify($req['content']['sms']['message'] === "a\nb", 'newline normalized');
$req = bizppurio_build_message('01012345678', '0212345678', 'x', array('sendtime' => time() - 10));
verify(!isset($req['sendtime']), 'past sendtime ignored');
$future = time() + 3600;
$req = bizppurio_build_message('01012345678', '0212345678', 'x', array('sendtime' => $future, 'refkey' => 'ab<c>d'));
verify($req['sendtime'] === (string) $future && $req['refkey'] === 'abcd', 'future sendtime kept and refkey sanitized');

// 3. 발송 성공과 토큰 재사용
$r = g5_sms_send('010-1234-5678', '02-123-4567', '안녕하세요 {테스트}');
verify($r['success'] === true && $r['code'] === '1000', 'send success');
verify($r['messagekey'] === 'mk-'.$r['refkey'] && $r['type'] === 'sms', 'messagekey returned');
$state = stub_state();
verify($state['token_count'] === 1, 'token issued once');
$last = end($state['requests']);
verify($last['body']['to'] === '01012345678' && $last['body']['from'] === '021234567', 'numbers normalized');
verify($last['body']['account'] === 'bizuser' && $last['token'] === 'tok1', 'account and bearer token');
verify(strpos($last['raw'], '안녕하세요') !== false, 'json keeps utf-8 unescaped');
verify(stripos($last['content_type'], 'application/json') === 0, 'json content type');
$r = g5_sms_send('01012345678', '0212345678', '두 번째');
verify($r['success'] && stub_state()['token_count'] === 1, 'token reused in same process');

// 4. 요청 사이 파일 캐시: 메모리 캐시가 없어도 캐시된 토큰을 쓴다.
$key = bizppurio_token_cache_key();
verify(isset($cache[$key]['token']) && $cache[$key]['token'] === 'tok1' && $cache[$key]['expires'] > time() + 80000, 'token cached with expiry');

// 5. 토큰이 무효(3002)면 새 토큰으로 한 번 다시 보낸다.
stub_set('revoked', array('tok1'));
$r = g5_sms_send('01012345678', '0212345678', '재발급');
$state = stub_state();
verify($r['success'] && $state['token_count'] === 2 && end($state['requests'])['token'] === 'tok2', 'token refreshed after 3002');
verify($cache[$key]['token'] === 'tok2', 'refreshed token cached');

// 6. 비즈뿌리오 오류 응답
$r = g5_sms_send('01000000000', '0212345678', '잘못된 번호');
verify(!$r['success'] && $r['code'] === '2000' && $r['message'] === '메시지 형식이 올바르지 않습니다.', 'error code mapped');

// 7. 계정 오류는 토큰 단계에서 실패한다.
$config['cf_bizppurio_password'] = 'wrong';
$r = g5_sms_send('01012345678', '0212345678', '비밀번호 오류');
verify(!$r['success'] && $r['code'] === '3007', 'token error code');
$config['cf_bizppurio_password'] = 'p@ss:word';

// 8. 입력값 검사는 요청 전에 막는다.
$before = count(stub_state()['requests']);
foreach (array(array('', '0212345678', 'x'), array('01012345678', '', 'x'), array('01012345678', '0212345678', '  '), array(str_repeat('1', 17), '0212345678', 'x')) as $args) {
    $r = g5_sms_send($args[0], $args[1], $args[2]);
    verify(!$r['success'] && $r['code'] === 'E_PARAM', 'param check '.json_encode($args));
}
verify(count(stub_state()['requests']) === $before, 'no request on invalid params');

// 9. 설정이 없거나 다른 업체면 보내지 않는다.
$config['cf_bizppurio_password'] = '';
$r = g5_sms_send('01012345678', '0212345678', 'x');
verify(!$r['success'] && $r['code'] === 'E_CONFIG', 'missing config');
$config['cf_bizppurio_password'] = 'p@ss:word';
$config['cf_sms_use'] = 'unknown';
$r = g5_sms_send('01012345678', '0212345678', 'x');
verify(!$r['success'] && $r['code'] === 'E_PROVIDER', 'unknown is not handled by common send');
verify(!g5_sms_is_enabled() && !g5_sms_is_api_provider(), 'unknown is not enabled');
$config['cf_sms_use'] = 'bizppurio';
$g5['sms5_demo_send'] = true;
$r = g5_sms_send('01012345678', '0212345678', 'x');
verify($r['success'] && count(stub_state()['requests']) === $before, 'demo does not call api');
unset($g5['sms5_demo_send']);

// 10. SMS 관리 목록 발송과 전송 내역 기록
$queries = array();
list($ok, $fail) = g5_sms5_send_list(array(
    array('bk_hp' => '01012345678', 'bk_name' => "O'Neil", 'bg_no' => '3', 'mb_id' => 'm1', 'bk_no' => '7'),
    array('bk_hp' => '01000000000', 'bk_name' => '실패', 'bg_no' => '', 'mb_id' => '', 'bk_no' => ''),
), '0212345678', '{이름}님 안녕하세요', 12, 0, 0);
verify($ok === 1 && $fail === 1 && count($queries) === 2, 'sms5 list counts');
verify(strpos($queries[0], "hs_name = 'O\\'Neil'") !== false && strpos($queries[0], "hs_flag = '1'") !== false, 'history escaped and flagged');
verify(strpos($queries[0], "hs_hp = '010-1234-5678'") !== false && strpos($queries[0], 'messagekey') !== false, 'history hp and log');
verify(strpos($queries[1], "hs_flag = '0'") !== false && strpos($queries[1], "hs_code = '2000'") !== false, 'history failure');
$requests = stub_state()['requests'];
verify(end($requests)['body']['content']['sms']['message'] === '실패님 안녕하세요', 'name placeholder replaced');

// 11. 예약 일시 변환
$e = '';
verify(g5_sms5_booking_time('', $e) === 0, 'no booking');
$t = time() + 7200;
verify(g5_sms5_booking_time(date('Y-m-d H:i', $t), $e) === strtotime(date('Y-m-d H:i', $t).':00'), 'valid booking');
verify(g5_sms5_booking_time(date('Y-m-d H:i', time() - 120), $e) === -1 && $e !== '', 'past booking');
verify(g5_sms5_booking_time(date('Y-m-d H:i', time() + 31 * 86400), $e) === -1, 'booking over 30 days');
verify(g5_sms5_booking_time('2026-02-30 10:00', $e) === -1, 'invalid date');

// 12. 관리자 설정 저장 SQL
$ori = array('cf_bizppurio_account' => 'old', 'cf_bizppurio_password' => 'secret');
$_POST = array('cf_sms_use' => 'evil', 'cf_bizppurio_account' => "biz'user<1>", 'cf_bizppurio_password' => '');
$sql = bizppurio_admin_config_sql($ori);
verify($_POST['cf_sms_use'] === '', 'provider whitelist');
verify($sql === ", cf_bizppurio_account = 'bizuser1'", 'blank password keeps stored value');
$_POST = array('cf_sms_use' => 'bizppurio', 'cf_bizppurio_account' => 'bizuser', 'cf_bizppurio_password' => "pa\\'ss");
$sql = bizppurio_admin_config_sql($ori);
verify(strpos($sql, "cf_bizppurio_password = 'pa\\'ss'") !== false, 'password stored with escaping');
$_POST = array('cf_sms_use' => 'bizppurio', 'cf_bizppurio_account' => 'bizuser', 'cf_bizppurio_password' => 'x', 'cf_bizppurio_password_delete' => '1');
verify(strpos(bizppurio_admin_config_sql($ori), "cf_bizppurio_password = ''") !== false, 'password delete');
$_POST = array('cf_sms_use' => 'aligo');
verify(bizppurio_admin_config_sql($ori) === '', 'form without bizppurio fields keeps account');
$_POST = array('cf_sms_use' => 'bizppurio');
$alerted = false;
try { bizppurio_admin_config_sql(array('cf_title' => 'x')); } catch (AlertException $e) { $alerted = true; }
verify($alerted, 'missing columns alert');

// 13. 알림톡: 요청 형식과 대체 발송
$at = array('senderkey' => 'sk1', 'templatecode' => 'T01', 'message' => "#{x}\r\n본문", 'title' => '', 'button' => array());
$req = bizppurio_build_message('01012345678', '0212345678', '대체 문자', array('alimtalk' => $at));
verify($req['type'] === 'at' && $req['content']['at']['senderkey'] === 'sk1' && $req['content']['at']['templatecode'] === 'T01', 'at request');
verify($req['content']['at']['message'] === "#{x}\n본문" && !isset($req['content']['at']['title']) && !isset($req['content']['at']['button']), 'at message normalized, empty title and button omitted');
verify($req['resend'] === array('first' => 'sms') && $req['recontent'] === array('sms' => array('message' => '대체 문자')), 'sms fallback');
$req = bizppurio_build_message('01012345678', '0212345678', str_repeat('가', 46), array('alimtalk' => $at, 'subject' => '제목'));
verify($req['resend']['first'] === 'lms' && !isset($req['recontent']['lms']['subject']), 'lms fallback without subject');
$req = bizppurio_build_message('01012345678', '0212345678', str_repeat('가', 46), array('alimtalk' => $at, 'allow_lms' => false));
verify($req['resend']['first'] === 'sms' && bizppurio_byte_length($req['recontent']['sms']['message']) === 90, 'sms fallback cut to 90');
$req = bizppurio_build_message('01012345678', '0212345678', '대체', array('alimtalk' => $at + array('resend' => false)));
verify(!isset($req['resend']) && !isset($req['recontent']), 'resend disabled');
$req = bizppurio_build_message('01012345678', '0212345678', '', array('alimtalk' => $at));
verify($req['type'] === 'at' && !isset($req['resend']), 'no fallback without text');

// 14. 알림톡 템플릿 등록 검사
$events = g5_alimtalk_events();
verify(isset($events['shop_order']['vars']['주문번호']) && isset($events['qa_answer']), 'event list');
$tpost = array('templatecode' => 'ORDER_01', 'name' => '주문 완료', 'title' => '#{주문금액}원', 'message' => "#{이름}님 주문 감사합니다.\r\n주문번호: #{주문번호}\r\nO\\'Neil",
    'button' => '[{"name":"주문 조회","type":"WL","url_mobile":"https://example.com/o?id=#{주문번호}","url_pc":"https://example.com/o?id=#{주문번호}"}]');
$err = '';
$tpl = g5_alimtalk_template_values($tpost, $err);
verify($tpl !== null && $err === '' && $tpl['templatecode'] === 'ORDER_01' && $tpl['name'] === '주문 완료', 'template values ok');
verify($tpl['message'] === "#{이름}님 주문 감사합니다.\n주문번호: #{주문번호}\nO'Neil", 'message stripslashed and newline normalized');
verify($tpl['button'][0]['type'] === 'WL' && count($tpl['button']) === 1, 'button saved');
verify(g5_alimtalk_template_vars($tpl) === array('이름', '주문번호', '주문금액'), 'template vars from message, title and button');
verify(g5_alimtalk_missing_vars('shop_order', $tpl) === array(), 'order event can fill template');
verify(g5_alimtalk_missing_vars('shop_deposit', $tpl) === array('주문금액'), 'deposit event cannot fill 주문금액');
verify(g5_alimtalk_missing_vars('no_such_event', $tpl) === array('이름', '주문번호', '주문금액'), 'unknown event fills nothing');
$base = array('templatecode' => 'A1', 'message' => 'x');
$bad = array(
    'bad code' => array('templatecode' => '코드', 'message' => 'x'),
    'empty code' => array('templatecode' => '', 'message' => 'x'),
    'no message' => array('templatecode' => 'A1', 'message' => ' '),
    'long message' => array('templatecode' => 'A1', 'message' => str_repeat('가', 1301)),
    'long title' => $base + array('title' => str_repeat('가', 51)),
    'long name' => $base + array('name' => str_repeat('가', 51)),
    'button not array' => $base + array('button' => '{"name":"a","type":"WL"}'),
    'button bad json' => $base + array('button' => '[{'),
    'button bad type' => $base + array('button' => '[{"name":"a","type":"XX"}]'),
    'button unknown field' => $base + array('button' => '[{"name":"a","type":"DS","evil":"1"}]'),
    'WL without url_mobile' => $base + array('button' => '[{"name":"a","type":"WL","url_pc":"https://e.com"}]'),
    'AL one field' => $base + array('button' => '[{"name":"a","type":"AL","scheme_ios":"app://x"}]'),
    'six buttons' => $base + array('button' => json_encode(array_fill(0, 6, array('name' => 'a', 'type' => 'DS')))),
    'message not string' => array('templatecode' => 'A1', 'message' => array('x')),
    'BF without biz_form_id' => $base + array('button' => '[{"name":"폼","type":"BF"}]'),
    'TN without tel_number' => $base + array('button' => '[{"name":"전화","type":"TN"}]'),
    'MP without map' => $base + array('button' => '[{"name":"지도","type":"MP"}]'),
    'P3 without ids' => $base + array('button' => '[{"name":"결제","type":"P3"}]'),
    'AC custom name' => $base + array('button' => '[{"name":"친구 추가","type":"AC"}]'),
);
foreach ($bad as $label => $p) {
    $err = '';
    verify(g5_alimtalk_template_values($p, $err) === null && $err !== '', 'template rejects '.$label);
}
$err = '';
verify(g5_alimtalk_template_values($base + array('button' => '[{"name":"폼","type":"BF","biz_form_id":"12"},{"name":"전화","type":"TN","tel_number":"02-123-4567"},{"name":"지도","type":"MP","map_coordinates":"37.5,127.0"},{"name":"결제","type":"P3","product_id":"p1"}]'), $err) !== null, 'BF, TN, MP, P3 with required fields accepted');
verify(g5_alimtalk_template_values($base + array('button' => '[{"name":"앱","type":"AL","scheme_ios":"app://x","scheme_android":"app://y"},{"name":"채널 추가","type":"AC"}]'), $err) !== null, 'AL with two fields and AC accepted');

// 15. 템플릿 목록 저장·코드 변경·삭제와 알림 연결
$settings = array('templates' => array(), 'events' => array());
$settings = g5_alimtalk_save_template($settings, $tpl, '', $err);
verify($settings !== null && array_keys($settings['templates']) === array('ORDER_01'), 'template added');
verify(g5_alimtalk_save_template($settings, $tpl, '', $err) === null && $err !== '', 'duplicate code rejected');
$dep = g5_alimtalk_template_values(array('templatecode' => '123', 'name' => '입금', 'message' => '#{이름}님 #{입금액}원 입금 확인'), $err);
$settings = g5_alimtalk_save_template($settings, $dep, '', $err);
verify($settings !== null && count($settings['templates']) === 2 && isset($settings['templates']['123']), 'numeric code template added');

$err = '';
$map = g5_alimtalk_mapping_values(array('cf_alimtalk_senderkey' => 'abc123XYZ', 'alimtalk_event' => array(
    'shop_order' => 'ORDER_01', 'shop_order_admin' => 'ORDER_01', 'shop_deposit' => '123', 'shop_delivery' => '', 'evil' => 'ORDER_01')), $settings, $err);
verify($map !== null && $map['senderkey'] === 'abc123XYZ', 'mapping ok');
verify($map['events'] === array('shop_order' => 'ORDER_01', 'shop_order_admin' => 'ORDER_01', 'shop_deposit' => '123'), 'mapping keeps linked known events only');
$bad = array(
    'bad senderkey' => array('cf_alimtalk_senderkey' => 'a b'),
    'unknown template' => array('alimtalk_event' => array('shop_order' => 'NOPE')),
    'unfillable variable' => array('alimtalk_event' => array('shop_deposit' => 'ORDER_01')),
);
foreach ($bad as $label => $p) {
    $err = '';
    verify(g5_alimtalk_mapping_values($p, $settings, $err) === null && $err !== '', 'mapping rejects '.$label);
}
verify(strpos($err, '#{주문금액}') !== false && strpos($err, '[입금 확인]') !== false, 'mapping error names event and variable');
$settings['events'] = $map['events'];

$json = g5_alimtalk_settings_json($settings);
$decoded = json_decode($json, true);
verify(array_keys($decoded['templates']) === array(0, 1) && $decoded['templates'][1]['templatecode'] === '123', 'templates stored as list with string code');
verify(strpos($json, '"events":{') !== false && strpos($json, 'https://example.com') !== false, 'events stored as object, slashes unescaped');
$config['cf_alimtalk'] = $json;
verify(g5_alimtalk_settings() === $settings, 'settings round trip');
verify(g5_alimtalk_event_template('shop_deposit')['templatecode'] === '123' && g5_alimtalk_event_template('shop_delivery') === null, 'event template lookup');
verify(g5_alimtalk_settings_json(array('templates' => array(), 'events' => array())) === '', 'empty settings saved as empty string');

$renamed = $tpl;
$renamed['templatecode'] = 'ORDER_02';
$s2 = g5_alimtalk_save_template($settings, $renamed, 'ORDER_01', $err);
verify($s2 !== null && array_keys($s2['templates']) === array('ORDER_02', 123), 'rename keeps list order');
verify($s2['events'] === array('shop_order' => 'ORDER_02', 'shop_order_admin' => 'ORDER_02', 'shop_deposit' => '123'), 'rename moves linked events');
$clash = $tpl;
$clash['templatecode'] = '123';
verify(g5_alimtalk_save_template($settings, $clash, 'ORDER_01', $err) === null && $err !== '', 'rename to existing code rejected');
verify(g5_alimtalk_save_template($settings, $tpl, 'NOPE', $err) === null && $err !== '', 'edit of missing template rejected');
$dep2 = $dep;
$dep2['message'] .= ' #{택배회사}';
verify(g5_alimtalk_save_template($settings, $dep2, '123', $err) === null && strpos($err, '[입금 확인]') !== false, 'edit adding unfillable variable to linked template rejected');
$s3 = g5_alimtalk_delete_templates($settings, array('123', 'NOPE'));
verify(array_keys($s3['templates']) === array('ORDER_01') && $s3['events'] === array('shop_order' => 'ORDER_01', 'shop_order_admin' => 'ORDER_01'), 'delete unlinks events');
$full = array('templates' => array(), 'events' => array());
for ($n = 0; $n < G5_ALIMTALK_TEMPLATE_MAX; $n++) {
    $full['templates']['T'.$n] = array('templatecode' => 'T'.$n, 'name' => '', 'title' => '', 'message' => 'x', 'button' => array());
}
$extra = $base;
$extra['templatecode'] = 'TX';
verify(g5_alimtalk_save_template($full, g5_alimtalk_template_values($extra, $err), '', $err) === null && $err !== '', 'template count limit');

// 깨진 값·이전 형식은 무시한다.
$config['cf_alimtalk'] = '{"templates":[{"templatecode":"A","message":"m"},{"bad":1},{"templatecode":"B","message":"n","button":"x"}],"events":{"shop_order":"A","qa_answer":"NOPE","qa_question":"B"}}';
$broken = g5_alimtalk_settings();
verify(array_keys($broken['templates']) === array('A', 'B') && $broken['templates']['B']['button'] === array(), 'broken template entries skipped or normalized');
verify($broken['events'] === array('shop_order' => 'A', 'qa_question' => 'B'), 'link to missing template ignored');
$config['cf_alimtalk'] = '{"shop_order":{"templatecode":"OLD","message":"m"}}';
verify(g5_alimtalk_settings() === array('templates' => array(), 'events' => array()), 'old per-event format ignored');
$config['cf_alimtalk'] = 'not json';
verify(g5_alimtalk_templates() === array(), 'invalid json ignored');

// 16. 알림톡 발송: 템플릿 변수 치환, 버튼 URL 치환, 대체 문자
$config['cf_alimtalk_senderkey'] = 'abc123XYZ';
$config['cf_alimtalk'] = $json;
$vars = array('이름' => '홍길동', '주문번호' => '2026121600000001', '주문금액' => '25,000', '입금액' => '25,000');
$r = g5_sms_send('01012345678', '0212345678', '홍길동님 주문 감사합니다(문자)', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => $vars));
$last = end(stub_state()['requests']);
verify($r['success'] && $r['type'] === 'at' && $last['body']['type'] === 'at', 'alimtalk sent');
verify($last['body']['content']['at']['message'] === "홍길동님 주문 감사합니다.\n주문번호: 2026121600000001\nO'Neil", 'template variables replaced');
verify($last['body']['content']['at']['title'] === '25,000원', 'title variables replaced');
verify($last['body']['content']['at']['button'][0]['url_mobile'] === 'https://example.com/o?id=2026121600000001', 'button url variables replaced');
verify($last['body']['recontent']['sms']['message'] === '홍길동님 주문 감사합니다(문자)' && $last['body']['resend']['first'] === 'sms', 'fallback text is sms message');
verify(strpos($last['raw'], 'https://example.com') !== false || strpos($last['raw'], 'https:\/\/example.com') !== false, 'raw json has url');

// 템플릿이 없는 알림, 변수를 못 채운 알림, 발신 프로필 키가 없으면 문자로 보낸다.
$r = g5_sms_send('01012345678', '0212345678', '입금 확인 문자', array('alimtalk_event' => 'shop_deposit', 'alimtalk_vars' => $vars));
$last = end(stub_state()['requests']);
verify($r['type'] === 'at' && $last['body']['content']['at']['templatecode'] === '123' && $last['body']['content']['at']['message'] === '홍길동님 25,000원 입금 확인', 'numeric template code sent as string');
$r = g5_sms_send('01012345678', '0212345678', '배송 문자', array('alimtalk_event' => 'shop_delivery', 'alimtalk_vars' => $vars));
verify($r['type'] === 'sms' && end(stub_state()['requests'])['body']['type'] === 'sms', 'event without template sends sms');
$r = g5_sms_send('01012345678', '0212345678', '변수 누락 문자', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => array('이름' => '홍길동')));
verify($r['type'] === 'sms', 'unresolved variable falls back to sms');
$config['cf_alimtalk_senderkey'] = '';
$r = g5_sms_send('01012345678', '0212345678', '키 없음 문자', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => $vars));
verify($r['type'] === 'sms', 'no senderkey sends sms');
$config['cf_alimtalk_senderkey'] = 'abc123XYZ';
$err = '';
$long = $vars; $long['이름'] = str_repeat('가', 1300);
verify(g5_alimtalk_build('shop_order', $long, $err) === null && $err !== '', 'too long after substitution');
$config['cf_sms_use'] = 'icode';
verify(g5_alimtalk_build('shop_order', $vars, $err) === null && $err === '', 'icode(문자 전용) never builds alimtalk');
$config['cf_sms_use'] = 'bizppurio';

// 입력값(addslashes 된 값)으로 넘어온 변수는 슬래시를 풀어 보낸다.
$r = g5_sms_send('01012345678', '0212345678', '이스케이프 문자', array('alimtalk_event' => 'shop_order', 'alimtalk_vars' => array('이름' => "O\\'Neil") + $vars));
verify(strpos(end(stub_state()['requests'])['body']['content']['at']['message'], "O'Neil님") === 0, 'alimtalk vars stripslashed');

// 변수를 채운 뒤 강조표기 제목이 50자를 넘으면 문자로 보낸다.
$err = '';
$long = $vars; $long['주문금액'] = str_repeat('9', 50);
verify(g5_alimtalk_build('shop_order', $long, $err) === null && strpos($err, '강조표기') !== false, 'title too long after substitution');
verify(bizppurio_code_message('7103') !== '' && strpos(bizppurio_code_message('9070'), '잔액') !== false, 'kakao and balance codes have messages');

// 템플릿 변수 값에 들어 있는 #{...}는 다시 치환하지 않는다(값 그대로).
verify(g5_alimtalk_replace('#{a}/#{b}', array('a' => '#{b}', 'b' => 'B')) === '#{b}/B', 'strtr does not re-replace values');

echo "bizppurio lib checks passed: $count\n";
