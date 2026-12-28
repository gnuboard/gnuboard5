<?php
$sub_menu = "900150";
include_once("./_common.php");
include_once(G5_LIB_PATH.'/sms.lib.php');

$w = isset($_POST['w']) && is_string($_POST['w']) ? $_POST['w'] : '';

auth_check_menu($auth, $sub_menu, $w === 'd' ? "d" : "w");

check_demo();

check_admin_token();

if (!g5_sms_provider_has(null, 'alimtalk')) {
    alert('SMS 사용을 알림톡을 지원하는 문자 업체로 선택한 뒤 알림톡을 설정할 수 있습니다.', './alimtalk.php');
}

if (!array_key_exists('cf_alimtalk_senderkey', $config) || !array_key_exists('cf_alimtalk', $config)) {
    alert('알림톡 설정 컬럼이 없습니다. 관리자 > DB업그레이드를 먼저 실행해 주세요.', './alimtalk.php');
}

$settings = g5_alimtalk_settings();

if ($w === 'd') {
    $codes = array();
    if (isset($_POST['chk']) && is_array($_POST['chk'])) {
        foreach ($_POST['chk'] as $code) {
            if (is_string($code)) {
                $codes[] = stripslashes($code);
            }
        }
    }
    if (!$codes) {
        alert('삭제할 템플릿을 하나 이상 선택하세요.', './alimtalk.php');
    }
    $settings = g5_alimtalk_delete_templates($settings, $codes);
    $return_url = './alimtalk.php#anc_alimtalk_templates';
} else if ($w === '' || $w === 'u') {
    $error = '';
    $template = g5_alimtalk_template_values($_POST, $error);
    if ($template === null) {
        alert($error);
    }

    $old_code = $w === 'u' && isset($_POST['old_code']) && is_string($_POST['old_code']) ? stripslashes($_POST['old_code']) : '';
    if ($w === 'u' && $old_code === '') {
        alert('고칠 템플릿이 없습니다. 목록에서 다시 선택해 주세요.', './alimtalk.php');
    }

    $settings = g5_alimtalk_save_template($settings, $template, $old_code, $error);
    if ($settings === null) {
        alert($error);
    }
    $return_url = './alimtalk.php#anc_alimtalk_templates';
} else if ($w === 'import') {
    // 선택한 문자 업체에서 승인된 템플릿을 가져온다(업체 정의 alimtalk_templates).
    $provider_name = g5_sms_provider_name();
    if (!g5_sms_provider_has(null, 'alimtalk_templates')) {
        alert($provider_name.'는 템플릿 불러오기를 지원하지 않습니다.', './alimtalk.php');
    }

    $remote = g5_sms_provider_call(null, 'alimtalk_templates', array($config['cf_alimtalk_senderkey']), null);
    if (!is_array($remote) || empty($remote['success'])) {
        alert($provider_name.' 템플릿을 가져오지 못했습니다: '.(is_array($remote) && isset($remote['message']) ? $remote['message'] : ''), './alimtalk.php');
    }
    $remote += array('templates' => array(), 'skipped' => 0);
    if (!is_array($remote['templates'])) {
        $remote['templates'] = array();
    }

    $import = g5_alimtalk_import_templates($settings, $remote['templates']);
    $settings = $import['settings'];

    sql_query(" update {$g5['config_table']}
                    set cf_alimtalk = '".sql_real_escape_string(g5_alimtalk_settings_json($settings))."' ");

    $msg = $provider_name.'에서 승인된 템플릿 '.count($remote['templates']).'개를 확인했습니다. 추가 '.$import['added'].'개, 변경 '.$import['updated'].'개.';
    if ($remote['skipped']) {
        $msg .= '\n승인 전이거나 중단되었거나 지원하지 않는 형식·버튼이 있는 템플릿 '.$remote['skipped'].'개는 가져오지 않았습니다.';
    }
    if ($import['invalid']) {
        $msg .= '\n코드·본문·버튼 형식이 올바르지 않은 템플릿 '.$import['invalid'].'개는 가져오지 않았습니다.';
    }
    if ($import['over']) {
        $msg .= '\n템플릿 한도('.G5_ALIMTALK_TEMPLATE_MAX.'개)를 넘어 '.$import['over'].'개는 가져오지 않았습니다.';
    }
    if ($import['unlinked']) {
        $msg .= '\n바뀐 템플릿의 변수를 채울 수 없어 연결을 푼 알림: '.implode(', ', $import['unlinked']);
    }

    alert($msg, './alimtalk.php#anc_alimtalk_templates');
} else {
    alert('올바른 방법으로 이용해 주십시오.', './alimtalk.php');
}

sql_query(" update {$g5['config_table']}
                set cf_alimtalk = '".sql_real_escape_string(g5_alimtalk_settings_json($settings))."' ");

goto_url($return_url);
