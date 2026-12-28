<?php
$sub_menu = "900100";
include_once("./_common.php");

auth_check_menu($auth, $sub_menu, "w");

check_demo();

check_admin_token();

$g5['title'] = "SMS 기본설정";

include_once(G5_LIB_PATH.'/sms.lib.php');

$cf_phone = isset($_REQUEST['cf_phone']) ? addslashes(clean_xss_tags(stripslashes($_REQUEST['cf_phone']), 1, 1)) : '';
$cf_sms_use = isset($_REQUEST['cf_sms_use']) ? addslashes(clean_xss_tags(stripslashes($_REQUEST['cf_sms_use']), 1, 1)) : '';
$cf_sms_type = isset($_REQUEST['cf_sms_type']) ? addslashes(clean_xss_tags(stripslashes($_REQUEST['cf_sms_type']), 1, 1)) : '';

if (!in_array($cf_sms_use, g5_sms_providers(), true))
    alert('SMS 사용 설정이 올바르지 않습니다.');

// 회신번호 체크(사용안함이면 비워 둘 수 있다)
if ((g5_sms_is_api_provider($cf_sms_use) || $cf_phone !== '') && !check_vaild_callback($cf_phone))
    alert('회신번호가 올바르지 않습니다.');

if (!in_array($cf_sms_type, array('', 'LMS'), true))
    $cf_sms_type = '';

$sms_api_sql = g5_sms_admin_config_sql(sql_fetch(" select * from {$g5['config_table']} limit 1 "));

$res = sql_fetch("select * from ".$g5['sms5_config_table']." limit 1");

if (!$res)
    $sql = "insert into ";
else
    $sql = "update ";

$sql .= $g5['sms5_config_table']." set cf_phone='$cf_phone' ";

sql_query($sql);

// 문자 업체(알리고·비즈뿌리오) 설정
sql_query(" update {$g5['config_table']} set cf_sms_use = '$cf_sms_use', cf_sms_type = '$cf_sms_type' {$sms_api_sql} ");

goto_url("./config.php");