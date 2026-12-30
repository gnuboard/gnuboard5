<?php
$sub_menu = '900420';
include_once('./_common.php');
include_once(G5_LIB_PATH.'/sms.lib.php');

auth_check_menu($auth, $sub_menu, 'r');

$g5['title'] = '자동 알림 실패내역';

$table = g5_sms_failure_table();
$has_table = (bool) sql_num_rows(sql_query(" show tables like '{$table}' "));
$status_names = array(
    'failed' => '실패',
    'unknown' => '결과 확인 필요',
    'fallback' => '문자로 대체',
);
$type_names = array('at' => '알림톡', 'sms' => 'SMS', 'lms' => 'LMS');
$events = g5_alimtalk_events();

$status = isset($_GET['status']) && is_string($_GET['status']) && isset($status_names[$_GET['status']]) ? $_GET['status'] : '';
$hp = isset($_GET['hp']) && is_string($_GET['hp']) ? substr(preg_replace('/[^0-9]/', '', $_GET['hp']), 0, 20) : '';

$sql_search = ' where 1 ';
if ($status !== '')
    $sql_search .= " and sf_status = '{$status}' ";
if ($hp !== '')
    $sql_search .= " and sf_hp like '%{$hp}%' ";

$total_count = 0;
$result = null;
$rows = (int) $config['cf_page_rows'] > 0 ? (int) $config['cf_page_rows'] : 20;
$page = max(1, (int) $page);
if ($has_table) {
    $row = sql_fetch(" select count(*) as cnt from `{$table}` {$sql_search} ");
    $total_count = (int) $row['cnt'];
    $result = sql_query(" select * from `{$table}` {$sql_search} order by sf_id desc limit ".(($page - 1) * $rows).", {$rows} ");
}
$total_page = (int) ceil($total_count / $rows);

include_once(G5_ADMIN_PATH.'/admin.head.php');
?>

<?php if (!$has_table) { ?>
<div class="local_desc01 local_desc">
    <p>실패 기록 테이블이 없습니다. <a href="../dbupgrade.php" class="btn_frmline">관리자 &gt; DB업그레이드</a>를 먼저 실행해 주세요.</p>
</div>
<?php } else { ?>

<div class="local_ov01 local_ov">
    <a href="<?php echo $_SERVER['SCRIPT_NAME']; ?>" class="ov_listall">전체목록</a>
    <span class="btn_ov01"><span class="ov_txt">검색 </span><span class="ov_num"><?php echo number_format($total_count); ?>건</span></span>
</div>

<form name="fsearch" method="get" action="<?php echo $_SERVER['SCRIPT_NAME']; ?>" class="local_sch01 local_sch">
<label for="status" class="sound_only">결과</label>
<select name="status" id="status">
    <option value="">결과 전체</option>
    <?php foreach ($status_names as $key => $name) { ?>
    <option value="<?php echo $key; ?>"<?php echo get_selected($status, $key); ?>><?php echo $name; ?></option>
    <?php } ?>
</select>
<label for="hp" class="sound_only">휴대폰번호</label>
<input type="text" name="hp" value="<?php echo $hp; ?>" id="hp" class="frm_input" placeholder="휴대폰번호">
<input type="submit" value="검색" class="btn_submit">
</form>

<div class="local_desc01 local_desc">
    <p>
        회원가입, 주문, 배송 등 자동으로 보내는 문자·알림톡이 업체에 접수되지 않은 내역입니다. SMS 관리에서 보낸 문자는 전송내역에서 확인합니다.<br>
        <strong>결과 확인 필요</strong>는 업체의 응답을 받지 못한 경우로, 이미 접수되었을 수 있습니다. 다시 보내기 전에 업체 사이트의 전송결과를 확인해 주세요.<br>
        접수된 뒤 휴대폰에 도착하지 못한 내역은 여기에 나오지 않습니다. 기록은 <?php echo G5_SMS_FAILURE_KEEP_DAYS; ?>일 동안 보관합니다.<?php if (g5_sms_failure_mail_to() !== '') { ?><br>
        발송 실패가 생기면 기본환경설정의 관리자 메일 주소로 알립니다(<?php echo round(G5_SMS_FAILURE_MAIL_INTERVAL / 60); ?>분에 한 통까지).<?php } ?>
    </p>
</div>

<div class="tbl_head01 tbl_wrap">
    <table>
    <caption><?php echo $g5['title']; ?> 목록</caption>
    <thead>
    <tr>
        <th scope="col">일시</th>
        <th scope="col">결과</th>
        <th scope="col">알림</th>
        <th scope="col">주문번호·아이디</th>
        <th scope="col">휴대폰번호</th>
        <th scope="col">업체</th>
        <th scope="col">유형</th>
        <th scope="col">사유</th>
    </tr>
    </thead>
    <tbody>
    <?php
    for ($i = 0; $row = sql_fetch_array($result); $i++) {
        $event_name = isset($events[$row['sf_event']]) ? $events[$row['sf_event']]['label'] : ($row['sf_event'] !== '' ? $row['sf_event'] : '기타');
        $is_order = in_array($row['sf_event'], array('shop_order', 'shop_order_admin', 'shop_bank_account', 'shop_deposit', 'shop_delivery'), true);
    ?>
    <tr class="bg<?php echo $i % 2; ?>">
        <td class="td_datetime"><?php echo $row['sf_datetime']; ?></td>
        <td class="td_mng_m"><span class="<?php echo $row['sf_status'] === 'fallback' ? 'sms5_txt_success' : 'sms5_txt_fail'; ?>"><?php echo isset($status_names[$row['sf_status']]) ? $status_names[$row['sf_status']] : ''; ?></span></td>
        <td class="td_mbname"><?php echo get_text($event_name); ?></td>
        <td class="td_odrnum2"><?php if ($is_order && $row['sf_ref'] !== '') { ?><a href="<?php echo G5_ADMIN_URL; ?>/shop_admin/orderform.php?od_id=<?php echo urlencode($row['sf_ref']); ?>"><?php echo get_text($row['sf_ref']); ?></a><?php } else { echo get_text($row['sf_ref']); } ?></td>
        <td class="td_telbig"><?php echo get_text(get_hp($row['sf_hp'], 1)); ?></td>
        <td class="td_mbname"><?php echo get_text(g5_sms_provider_name($row['sf_provider'])); ?></td>
        <td class="td_stat"><?php echo isset($type_names[$row['sf_type']]) ? $type_names[$row['sf_type']] : get_text($row['sf_type']); ?></td>
        <td class="td_left"><?php echo get_text($row['sf_message']); ?><?php if ($row['sf_code'] !== '' && strpos($row['sf_message'], $row['sf_code']) === false) { ?> <span class="frm_info">코드 <?php echo get_text($row['sf_code']); ?></span><?php } ?></td>
    </tr>
    <?php
    }
    if ($i == 0)
        echo '<tr><td colspan="8" class="empty_table">자료가 없습니다.</td></tr>';
    ?>
    </tbody>
    </table>
</div>

<?php echo get_paging(G5_IS_MOBILE ? $config['cf_mobile_pages'] : $config['cf_write_pages'], $page, $total_page, $_SERVER['SCRIPT_NAME'].'?status='.$status.'&amp;hp='.$hp.'&amp;page='); ?>
<?php } ?>

<?php
include_once(G5_ADMIN_PATH.'/admin.tail.php');
