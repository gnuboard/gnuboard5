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

    $sms_messages = array();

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

        // SMS
        if(g5_sms_is_api_provider()) {
            $sms_contents = get_text($row['it_name']).' 상품이 재입고 되었습니다. '.$default['de_admin_company_name'];
            $receive_number = preg_replace("/[^0-9]/", "", $row['ss_hp']);	// 수신자번호
            $send_number = preg_replace("/[^0-9]/", "", $default['de_admin_company_tel']); // 발신자번호

            $sms_options = array(
                'alimtalk_event' => 'shop_restock',
                'alimtalk_vars' => array('상품명' => get_text($row['it_name']), '회사명' => $default['de_admin_company_name']),
            );

            if($receive_number)
                $sms_messages[] = array('recv' => $receive_number, 'send' => $send_number, 'cont' => $sms_contents, 'options' => $sms_options);
        }

        // SMS 전송으로 변경함
        // 같은 상품·번호의 중복 신청이 남아 있어도 한 번만 보내도록 미발송 신청을 함께 처리한다.
        $ss_it_id = sql_escape_string($row['it_id']);
        $ss_hp = sql_escape_string($row['ss_hp']);
        $sql = " update {$g5['g5_shop_item_stocksms_table']}
                    set ss_send = '1',
                        ss_send_time = '".G5_TIME_YMDHIS."'
                    where ss_id = '{$ss_id}'
                       or ( it_id = '{$ss_it_id}' and ss_hp = '{$ss_hp}' and ss_send = '0' ) ";
        sql_query($sql);
    }

    // SMS
    $sms_count = count($sms_messages);
    if($sms_count > 0) {
        if(g5_sms_is_api_provider()) {
            include_once(G5_LIB_PATH.'/sms.lib.php');

            for($s=0; $s<count($sms_messages); $s++) {
                g5_sms_send($sms_messages[$s]['recv'], $sms_messages[$s]['send'], $sms_messages[$s]['cont'], isset($sms_messages[$s]['options']) ? $sms_messages[$s]['options'] : array());
            }
        }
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

goto_url('./itemstocksms.php?'.$qstr);