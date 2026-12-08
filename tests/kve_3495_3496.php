<?php
// 실행: php tests/kve_3495_3496.php
// DB 없이 KVE-2026-3495(관리자 이미지 업로드 내용 검사)와 KVE-2026-3496(이동·복사·새글삭제 요청 위조 차단)을 검사한다.
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
define('_GNUBOARD_', true);
$checks = 0;
function check($ok, $name) {
    if (!$ok) throw new Exception('FAIL '.$name);
    echo 'PASS '.$name."\n";
    $GLOBALS['checks']++;
}
function src($path) { return file_get_contents($GLOBALS['root'].'/'.$path); }
function load_function($path, $name) {
    if (!preg_match('/^function '.$name.'\(.*?^\}/ms', src($path), $m)) throw new Exception('함수 찾기 실패: '.$name);
    eval($m[0]);
}
// 처리기 본문에서 $needle이 처음 나오는 위치(없으면 PHP_INT_MAX)
function pos_of($body, $needle) { $p = strpos($body, $needle); return $p === false ? PHP_INT_MAX : $p; }

load_function('lib/common.lib.php', 'get_admin_upload_image_ext');

$tmp_dir = sys_get_temp_dir().'/g5_kve_3495_'.bin2hex(random_bytes(4));
mkdir($tmp_dir, 0700);
register_shutdown_function(function () use ($tmp_dir) {
    foreach (glob($tmp_dir.'/*') as $f) @unlink($f);
    @rmdir($tmp_dir);
});
function tmp_file($name, $bytes) {
    $path = $GLOBALS['tmp_dir'].'/'.$name;
    file_put_contents($path, $bytes);
    return $path;
}

// ---------- 정상 이미지 ----------
$gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
check(get_admin_upload_image_ext(tmp_file('a', $gif)) === 'gif', 'GIF 허용');
check(get_admin_upload_image_ext(tmp_file('b', $png)) === 'png', 'PNG 허용');
// 54바이트 헤더 + 1픽셀(4바이트 정렬) 24비트 BMP
$bmp = 'BM'.pack('V', 58).pack('v', 0).pack('v', 0).pack('V', 54)
     .pack('V', 40).pack('V', 1).pack('V', 1).pack('v', 1).pack('v', 24).pack('V', 0).pack('V', 4)
     .pack('V', 2835).pack('V', 2835).pack('V', 0).pack('V', 0)."\xff\xff\xff\x00";
check(get_admin_upload_image_ext(tmp_file('c', $bmp)) === 'bmp', 'BMP 허용(기존 배너·쿠폰 호환)');
if (function_exists('imagecreatetruecolor')) {
    $im = imagecreatetruecolor(4, 4);
    ob_start(); imagejpeg($im); $jpg = ob_get_clean();
    check(get_admin_upload_image_ext(tmp_file('d', $jpg)) === 'jpg', 'JPEG 허용');
    if (function_exists('imagewebp') && defined('IMAGETYPE_WEBP')) {
        ob_start(); imagewebp($im); $webp = ob_get_clean();
        check(get_admin_upload_image_ext(tmp_file('e', $webp)) === 'webp', 'WebP 허용');
    }
    // 큰 이미지에서 우연히 '<?'가 나와도 거부하지 않아야 한다(기존 콘텐츠 검사 오탐 회귀 방지).
    $big = $png.str_repeat("\x00", 100)."<?\x01\x02";
    check(get_admin_upload_image_ext(tmp_file('f', $big)) === 'png', "바이너리 안의 두 글자 '<?'는 허용");
}

// ---------- 거부 ----------
$html = "<!doctype html><html><body><h1 id=r>C1</h1><script>document.title='EXECUTED'</script></body></html>";
check(get_admin_upload_image_ext(tmp_file('h1', $html)) === '', '제보 재현 HTML 파일 거부');
check(get_admin_upload_image_ext(tmp_file('logo.png', $html)) === '', '이미지 이름을 단 HTML 거부');
check(get_admin_upload_image_ext(tmp_file('h2', $gif.$html)) === '', 'GIF 뒤에 HTML을 붙인 파일 거부');
check(get_admin_upload_image_ext(tmp_file('h3', "GIF89a<script>alert(1)</script>")) === '', 'GIF 서명 + 스크립트(불완전 이미지) 거부');
check(get_admin_upload_image_ext(tmp_file('h4', $png."<?php echo 1; ?>")) === '', 'PNG 뒤 PHP 코드 거부');
check(get_admin_upload_image_ext(tmp_file('h5', "#define a_width 1\n#define a_height 1\nstatic char a_bits[]={0x00};\n<html><script>x</script>")) === '', 'XBM(텍스트 이미지) 거부');
check(get_admin_upload_image_ext(tmp_file('h6', "\x00\x00\x01\x01<html><script>x</script></html>")) === '', 'WBMP 형식 폴리글랏 거부');
check(get_admin_upload_image_ext(tmp_file('h7', '<svg xmlns="http://www.w3.org/2000/svg"><script>x</script></svg>')) === '', 'SVG 거부');
check(get_admin_upload_image_ext(tmp_file('h8', '')) === '', '빈 파일 거부');
check(get_admin_upload_image_ext($tmp_dir.'/missing') === '' && get_admin_upload_image_ext('') === '' && get_admin_upload_image_ext(array()) === '', '없는 파일·비문자열 거부');

// ---------- 처리기 적용 위치(정적 검사) ----------
$admin_lib = src('adm/admin.lib.php');
check(strpos($admin_lib, 'function admin_check_upload_images(') !== false
    && strpos($admin_lib, 'is_uploaded_file($tmp_file)') !== false
    && strpos($admin_lib, 'get_admin_upload_image_ext($tmp_file)') !== false, '관리자 공통 검사 함수가 업로드 파일만 검사');

$handlers = array(
    'adm/faqmasterformupdate.php' => array("array('fm_himg', 'fm_timg')", 'move_uploaded_file', ' insert '),
    'adm/contentformupdate.php' => array("array('co_himg', 'co_timg')", 'move_uploaded_file', ' insert '),
    'adm/shop_admin/itemeventformupdate.php' => array("array('ev_mimg', 'ev_himg', 'ev_timg')", 'upload_file(', ' insert '),
    'adm/shop_admin/bannerformupdate.php' => array("array('bn_bimg')", 'upload_file(', ' insert '),
    'adm/shop_admin/configformupdate.php' => array('admin_check_upload_images($logo_img_fields', 'upload_file(', ' update '),
);
foreach ($handlers as $path => $spec) {
    $body = src($path);
    $at = pos_of($body, 'admin_check_upload_images(');
    check($at !== PHP_INT_MAX && strpos($body, $spec[0]) !== false
        && $at < pos_of($body, $spec[1]) && $at < pos_of($body, $spec[2]) && $at > pos_of($body, 'check_admin_token()'),
        $path.' 토큰 확인 뒤, DB 저장·파일 이동 전에 이미지 검사');
}
check(strpos(src('adm/contentformupdate.php'), "'/<\\?php|<\\?=|<\\?|<script/i'") === false, '콘텐츠 처리기의 개별 검사를 공통 함수로 대체');

foreach (array('install/install_db.php', 'lib/common.lib.php') as $path) {
    check(preg_match('/<IfModule mod_headers\.c>\s*Header set X-Content-Type-Options "nosniff"\s*<\/IfModule>\s*RedirectMatch 403/', src($path)) === 1,
        $path.' data/.htaccess 템플릿에 nosniff 추가');
}

// ---------- KVE-2026-3496 ----------
foreach (array('bbs/move_update.php' => 'G5_BBS_URL', 'bbs/new_delete.php' => "G5_BBS_URL.'/new.php'") as $path => $redirect) {
    $body = src($path);
    $origin = pos_of($body, 'check_request_origin('.$redirect.')');
    $token = pos_of($body, 'check_token()');
    $post = pos_of($body, "\$_SERVER['REQUEST_METHOD'] !== 'POST'");
    $first_write = min(pos_of($body, 'sql_query('), pos_of($body, 'sql_fetch('), pos_of($body, 'delete_point('));
    $admin = pos_of($body, '$is_admin');
    check($post < $origin && $origin < $token && $token < $first_write && $admin < $post, $path.' 권한 확인 뒤, 조회·변경 전에 POST·출처·토큰 확인');
}
check(strpos(src('bbs/move.php'), '<input type="hidden" name="token" value="<?php echo get_token(); ?>">') !== false, '이동·복사 폼에 토큰 필드');
foreach (array('skin/new/basic/new.skin.php', 'theme/basic/skin/new/basic/new.skin.php') as $path) {
    $body = src($path);
    $form = pos_of($body, '<form name="fnewlist"');
    $field = pos_of($body, 'name="token"    value="<?php echo get_token(); ?>"');
    $close = $form === PHP_INT_MAX ? false : strpos($body, '</form>', $form);
    check($form < $field && $close !== false && $field < $close, $path.' 새글 목록 폼에 토큰 필드');
}

echo "OK {$checks} checks\n";
