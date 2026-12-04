<?php
if (!defined("_GNUBOARD_")) exit; // 개별 페이지 접근 불가

if($od['od_pg'] != 'inicis') return;

include_once(G5_SHOP_PATH.'/settle_inicis.inc.php');

$vat_mny       = round((int)$tax_mny / 1.1);

$currency      = 'WON';
$oldtid        = $od['od_tno'];
$price         = (int)$tax_mny + (int)$free_mny;                                            // 취소요청 금액
$confirm_price = (int)$od['od_receipt_price'] - (int)$od['od_refund_price'] - $price;       // 부분취소 후 남은금액
$buyeremail    = $od['od_email'];
$tax           = (int)$tax_mny - $vat_mny;                                                  // 부가세
$taxfree       = (int)$free_mny;                                                            // 비과세

$args = array(
    'paymethod' => get_type_inicis_paymethod($od['od_settle_case']),
    'tid' => $od['od_tno'],
    'audit_oid' => $od['od_id'],
    'audit_source' => 'admin',
    'msg' => $od['od_id'].' '.$mod_memo,
    'price' => $price,
    'confirmPrice' => $confirm_price,
    'tax' => $tax,
    'taxFree' => $taxfree
);

$response = inicis_tid_cancel($args, true);     // KG 이니시스 부분취소일 경우 inicis_tid_cancel 함수 2번째 인자값을 true로
$result = json_decode($response, true);

 if(isset($result['resultCode']) && $result['resultCode'] == '00') {
     // 환불금액기록
    $re_price = (int) $result['prtcPrice'];

    $sql = " update {$g5['g5_shop_order_table']}
                set od_refund_price = od_refund_price + '$re_price',
                    od_shop_memo = concat(od_shop_memo, \"$mod_memo\")
                where od_id = '{$od['od_id']}'
                  and od_tno = '{$od['od_tno']}' ";
    sql_query($sql);

    // 미수금 등의 정보 업데이트
    $info = get_order_info($od_id);

    $sql = " update {$g5['g5_shop_order_table']}
                set od_misu     = '{$info['od_misu']}',
                    od_tax_mny  = '{$info['od_tax_mny']}',
                    od_vat_mny  = '{$info['od_vat_mny']}',
                    od_free_mny = '{$info['od_free_mny']}'
                where od_id = '$od_id' ";
    sql_query($sql);
 } else {
     // 응답을 받지 못했으면(통신 실패) KG이니시스가 이미 처리했을 수 있다. 다시 요청하지 않도록 안내한다.
     if ((!isset($result['resultCode']) || $result['resultCode'] === 'COMMUNICATION_FAILED') && function_exists('shop_pg_part_cancel_unconfirmed'))
         shop_pg_part_cancel_unconfirmed($od, (int) $tax_mny + (int) $free_mny, isset($result['resultMsg']) ? $result['resultMsg'] : 'curl 오류');
     if (isset($result['resultCode'])){
         alert($result['resultMsg'].' 코드 : '.$result['resultCode']);
     } else {
         alert('curl 오류로 부분환불에 실패했습니다.');
     }
 }
