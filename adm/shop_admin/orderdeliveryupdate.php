<?php
$sub_menu = '400400';
include_once('./_common.php');
include_once('./admin.shop.lib.php');
include_once(G5_LIB_PATH.'/mailer.lib.php');
include_once(G5_LIB_PATH.'/spreadsheet_upload.lib.php');

auth_check_menu($auth, $sub_menu, "w");

check_admin_token();

define("_ORDERMAIL_", true);

$sms_count = 0;
$sms_messages = array();

// 파일을 골랐지만 업로드에 실패한 경우(크기 초과 등)도 공통 검사가 원인을 알려 준다.
if(isset($_FILES['excelfile']['name']) && is_string($_FILES['excelfile']['name']) && $_FILES['excelfile']['name'] !== '') {
    // 확장자와 시그니처가 맞는 xls·xlsx만 형식별 리더로 읽는다. 주문번호~운송장번호(A~J)열만 읽는다.
    $spreadsheet = g5_spreadsheet_upload_open($_FILES['excelfile'], array('max_column' => 'J'));
    if ($spreadsheet['error'] !== '') {
        alert($spreadsheet['error']);
    }
    $sheet = $spreadsheet['sheet'];

    $num_rows = $spreadsheet['num_rows'];
    $highestColumn = $spreadsheet['max_column'];

    $fail_od_id = array();
    $total_count = 0;
    $fail_count = 0;
    $succ_count = 0;

    // $i 사용시 ordermail.inc.php의 $i 때문에 무한루프에 빠짐
    for ($k = 2; $k <= $num_rows; $k++) {
        $total_count++;

        $rowData = $sheet->rangeToArray('A' . $k . ':' . $highestColumn . $k,
                                            NULL,
                                            TRUE,
                                            FALSE);

        $od_id               = isset($rowData[0][0]) ? addslashes(trim($rowData[0][0])) : '';
        // 주문 목록의 배송 정보 수정(orderlistupdate.php)과 같은 정화를 적용하고 DB 컬럼 길이(255자)에 맞춘다.
        // order_update_delivery()가 SQL 이스케이프를 하고 에스크로 등록에도 그대로 넘기므로 addslashes()하지 않는다.
        $od_delivery_company = isset($rowData[0][8]) && is_scalar($rowData[0][8]) ? clean_xss_tags((string)$rowData[0][8], 1, 1, 255) : '';
        $od_invoice          = isset($rowData[0][9]) && is_scalar($rowData[0][9]) ? clean_xss_tags((string)$rowData[0][9], 1, 1, 255) : '';

        if(!$od_id || !$od_delivery_company || !$od_invoice) {
            $fail_count++;
            $fail_od_id[] = $od_id;
            continue;
        }

        // 주문정보
        $od = sql_fetch(" select * from {$g5['g5_shop_order_table']} where od_id = '$od_id' ");
        if (!$od) {
            $fail_count++;
            $fail_od_id[] = $od_id;
            continue;
        }

        if($od['od_status'] != '준비') {
            $fail_count++;
            $fail_od_id[] = $od_id;
            continue;
        }

        $delivery['invoice'] = $od_invoice;
        $delivery['invoice_time'] = G5_TIME_YMDHIS;
        $delivery['delivery_company'] = $od_delivery_company;

        // 주문정보 업데이트
        order_update_delivery($od_id, $od['mb_id'], '배송', $delivery);
        change_status($od_id, '준비', '배송');

        $succ_count++;
        
        $send_sms = isset($_POST['send_sms']) ? clean_xss_tags($_POST['send_sms'], 1, 1) : '';
        $od_send_mail = isset($_POST['od_send_mail']) ? clean_xss_tags($_POST['od_send_mail'], 1, 1) : '';
        $send_escrow = isset($_POST['send_escrow']) ? clean_xss_tags($_POST['send_escrow'], 1, 1) : '';

        // SMS
        if(g5_sms_is_api_provider() && $send_sms && $default['de_sms_use5']) {
            $sms_contents = conv_sms_contents($od_id, $default['de_sms_cont5']);
            $sms_options = array('alimtalk_event' => 'shop_delivery', 'alimtalk_vars' => conv_sms_alimtalk_vars($od_id));
            if($sms_contents) {
                $receive_number = preg_replace("/[^0-9]/", "", $od['od_hp']);	// 수신자번호
                $send_number = preg_replace("/[^0-9]/", "", $default['de_admin_company_tel']); // 발신자번호

                if($receive_number)
                    $sms_messages[] = array('recv' => $receive_number, 'send' => $send_number, 'cont' => $sms_contents, 'options' => $sms_options);
            }
        }

        // 메일
        if($config['cf_email_use'] && $od_send_mail)
            include './ordermail.inc.php';

        // 에스크로 배송
        if($send_escrow && $od['od_tno'] && $od['od_escrow']) {
            $escrow_tno  = $od['od_tno'];
            $escrow_numb = $od_invoice;
            $escrow_corp = $od_delivery_company;

            include(G5_SHOP_PATH.'/'.$od['od_pg'].'/escrow.register.php');
        }
    }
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

$g5['title'] = '엑셀 배송일괄처리 결과';
include_once(G5_PATH.'/head.sub.php');
?>

<div class="new_win">
    <h1><?php echo $g5['title']; ?></h1>

    <div class="local_desc01 local_desc">
        <p>배송일괄처리를 완료했습니다.</p>
    </div>

    <dl id="excelfile_result">
        <dt>총배송건수</dt>
        <dd><?php echo number_format($total_count); ?></dd>
        <dt class="result_done">완료건수</dt>
        <dd class="result_done"><?php echo number_format($succ_count); ?></dd>
        <dt class="result_fail">실패건수</dt>
        <dd class="result_fail"><?php echo number_format($fail_count); ?></dd>
        <?php if($fail_count > 0) { ?>
        <dt>실패주문코드</dt>
        <dd><?php echo get_text(stripslashes(implode(', ', $fail_od_id))); ?></dd>
        <?php } ?>
    </dl>

    <div class="btn_confirm01 btn_confirm">
        <button type="button" onclick="window.close();">창닫기</button>
    </div>

</div>

<?php
include_once(G5_PATH.'/tail.sub.php');