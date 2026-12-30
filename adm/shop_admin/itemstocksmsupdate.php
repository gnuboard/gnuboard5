<?php
$sub_menu = '500400';
include_once('./_common.php');

check_demo();

check_admin_token();

$count_post_chk = (isset($_POST['chk']) && is_array($_POST['chk'])) ? count($_POST['chk']) : 0;

if (! $count_post_chk) {
    alert($_POST['act_button']." 하실 항목을 하나 이상 체크하세요.");
}

if ($_POST['act_button'] == "선택SMS전송") {

    auth_check_menu($auth, $sub_menu, 'w');

    if (!g5_sms_is_api_provider()) {
        alert('기본환경설정에서 SMS 사용 업체를 선택해 주세요.');
    }

    include_once(G5_LIB_PATH.'/sms.lib.php');
    g5_sms_prepare_long_run();

    $success_count = 0;
    $failure_count = 0;
    $unknown_count = 0;
    $failure_message = '';
    $tried = array();

    for ($i=0; $i<$count_post_chk; $i++) {

        // 실제 번호를 넘김
        $k = isset($_POST['chk'][$i]) ? (int) $_POST['chk'][$i] : 0;
        $ss_id = isset($_POST['ss_id'][$k]) ? (int) $_POST['ss_id'][$k] : 0;

        $sql = " select a.ss_id, a.ss_hp, a.ss_send, b.it_id, b.it_name
                    from {$g5['g5_shop_item_stocksms_table']} a left join {$g5['g5_shop_item_table']} b on ( a.it_id = b.it_id )
                    where a.ss_id = '$ss_id' ";
        $row = sql_fetch($sql);

        if(!$row['ss_id'] || !$row['it_id'] || $row['ss_send'])
            continue;

        // 실패해 전송전으로 되돌린 중복 신청을 이번 요청에서 또 보내지 않는다.
        $tried_key = $row['it_id'].'|'.$row['ss_hp'];
        if (isset($tried[$tried_key]))
            continue;
        $tried[$tried_key] = true;

        // 같은 상품·번호의 중복 신청이 남아 있어도 한 번만 보내도록 미발송 신청을 함께 처리한다.
        $ss_it_id = sql_escape_string($row['it_id']);
        $ss_hp = sql_escape_string($row['ss_hp']);
        $ss_ids = array();
        $ss_result = sql_query(" select ss_id from {$g5['g5_shop_item_stocksms_table']} where it_id = '{$ss_it_id}' and ss_hp = '{$ss_hp}' and ss_send = '0' ");
        while ($ss_row = sql_fetch_array($ss_result)) {
            $ss_ids[] = (int) $ss_row['ss_id'];
        }
        if (!$ss_ids)
            continue;
        $ss_ids = implode(',', $ss_ids);

        // 동시에 눌러도 두 번 보내지 않도록 먼저 전송완료로 바꾼 요청만 보내고, 접수되지 않으면 전송전으로 되돌린다.
        sql_query(" update {$g5['g5_shop_item_stocksms_table']}
                    set ss_send = '1',
                        ss_send_time = '".G5_TIME_YMDHIS."'
                    where ss_id in ({$ss_ids}) and ss_send = '0' ");
        if (get_sql_affected_rows() < 1)
            continue;

        $sms_contents = get_text($row['it_name']).' 상품이 재입고 되었습니다. '.$default['de_admin_company_name'];
        $receive_number = preg_replace("/[^0-9]/", "", $row['ss_hp']);	// 수신자번호
        $send_number = preg_replace("/[^0-9]/", "", $default['de_admin_company_tel']); // 발신자번호

        $sms_result = g5_sms_send($receive_number, $send_number, $sms_contents, array(
            'alimtalk_event' => 'shop_restock',
            'alimtalk_vars' => array('상품명' => get_text($row['it_name']), '회사명' => $default['de_admin_company_name']),
        ));

        if ($sms_result['success']) {
            $success_count++;
            continue;
        }

        $failure_count++;
        if (g5_sms_failure_status($sms_result) === 'unknown')
            $unknown_count++;
        if ($failure_message === '')
            $failure_message = $sms_result['message'];

        sql_query(" update {$g5['g5_shop_item_stocksms_table']}
                    set ss_send = '0',
                        ss_send_time = '0000-00-00 00:00:00'
                    where ss_id in ({$ss_ids}) ");
    }
} else if ($_POST['act_button'] == "선택삭제") {

    if ($is_admin != 'super')
        alert('자료의 삭제는 최고관리자만 가능합니다.');

    auth_check_menu($auth, $sub_menu, 'd');

    for ($i=0; $i<$count_post_chk; $i++) {
        // 실제 번호를 넘김
        $k = isset($_POST['chk'][$i]) ? (int) $_POST['chk'][$i] : 0;
        $ss_id = isset($_POST['ss_id'][$k]) ? (int) $_POST['ss_id'][$k] : 0;

        $sql = " delete from {$g5['g5_shop_item_stocksms_table']} where ss_id = '{$ss_id}' ";
        sql_query($sql);
    }
}


$qstr1 = 'sel_field='.$sel_field.'&amp;search='.$search;
$qstr = $qstr1.'&amp;sort1='.$sort1.'&amp;sort2='.$sort2.'&amp;page='.$page;

if (!empty($failure_count)) {
    $msg = '재입고 알림 '.number_format($success_count).'건을 접수했고 '.number_format($failure_count).'건은 접수하지 못했습니다.\\n접수하지 못한 신청은 전송전으로 남아 있어 다시 보낼 수 있습니다.\\n\\n사유: '.$failure_message;
    if ($unknown_count)
        $msg .= '\\n\\n응답을 받지 못한 '.number_format($unknown_count).'건은 이미 접수되었을 수 있습니다. 다시 보내기 전에 문자 업체의 전송결과를 확인해 주세요.';
    alert($msg, './itemstocksms.php?'.$qstr);
}

goto_url('./itemstocksms.php?'.$qstr);