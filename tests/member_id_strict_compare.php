<?php
if (PHP_SAPI !== 'cli') exit;
// 회원 아이디끼리의 느슨한 비교(==, !=)를 막는 회귀 검사.
// PHP는 숫자 문자열을 숫자로 비교해 '0100' == '100', '1e2' == '100'이 참이므로, 숫자 아이디 회원을 다른 회원으로 오인한다.
// DB에 접근하지 않는다. is_admin()은 lib/common.lib.php에서 떼어 실행한다.
// php tests/member_id_strict_compare.php
error_reporting(E_ALL);
set_error_handler(function ($n, $s, $f, $l) { throw new Exception($s.' @'.$f.':'.$l); });

$root = dirname(dirname(__FILE__));
$fail = 0;
function check($ok, $msg) { global $fail; echo ($ok ? 'ok   ' : 'FAIL ').$msg."\n"; if (!$ok) $fail++; }

// 1. 관리자 판정
$lib = file_get_contents($root.'/lib/common.lib.php');
if (!preg_match('/\nfunction is_admin\(.*?\n\}\r?\n/s', $lib, $m)) { check(false, 'is_admin 정의'); exit(1); }
function run_replace($name, $value) { return $value; }
eval($m[0]);
$config = array('cf_admin' => '100');
$group = array('gr_admin' => '200');
$board = array('bo_admin' => '300');
foreach (array('100' => 'super', '200' => 'group', '300' => 'board') as $id => $expected)
    check(is_admin((string)$id) === $expected, "is_admin('$id') = $expected");
foreach (array('0100', '1e2', '0200', '2e2', '0300', '3e2', 'abcd', '') as $id)
    check(is_admin($id) === '', "is_admin('$id')는 관리자가 아님");

// 2. 회원 아이디끼리 느슨하게 비교하는 코드가 없어야 한다. 상수 문자열('' 등)과의 비교는 대상이 아니다.
$value = '(?:\w+\()?(?:\(string\))?\$\w+(?:\[[\'"]?\w+[\'"]?\])?\)?';
$id = '/mb_id|cf_admin|gr_admin|bo_admin/';
$pattern = '/('.$value.'|get_session\(\'\w+\'\))\s*(?<![=!])(?:==|!=)(?!=)\s*('.$value.')/';
check(preg_match($pattern, '$member[\'mb_id\'] != $mb_id') === 1, '검사식이 느슨한 비교를 찾음');
check(preg_match($pattern, '(string)$member[\'mb_id\'] !== (string)$mb_id') === 0, '검사식이 엄격한 비교는 넘어감');

$found = array();
foreach (array('adm', 'bbs', 'extend', 'lib', 'mobile', 'plugin', 'shop', 'skin', 'theme') as $dir) {
    if (!is_dir($root.'/'.$dir)) continue;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (strtolower($file->getExtension()) !== 'php') continue;
        foreach (file($file->getPathname()) as $no => $line) {
            if (!preg_match_all($pattern, $line, $all, PREG_SET_ORDER)) continue;
            foreach ($all as $one)
                if (preg_match($id, $one[1]) && preg_match($id, $one[2]))
                    $found[] = substr($file->getPathname(), strlen($root) + 1).':'.($no + 1).' '.trim($one[0]);
        }
    }
}
check(!$found, '회원 아이디 느슨한 비교 없음'.($found ? "\n     ".implode("\n     ", $found) : ''));

echo $fail ? "\n실패 {$fail}건\n" : "\n모두 통과\n";
exit($fail ? 1 : 0);
