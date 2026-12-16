<?php
if (PHP_SAPI !== 'cli') exit;
// KVE-2026-3787: 메일보내기 링크·폼에 복호화 가능한 이메일 암호문이 나가지 않는지, 수신자 암호문은
// 서버 비밀키로 인증되어 평문을 아는 공격·위조·재사용 변조가 통하지 않는지, 회원 수신자는 DB로 확인하는지 본다.
// DB·메일에 접근하지 않는다. lib/common.lib.php의 해당 함수만 떼어 실행한다.
// php tests/kve_3787.php
error_reporting(E_ALL);
set_error_handler(function ($n, $s, $f, $l) { throw new Exception($s.' @'.$f.':'.$l); });

$root = dirname(dirname(__FILE__));
define('_GNUBOARD_', true);
define('G5_TOKEN_ENCRYPTION_KEY', 'kve3787-test-secret');

$fail = 0;
function check($ok, $msg) { global $fail; echo ($ok ? 'ok   ' : 'FAIL ').$msg."\n"; if (!$ok) $fail++; }

$lib = file_get_contents($root.'/lib/common.lib.php');
function fn_source($src, $name)
{
    if (!preg_match('/\nfunction '.$name.'\(.*?\n\}\n/s', $src, $m)) return '';
    return $m[0];
}
$code = '';
foreach (array('g5_formmail_recipient_keys', 'g5_formmail_recipient_encode', 'g5_formmail_recipient_decode',
    'g5_formmail_recipient_member', 'get_email_address') as $fn) {
    $s = fn_source($lib, $fn);
    check($s !== '', "lib/common.lib.php: $fn 정의");
    $code .= $s;
}
if ($fail) exit(1);
$tmp = tempnam(sys_get_temp_dir(), 'g5kve3787');
file_put_contents($tmp, "<?php\n".$code);
$members = array(
    'open' => array('mb_id'=>'open', 'mb_open'=>'1', 'mb_leave_date'=>'', 'mb_intercept_date'=>'', 'mb_email'=>'open@example.com', 'mb_nick'=>'공개'),
    'closed' => array('mb_id'=>'closed', 'mb_open'=>'0', 'mb_leave_date'=>'', 'mb_intercept_date'=>'', 'mb_email'=>'closed@example.com', 'mb_nick'=>'비공개'),
    'left' => array('mb_id'=>'left', 'mb_open'=>'1', 'mb_leave_date'=>'20261201', 'mb_intercept_date'=>'', 'mb_email'=>'left@example.com', 'mb_nick'=>'탈퇴'),
    'blocked' => array('mb_id'=>'blocked', 'mb_open'=>'1', 'mb_leave_date'=>'', 'mb_intercept_date'=>'20261201', 'mb_email'=>'blocked@example.com', 'mb_nick'=>'차단'),
);
function get_member($id) { global $members; return isset($members[$id]) ? $members[$id] : array('mb_id'=>''); }
require $tmp;
unlink($tmp);

// 1. 왕복과 형식
$t1 = g5_formmail_recipient_encode('e', 'guest@example.com');
$t2 = g5_formmail_recipient_encode('e', 'guest@example.com');
check($t1 !== '' && preg_match('/\A[A-Za-z0-9_-]+\z/', $t1) === 1, '암호문은 URL·HTML에 안전한 문자만 사용');
check(g5_formmail_recipient_decode($t1) === array('e', 'guest@example.com'), '비회원 이메일 왕복');
check(g5_formmail_recipient_decode(g5_formmail_recipient_encode('m', 'open')) === array('m', 'open'), '회원 아이디 왕복');
check($t1 !== $t2, '같은 주소도 매번 다른 암호문(무작위 IV)');
check(strpos(base64_decode(strtr($t1, '-_', '+/')), 'guest') === false, '암호문에 평문이 드러나지 않음');
check(g5_formmail_recipient_encode('x', 'a') === '' && g5_formmail_recipient_encode('e', '') === '', '허용하지 않는 종류·빈 값은 만들지 않음');

// 2. 제보 방식: 평문을 아는 암호문으로 고정 키를 구해 다른 암호문을 푸는 공격이 통하지 않는다.
$known_plain = 'e:attacker@example.com';
$known = base64_decode(strtr(g5_formmail_recipient_encode('e', 'attacker@example.com'), '-_', '+/'));
$victim_tok = g5_formmail_recipient_encode('e', 'victim@example.com');
$victim = base64_decode(strtr($victim_tok, '-_', '+/'));
$guess = '';
for ($i = 0; $i < strlen($victim); $i++) {
    $k = isset($known[$i], $known_plain[$i]) ? ord($known[$i]) - ord($known_plain[$i]) : 0;
    $guess .= chr((ord($victim[$i]) - $k + 256) % 256);
}
check(strpos($guess, 'victim') === false, '평문 아는 암호문으로 키 추정 후 복호화 불가');

// 3. 위조·변조·과거 형식 거부
$raw = base64_decode(strtr($victim_tok, '-_', '+/'));
foreach (array(0, 20, strlen($raw) - 1) as $pos) {
    $bad = $raw; $bad[$pos] = chr(ord($bad[$pos]) ^ 1);
    check(g5_formmail_recipient_decode(rtrim(strtr(base64_encode($bad), '+/', '-_'), '=')) === false, "암호문 {$pos}번째 바이트 변조 거부");
}
// 과거 str_encrypt 형식(글자별 키 덧셈 후 base64)과 임의 주소 위조
$legacy_key = hash('sha256', 'guess');
$legacy = '';
foreach (str_split('victim@example.com') as $i => $ch) $legacy .= chr(ord($ch) + ord($legacy_key[$i % 64]));
check(g5_formmail_recipient_decode(base64_encode($legacy)) === false, '과거 str_encrypt 형식 암호문 거부');
check(g5_formmail_recipient_decode('victim@example.com') === false, '평문 주소 거부');
check(g5_formmail_recipient_decode(array('x')) === false && g5_formmail_recipient_decode('') === false, '배열·빈 값 거부');
$iv = str_repeat("\0", 16);
$ct = openssl_encrypt('e:any@example.com', 'aes-256-cbc', hash('sha256', 'other', true), OPENSSL_RAW_DATA, $iv);
$forged = $iv.hash_hmac('sha256', $iv.$ct, 'other', true).$ct;
check(g5_formmail_recipient_decode(rtrim(strtr(base64_encode($forged), '+/', '-_'), '=')) === false, '다른 키로 만든 암호문 거부');

// 4. 회원 수신자는 DB에서 확인한다.
$is_admin = '';
check(is_array(g5_formmail_recipient_member('open')), '정보공개 회원: 허용');
foreach (array('closed'=>'정보 비공개', 'left'=>'탈퇴', 'blocked'=>'차단', 'none'=>'없는') as $id => $label) {
    check(is_string(g5_formmail_recipient_member($id)), "$label 회원: 거부");
}
$is_admin = 'super';
check(is_array(g5_formmail_recipient_member('closed')), '최고관리자: 정보 비공개 회원에게 허용(기존과 같음)');
check(is_string(g5_formmail_recipient_member('none')), '최고관리자: 없는 회원 거부');

// 5. 링크·폼 처리에 과거 암호화나 요청 주소를 쓰지 않는다.
$sideview = fn_source($lib, 'get_sideview');
check($sideview !== '' && strpos($sideview, 'get_string_encrypt') === false && strpos($sideview, "email=' . \$email . '") === false
    && strpos($sideview, "'mb_id=' . urlencode(\$mb_id)") !== false, 'get_sideview: 회원 링크는 아이디만, 이메일 암호문 없음');
foreach (array('bbs/formmail.php', 'bbs/formmail_send.php') as $f) {
    $s = file_get_contents($root.'/'.$f);
    check(strpos($s, 'str_encrypt') === false && strpos($s, 'g5_formmail_recipient_decode') !== false, "$f: 인증 암호문만 사용");
}

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
