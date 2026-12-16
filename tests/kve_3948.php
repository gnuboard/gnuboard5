<?php
if (PHP_SAPI !== 'cli') exit;
// KVE-2026-3948: 포인트 차감이 회원 단위 잠금 안에서 중복·잔액을 확인하는지, 잔액이 모자라거나 잠금을
// 얻지 못하면 차감하지 않는지(적립은 잠금 실패에도 기록), 다운로드·글읽기·주문 포인트 차감이 이 함수를 쓰는지 확인한다.
// DB에 접근하지 않는다. lib/common.lib.php의 insert_point 계열 함수만 떼어 메모리 DB 모의 객체로 실행한다.
// 실제 동시 요청 재현은 설치본 검증에서 한다.
// php tests/kve_3948.php
error_reporting(E_ALL);
set_error_handler(function ($n, $s, $f, $l) { throw new Exception($s.' @'.$f.':'.$l); });

$root = dirname(dirname(__FILE__));
define('_GNUBOARD_', true);
define('G5_SERVER_TIME', time());
define('G5_TIME_YMD', date('Y-m-d'));
define('G5_TIME_YMDHIS', date('Y-m-d H:i:s'));

$fail = 0;
function check($ok, $msg) { global $fail; echo ($ok ? 'ok   ' : 'FAIL ').$msg."\n"; if (!$ok) $fail++; }

$lib = file_get_contents($root.'/lib/common.lib.php');
$code = '';
foreach (array('insert_point_if_enough', 'insert_point') as $fn) {
    if (!preg_match('/\n(?:\/\/[^\n]*\n)*function '.$fn.'\(.*?\n\}\n/s', $lib, $m)) { check(false, "lib/common.lib.php: $fn 정의"); continue; }
    $code .= $m[0];
}
if ($fail) exit(1);

// 메모리 DB: 회원 포인트 내역과 이름 잠금. 다른 세션이 쥔 잠금은 $other_locks로 흉내 낸다.
$g5 = array('member_table'=>'m', 'point_table'=>'p');
$config = array('cf_use_point'=>1, 'cf_point_term'=>0);
$is_admin = '';
$points = array(); $mb_point = array(); $locks = array(); $other_locks = array(); $trace = array();
function sql_fetch($sql)
{
    global $points, $locks, $other_locks, $trace;
    if (preg_match("/get_lock\('([^']+)'/", $sql, $m)) {
        $trace[] = 'lock';
        if (isset($other_locks[$m[1]])) return array('got_lock'=>0);
        $locks[$m[1]] = true; return array('got_lock'=>1);
    }
    if (preg_match("/select mb_id from m where mb_id = '([^']*)'/", $sql, $m)) return array('mb_id'=>$m[1] === 'ghost' ? '' : $m[1]);
    if (preg_match("/count\(\*\).*mb_id = '([^']*)'.*po_rel_table = '([^']*)'.*po_rel_id = '([^']*)'.*po_rel_action = '([^']*)'/s", $sql, $m)) {
        $trace[] = 'dup';
        $c = 0;
        foreach ($points as $p) if ($p['mb_id'] === $m[1] && $p['rel'] === $m[2].'|'.$m[3].'|'.$m[4]) $c++;
        return array('cnt'=>$c);
    }
    throw new Exception('unexpected sql_fetch: '.$sql);
}
function sql_query($sql)
{
    global $points, $mb_point, $locks, $trace;
    if (preg_match("/release_lock\('([^']+)'/", $sql, $m)) { $trace[] = 'unlock'; unset($locks[$m[1]]); return true; }
    if (preg_match("/insert into p\s+set mb_id = '([^']*)'.*po_point = '([^']*)'.*po_mb_point = '([^']*)'.*po_rel_table = '([^']*)',\s*po_rel_id = '([^']*)',\s*po_rel_action = '([^']*)'/s", $sql, $m)) {
        $trace[] = 'insert';
        $points[] = array('mb_id'=>$m[1], 'point'=>(int)$m[2], 'after'=>(int)$m[3], 'rel'=>$m[4].'|'.$m[5].'|'.$m[6]);
        return true;
    }
    if (preg_match("/update m set mb_point = '([^']*)' where mb_id = '([^']*)'/", $sql, $m)) { $trace[] = 'update'; $mb_point[$m[2]] = (int)$m[1]; return true; }
    throw new Exception('unexpected sql_query: '.$sql);
}
function get_point_sum($mb_id)
{
    global $points, $trace;
    $trace[] = 'sum';
    $s = 0; foreach ($points as $p) if ($p['mb_id'] === $mb_id) $s += $p['point'];
    return $s;
}
function insert_use_point($mb_id, $point) {}
eval($code);

function reset_db($balance) { global $points, $mb_point, $locks, $other_locks, $trace;
    $points = array(array('mb_id'=>'u1', 'point'=>$balance, 'after'=>$balance, 'rel'=>'||'));
    $mb_point = array('u1'=>$balance); $locks = array(); $other_locks = array(); $trace = array(); }

// 1. 잔액이 1회분일 때 서로 다른 글 다운로드: 첫 번째만 차감, 이후는 -2로 거부하고 잔액은 음수가 되지 않는다.
reset_db(100);
$r = array();
foreach (array(1, 2, 3, 4, 5, 6) as $wr_id) $r[] = insert_point_if_enough('u1', -100, "free $wr_id 파일 다운로드", 'free', $wr_id, '다운로드');
check($r === array(1, -2, -2, -2, -2, -2), '잔액 1회분: 서로 다른 글 6건 중 1건만 차감 ('.implode(',', $r).')');
check(get_point_sum('u1') === 0 && $mb_point['u1'] === 0, '잔액 음수 없음, mb_point = 내역 합계');
check(!$locks, '모든 경로에서 잠금 해제');

// 2. 잠금·중복·잔액 순서: 잠금을 먼저 얻고 그 안에서 중복과 잔액을 확인한 뒤 기록한다.
reset_db(300);
insert_point_if_enough('u1', -100, 'd', 'free', 7, '다운로드');
check($trace === array('lock', 'dup', 'sum', 'insert', 'update', 'unlock'), '잠금 안에서 중복 확인·잔액 조회·기록 ('.implode(',', $trace).')');
check(insert_point_if_enough('u1', -100, 'd', 'free', 7, '다운로드') === -1, '같은 글 재다운로드: 중복으로 차감 안 함');
check(get_point_sum('u1') === 200, '재다운로드 후 잔액 그대로');

// 3. 다른 세션이 회원 잠금을 쥐고 있으면 잔액 확인 차감은 진행하지 않는다.
reset_db(300);
$other_locks['g5pt_m_'.md5('u1')] = true;
check(insert_point_if_enough('u1', -100, 'd', 'free', 8, '다운로드') === -2 && get_point_sum('u1') === 300, '잠금 실패: 차감하지 않고 거부');
// 적립(글읽기·다운로드 포인트 양수)은 잔액과 무관하므로 잠금을 얻지 못해도 막지 않고 기존처럼 기록한다.
check(insert_point_if_enough('u1', 10, 'r', 'free', 9, '읽기') === 1 && get_point_sum('u1') === 310, '잠금 실패: 적립은 거부하지 않고 기록');
check(insert_point_if_enough('u1', 10, 'r', 'free', 9, '읽기') === -1 && get_point_sum('u1') === 310, '잠금 실패: 같은 글 재적립은 중복으로 건너뜀');
// 회원 단위 잠금이어서 다른 글이라도 같은 잠금을 쓴다.
check(strpos($code, "'g5pt_m_' . md5(\$mb_id)") !== false, '잠금 이름이 회원 단위(g5pt_m_+md5(mb_id))');

// 4. 기존 insert_point는 음수 잔액을 허용한다(관리자 회수·글 삭제 회수 등).
reset_db(50);
check(insert_point('u1', -100, '관리자 회수') === 1 && get_point_sum('u1') === -50 && $mb_point['u1'] === -50, 'insert_point: 음수 잔액 허용(기존 동작)');
check(insert_point_if_enough('u1', 100, '적립') === 1 && get_point_sum('u1') === 50, 'insert_point_if_enough: 적립은 잔액과 무관');
check(insert_point('ghost', -10, 'x') === 0 && insert_point('u1', 0, 'x') === 0, '없는 회원·0 포인트는 처리 안 함');
$config['cf_use_point'] = 0;
check(insert_point_if_enough('u1', -10, 'x') === 0, '포인트 미사용 설정에서는 처리 안 함');
$config['cf_use_point'] = 1;

// 5. 호출부
$dl = file_get_contents($root.'/bbs/download.php');
check(preg_match('/insert_point_if_enough\(\$member\[\'mb_id\'\], \$board\[\'bo_download_point\'\].*?=== -2\) \{\s*\$now_point.*?alert\(/s', $dl) === 1, 'bbs/download.php: 잔액 재확인 차감, 부족하면 거부');
$bd = file_get_contents($root.'/bbs/board.php');
check(preg_match('/insert_point_if_enough\(\$member\[\'mb_id\'\], \$board\[\'bo_read_point\'\].*?=== -2\) \{\s*\$now_point.*?alert\(/s', $bd) === 1, 'bbs/board.php: 글읽기 잔액 재확인 차감, 부족하면 거부');
foreach (array('shop/orderformupdate.php', 'mobile/shop/orderformupdate.php') as $f) {
    $s = file_get_contents($root.'/'.$f);
    check(strpos($s, 'insert_point_if_enough($member[\'mb_id\'], (-1) * $od_receipt_point') !== false
        && strpos($s, '$current_point = (int) get_point_sum') === false, "$f: 주문 포인트도 같은 회원 잠금으로 차감");
}

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
