<?php
// 실행: php tests/admin_credential_autocomplete.php
// 관리자 화면의 비밀번호 입력란에 브라우저 저장 로그인 정보(관리자 본인 아이디·비밀번호)가 자동으로 채워져
// 다른 설정과 함께 외부 서비스 계정이나 회원 비밀번호로 저장되지 않도록 autocomplete 지정을 검사하고,
// 문자 업체 계정 값이 입력란에 이스케이프되어 출력되는지 검사한다.
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
$checks = 0;
function check($ok, $name) {
    if (!$ok) throw new Exception('FAIL '.$name);
    echo 'PASS '.$name."\n";
    $GLOBALS['checks']++;
}
// 값 속성 안의 PHP 출력 블록에 들어 있는 '>' 문자에서 태그가 끊기지 않도록 PHP 블록을 한 덩어리로 본다.
define('INPUT_TAG', '<input\b(?:<\?.*?\?>|[^>])*>');
function input_tag($body, $name) {
    if (!preg_match_all('/'.INPUT_TAG.'/s', $body, $m)) return '';
    foreach ($m[0] as $tag) if (strpos($tag, 'name="'.$name.'"') !== false) return $tag;
    return '';
}

// 관리자 본인 비밀번호를 확인하는 입력란은 저장된 비밀번호 사용을 허용한다.
$own_password_inputs = array('adm/visit_delete.php:pass');

// 1. adm/ 아래 모든 비밀번호 입력란은 자동완성 정책을 명시해야 한다.
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/adm', FilesystemIterator::SKIP_DOTS));
$found = 0;
foreach ($it as $file) {
    if ($file->getExtension() !== 'php') continue;
    $path = substr($file->getPathname(), strlen($root) + 1);
    $body = file_get_contents($file->getPathname());
    if (stripos($body, 'type="password"') === false || !preg_match_all('/'.INPUT_TAG.'/s', $body, $m)) continue;
    foreach ($m[0] as $tag) {
        if (stripos($tag, 'type="password"') === false) continue;
        $name = preg_match('/\bname="([^"]+)"/', $tag, $n) ? $n[1] : '';
        $found++;
        if (in_array($path.':'.$name, $own_password_inputs, true)) {
            check(strpos($tag, 'autocomplete="new-password"') === false, $path.' '.$name.' 관리자 본인 비밀번호 확인란은 저장된 비밀번호 사용 허용');
            continue;
        }
        check(strpos($tag, 'autocomplete="new-password"') !== false, $path.' '.$name.' 저장 로그인 정보 자동 입력 방지(new-password)');
    }
}
check($found >= 4, '관리자 비밀번호 입력란 탐색('.$found.'개)');

// 2. 비밀번호 앞의 아이디 입력란에도 관리자 아이디가 채워지지 않도록 한다.
$id_fields = array(
    'adm/aligo_config_rows.inc.php' => 'cf_aligo_user_id',
    'adm/bizppurio_config_rows.inc.php' => 'cf_bizppurio_account',
    'adm/icode_config_rows.inc.php' => 'cf_icode_id',
    'adm/member_form.php' => 'mb_id',
);
foreach ($id_fields as $path => $name) {
    $tag = input_tag(file_get_contents($root.'/'.$path), $name);
    check($tag !== '' && strpos($tag, 'autocomplete="off"') !== false, $path.' '.$name.' 자동완성 끔');
}

// 3. 문자 업체 설정값은 따옴표 등이 그대로 저장될 수 있으므로 입력란에 이스케이프해 출력한다.
foreach (array('adm/config_form.php', 'adm/shop_admin/configform.php', 'adm/sms_admin/config.php', 'adm/sms_provider_rows.inc.php', 'adm/aligo_config_rows.inc.php', 'adm/bizppurio_config_rows.inc.php', 'adm/icode_config_rows.inc.php') as $path) {
    $body = file_get_contents($root.'/'.$path);
    check(!preg_match('/echo\s+\$config\[\'cf_(icode_[a-z_]+|aligo_[a-z_]+|bizppurio_[a-z_]+|sms_use)\'\]/', $body), $path.' 문자 업체 설정값 원문 출력 없음');
}
foreach (array('adm/aligo_config_rows.inc.php' => 'cf_aligo_user_id', 'adm/bizppurio_config_rows.inc.php' => 'cf_bizppurio_account', 'adm/icode_config_rows.inc.php' => 'cf_icode_id') as $path => $name) {
    $tag = input_tag(file_get_contents($root.'/'.$path), $name);
    check(strpos($tag, 'get_sanitize_input(') !== false, $path.' '.$name.' 입력란 값 이스케이프');
}


// 4. 기본환경설정·쇼핑몰설정·SMS 기본설정은 같은 업체 선택 화면을 쓰고, 선택한 업체 항목만 보인다.
foreach (array('adm/config_form.php', 'adm/shop_admin/configform.php', 'adm/sms_admin/config.php') as $path) {
    $body = file_get_contents($root.'/'.$path);
    check(strpos($body, "sms_provider_rows.inc.php") !== false, $path.' 공통 업체 선택 화면 사용');
    check(strpos($body, 'aligo_config_rows.inc.php') === false && strpos($body, 'bizppurio_config_rows.inc.php') === false && strpos($body, 'icode_config_rows.inc.php') === false, $path.' 업체 항목 직접 포함 없음');
}
foreach (array('adm/aligo_config_rows.inc.php' => 'aligo', 'adm/bizppurio_config_rows.inc.php' => 'bizppurio', 'adm/icode_config_rows.inc.php' => 'icode') as $path => $p) {
    $body = file_get_contents($root.'/'.$path);
    check(substr_count($body, '<tr class="') === substr_count($body, 'sms_provider_fld '.$p.'_provider_fld'), $path.' 모든 행이 업체 표시 전환 대상');
}

echo "OK {$checks} checks\n";
