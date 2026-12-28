<?php
$sub_menu = "900400";
include_once("./_common.php");

auth_check_menu($auth, $sub_menu, "w");

// 외부 링크(GET)로 실행되지 않도록 관리자 토큰을 담은 POST만 받는다.
admin_require_post_request();
check_admin_token();

$wr_no = isset($_REQUEST['wr_no']) ? (int) $_REQUEST['wr_no'] : 0;

$g5['title'] = "문자전송중";

$list = array();

$write = sql_fetch("select * from {$g5['sms5_write_table']} where wr_no='$wr_no' and wr_renum=0");

$res = sql_fetch("select max(wr_renum) as wr_renum from {$g5['sms5_write_table']} where wr_no='$wr_no'");
$new_wr_renum = $res['wr_renum'] + 1;

if ($w == 'f')
    $sql_flag = " and hs_flag=0 ";
else
    $sql_flag = "";

if ($wr_renum)
    $sql_renum = " and wr_renum='$wr_renum' ";
else
    $sql_renum = " and wr_renum=0 ";

$res = sql_fetch("select count(*) as cnt from {$g5['sms5_history_table']} where wr_no='$wr_no' $sql_renum $sql_flag");
if (!$res['cnt']) {
?>
    <script>
    act = window.open('sms_ing.php', 'act', 'width=300, height=200');
    act.close();
    alert('재전송할 내역이 없습니다.');
    history.back();
    </script>
    <?php
    exit;
}

$sql = sql_query("select * from {$g5['sms5_history_table']} where wr_no='$wr_no' $sql_renum $sql_flag");
while ($res = sql_fetch_array($sql))
{
    $res['bk_hp']   = get_hp($res['hs_hp'], 0);
    $res['bk_name'] = $res['hs_name'];

    if ($g5['sms5_demo'])
        $res['bk_hp'] = '0100000000';

    array_push($list, $res);
}

$wr_total = count($list);
$reply = str_replace('-', '', trim($write['wr_reply']));

if (!g5_sms_is_api_provider()) {
    alert('기본환경설정에서 SMS 사용 업체를 선택해 주세요.');
}

include_once(G5_LIB_PATH.'/sms.lib.php');

if (!g5_sms_is_configured()) {
    alert(g5_sms_provider_name().' 계정 설정이 없습니다.');
}
include_once(G5_ADMIN_PATH.'/admin.head.php');

// 재전송은 즉시 발송한다.
list($wr_success, $wr_failure) = g5_sms5_send_list($list, $reply, $write['wr_message'], $wr_no, $new_wr_renum, 0);

sql_query("insert into {$g5['sms5_write_table']} set wr_no='$wr_no', wr_renum='$new_wr_renum', wr_reply='".addslashes($write['wr_reply'])."', wr_message='".addslashes($write['wr_message'])."', wr_success='$wr_success', wr_failure='$wr_failure', wr_total='$wr_total', wr_datetime='".G5_TIME_YMDHIS."'");
sql_query("update {$g5['sms5_write_table']} set wr_re_total=wr_re_total+1 where wr_no='$wr_no' and wr_renum=0");
?>
<script>
location.href = 'history_view.php?wr_no=<?php echo (int) $wr_no; ?>&wr_renum=<?php echo (int) $new_wr_renum; ?>';
</script>
<?php
include_once(G5_ADMIN_PATH.'/admin.tail.php');