<?php
// 관리자 미완료주문 복구·내역의 배송쿠폰 할인 회귀 검사(DB 없음).
// 배송쿠폰 계산이 정의되지 않은 $send_cost 를 써서 할인이 0원이 되던 문제(2026-12-02 확인)를 막는다.
$root = dirname(__DIR__);
$total = $fail = 0;
function check($ok, $name) { global $total, $fail; $total++; if (!$ok) $fail++; echo ($ok ? 'PASS ' : 'FAIL ').$name."\n"; }
function is_used_coupon($mb_id, $cp_id) { return $GLOBALS['used']; }
function sql_fetch($sql) { return $GLOBALS['coupon']; }

foreach (array('adm/shop_admin/inorderformupdate.php', 'adm/shop_admin/inorderform.php') as $path) {
    $src = file_get_contents($root.'/'.$path);
    check(!preg_match('/\$send_cost\b/', $src), $path.': 정의되지 않은 $send_cost 를 쓰지 않음');
    $a = strpos($src, '$tot_sc_cp_price = 0;');
    $b = strpos($src, '// 추가배송비', $a);
    check($a !== false && $b !== false, $path.': 배송쿠폰 계산 구간');
    $block = substr($src, $a, $b - $a);
    // 배송비 3,000원, 주문금액 10,000원인 회원 미완료 주문
    $cases = array(
        array('정액 1,000원', array('cp_type' => 0, 'cp_price' => 1000, 'cp_maximum' => 0, 'cp_minimum' => 0), false, 1000),
        array('정률 50%', array('cp_type' => 1, 'cp_price' => 50, 'cp_trunc' => 10, 'cp_maximum' => 0, 'cp_minimum' => 0), false, 1500),
        array('정액이 배송비보다 큼', array('cp_type' => 0, 'cp_price' => 5000, 'cp_maximum' => 0, 'cp_minimum' => 0), false, 3000),
        array('정률 최대 할인', array('cp_type' => 1, 'cp_price' => 50, 'cp_trunc' => 10, 'cp_maximum' => 700, 'cp_minimum' => 0), false, 700),
        array('최소 주문금액 미달', array('cp_type' => 0, 'cp_price' => 1000, 'cp_maximum' => 0, 'cp_minimum' => 20000), false, 0),
        array('이미 사용한 쿠폰', array('cp_type' => 0, 'cp_price' => 1000, 'cp_maximum' => 0, 'cp_minimum' => 0), true, 0),
    );
    foreach ($cases as $case) {
        list($name, $coupon, $used, $expected) = $case;
        $GLOBALS['coupon'] = $coupon + array('cp_id' => 'SC1', 'cp_trunc' => 1);
        $GLOBALS['used'] = $used;
        $g5 = array('g5_shop_coupon_table' => 'coupon');
        $od = array('mb_id' => 'member', 'cart_id' => '1');
        $data_sc_cp_id = 'SC1';
        $od_send_cost = 3000;
        $tot_od_price = 10000;
        $tot_sc_cp_price = null;
        eval($block);
        check((int) $tot_sc_cp_price === $expected, $path.': '.$name.' → 배송쿠폰 할인 '.$expected.'원 (계산 '.(int) $tot_sc_cp_price.'원)');
    }
}
echo 'TOTAL '.$total.' FAIL '.$fail."\n";
exit($fail ? 1 : 0);
