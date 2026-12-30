<?php
// 문자 업체 등록 방식 단위 검사: php tests/sms_provider_registry_test.php
// 공통 코드를 고치지 않고 extend/에서 새 업체를 등록했을 때 발송·설정 화면·설정 저장·예약·알림톡이 동작하는지 본다.
if (PHP_SAPI !== 'cli') exit;

$root = dirname(dirname(__FILE__));

define('_GNUBOARD_', true);
define('G5_TABLE_PREFIX', 'g5_');
function sql_insert_id() { return 0; }
define('G5_LIB_PATH', $root.'/lib');
define('G5_ADMIN_PATH', $root.'/adm');
define('G5_TIME_YMDHIS', date('Y-m-d H:i:s'));

// 그누보드 함수 대역
function run_replace($tag, $value) { return $value; }
function run_event($tag) { $GLOBALS['events'][] = func_get_args(); }
function g5_get_cache($key) { return false; }
function g5_set_cache($key, $data, $ttl = null) {}
class AlertException extends Exception {}
function alert($msg) { throw new AlertException($msg); }
function sql_query($sql, $error = true) { return true; }
function sql_real_escape_string($str) { return addslashes($str); }
function get_hp($hp, $hyphen = 1) { return $hp; }
function help($str) { return '<span class="frm_info">'.$str.'</span>'; }
function get_text($str) { return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8'); }
function get_sanitize_input($str) { return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8'); }
function get_selected($a, $b) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }

$events = array();
$config = array('cf_sms_use' => '', 'cf_sms_type' => '', 'cf_sms_provider_config' => '', 'cf_alimtalk_senderkey' => '', 'cf_alimtalk' => '');
$g5 = array();

$common_src = file_get_contents($root.'/lib/common.lib.php');
$registry_start = strpos($common_src, "/**\n * 문자 업체 등록부.");
$registry_end = strpos($common_src, 'function is_use_email_certify(');
if ($registry_start === false || $registry_end === false) { fwrite(STDERR, "FAIL: 문자 업체 등록부를 찾지 못함\n"); exit(1); }
eval(substr($common_src, $registry_start, $registry_end - $registry_start));
unset($common_src, $registry_start, $registry_end);

require $root.'/lib/sms.lib.php';

// g5_sms_prepare_long_run 검사용 세션. 출력 전에 시작해야 한다.
$sess_dir = sys_get_temp_dir().'/g5sess'.getmypid();
@mkdir($sess_dir, 0700);
ini_set('session.save_path', $sess_dir);
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
ignore_user_abort(false);
set_time_limit(30);
session_start();

$count = 0;
function verify($ok, $label)
{
    global $count;
    if (!$ok) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    $count++;
    echo "PASS $label\n";
}

// extend/에 두는 새 업체 예시(공통 코드는 고치지 않는다)
$dummy_calls = array();
function dummysms_send($recv, $send, $message, $options)
{
    $GLOBALS['dummy_calls'][] = array($recv, $send, $message, $options, g5_sms_provider_config('dummysms'));
    return array('success' => true, 'code' => 'OK', 'message' => '', 'description' => '', 'messagekey' => 'dm-1', 'refkey' => '', 'type' => 'sms');
}
function dummysms_booking_check($time) { return $time > time() + 3600 ? '더미 예약은 1시간 이내만 됩니다.' : ''; }
function dummysms_remain() { return '더미 123건'; }
function dummyat_send($recv, $send, $message, $options)
{
    $GLOBALS['dummy_calls'][] = array($recv, $send, $message, $options);
    return array('success' => true, 'code' => 'OK', 'message' => '', 'description' => '', 'messagekey' => 'at-1', 'refkey' => '', 'type' => isset($options['alimtalk']) ? 'at' : 'sms');
}
function dummyat_templates($senderkey)
{
    return array('success' => true, 'message' => '', 'skipped' => 0, 'templates' => array(
        array('templatecode' => 'DM_OK', 'name' => '정상', 'title' => '', 'message' => "#{이름}님 가입을 환영합니다.", 'button' => array()),
        array('templatecode' => '잘못된 코드', 'name' => '', 'title' => '', 'message' => '본문', 'button' => array()),
        array('templatecode' => 'DM_EMPTY', 'name' => '', 'title' => '', 'message' => '   ', 'button' => array()),
        'not-an-array',
    ));
}
function dummybad_send() { return 'oops'; }

// 1. 등록 검사
verify(!g5_sms_register_provider('Bad-Key', array('name' => 'x', 'send' => 'dummysms_send')), '잘못된 업체 키 거부');
verify(!g5_sms_register_provider('nosend', array('name' => 'x')), '발송 함수 없는 업체 거부');
verify(!g5_sms_register_provider('badfield', array('name' => 'x', 'send' => 'dummysms_send', 'fields' => array('Bad Name' => array()))), '잘못된 항목 이름 거부');
verify(g5_sms_register_provider('dummysms', array(
    'name' => '더미문자',
    'send' => 'dummysms_send',
    'fields' => array(
        'account' => array('label' => '더미 계정', 'type' => 'text', 'required' => true, 'maxlength' => 20, 'help' => '더미 계정 안내'),
        'secret' => array('label' => '더미 비밀키', 'type' => 'password', 'required' => true),
        'memo' => array('label' => '메모'),
    ),
    'booking_check' => 'dummysms_booking_check',
    'remain' => 'dummysms_remain',
)), '필드 정의 업체 등록');
verify(g5_sms_register_provider('dummyat', array('name' => '더미알림톡', 'send' => 'dummyat_send', 'is_configured' => '__return_true_dummy', 'alimtalk' => true, 'alimtalk_templates' => 'dummyat_templates')), '알림톡 업체 등록');
function __return_true_dummy() { return true; }
verify(g5_sms_register_provider('dummybad', array('name' => '더미오류', 'send' => 'dummybad_send', 'is_configured' => '__return_true_dummy')), '오류 응답 업체 등록');

$list = g5_sms_api_providers();
verify(array_slice(array_keys($list), 0, 3) === array('aligo', 'bizppurio', 'solapi'), '기본 업체가 목록 앞에 유지');
verify(isset($list['dummysms']) && $list['dummysms'] === '더미문자', '등록 업체가 목록에 표시');
verify(in_array('dummysms', g5_sms_providers(), true) && in_array('', g5_sms_providers(), true), '관리자 선택값에 등록 업체와 사용안함 포함');
verify(g5_sms_is_api_provider('dummysms') && !g5_sms_is_api_provider('unknown') && !g5_sms_is_api_provider('nosend'), '등록 업체만 문자 업체로 인정');

// 2. 계정 설정 여부(fields의 required)
$config['cf_sms_use'] = 'dummysms';
verify(!g5_sms_is_configured() && !is_sms_send(), '계정 미설정이면 발송 불가');
$config['cf_sms_provider_config'] = json_encode(array('dummysms' => array('account' => 'acc', 'secret' => '')));
verify(!g5_sms_is_configured(), '필수 항목이 비면 발송 불가');
$config['cf_sms_provider_config'] = json_encode(array('dummysms' => array('account' => 'acc', 'secret' => 's3')));
verify(g5_sms_is_configured() && is_sms_send(), '필수 항목이 모두 있으면 발송 가능');
verify(g5_sms_provider_config() === array('account' => 'acc', 'secret' => 's3'), '업체 설정값 읽기');

// 3. 발송 위임(알림톡을 지원하지 않는 업체에는 알림톡 옵션을 넘기지 않는다)
$r = g5_sms_send('01012345678', '0212345678', '안녕하세요', array('alimtalk_event' => 'register_member', 'alimtalk' => array('fake' => 1), 'subject' => '제목'));
verify($r['success'] && $r['messagekey'] === 'dm-1', '등록 업체 발송 함수로 위임');
$call = end($dummy_calls);
verify($call[0] === '01012345678' && $call[2] === '안녕하세요' && $call[3]['subject'] === '제목', '발송 인자 전달');
verify(!isset($call[3]['alimtalk']), '알림톡 미지원 업체에는 알림톡 옵션 제거');
verify($call[4]['secret'] === 's3', '발송 함수에서 업체 설정 읽기');
verify(end($events)[0] === 'g5_sms_send_after' && end($events)[6] === 'dummysms', '발송 후 이벤트에 업체 키 전달');

$config['cf_sms_use'] = 'dummybad';
$r = g5_sms_send('01012345678', '0212345678', '본문');
verify(!$r['success'] && $r['code'] === 'E_PROVIDER', '업체 응답이 배열이 아니면 실패 처리');

$config['cf_sms_use'] = 'dummyat';
$r = g5_sms_send('01012345678', '0212345678', '본문', array('alimtalk' => array('senderkey' => 'k')));
verify($r['type'] === 'at', '알림톡 지원 업체에는 알림톡 옵션 전달');

$config['cf_sms_use'] = 'nosuch';
$r = g5_sms_send('01012345678', '0212345678', '본문');
verify(!$r['success'] && $r['code'] === 'E_PROVIDER', '등록되지 않은 업체는 발송하지 않음');

$g5['sms5_demo_send'] = true;
$config['cf_sms_use'] = 'aligo';
$r = g5_sms_send('01012345678', '0212345678', '본문');
verify($r['success'] && $r['code'] === '1', '데모 사이트는 업체 정의의 성공 코드로 기록(알리고)');
$config['cf_sms_use'] = 'bizppurio';
$r = g5_sms_send('01012345678', '0212345678', '본문');
verify($r['code'] === '1000', '데모 사이트 성공 코드(비즈뿌리오)');
$config['cf_sms_use'] = 'solapi';
$r = g5_sms_send('01012345678', '0212345678', '본문');
verify($r['code'] === '2000', '데모 사이트 성공 코드(솔라피)');
unset($g5['sms5_demo_send']);

// 4. 알림톡 지원 여부·버튼 유형
$config['cf_alimtalk_senderkey'] = 'sender';
$config['cf_sms_use'] = 'dummysms';
verify(!g5_alimtalk_is_enabled(), '알림톡 미지원 업체는 알림톡 사용 안 함');
$config['cf_sms_use'] = 'dummyat';
verify(g5_alimtalk_is_enabled(), '알림톡 지원 업체는 발신 프로필 키가 있으면 사용');
verify(g5_alimtalk_button_types('aligo') === array('WL', 'AL', 'DS', 'BK', 'MD', 'AC'), '알리고 버튼 유형은 업체 정의');
verify(count(g5_alimtalk_button_types('dummyat')) === 14, '버튼 유형 미정의 업체는 카카오 전체 유형');

// 5. 예약 발송 검사
$config['cf_sms_use'] = 'dummysms';
$err = '';
verify(g5_sms5_booking_time(date('Y-m-d H:i', time() + 7200), $err) === -1 && $err === '더미 예약은 1시간 이내만 됩니다.', '업체 예약 검사 문구');
verify(g5_sms5_booking_time(date('Y-m-d H:i', time() + 1800), $err) > 0, '업체 예약 검사 통과');
$config['cf_sms_use'] = 'aligo';
verify(g5_sms5_booking_time(date('Y-m-d H:i', time() + 300), $err) === -1 && strpos($err, '10분') !== false, '알리고 예약 10분 제한 유지');
$config['cf_sms_use'] = 'bizppurio';
verify(g5_sms5_booking_time(date('Y-m-d H:i', time() + 40 * 86400), $err) === -1 && strpos($err, '30일') !== false, '비즈뿌리오 예약 30일 제한 유지');

// 6. 잔여 문구
$config['cf_sms_use'] = 'dummysms';
verify(g5_sms_provider_call(null, 'remain', array(), '') === '더미 123건', '업체 잔여 문구');
$config['cf_sms_use'] = 'bizppurio';
verify(g5_sms_provider_call(null, 'remain', array(), '') === '비즈뿌리오 사이트에서 확인', '비즈뿌리오 잔여 문구');

// 7. 설정 저장(cf_sms_provider_config)
$ori = array('cf_sms_provider_config' => json_encode(array('dummysms' => array('account' => 'old', 'secret' => 'keep', 'memo' => 'm'), 'other' => array('x' => 1))),
    'cf_aligo_user_id' => '', 'cf_aligo_api_key' => '', 'cf_bizppurio_account' => '', 'cf_bizppurio_password' => '');
function saved_json($sql)
{
    if (!preg_match("/cf_sms_provider_config = '(.*)'$/s", $sql, $m)) return null;
    return json_decode(stripslashes($m[1]), true);
}

$_POST = array('cf_sms_use' => 'dummysms', 'sms_provider_config' => array('dummysms' => array('account' => addslashes("ne'w\r\nacc"), 'secret' => '', 'memo' => '메모')));
$saved = saved_json(g5_sms_admin_config_sql($ori));
verify($saved['dummysms']['account'] === "ne'wacc", '텍스트 항목 저장(줄바꿈 제거, 따옴표 복원)');
verify($saved['dummysms']['secret'] === 'keep', '비밀 항목은 비워 두면 유지');
verify($saved['other'] === array('x' => 1), '다른 업체 값 유지');

$_POST['sms_provider_config']['dummysms']['secret'] = 'new-secret';
$saved = saved_json(g5_sms_admin_config_sql($ori));
verify($saved['dummysms']['secret'] === 'new-secret', '비밀 항목 새 값 저장');

$_POST['sms_provider_config']['dummysms']['secret'] = '';
$_POST['sms_provider_config_delete'] = array('dummysms' => array('secret' => '1'));
$saved = saved_json(g5_sms_admin_config_sql($ori));
verify($saved['dummysms']['secret'] === '', '삭제 체크 시 비밀 항목 삭제');

$_POST = array('cf_sms_use' => 'dummysms', 'sms_provider_config' => array('dummysms' => array('account' => str_repeat('a', 50))));
$saved = saved_json(g5_sms_admin_config_sql($ori));
verify(strlen($saved['dummysms']['account']) === 20, '항목 maxlength로 자르기');

$_POST = array('cf_sms_use' => 'dummysms');
verify(g5_sms_admin_config_sql($ori) === '', '입력란이 없는 화면에서는 업체 설정을 건드리지 않음');

$_POST = array('cf_sms_use' => 'evil');
g5_sms_admin_config_sql($ori);
verify($_POST['cf_sms_use'] === '', '등록되지 않은 업체 값은 사용안함으로');

$_POST = array('cf_sms_use' => 'dummysms', 'sms_provider_config' => array('dummysms' => array('account' => 'a')));
try {
    g5_sms_admin_config_sql(array('cf_aligo_user_id' => '', 'cf_aligo_api_key' => '', 'cf_bizppurio_account' => '', 'cf_bizppurio_password' => ''));
    verify(false, '설정 컬럼이 없으면 DB업그레이드 안내');
} catch (AlertException $e) {
    verify(strpos($e->getMessage(), 'DB업그레이드') !== false, '설정 컬럼이 없으면 DB업그레이드 안내');
}

$_POST = array('cf_sms_use' => 'aligo', 'cf_aligo_user_id' => 'aid', 'cf_aligo_api_key' => 'ak', 'cf_bizppurio_account' => 'bid', 'cf_bizppurio_password' => '');
$sql = g5_sms_admin_config_sql($ori);
verify(strpos($sql, "cf_aligo_user_id = 'aid'") !== false && strpos($sql, "cf_aligo_api_key = 'ak'") !== false && strpos($sql, "cf_bizppurio_account = 'bid'") !== false, '기본 업체는 자체 저장 함수(config_sql)로 저장');
verify(strpos($sql, 'cf_bizppurio_password') === false, '비즈뿌리오 비밀번호는 비워 두면 유지');
$_POST = array();

// 8. 업체 템플릿 불러오기 검사
$config['cf_sms_use'] = 'dummyat';
$remote = g5_sms_provider_call(null, 'alimtalk_templates', array('sender'), null);
$import = g5_alimtalk_import_templates(array('templates' => array(), 'events' => array()), $remote['templates']);
verify($import['added'] === 1 && isset($import['settings']['templates']['DM_OK']), '형식이 맞는 업체 템플릿만 추가');
verify($import['invalid'] === 3, '코드·본문 형식이 틀린 업체 템플릿은 제외');
verify(!g5_sms_provider_has('dummysms', 'alimtalk_templates') && g5_sms_provider_has('aligo', 'alimtalk_templates') && !g5_sms_provider_has('bizppurio', 'alimtalk_templates'), '템플릿 불러오기 지원 여부');

// 9. 관리자 설정 화면 행
$config['cf_sms_use'] = 'dummysms';
$config['cf_sms_provider_config'] = json_encode(array('dummysms' => array('account' => 'a"<b>', 'secret' => 'TOPSECRET'), 'solapi' => array('api_key' => 'NCSKEY', 'api_secret' => 'SOLSECRET')));
$config += array('cf_aligo_user_id' => '', 'cf_aligo_api_key' => '', 'cf_bizppurio_account' => '', 'cf_bizppurio_password' => '');
$_SERVER['SERVER_ADDR'] = '127.0.0.1';
ob_start();
include $root.'/adm/sms_provider_rows.inc.php';
$html = ob_get_clean();
verify(strpos($html, '<option value="dummysms"  selected="selected">더미문자</option>') !== false, '업체 선택에 등록 업체 표시·선택');
verify(strpos($html, 'name="sms_provider_config[dummysms][account]" value="a&quot;&lt;b&gt;"') !== false, '텍스트 항목 값 이스케이프 출력');
verify(strpos($html, 'TOPSECRET') === false && strpos($html, 'name="sms_provider_config[dummysms][secret]" value=""') !== false, '비밀 항목 값은 출력하지 않음');
verify(strpos($html, 'sms_provider_config_delete[dummysms][secret]') !== false, '저장된 비밀 항목 삭제 체크 표시');
verify(preg_match('/<tr class="sms_provider_fld dummysms_provider_fld">/', $html) === 1, '선택한 업체 행은 보임');
verify(preg_match('/<tr class="aligo_setting sms_provider_fld aligo_provider_fld" style="display:none">/', $html) === 1, '선택하지 않은 업체 행은 숨김');
verify(substr_count($html, 'dummysms_provider_fld') === 3, '필드 정의 업체 항목 3개 출력');
foreach (array('aligo' => 'https://smartsms.aligo.in/', 'bizppurio' => 'https://sir.kr/services/message/bizppurio', 'solapi' => 'https://solapi.com/') as $key => $url) {
    verify(strpos($html, '<a href="'.$url.'" target="_blank" rel="noopener" class="btn_frmline sms_provider_fld '.$key.'_provider_fld" style="display:none">'.g5_sms_provider($key)['name'].' 가입하기</a>') !== false, $key.' 가입 링크는 고르기 전까지 숨김');
}
verify(substr_count($html, '가입하기</a>') === 3, '가입 주소가 없는 업체는 버튼 없음');
g5_sms_register_provider('dummysms', array('signup_url' => 'javascript:alert(1)') + g5_sms_provider('dummysms'));
ob_start();
include $root.'/adm/sms_provider_rows.inc.php';
verify(strpos(ob_get_clean(), 'javascript:alert') === false, 'http(s)가 아닌 가입 주소는 출력하지 않음');
g5_sms_register_provider('dummysms', array('signup_url' => 'https://example.com/?a=1&b="x') + g5_sms_provider('dummysms'));
ob_start();
include $root.'/adm/sms_provider_rows.inc.php';
verify(preg_match('#<a href="https://example\.com/\?a=1[^"]*" target="_blank" rel="noopener" class="btn_frmline sms_provider_fld dummysms_provider_fld">더미문자 가입하기</a>#', ob_get_clean()) === 1, '선택한 업체의 가입 링크 표시와 이스케이프');

verify(strpos($html, 'name="sms_provider_config[solapi][api_key]" value="NCSKEY"') !== false && strpos($html, 'SOLSECRET') === false, '솔라피 항목 출력, API Secret은 숨김');

// 오래 걸리는 발송 준비: 창을 닫아도 계속, 시간 제한 해제, 세션 잠금 해제
verify(session_status() === PHP_SESSION_ACTIVE, '시험 세션 시작');
g5_sms_prepare_long_run();
verify(session_status() === PHP_SESSION_NONE, '발송 전 세션 잠금 해제');
verify((int) ignore_user_abort() === 1, '창을 닫아도 발송 계속');
verify((string) ini_get('max_execution_time') === '0', 'PHP 실행 시간 제한 해제');
g5_sms_prepare_long_run();
verify(session_status() === PHP_SESSION_NONE, '세션이 없을 때도 오류 없음');
array_map('unlink', glob($sess_dir.'/*'));
@rmdir($sess_dir);

echo "sms provider registry checks passed: {$count}\n";
