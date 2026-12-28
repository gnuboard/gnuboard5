<?php
$sub_menu = "900100";
include_once("./_common.php");

auth_check_menu($auth, $sub_menu, "r");

$g5['title'] = "SMS 기본설정";

if (! (isset($sms5['cf_skin']) && $sms5['cf_skin']))
    $sms5['cf_skin'] = 'basic';

include_once(G5_ADMIN_PATH.'/admin.head.php');

// 문자 업체 선택과 업체별 계정 항목은 기본환경설정·쇼핑몰설정과 같은 화면(sms_provider_rows.inc.php)을 쓴다.
$sms_provider_help_extra = '<br><a href="'.G5_ADMIN_URL.'/config_form.php#anc_cf_sms">기본환경설정 &gt; SMS</a> 설정과 동일합니다.';
?>
<form name="fconfig" method="post" action="./config_update.php" enctype="multipart/form-data" >
<div class="tbl_frm01 tbl_wrap">
    <table>
    <caption><?php echo $g5['title']; ?></caption>
    <colgroup>
        <col class="grid_4">
        <col>
    </colgroup>
    <tbody>
    <?php include G5_ADMIN_PATH.'/sms_provider_rows.inc.php'; ?>
    <tr class="sms_provider_fld sms_any_provider_fld"<?php echo $sms_provider_hide['any']; ?>>
        <th scope="row"><label for="cf_phone">회신번호<strong class="sound_only"> 필수</strong></label></th>
        <td>
            <?php echo help("회신받을 휴대폰 번호를 입력하세요. 회신번호는 발신번호로 사전등록된 번호와 동일해야 합니다.<br>예) 010-123-4567"); ?>
            <input type="text" name="cf_phone" value="<?php echo isset($sms5['cf_phone']) ? get_sanitize_input($sms5['cf_phone']) : ''; ?>" id="cf_phone" class="frm_input" size="13">
        </td>
    </tr>
    </tbody>
    </table>
</div>

<div class="btn_fixed_top">
    <input type="submit" value="확인" class="btn_submit btn" accesskey="s">
</div>
</form>

<?php
include_once(G5_ADMIN_PATH.'/admin.tail.php');
