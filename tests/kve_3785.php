<?php
if (PHP_SAPI !== 'cli') exit;
// KVE-2026-3785: PC KCP 결제 처리(shop/kcp/pp_ax_hub.php)가 주문 요청의 req_tx=mod·mod_escrow로
// 상점 명의 취소·에스크로 상태변경 전문을 보내지 않는지, 고객 주문취소는 DB 거래번호로만 취소하는지 확인한다.
// 실제 KCP·DB에 접근하지 않는다. KCP 라이브러리는 임시 디렉터리의 기록용 모의 객체로 바꿔 실행한다.
// php tests/kve_3785.php
error_reporting(E_ALL);
set_error_handler(function ($n, $s, $f, $l) { throw new Exception($s.' @'.$f.':'.$l); });

$root = dirname(dirname(__FILE__));
$dir = sys_get_temp_dir().'/g5-kve3785-'.uniqid();
mkdir($dir.'/shop/kcp', 0700, true);
mkdir($dir.'/lib', 0700, true);

define('_GNUBOARD_', true);
define('G5_SHOP_PATH', $dir.'/shop');
define('G5_LIB_PATH', $dir.'/lib');
define('G5_SHOP_URL', 'https://example.test/shop');

$fail = 0;
function check($ok, $msg) { global $fail; echo ($ok ? 'ok   ' : 'FAIL ').$msg."\n"; if (!$ok) $fail++; }
function alert($msg) { throw new Exception('alert: '.$msg); }

copy($root.'/shop/kcp/pp_ax_hub.php', $dir.'/shop/kcp/pp_ax_hub.php');
copy($root.'/lib/kcp_rest.lib.php', $dir.'/lib/kcp_rest.lib.php');
file_put_contents($dir.'/shop/settle_kcp.inc.php', '<?php
$g_conf_home_dir = $g_conf_gw_url = $g_conf_gw_port = $g_conf_key_dir = $g_conf_log_dir = "";
$g_conf_site_cd = "T0000"; $g_conf_site_key = "k"; $g_conf_log_level = 3; $trace_no = "";');
// KCP 전문을 보내지 않고 설정 값만 기록한다.
file_put_contents($dir.'/shop/kcp/pp_ax_hub_lib.php', '<?php
if (!class_exists("C_PP_CLI_T", false)) {
class C_PP_CLI_T {
    public $m_res_cd = ""; public $m_res_msg = ""; public $modx = array(); public $encx = false;
    function mf_clear() { $this->modx = array(); }
    function mf_set_ordr_data($n, $v) {}
    function mf_set_modx_data($n, $v) { $this->modx[$n] = $v; }
    function mf_set_encx_data($a, $b) { $this->encx = true; }
    function mf_do_tx($trace_no, $home, $site_cd, $site_key, $tran_cd) {
        $GLOBALS["kcp_tx"][] = array("tran_cd"=>$tran_cd, "modx"=>$this->modx, "encx"=>$this->encx);
        $this->m_res_cd = "0000";
    }
    function mf_get_res_data($n) { return ""; }
}
}');
file_put_contents($dir.'/lib/shop_pg_approval.lib.php', '<?php
function shop_pg_approval_card_fields($pg) { return array(); }
function shop_pg_approval_log($pg, $od, $tno, $amount, $res, $card) { $GLOBALS["approval_log"][] = $tno; }');

$default = array('de_kcp_payment_api' => 'legacy');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

// common.php의 extract처럼 요청값을 전역 변수로도 넣어 둔 상태에서 실행한다.
function run_hub($post, $vars = array())
{
    global $dir, $default;
    $GLOBALS['kcp_tx'] = array(); $GLOBALS['approval_log'] = array();
    $_POST = $post;
    extract($post);
    extract($vars);
    // 실제 요청에서는 settle_kcp.inc.php가 한 번 실행되어 설정 변수가 있다(주문취소는 include 전에 미리 읽음).
    include $dir.'/shop/settle_kcp.inc.php';
    $od_settle_case = '신용카드';
    $order_price = 1000;
    $error = '';
    try { include $dir.'/shop/kcp/pp_ax_hub.php'; } catch (Exception $e) { $error = $e->getMessage(); }
    return $error;
}

$victim = '26121500000001';

// 1. 주문·개인결제 승인 흐름: pay가 아니면 KCP 전문 없이 거부한다.
$cases = array(
    'req_tx=mod(STSC 취소)' => array('req_tx'=>'mod', 'tno'=>$victim, 'mod_type'=>'STSC'),
    'req_tx=mod_escrow(STE1 배송등록)' => array('req_tx'=>'mod_escrow', 'tno'=>$victim, 'mod_type'=>'STE1', 'deli_numb'=>'1'),
    'req_tx 빈 값(에스크로 대입 분기)' => array('req_tx'=>'', 'tno'=>$victim, 'mod_type'=>'STE2', 'vcnt_yn'=>'Y', 'refund_account'=>'1'),
    'req_tx 누락' => array('tno'=>$victim, 'mod_type'=>'STSC'),
    'req_tx 배열' => array('req_tx'=>array('pay'), 'tno'=>$victim),
    'req_tx=PAY(대소문자)' => array('req_tx'=>'PAY', 'tno'=>$victim),
);
foreach ($cases as $name => $post) {
    $err = run_hub($post);
    check(!$GLOBALS['kcp_tx'] && strpos($err, 'alert:') === 0, "승인 흐름 $name: KCP 전문 없이 거부");
}

// 2. 요청으로 $kcp_mod_request를 넣어도 취소 경로로 들어가지 않는다.
$err = run_hub(array('req_tx'=>'mod', 'tno'=>$victim, 'mod_type'=>'STSC',
    'kcp_mod_request'=>array('req_tx'=>'mod', 'tno'=>$victim, 'mod_type'=>'STSC')));
check(!$GLOBALS['kcp_tx'] && $err !== '', '요청값 kcp_mod_request로 취소 경로 진입 불가');

// 3. 정상 승인(pay): 승인 전문(암호화 데이터)만 보내고 원거래 변경 값은 넣지 않는다.
$err = run_hub(array('req_tx'=>'pay', 'tran_cd'=>'00100000', 'tno'=>$victim, 'mod_type'=>'STSC',
    'use_pay_method'=>'100000000000', 'enc_data'=>'e', 'enc_info'=>'i', 'good_mny'=>'1000'));
$tx = $GLOBALS['kcp_tx'];
check($err === '' && count($tx) === 1 && $tx[0]['tran_cd'] === '00100000' && $tx[0]['encx'] && !$tx[0]['modx'],
    '정상 승인 pay: 승인 전문만 전송' . ($err !== '' ? " ($err)" : ''));

// 4. 고객 주문취소 경로: 호출부가 정한 DB 거래번호·변경 종류만 쓰고 요청값은 무시한다.
define('G5_KCP_LEGACY_MOD_REQUEST', true);
$db_tno = '26121599999999';
$evil = array('req_tx'=>'pay', 'tno'=>$victim, 'mod_type'=>'STE1', 'deli_numb'=>'9', 'vcnt_yn'=>'Y',
    'refund_account'=>'110000000000', 'refund_nm'=>'x', 'bank_code'=>'88', 'amount'=>'1000');

$err = run_hub($evil, array('kcp_mod_request'=>array('req_tx'=>'mod', 'tno'=>$db_tno, 'mod_type'=>'STSC', 'mod_desc'=>'d')));
$tx = $GLOBALS['kcp_tx'];
check($err === '' && count($tx) === 1 && $tx[0]['tran_cd'] === '00200000' && $tx[0]['modx']['tno'] === $db_tno
    && $tx[0]['modx']['mod_type'] === 'STSC' && !$tx[0]['encx'], '주문취소 mod: DB 거래번호로 취소 전문' . ($err !== '' ? " ($err)" : ''));
check(!$GLOBALS['approval_log'], '주문취소 mod: 승인 기록을 남기지 않음');

$err = run_hub($evil, array('vcnt_yn'=>'Y', 'kcp_mod_request'=>array('req_tx'=>'mod_escrow', 'tno'=>$db_tno, 'mod_type'=>'STE2', 'mod_desc'=>'d')));
$tx = $GLOBALS['kcp_tx'];
check($err === '' && count($tx) === 1 && $tx[0]['modx']['tno'] === $db_tno && $tx[0]['modx']['mod_type'] === 'STE2'
    && !isset($tx[0]['modx']['refund_account']) && !isset($tx[0]['modx']['deli_numb']),
    '에스크로 주문취소 STE2: 요청값 환불계좌·운송장 미반영' . ($err !== '' ? " ($err)" : ''));

foreach (array('pay 요청' => array('req_tx'=>'pay', 'tno'=>$db_tno), '거래번호 없음' => array('req_tx'=>'mod', 'tno'=>''),
    '요청 없음' => null) as $name => $req) {
    $err = run_hub($evil, $req === null ? array() : array('kcp_mod_request'=>$req));
    check(!$GLOBALS['kcp_tx'] && strpos($err, 'alert:') === 0, "취소 경로 $name: 거부");
}

// 5. 정적 확인
$hub = file_get_contents($root.'/shop/kcp/pp_ax_hub.php');
check(!preg_match('/if\s*\(\s*\$req_tx\s*=\s*"/', $hub), 'pp_ax_hub.php: req_tx 비교 대신 대입 없음');
$cancel = file_get_contents($root.'/shop/orderinquirycancel.php');
check(!preg_match('/\$_POST\[\'(req_tx|tno|mod_type|mod_desc)\'\]\s*=/', $cancel), 'orderinquirycancel.php: $_POST 덮어쓰기 없음');
check(preg_match('/define\(\'G5_KCP_LEGACY_MOD_REQUEST\'.*\n\s*include G5_SHOP_PATH\.\'\/kcp\/pp_ax_hub\.php\'/', $cancel) === 1
    && strpos($cancel, "'tno' => (string)\$od['od_tno']") !== false, 'orderinquirycancel.php: DB 거래번호로 취소 요청 구성');
foreach (array('shop/orderformupdate.php', 'shop/personalpayformupdate.php', 'mobile/shop/orderformupdate.php', 'mobile/shop/personalpayformupdate.php') as $f) {
    check(strpos(file_get_contents($root.'/'.$f), 'G5_KCP_LEGACY_MOD_REQUEST') === false, "$f: 취소 경로 상수 미사용");
}

array_map('unlink', array_merge(glob($dir.'/shop/kcp/*'), glob($dir.'/shop/*.php'), glob($dir.'/lib/*')));
rmdir($dir.'/shop/kcp'); rmdir($dir.'/shop'); rmdir($dir.'/lib'); rmdir($dir);
echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
