<?php
if (!defined('_GNUBOARD_')) exit;
// 기본환경설정·쇼핑몰설정·SMS 기본설정에서 같이 쓰는 문자 업체 선택과 업체별 계정 항목.
// PG 설정처럼 선택한 업체의 입력 항목만 보인다. 숨긴 항목도 함께 전송되며, 비밀값은 비워 두면 기존 값을 유지한다.
// 포함하는 쪽에서 $sms_provider_help_extra(SMS 사용 도움말 뒤에 붙일 HTML)를 정할 수 있다.
include_once(G5_LIB_PATH.'/sms.lib.php');

$sms_provider_selected = (isset($config['cf_sms_use']) && g5_sms_is_api_provider($config['cf_sms_use'])) ? $config['cf_sms_use'] : '';
$sms_provider_hide = array('any' => $sms_provider_selected === '' ? ' style="display:none"' : '');
foreach (array_keys(g5_sms_api_providers()) as $sms_provider_key) {
    $sms_provider_hide[$sms_provider_key] = $sms_provider_selected === $sms_provider_key ? '' : ' style="display:none"';
}
?>
<tr>
    <th scope="row"><label for="cf_sms_use">SMS 사용</label></th>
    <td>
        <?php echo help("문자 발송 업체를 선택합니다. 선택하지 않으면 SMS·알림톡 발송 기능이 동작하지 않습니다.<br>문자 업체는 문자 발송을 위해 회원 이름·휴대폰번호를 처리하는 개인정보 처리위탁 수탁자입니다. 선택한 업체를 개인정보처리방침의 처리위탁 항목에 적어 주세요.<br>아이코드는 문자 전용이라 선택하면 알림톡을 사용할 수 없습니다.".(isset($sms_provider_help_extra) ? $sms_provider_help_extra : '')); ?>
        <select id="cf_sms_use" name="cf_sms_use">
            <option value="" <?php echo get_selected($sms_provider_selected, ''); ?>>사용안함</option>
            <?php foreach (g5_sms_api_providers() as $sms_provider_key => $sms_provider_label) { ?>
            <option value="<?php echo $sms_provider_key; ?>" <?php echo get_selected($sms_provider_selected, $sms_provider_key); ?>><?php echo get_text($sms_provider_label); ?></option>
            <?php } ?>
        </select>
        <?php
        foreach (g5_sms_api_providers() as $sms_provider_key => $sms_provider_label) {
            $sms_provider_def = g5_sms_provider($sms_provider_key);
            $sms_provider_signup = isset($sms_provider_def['signup_url']) && is_string($sms_provider_def['signup_url']) ? $sms_provider_def['signup_url'] : '';
            if (!preg_match('#^https?://#i', $sms_provider_signup)) {
                continue;
            }
        ?>
        <a href="<?php echo get_sanitize_input($sms_provider_signup); ?>" target="_blank" rel="noopener" class="btn_frmline sms_provider_fld <?php echo $sms_provider_key; ?>_provider_fld"<?php echo $sms_provider_hide[$sms_provider_key]; ?>><?php echo get_text($sms_provider_label); ?> 가입하기</a>
        <?php } ?>
    </td>
</tr>
<tr class="sms_provider_fld sms_any_provider_fld"<?php echo $sms_provider_hide['any']; ?>>
    <th scope="row"><label for="cf_sms_type">SMS 전송유형</label></th>
    <td>
        <?php echo help("전송유형을 SMS로 선택하시면 최대 90바이트까지 전송하실 수 있으며<br>LMS로 선택하시면 90바이트 이하는 SMS로, 그 이상은 2000바이트까지 LMS로 전송됩니다.<br>요금은 선택한 문자 업체의 계약 조건을 따릅니다."); ?>
        <select id="cf_sms_type" name="cf_sms_type">
            <option value="" <?php echo get_selected($config['cf_sms_type'], ''); ?>>SMS</option>
            <option value="LMS" <?php echo get_selected($config['cf_sms_type'], 'LMS'); ?>>LMS</option>
        </select>
    </td>
</tr>
<?php
// 등록된 업체마다 계정 행을 출력한다. config_rows가 있으면 그 파일을, 없으면 fields 정의로 입력란을 만든다.
foreach (g5_sms_api_providers() as $sms_provider_key => $sms_provider_label) {
    $sms_provider_def = g5_sms_provider($sms_provider_key);
    if (!empty($sms_provider_def['config_rows']) && is_string($sms_provider_def['config_rows'])) {
        $sms_provider_rows_file = strpos($sms_provider_def['config_rows'], '/') === false ? G5_ADMIN_PATH.'/'.$sms_provider_def['config_rows'] : $sms_provider_def['config_rows'];
        if (!empty($sms_provider_def['file'])) {
            include_once($sms_provider_def['file']);
        }
        include $sms_provider_rows_file;
        continue;
    }
    if (empty($sms_provider_def['fields']) || !is_array($sms_provider_def['fields'])) {
        continue;
    }
    $sms_provider_values = g5_sms_provider_config($sms_provider_key);
    foreach ($sms_provider_def['fields'] as $sms_field_name => $sms_field) {
        $sms_field_id = 'sms_provider_config_'.$sms_provider_key.'_'.$sms_field_name;
        $sms_field_input = 'sms_provider_config['.$sms_provider_key.']['.$sms_field_name.']';
        $sms_field_password = isset($sms_field['type']) && $sms_field['type'] === 'password';
        $sms_field_max = isset($sms_field['maxlength']) ? max(1, (int) $sms_field['maxlength']) : 255;
        $sms_field_saved = isset($sms_provider_values[$sms_field_name]) ? (string) $sms_provider_values[$sms_field_name] : '';
?>
<tr class="sms_provider_fld <?php echo $sms_provider_key; ?>_provider_fld"<?php echo $sms_provider_hide[$sms_provider_key]; ?>>
    <th scope="row"><label for="<?php echo $sms_field_id; ?>"><?php echo get_text(isset($sms_field['label']) ? $sms_field['label'] : $sms_field_name); ?></label></th>
    <td>
        <?php if (!empty($sms_field['help'])) echo help(get_text($sms_field['help'])); ?>
        <?php if ($sms_field_password) { ?>
        <?php echo help('저장된 값은 화면에 표시하지 않으며, 비워 두면 기존 값을 유지합니다.'); ?>
        <input type="password" name="<?php echo $sms_field_input; ?>" value="" id="<?php echo $sms_field_id; ?>" class="frm_input" size="40" maxlength="<?php echo $sms_field_max; ?>" autocomplete="new-password">
        <?php if ($sms_field_saved !== '') { ?>
        <label><input type="checkbox" name="sms_provider_config_delete[<?php echo $sms_provider_key; ?>][<?php echo $sms_field_name; ?>]" value="1"> 저장된 값 삭제</label>
        <?php } ?>
        <?php } else { ?>
        <input type="text" name="<?php echo $sms_field_input; ?>" value="<?php echo get_sanitize_input($sms_field_saved); ?>" id="<?php echo $sms_field_id; ?>" class="frm_input" size="40" maxlength="<?php echo $sms_field_max; ?>" autocomplete="off">
        <?php } ?>
    </td>
</tr>
<?php
    }
}
?>
<script>
(function() {
    var select = document.getElementById('cf_sms_use');
    if (!select) return;
    function show_sms_provider_fields() {
        var provider = select.value;
        var rows = document.querySelectorAll('.sms_provider_fld');
        for (var i = 0; i < rows.length; i++) {
            var cls = ' ' + rows[i].className + ' ';
            var visible = provider !== '' && (cls.indexOf(' sms_any_provider_fld ') !== -1 || cls.indexOf(' ' + provider + '_provider_fld ') !== -1);
            rows[i].style.display = visible ? '' : 'none';
        }
    }
    select.addEventListener('change', show_sms_provider_fields);
    show_sms_provider_fields();
})();
</script>
