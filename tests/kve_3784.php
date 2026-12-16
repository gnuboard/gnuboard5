<?php
if (PHP_SAPI !== 'cli') exit;
// KVE-2026-3784: 무통장 주문 요청의 tno·pg_price·od[od_id]로 PG 자동취소가 실행되지 않는지 확인한다.
// 실제 PG·DB에 접근하지 않는다. 취소 파일은 임시 디렉터리의 기록용 사본으로 바꿔 실행한다.
// php tests/kve_3784.php
error_reporting(E_ALL);
set_error_handler(function ($n, $s, $f, $l) { throw new Exception($s.' @'.$f.':'.$l); });

$root = dirname(dirname(__FILE__));
$dir = sys_get_temp_dir().'/g5-kve3784-'.uniqid();
mkdir($dir.'/toss', 0700, true);
mkdir($dir.'/inicis', 0700, true);
mkdir($dir.'/nicepay', 0700, true);
mkdir($dir.'/kcp', 0700, true);
mkdir($dir.'/lg', 0700, true);

define('_GNUBOARD_', true);
define('G5_SHOP_PATH', $dir);

$fail = 0;
function check($ok, $msg) { global $fail; echo ($ok ? 'ok   ' : 'FAIL ').$msg."\n"; if (!$ok) $fail++; }

$session = array('ss_order_id' => '2026121500000001');
function get_session($k) { return isset($GLOBALS['session'][$k]) ? $GLOBALS['session'][$k] : ''; }
function alert($msg) { throw new Exception('alert: '.$msg); }
function shop_order_access_fail() { throw new Exception('access denied'); }

// 기록용 취소 파일. 취소 파일이 실제로 받는 값을 남긴다.
$recorder = '<?php $GLOBALS["cancel_log"][] = array("pg"=>basename(dirname(__FILE__)), "tno"=>$tno, "od"=>isset($od)?$od:null, "pp"=>isset($pp)?$pp:null, "od_id"=>isset($od_id)?$od_id:null, "amt"=>isset($cancelAmt)?$cancelAmt:null, "partial"=>isset($partialCancelCode)?$partialCancelCode:null, "refund"=>isset($nicepay_refund_acct_no)?$nicepay_refund_acct_no:null);';
foreach (array('inicis/inipay_cancel.php', 'nicepay/cancel_process.php', 'kcp/pp_ax_hub_cancel.php', 'lg/xpay_cancel.php') as $f)
    file_put_contents($dir.'/'.$f, $recorder);

// 토스는 실제 toss_cancel.php를 쓰고 API 클래스만 모의로 둔다.
copy($root.'/shop/toss/toss_cancel.php', $dir.'/toss/toss_cancel.php');
file_put_contents($dir.'/toss/toss.inc.php', '<?php
class TossPayments {
    public $headers = array(); public $responseData = array(); public $cancelData = array();
    function __construct($a, $b, $c) {}
    function setPaymentHeader() {}
    function getPaymentByOrderId($id) {
        $GLOBALS["toss_lookup"][] = $id;
        $this->responseData = array("orderId"=>$id, "paymentKey"=>"pk_".$id, "status"=>"DONE");
        return true;
    }
    function setCancelData($d) { $this->cancelData = $d; }
    function cancelPayment() { $GLOBALS["toss_cancel"][] = $this->cancelData["paymentKey"]; return true; }
}');
$config = array('cf_toss_client_key'=>'c', 'cf_toss_secret_key'=>'s', 'cf_lg_mid'=>'m');

function run_cancel_pg($vars)
{
    global $root, $config;
    $GLOBALS['cancel_log'] = array(); $GLOBALS['toss_lookup'] = array(); $GLOBALS['toss_cancel'] = array();
    extract($vars);
    $cancel_msg = '결제금액 불일치';
    $error = '';
    try { include $root.'/shop/cancel_pg.inc.php'; } catch (Exception $e) { $error = $e->getMessage(); }
    return $error;
}

// 1. 무통장: 주문 처리 초기화 뒤 tno가 빈 값이면 아무 취소도 하지 않는다.
foreach (array('toss', 'nicepay', 'inicis', 'kcp', 'lg') as $pg) {
    run_cancel_pg(array('od_pg'=>$pg, 'tno'=>'', 'od_tno'=>'', 'pg_price'=>''));
    check(!$GLOBALS['cancel_log'] && !$GLOBALS['toss_lookup'], "$pg: 승인 없음(tno 빈 값)이면 취소 파일을 실행하지 않음");
}

// 2. 초기화가 빠진 경로를 가정: 요청값 tno가 남아 있어도 승인 거래번호(od_tno)와 다르면 실행하지 않는다.
foreach (array('toss', 'nicepay', 'inicis') as $pg) {
    run_cancel_pg(array('od_pg'=>$pg, 'tno'=>'1', 'od_tno'=>'', 'pg_price'=>'1', 'od'=>array('od_id'=>'2026121009301577')));
    check(!$GLOBALS['cancel_log'] && !$GLOBALS['toss_lookup'], "$pg: 요청값 tno(승인 기록 없음)로는 취소하지 않음");
}
run_cancel_pg(array('od_pg'=>'toss', 'tno'=>array('x'), 'od_tno'=>'', 'pg_price'=>'1'));
check(!$GLOBALS['toss_lookup'], 'toss: 배열 tno는 거부');

// 3. 정상 자동취소(승인 후 금액 불일치·DB 실패): 세션 주문번호와 승인 거래만 취소한다.
$err = run_cancel_pg(array('od_pg'=>'toss', 'tno'=>'pk_2026121500000001', 'od_tno'=>'pk_2026121500000001', 'pg_price'=>10000,
    'od'=>array('od_id'=>'2026121009301577')));
check($err === '' && $GLOBALS['toss_lookup'] === array('2026121500000001') && $GLOBALS['toss_cancel'] === array('pk_2026121500000001'),
    'toss: 요청값 od[od_id]를 버리고 세션 주문의 승인 결제만 취소');

// 4. 세션 주문의 결제가 이번 승인 paymentKey와 다르면 취소하지 않는다.
$err = run_cancel_pg(array('od_pg'=>'toss', 'tno'=>'pk_other', 'od_tno'=>'pk_other', 'pg_price'=>10000));
check($err === 'access denied' && !$GLOBALS['toss_cancel'], 'toss: 조회 결제의 paymentKey가 승인 값과 다르면 취소하지 않음');

// 5. 나이스페이: 승인 TID·금액으로 전액 취소하고 부분취소·환불계좌·주문번호 요청값을 버린다.
run_cancel_pg(array('od_pg'=>'nicepay', 'tno'=>'nicepay00m0101', 'od_tno'=>'nicepay00m0101', 'pg_price'=>10000,
    'partialCancelCode'=>1, 'nicepay_refund_acct_no'=>'123', 'od_id'=>'2026121009301577', 'od'=>array('od_settle_case'=>'가상계좌')));
$log = $GLOBALS['cancel_log'];
check(count($log) === 1 && $log[0]['tno'] === 'nicepay00m0101' && $log[0]['amt'] === 10000 && $log[0]['partial'] === 0
    && $log[0]['refund'] === '' && $log[0]['od_id'] === '2026121500000001' && !isset($log[0]['od']['od_settle_case']),
    'nicepay: 승인 TID 전액 취소, 요청값 부분취소·환불계좌·주문번호·od[] 무시');

// 6. 주문 처리 파일: 결제수단 분기 전에 PG 결과 변수를 초기화하고, PC 무통장 분기도 초기화한다.
foreach (array('shop/orderformupdate.php', 'mobile/shop/orderformupdate.php') as $f) {
    $src = file_get_contents($root.'/'.$f);
    $init = strpos($src, "\$tno = \$pg_price = \$app_no = \$od_app_no = \$od_receipt_time = '';");
    $pp = strpos($src, '$od = $pp = array();');
    $branch = strpos($src, 'if ($od_settle_case == "무통장")');
    $cancel = strpos($src, "include G5_SHOP_PATH.'/cancel_pg.inc.php';");
    check($init !== false && $pp !== false && $branch !== false && $init < $branch && $pp < $branch && $branch < $cancel,
        "$f: 결제수단 분기 전에 tno·pg_price·od·pp 초기화");
}
$src = file_get_contents($root.'/shop/orderformupdate.php');
check((bool)preg_match('/if \(\$od_settle_case == "무통장"\)\r?\n\{.*?\$tno = \$od_app_no = \'\';\r?\n\}\r?\nelse if/s', $src),
    'shop/orderformupdate.php: 무통장 분기에서 tno 초기화');

// 7. 이니시스 PRO 망취소: 이번 요청 승인 TID와 같은 PRO 기록일 때만.
$src = file_get_contents($root.'/shop/inicis/inipay_cancel.php');
check(strpos($src, '$pro_tid !== \'\' && $pro_tid === $pro_cancel_tno') !== false, 'inicis: PRO 망취소는 승인 TID 일치 시에만');

// 하위 PHP 호환: 수정 파일에 PHP 7.0 이후 구문을 쓰지 않는다(간이 토큰 검사).
foreach (array('shop/cancel_pg.inc.php', 'shop/toss/toss_cancel.php', 'shop/inicis/inipay_cancel.php', 'shop/orderformupdate.php', 'mobile/shop/orderformupdate.php') as $f) {
    $bad = array();
    foreach (token_get_all(file_get_contents($root.'/'.$f)) as $t) {
        if (is_array($t) && in_array($t[0], array(T_COALESCE_EQUAL, T_FN, T_MATCH, T_NULLSAFE_OBJECT_OPERATOR, T_READONLY, T_ENUM), true)) $bad[] = token_name($t[0]);
    }
    check(!$bad, "$f: PHP 7.0 이후 구문 없음".($bad ? ' ('.implode(',', array_unique($bad)).')' : ''));
}

array_map('unlink', array_merge(glob($dir.'/*/*'), glob($dir.'/*.*')));
foreach (glob($dir.'/*', GLOB_ONLYDIR) as $d) rmdir($d);
rmdir($dir);

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
