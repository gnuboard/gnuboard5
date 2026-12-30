<?php
$sub_menu = "900150";
include_once("./_common.php");
include_once(G5_LIB_PATH.'/sms.lib.php');

auth_check_menu($auth, $sub_menu, "w");

check_demo();

check_admin_token();

if (!g5_sms_provider_has(null, 'alimtalk')) {
    alert('SMS 사용을 알림톡을 지원하는 문자 업체로 선택한 뒤 알림톡을 설정할 수 있습니다.', './alimtalk.php');
}

if (!array_key_exists('cf_alimtalk_senderkey', $config) || !array_key_exists('cf_alimtalk', $config)) {
    alert('알림톡 설정 컬럼이 없습니다. 관리자 > DB업그레이드를 먼저 실행해 주세요.', './alimtalk.php');
}

$settings = g5_alimtalk_settings();

$error = '';
$values = g5_alimtalk_mapping_values($_POST, $settings, $error);
if ($values === null) {
    alert($error);
}

$settings['events'] = $values['events'];
$settings_json = g5_alimtalk_settings_json($settings);

sql_query(" update {$g5['config_table']}
                set cf_alimtalk_senderkey = '".sql_real_escape_string($values['senderkey'])."',
                    cf_alimtalk = '".sql_real_escape_string($settings_json)."' ");

$test_event = isset($_POST['test_event']) && is_string($_POST['test_event']) ? $_POST['test_event'] : '';
$events = g5_alimtalk_events();

if ($test_event === '' || !isset($events[$test_event])) {
    goto_url('./alimtalk.php');
}

// 테스트 발송: 저장한 설정으로 예시 값을 채워 1건 보낸다.
$config['cf_alimtalk_senderkey'] = $values['senderkey'];
$config['cf_alimtalk'] = $settings_json;

$return_url = './alimtalk.php#anc_alimtalk_'.$test_event;
$test_hp = isset($_POST['test_hp']) ? preg_replace('/[^0-9]/', '', $_POST['test_hp']) : '';
$send_number = isset($sms5['cf_phone']) ? preg_replace('/[^0-9]/', '', $sms5['cf_phone']) : '';

if ($test_hp === '') {
    alert('테스트 수신번호를 입력해 주세요.', $return_url);
}
// 다음 테스트 때 다시 입력하지 않도록 이 관리자 세션에 남긴다.
set_session('ss_alimtalk_test_hp', preg_replace('/[^0-9\-]/', '', $_POST['test_hp']));
if ($send_number === '') {
    alert('SMS 기본설정의 회신번호(발신번호)를 먼저 저장해 주세요.', $return_url);
}

$build_error = '';
$alimtalk = g5_alimtalk_build($test_event, $events[$test_event]['vars'], $build_error);
if (!$alimtalk) {
    alert($build_error !== '' ? $build_error : '발신 프로필 키를 입력하고 이 알림에 템플릿을 연결해 주세요.', $return_url);
}

$fallback = '[테스트] '.$events[$test_event]['label'].' 알림톡 대체 문자입니다.';
// 알림톡이 거부된 이유를 화면에 그대로 보여 주기 위해 문자로 다시 보내지 않는다.
$result = g5_sms_send($test_hp, $send_number, $fallback, array('alimtalk' => $alimtalk, 'alimtalk_fallback' => false, 'log_failure' => false));

$msg = $result['success']
    ? '알림톡 발송 요청이 접수되었습니다. 도달 결과는 '.g5_sms_provider_name().' 사이트에서 확인해 주세요.'
    : '알림톡 발송 요청이 실패했습니다: '.$result['message'];
$msg .= '\n(결과코드 '.$result['code'].($result['refkey'] !== '' ? ', refkey '.$result['refkey'] : '').($result['messagekey'] !== '' ? ', 메시지 키 '.$result['messagekey'] : '').')';

alert($msg, $return_url);
