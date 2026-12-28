<?php
if (!defined('_GNUBOARD_')) exit;
// 기본환경설정·쇼핑몰설정·SMS 기본설정 화면의 알리고 계정 항목(sms_provider_rows.inc.php에서 포함)
include_once(G5_LIB_PATH.'/sms.lib.php');

$aligo_remain = null;
if (isset($config['cf_sms_use']) && $config['cf_sms_use'] === 'aligo' && aligo_is_configured()) {
    $aligo_remain = aligo_remain();
}
?>
<tr class="aligo_setting sms_provider_fld aligo_provider_fld"<?php echo isset($sms_provider_hide['aligo']) ? $sms_provider_hide['aligo'] : ''; ?>>
    <th scope="row"><label for="cf_aligo_user_id">알리고 아이디</label></th>
    <td>
        <?php echo help("알리고 사이트 로그인 아이디를 입력합니다. SMS 사용을 알리고로 선택하면 회원가입·주문·1:1문의 알림과 SMS 관리 문자보내기를 알리고로 발송합니다.<br>SMS는 90바이트, LMS는 2000바이트까지 보낼 수 있습니다. 발신번호는 알리고에 사전 등록된 번호여야 합니다."); ?>
        <input type="text" name="cf_aligo_user_id" value="<?php echo isset($config['cf_aligo_user_id']) ? get_sanitize_input($config['cf_aligo_user_id']) : ''; ?>" id="cf_aligo_user_id" class="frm_input" size="20" maxlength="50" autocomplete="off">
    </td>
</tr>
<tr class="aligo_setting sms_provider_fld aligo_provider_fld"<?php echo isset($sms_provider_hide['aligo']) ? $sms_provider_hide['aligo'] : ''; ?>>
    <th scope="row"><label for="cf_aligo_api_key">알리고 API Key</label></th>
    <td>
        <?php echo help("알리고 [문자 API] &gt; [신청/인증]에서 발급받은 API Key를 입력합니다. 저장된 키는 화면에 표시하지 않으며, 비워 두면 기존 키를 유지합니다."); ?>
        <input type="password" name="cf_aligo_api_key" value="" id="cf_aligo_api_key" class="frm_input" size="40" autocomplete="new-password">
        <?php if (!empty($config['cf_aligo_api_key'])) { ?>
        <label><input type="checkbox" name="cf_aligo_api_key_delete" value="1" id="cf_aligo_api_key_delete"> 저장된 API Key 삭제</label>
        <?php } ?>
        <?php echo help("알리고 [문자 API] &gt; [신청/인증]에 이 서버의 IP를 발송 서버 IP로 등록해야 발송할 수 있습니다. 서버 IP: ".(isset($_SERVER['SERVER_ADDR']) ? get_text($_SERVER['SERVER_ADDR']) : '')); ?>
    </td>
</tr>
<?php if ($aligo_remain !== null) { ?>
<tr class="aligo_setting sms_provider_fld aligo_provider_fld"<?php echo isset($sms_provider_hide['aligo']) ? $sms_provider_hide['aligo'] : ''; ?>>
    <th scope="row">알리고 발송 가능 건수</th>
    <td>
        <?php if ($aligo_remain['success']) { ?>
        <?php echo help("남은 충전금으로 한 유형만 보낼 때 가능한 건수입니다. 10분마다 다시 조회합니다."); ?>
        SMS <?php echo number_format($aligo_remain['sms']); ?>건, LMS <?php echo number_format($aligo_remain['lms']); ?>건
        <?php } else { ?>
        조회하지 못했습니다. <?php echo get_text($aligo_remain['message']); ?>
        <?php } ?>
    </td>
</tr>
<?php } ?>
