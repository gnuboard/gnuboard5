<?php
if (!defined('_GNUBOARD_')) exit; // 개별 페이지 접근 불가

//----------------------------------------------------------
// SMS 문자전송 시작
//----------------------------------------------------------

$sms_contents = $default['de_sms_cont1'];
$sms_contents = str_replace("{이름}", $mb_name, $sms_contents);
$sms_contents = str_replace("{회원아이디}", $mb_id, $sms_contents);
$sms_contents = str_replace("{회사명}", $default['de_admin_company_name'], $sms_contents);

// 핸드폰번호에서 숫자만 취한다
$receive_number = preg_replace("/[^0-9]/", "", $mb_hp);  // 수신자번호 (회원님의 핸드폰번호)
$send_number = preg_replace("/[^0-9]/", "", $default['de_admin_company_tel']); // 발신자번호

if ($w == "" && $default['de_sms_use1'] && $receive_number)
{
	if (g5_sms_is_api_provider())
	{
		include_once(G5_LIB_PATH.'/sms.lib.php');
		g5_sms_send($receive_number, $send_number, stripslashes($sms_contents), array(
			'alimtalk_event' => 'member_register',
			'alimtalk_vars' => array('이름' => $mb_name, '회원아이디' => $mb_id, '회사명' => $default['de_admin_company_name']),
		));
	}
}
//----------------------------------------------------------
// SMS 문자전송 끝
//----------------------------------------------------------;