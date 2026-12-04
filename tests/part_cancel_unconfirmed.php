<?php
// 실행: php tests/part_cancel_unconfirmed.php
// 부분취소 화면에서 결제대행사 응답을 받지 못했을 때, 실패가 아니라 "결과 확인 필요"로 안내하고 주문 이력에 남기는지 검사한다.
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__);
$total = 0; $fail = 0;
function check($ok, $label) { global $total, $fail; $total++; if ($ok) echo "PASS $label\n"; else { $fail++; echo "FAIL $label\n"; } }
function src($path) { global $root; return file_get_contents($root.'/'.$path); }

// 1) 공통 함수만 떼어 실행한다(DB·화면 대역).
define('_GNUBOARD_', true);
define('G5_TIME_YMDHIS', '2026-12-02 12:00:00');
$g5 = array('g5_shop_order_table' => 'g5_shop_order');
$member = array('mb_id' => 'admin');
$queries = array();
function sql_query($sql, $error = true) { global $queries; $queries[] = $sql; return true; }
function sql_real_escape_string($s) { return addslashes($s); }
class AlertStop extends Exception {}
function alert($msg = '', $url = '') { throw new AlertStop($msg); }

$lib = src('adm/shop_admin/admin.shop.lib.php');
check(preg_match('/function shop_pg_part_cancel_unconfirmed\(.*?\n\}\n/s', $lib, $m) === 1, '공통 함수 존재');
if (!empty($m[0])) {
    eval($m[0]);
    $msg = '';
    try {
        shop_pg_part_cancel_unconfirmed(array('od_id' => '2026120200000001', 'od_settle_case' => '신용카드'), 900, "curl 로 데이터를 받지 못했습니다.\n");
    } catch (AlertStop $e) {
        $msg = $e->getMessage();
    }
    check(count($queries) === 1 && strpos($queries[0], 'od_mod_history = concat(od_mod_history,') !== false
        && strpos($queries[0], "where od_id = '2026120200000001'") !== false, '주문 이력에 한 줄 추가');
    check(strpos($queries[0], 'PG 신용카드 부분취소 900원 결과 확인 필요(결제대행사 응답 없음): curl 로 데이터를 받지 못했습니다.') !== false, '이력 문구(금액·사유)');
    check(strpos($msg, '결과를 확인하지 못했습니다') !== false && strpos($msg, '다시 요청하지 마십시오') !== false
        && strpos($msg, '환불금액은 바꾸지 않았습니다') !== false, '안내 문구: 결과 확인 필요·재요청 금지·주문 미변경');
}

// 2) 각 결제대행사 모듈이 응답 없음(통신 실패)에서 공통 함수를 부른다.
$nice = src('shop/nicepay/orderpartcancel.inc.php');
check(strpos($nice, "shop_pg_part_cancel_unconfirmed(\$od, \$cancelAmt, \$pg_res_msg);") !== false
    && strpos($nice, "shop_pg_part_cancel_unconfirmed(") > strpos($nice, "\$pg_res_msg = 'curl 로 데이터를 받지 못했습니다.';"), '나이스페이 응답 없음');
$ini = src('shop/inicis/orderpartcancel.inc.php');
check(strpos($ini, "\$result['resultCode'] === 'COMMUNICATION_FAILED'") !== false && strpos($ini, 'shop_pg_part_cancel_unconfirmed(') !== false
    && strpos($ini, 'shop_pg_part_cancel_unconfirmed(') < strpos($ini, "alert(\$result['resultMsg'].' 코드 : '.\$result['resultCode']);"), 'KG이니시스 통신 실패(응답 없음·HTTP 오류)');
$lg = src('shop/lg/orderpartcancel.inc.php');
check(strpos($lg, "array('10001', '10002', '10003', '10004', '10005', '10007', '20001', '20002', '20003', '20004', '20101')") !== false
    && strpos($lg, 'shop_pg_part_cancel_unconfirmed(') < strrpos($lg, "alert('결제 부분취소 요청이 실패하였습니다."), 'LG XPay 연결 전 오류가 아니면 결과 확인 필요');
// 토스는 같은 요청이 한 번만 처리되는 키(Idempotency-Key)를 쓰고 결과 확인 문구를 이미 보여 준다.
check(strpos(src('shop/toss/orderpartcancel.inc.php'), "'Idempotency-Key: g5-part-'") !== false, '토스는 멱등 키로 재요청 이중 처리 방지');

echo 'TOTAL '.$total.' FAIL '.$fail."\n";
exit($fail ? 1 : 0);
