<?php
if (!defined('_GNUBOARD_')) exit;
// 기본환경설정·쇼핑몰설정·SMS 기본설정 화면의 아이코드 계정 항목(sms_provider_rows.inc.php에서 포함)
$icode_row_hide = isset($sms_provider_hide['icode']) ? $sms_provider_hide['icode'] : '';
?>
<tr class="icode_setting sms_provider_fld icode_provider_fld"<?php echo $icode_row_hide; ?>>
    <th scope="row">알림톡</th>
    <td>
        <strong>아이코드는 문자(SMS·LMS) 전용이라 알림톡을 사용할 수 없습니다.</strong>
        <?php echo help("모든 알림을 문자로 보냅니다. 저장해 둔 알림톡 설정은 지우지 않지만 사용하지 않습니다. 알림톡을 보내려면 알림톡을 지원하는 문자 업체를 선택하세요."); ?>
    </td>
</tr>
<tr class="icode_setting sms_provider_fld icode_provider_fld"<?php echo $icode_row_hide; ?>>
    <th scope="row"><label for="cf_icode_token_key">아이코드 토큰키</label></th>
    <td>
        <?php echo help("아이코드 사이트의 토큰키관리 메뉴에서 만든 토큰키를 입력합니다. SMS는 90바이트, LMS는 2000바이트까지 보낼 수 있습니다. 발신번호는 아이코드에 사전 등록된 번호여야 합니다.<br>저장된 토큰키는 화면에 표시하지 않으며, 비워 두면 기존 토큰키를 유지합니다."); ?>
        <input type="password" name="cf_icode_token_key" value="" id="cf_icode_token_key" class="frm_input" size="40" maxlength="100" autocomplete="new-password">
        <?php if (!empty($config['cf_icode_token_key'])) { ?>
        <label><input type="checkbox" name="cf_icode_token_key_delete" value="1" id="cf_icode_token_key_delete"> 저장된 토큰키 삭제</label>
        <?php } ?>
        <?php echo help("서버 IP: ".(isset($_SERVER['SERVER_ADDR']) ? get_text($_SERVER['SERVER_ADDR']) : '')); ?>
    </td>
</tr>
<tr class="icode_setting sms_provider_fld icode_provider_fld"<?php echo $icode_row_hide; ?>>
    <th scope="row"><label for="cf_icode_id">아이코드 회원아이디<br>(구버전)</label></th>
    <td>
        <?php echo help("토큰키 없이 아이디·비밀번호로 연동하던 계정만 입력합니다. 토큰키가 있으면 토큰키로 발송합니다. 구버전은 SMS 80바이트(전송유형이 LMS이면 90바이트), LMS 1500바이트까지 보낼 수 있습니다."); ?>
        <input type="text" name="cf_icode_id" value="<?php echo isset($config['cf_icode_id']) ? get_sanitize_input($config['cf_icode_id']) : ''; ?>" id="cf_icode_id" class="frm_input" size="20" maxlength="50" autocomplete="off">
    </td>
</tr>
<tr class="icode_setting sms_provider_fld icode_provider_fld"<?php echo $icode_row_hide; ?>>
    <th scope="row"><label for="cf_icode_pw">아이코드 비밀번호<br>(구버전)</label></th>
    <td>
        <?php echo help("저장된 비밀번호는 화면에 표시하지 않으며, 비워 두면 기존 비밀번호를 유지합니다."); ?>
        <input type="password" name="cf_icode_pw" value="" id="cf_icode_pw" class="frm_input" size="20" autocomplete="new-password">
        <?php if (!empty($config['cf_icode_pw'])) { ?>
        <label><input type="checkbox" name="cf_icode_pw_delete" value="1" id="cf_icode_pw_delete"> 저장된 비밀번호 삭제</label>
        <?php } ?>
    </td>
</tr>
