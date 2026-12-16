<?php
/**
 * PG 결제 취소 공통 처리
 *
 * 이 파일을 include 하기 전에 $cancel_msg 변수를 설정해야 합니다.
 * 필요 변수: $tno, $od_pg, $pg_price, $amount, $cancel_msg
 */
// 직접 호출만 막는다. 이전의 G5_IS_SHOP은 어디에서도 정의되지 않아 include하면 항상 종료되었다.
if (!defined('_GNUBOARD_')) exit;

// 이번 요청의 PG 승인으로 받은 거래번호가 있을 때만 자동취소한다. (KVE-2026-3784)
// $od_tno는 주문 처리에서 초기화한 뒤 승인 분기에서만 $tno로 채우므로 요청값으로 정할 수 없다.
if (!isset($tno, $od_tno) || !is_scalar($tno) || (string)$tno === '' || (string)$od_tno !== (string)$tno) {
    return;
}

// 취소 대상 주문은 서버 세션의 주문번호만 쓴다. 요청으로 넣은 od[]·pp[]는 버린다.
$od = array('od_id' => (string)get_session('ss_order_id'));
$pp = array();
if (!defined('G5_SHOP_PG_AUTO_CANCEL')) define('G5_SHOP_PG_AUTO_CANCEL', true);

switch($od_pg) {
    case 'lg':
        include G5_SHOP_PATH.'/lg/xpay_cancel.php';
        break;
    case 'toss':
        include G5_SHOP_PATH.'/toss/toss_cancel.php';
        break;
    case 'inicis':
        include G5_SHOP_PATH.'/inicis/inipay_cancel.php';
        break;
    case 'nicepay':
        // 승인 금액 전액 취소. 부분취소·환불계좌는 요청값을 쓰지 않는다.
        $od_id = (string)get_session('ss_order_id');
        $cancelAmt = (int)$pg_price;
        $partialCancelCode = 0;
        $nicepay_refund_acct_no = $nicepay_refund_bank_cd = $nicepay_refund_acct_nm = '';
        include G5_SHOP_PATH.'/nicepay/cancel_process.php';
        break;
    case 'KAKAOPAY':
        $pg_res_cd = 'SIRK_RETIRED';
        $pg_res_msg = 'SIRK 전용 카카오페이는 이니시스 상점관리자에서 취소해 주십시오.';
        break;
    default:
        include G5_SHOP_PATH.'/kcp/pp_ax_hub_cancel.php';
        break;
}
