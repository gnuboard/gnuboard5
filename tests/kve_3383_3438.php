<?php
// KVE-2026-3383(이동 주소 제어문자) · KVE-2026-3438(게시판·상품문의 검색 컬럼·비밀글) 회귀 검사. DB와 네트워크를 쓰지 않는다.
// 실행: php8.4 tests/kve_3383_3438.php [검사할 코드 루트, 기본은 이 저장소]
// 대상 코드에서 함수를 꺼내 실행하고, 처리기는 소스 구조를 확인한다. 수정 전 코드를 루트로 주면 실패한다.
if (PHP_SAPI !== 'cli') exit(1);
$root = isset($argv[1]) ? rtrim($argv[1], '/') : dirname(__DIR__);

$passed = 0; $failed = 0;
function check($ok, $label, $detail = null) {
    global $passed, $failed;
    if ($ok) { $passed++; echo "PASS $label\n"; }
    else { $failed++; echo "FAIL $label".($detail !== null ? ' -- '.substr(json_encode($detail, JSON_UNESCAPED_UNICODE), 0, 400) : '')."\n"; }
}
function src($p) { global $root; return is_file($root.'/'.$p) ? file_get_contents($root.'/'.$p) : ''; }
function load_function($file, $name) {
    if (function_exists($name)) return true;
    if (!preg_match('/^function '.preg_quote($name, '/').'\s*\(.*?^\}/ms', src($file), $m)) return false;
    eval($m[0]);
    return function_exists($name);
}

// ---------------- 대역 ----------------
class G5TestRejected extends Exception {}
function alert($msg) { throw new G5TestRejected((string) $msg); }
$GLOBALS['hooks'] = array();
function run_replace($tag, $value) {
    // check_url_host()는 타 도메인 판정이 참이면 안내를 출력하고 끝내므로, 그 직전 훅에서 거부로 바꾼다.
    if ($tag === 'check_same_url_host' && $value) throw new G5TestRejected('url에 타 도메인을 지정할 수 없습니다.');
    if (isset($GLOBALS['hooks'][$tag])) return $GLOBALS['hooks'][$tag]($value);
    return $value;
}
function run_event() {}
function sql_real_escape_string($s) { return addslashes((string) $s); }
$GLOBALS['popular'] = array();
function insert_popular($field, $str) { $GLOBALS['popular'][] = array($field, $str); }
define('G5_URL', 'http://victim.test');
$_SERVER['HTTP_HOST'] = 'victim.test';

// ---------------- KVE-2026-3383 ----------------
$ok = load_function('lib/common.lib.php', 'safe_filter_url_host') && load_function('lib/common.lib.php', 'g5_is_malformed_url_host')
    && load_function('lib/common.lib.php', 'check_url_host');
check($ok, 'check_url_host()·g5_is_malformed_url_host()·safe_filter_url_host() 정의');
function common_url_filter($raw) { return preg_replace('|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', trim($raw)); }
// login.php 검사 → login_check.php 검사·urldecode·(수정 후) 재검사 → goto_url() 필터와 같은 순서
function login_flow($query_value) {
    global $root;
    $url = common_url_filter(urldecode($query_value));
    try {
        check_url_host($url);
        check_url_host($url, '', G5_URL, true);
        $link = urldecode($url);
        if (strpos(src('bbs/login_check.php'), 'check_url_host($link, \'\', G5_URL, true);') !== false) check_url_host($link, '', G5_URL, true);
        return array('ok', safe_filter_url_host(str_replace('&amp;', '&', $link)));
    } catch (G5TestRejected $e) {
        return array('rejected', $e->getMessage());
    }
}
if ($ok) {
    $bad = array();
    foreach (array('01', '09', '0C', '0D', '1F', '7F', '00') as $c) {
        foreach (array('%255C%25'.$c.'%252F%252Fattacker.example', '%255C%25'.$c.'%255C%252Fattacker.example', '%255C%255C%25'.$c.'%252F%252Fattacker.example') as $v) {
            $r = login_flow($v);
            if ($r[0] !== 'rejected') $bad[] = array($v, $r);
        }
    }
    check(!$bad, '3383 역슬래시+제어문자(0x00·0x01·0x09·0x0C·0x0D·0x1F·0x7F) 2중 인코딩 이동 주소 거부', $bad);
    $bad = array();
    foreach (array('%252F%252Fattacker.example', '%2501%252F%252Fattacker.example', '%252F%252Fattacker.example%253A0000000443%252Fzz',
                   'http%253A%252Fattacker.example', '%255C%255Cattacker.example%252Fzz') as $v) {
        $r = login_flow($v);
        if ($r[0] === 'ok' && preg_match('#^[\x00-\x20]*[/\\\\]{2}|^[a-z]+:#i', $r[1]) && stripos($r[1], 'victim.test') === false) $bad[] = array($v, $r);
    }
    check(!$bad, '3246 기존 우회 형태도 계속 외부로 이동하지 않음', $bad);
    $bad = array();
    foreach (array('%2Fbbs%2Fboard.php%3Fbo_table%3Dfree' => '/bbs/board.php?bo_table=free', 'http%3A%2F%2Fvictim.test%2Fbbs%2Fcurrent_connect.php' => 'http://victim.test/bbs/current_connect.php',
                   '.%2Fboard.php%3Fbo_table%3Dfree%26wr_id%3D3' => './board.php?bo_table=free&wr_id=3', '%2Fshop%2Fitem.php%3Fit_id%3D1%23sit_qa' => '/shop/item.php?it_id=1#sit_qa') as $v => $want) {
        $r = login_flow($v);
        if ($r !== array('ok', $want)) $bad[] = array($v, $r);
    }
    check(!$bad, '3383 정상 내부·같은 사이트 주소는 그대로 이동', $bad);
    // 본인인증 갱신: 검사 전에 한 번 디코드한 값을 검사·이동한다.
    try { check_url_host(urldecode('%5C%01%2F%2Fattacker.example'), '', G5_URL, true); $r = 'ok'; } catch (G5TestRejected $e) { $r = 'rejected'; }
    check($r === 'rejected', '3383 디코드 후 검사하는 경로(본인인증 갱신)도 역슬래시+제어문자 거부', $r);
}
$g = src('lib/common.lib.php');
check(preg_match('/^function goto_url\(\$url\)\s*\{.*?preg_match\(\'\/\[\\\\x00-\\\\x1F\\\\x7F\]\/\', \$url\).*?header\(\'Location: \'\.\$url\)/ms', $g) === 1,
    '3383 goto_url(): Location에 제어문자가 남으면 사이트 첫 화면으로 보냄');
$lc = src('bbs/login_check.php');
$a = strpos($lc, '$link = urldecode($url);'); $b = strpos($lc, 'check_url_host($link, \'\', G5_URL, true);'); $c = strpos($lc, 'goto_url($link);');
check($a !== false && $b !== false && $c !== false && $a < $b && $b < $c, '3383 login_check.php: 실제 이동값(urldecode 결과)을 이동 전에 검사');

// ---------------- KVE-2026-3438 ----------------
$ok = load_function('lib/common.lib.php', 'g5_search_secret_sql') && load_function('lib/common.lib.php', 'get_sql_search_allowed_fields')
    && load_function('lib/common.lib.php', 'get_sql_search');
check($ok, 'get_sql_search()·get_sql_search_allowed_fields()·g5_search_secret_sql() 정의');
if ($ok) {
    $T = 'g5_write_free';
    $is_admin = ''; $member = array('mb_id' => '');
    $bad = array();
    foreach (array('wr_email', 'wr_1', 'wr_10', 'wr_homepage', 'wr_link1', 'wr_password', 'wr_ip', 'wr_option', 'mb_id||wr_email', 'wr_subject||wr_email') as $f) {
        $GLOBALS['popular'] = array();
        $s = get_sql_search('', $f, 'member', 'and', $T);
        if (preg_match('/INSTR\((LOWER\()?(wr_email|wr_1|wr_10|wr_homepage|wr_link1|wr_password|wr_ip|wr_option)\b/', $s) || strpos($s, '1=0') === false || $GLOBALS['popular']) $bad[] = array($f, $s, $GLOBALS['popular']);
    }
    check(!$bad, '3438 허용하지 않은 컬럼(이메일·여분필드·홈페이지·링크·비밀번호·IP·옵션)은 항상 거짓, 인기검색어 미기록', $bad);
    $s = get_sql_search('', 'wr_content', '010-9876', 'and', $T);
    check(strpos($s, "INSTR(wr_content, '010-9876')") !== false && strpos($s, "wr_option NOT LIKE '%secret%'") !== false
        && strpos($s, "wr_parent NOT IN (SELECT g5_secret_parent.wr_id FROM {$T} g5_secret_parent") !== false && strpos($s, "mb_id = ") === false,
        '3438 비회원 본문 검색: 비밀글과 비밀 원글의 댓글 제외', $s);
    $s = get_sql_search('', 'wr_subject', 'secret', 'and', $T);
    check(strpos($s, 'INSTR(LOWER(wr_subject)') !== false && strpos($s, 'secret%') === false, '3438 제목 검색은 목록에 공개된 비밀글 제목도 그대로 검색', $s);
    $s = get_sql_search('', 'wr_subject||wr_content', 'abc', 'and', $T);
    check(preg_match("/INSTR\(LOWER\(wr_subject\), LOWER\('abc'\)\) or \(INSTR\(LOWER\(wr_content\), LOWER\('abc'\)\) AND \(wr_option NOT LIKE/", $s) === 1,
        '3438 제목+내용: 제목은 그대로, 내용에만 비밀글 제외', $s);
    $member = array('mb_id' => "kim'o");
    $s = get_sql_search('', 'wr_content', 'x', 'and', $T);
    check(strpos($s, "OR mb_id = 'kim\\'o'") !== false && strpos($s, "g5_secret_parent.mb_id <> 'kim\\'o'") !== false, '3438 로그인 회원은 본인 비밀글·본인 비밀 원글의 댓글을 검색(값 이스케이프)', $s);
    $is_admin = 'board';
    $s = get_sql_search('', 'wr_content', 'x', 'and', $T);
    check(strpos($s, 'secret') === false, '3438 관리자(게시판 관리자 포함)는 비밀글 제외 없음', $s);
    $is_admin = ''; $member = array('mb_id' => '');
    $GLOBALS['popular'] = array();
    $s = get_sql_search('', 'mb_id,1', 'kim', 'and', $T);
    check(strpos($s, " mb_id = 'kim' ") !== false && strpos($s, "wr_is_comment = '0'") !== false && strpos($s, 'secret') === false, '3438 회원아이디 검색(원글)은 기존과 같음', $s);
    $GLOBALS['popular'] = array();
    $s = get_sql_search('', 'wr_subject', 'hello', 'and', $T);
    check(count($GLOBALS['popular']) === 1, '3438 허용 컬럼 검색은 인기검색어 기록 유지');
    $s = get_sql_search('', 'wr_content', 'x');
    check(strpos($s, "wr_option NOT LIKE '%secret%'") !== false && strpos($s, 'NOT IN') === false, '3438 테이블을 주지 않으면 비밀 행만 제외');
    $GLOBALS['hooks']['get_sql_search_allowed_fields'] = function ($f) { $f[] = 'wr_1'; $f[] = 'wr_password'; return $f; };
    $s = get_sql_search('', 'wr_1', '010', 'and', $T);
    $s2 = get_sql_search('', 'wr_password', 'x', 'and', $T);
    unset($GLOBALS['hooks']['get_sql_search_allowed_fields']);
    check(strpos($s, "INSTR(wr_1, '010')") !== false && strpos($s, 'wr_option NOT LIKE') !== false && strpos($s2, '1=0') !== false,
        '3438 훅으로 여분필드를 허용하면 비밀글 제외가 함께 걸림, 비밀번호·IP는 훅으로도 허용 불가', array($s, $s2));
}
$l = src('bbs/list.php'); $v = src('bbs/view.php');
check(strpos($l, 'get_sql_search($sca, $sfl, $stx, $sop, $write_table)') !== false && strpos($v, 'get_sql_search($sca, $sfl, $stx, $sop, $write_table)') !== false,
    '3438 게시판 목록·이전다음 글 검색에 게시판 테이블 전달(비밀 원글의 댓글 제외)');
$s = src('bbs/search.php');
check(strpos($s, "g5_search_secret_sql('__G5_SEARCH_WRITE_TABLE__')") !== false && substr_count($s, "str_replace('__G5_SEARCH_WRITE_TABLE__', \$tmp_write_table, \$sql_search)") === 2
    && preg_match("/if \(\\\$field\[\\\$k\] === 'wr_content' && \\\$secret_sql !== ''\)/", $s) === 1, '3438 사이트 전체 검색: 본문 검색에 비밀글 제외, 게시판마다 테이블 이름 치환');
foreach (array('shop/itemqalist.php', 'mobile/shop/itemqalist.php') as $p) {
    $s = src($p);
    check(preg_match("/if \(\\\$sfl === 'a\.iq_question' && \\\$is_admin !== 'super'\) \{.*?a\.iq_secret = 0.*?a\.mb_id = /s", $s) === 1, "3438 $p: 비밀 문의 질문은 최고관리자·작성자만 검색");
}

echo "TOTAL ", $passed + $failed, " PASS ", $passed, " FAIL ", $failed, "\n";
exit($failed ? 1 : 0);
