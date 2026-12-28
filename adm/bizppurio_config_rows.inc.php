<?php
if (!defined('_GNUBOARD_')) exit;
// 기본환경설정·쇼핑몰설정·SMS 기본설정 화면의 비즈뿌리오 계정 항목(sms_provider_rows.inc.php에서 포함)
?>
<tr class="bizppurio_setting sms_provider_fld bizppurio_provider_fld"<?php echo isset($sms_provider_hide['bizppurio']) ? $sms_provider_hide['bizppurio'] : ''; ?>>
    <th scope="row"><label for="cf_bizppurio_account">비즈뿌리오 계정</label></th>
    <td>
        <?php echo help("비즈뿌리오 아이디를 입력합니다. SMS 사용을 비즈뿌리오로 선택하면 회원가입·주문·1:1문의 알림과 SMS 관리 문자보내기를 비즈뿌리오로 발송합니다.<br>SMS는 90바이트, LMS는 2000바이트까지 보낼 수 있습니다. 발신번호는 비즈뿌리오에 사전 등록된 번호여야 합니다."); ?>
        <input type="text" name="cf_bizppurio_account" value="<?php echo isset($config['cf_bizppurio_account']) ? get_sanitize_input($config['cf_bizppurio_account']) : ''; ?>" id="cf_bizppurio_account" class="frm_input" size="20" maxlength="20" autocomplete="off">
    </td>
</tr>
<tr class="bizppurio_setting sms_provider_fld bizppurio_provider_fld"<?php echo isset($sms_provider_hide['bizppurio']) ? $sms_provider_hide['bizppurio'] : ''; ?>>
    <th scope="row"><label for="cf_bizppurio_password">비즈뿌리오 비밀번호</label></th>
    <td>
        <?php echo help("비즈뿌리오 [비즈라운지] &gt; [모듈연동 환경설정]에서 정한 모듈 비밀번호를 입력합니다. 사이트 로그인 비밀번호와 다릅니다. 저장된 비밀번호는 화면에 표시하지 않으며, 비워 두면 기존 비밀번호를 유지합니다."); ?>
        <input type="password" name="cf_bizppurio_password" value="" id="cf_bizppurio_password" class="frm_input" size="30" autocomplete="new-password">
        <?php if (!empty($config['cf_bizppurio_password'])) { ?>
        <label><input type="checkbox" name="cf_bizppurio_password_delete" value="1" id="cf_bizppurio_password_delete"> 저장된 비밀번호 삭제</label>
        <?php } ?>
        <?php echo help("비즈뿌리오 [비즈라운지] &gt; [모듈연동 환경설정]의 IP주소에 이 서버의 IP를 접속 허용 IP로 등록해야 발송할 수 있습니다. 서버 IP: ".(isset($_SERVER['SERVER_ADDR']) ? get_text($_SERVER['SERVER_ADDR']) : '')); ?>
    </td>
</tr>
