<?php
if (!defined("_GNUBOARD_")) exit; // 개별 페이지 접근 불가
if (!defined("_ORDERSMS_")) exit;

$receive_number = preg_replace("/[^0-9]/", "", $od_hp);	// 수신자번호 (받는사람 핸드폰번호 ... 여기서는 주문자님의 핸드폰번호임)
$send_number = preg_replace("/[^0-9]/", "", $default['de_admin_company_tel']); // 발신자번호

if ($config['cf_sms_use']) {
    $sms_messages = array();

    if ($od_sms_ipgum_check && $default['de_sms_use4'])
    {
        if ($od_bank_account && $od_receipt_price && $od_deposit_name)
        {
            $sms_contents = $default['de_sms_cont4'];
            $sms_contents = str_replace("{이름}", $od_name, $sms_contents);
            $sms_contents = str_replace("{입금액}", number_format($od_receipt_price), $sms_contents);
            $sms_contents = str_replace("{주문번호}", $od_id, $sms_contents);
            $sms_contents = str_replace("{회사명}", $default['de_admin_company_name'], $sms_contents);

            $sms_options = array(
                'alimtalk_event' => 'shop_deposit',
                'alimtalk_vars' => array('이름' => $od_name, '입금액' => number_format($od_receipt_price), '주문번호' => $od_id, '회사명' => $default['de_admin_company_name']),
            );

            if($receive_number)
                $sms_messages[] = array('recv' => $receive_number, 'send' => $send_number, 'cont' => $sms_contents, 'options' => $sms_options);
        }
    }

    if ($od_sms_baesong_check && $default['de_sms_use5'])
    {
        if ($od_delivery_company && $od_invoice)
        {
            $sms_contents = $default['de_sms_cont5'];
            $sms_contents = str_replace("{이름}", $od_name, $sms_contents);
            $sms_contents = str_replace("{택배회사}", $od_delivery_company, $sms_contents);
            $sms_contents = str_replace("{운송장번호}", $od_invoice, $sms_contents);
            $sms_contents = str_replace("{주문번호}", $od_id, $sms_contents);
            $sms_contents = str_replace("{회사명}", $default['de_admin_company_name'], $sms_contents);

            $sms_options = array(
                'alimtalk_event' => 'shop_delivery',
                'alimtalk_vars' => array('이름' => $od_name, '택배회사' => $od_delivery_company, '운송장번호' => $od_invoice, '주문번호' => $od_id, '회사명' => $default['de_admin_company_name']),
            );

            if($receive_number)
                $sms_messages[] = array('recv' => $receive_number, 'send' => $send_number, 'cont' => $sms_contents, 'options' => $sms_options);
        }
    }

    $sms_count = count($sms_messages);

    if($sms_count > 0) {
        if(g5_sms_is_api_provider()) {
            include_once(G5_LIB_PATH.'/sms.lib.php');

            for($s=0; $s<count($sms_messages); $s++) {
                g5_sms_send($sms_messages[$s]['recv'], $sms_messages[$s]['send'], $sms_messages[$s]['cont'], isset($sms_messages[$s]['options']) ? $sms_messages[$s]['options'] : array());
            }
        }
    }
}