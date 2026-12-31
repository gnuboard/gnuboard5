<?php
// KCP TLS 1.2 점검·모바일 오류 문구·에스크로 주소 검사. 외부 접속 없이 로컬 openssl s_server를 사용한다.
define('_GNUBOARD_', true);
$root = dirname(__DIR__);
require $root.'/lib/kcp_rest.lib.php';
require $root.'/lib/kcp_tls.lib.php';

if (isset($argv[1]) && $argv[1] === 'probe') {
    echo kcp_tls_check($argv[2], 'localhost', (int)$argv[3], 3);
    exit;
}

$count = 0;
function verify($ok, $name)
{
    global $count;
    if (!$ok) { fwrite(STDERR, "FAIL $name\n"); exit(1); }
    $count++;
}

// 오류 분류
verify(kcp_tls_classify_error('certificate verify failed') === 'certificate', '인증서 오류');
verify(kcp_tls_classify_error('Peer certificate CN=`a\' did not match expected CN=`b\'') === 'certificate', '호스트명 오류');
verify(kcp_tls_classify_error('error:1409442E:SSL routines:ssl3_read_bytes:tlsv1 alert protocol version') === 'tls', '프로토콜 오류');
verify(kcp_tls_classify_error('Connection timed out') === 'unknown' && kcp_tls_classify_error('') === 'unknown', '구분 불가');
foreach (array(0=>'ok', 6=>'connect', 7=>'connect', 28=>'connect', 35=>'tls', 60=>'certificate', 77=>'certificate', 999=>'unknown') as $n=>$s) verify(kcp_tls_curl_status($n) === $s, "cURL $n");
foreach (array('ok','tls','certificate','connect','extension','unknown') as $s) verify(kcp_tls_check_message($s) !== '', "문구 $s");

// 모바일 오류 문구: 응답을 쉼표로 나누므로 쉼표가 없어야 한다.
$connect = kcp_soap_fault_message('HTTP', 'Could not connect to host');
$other = kcp_soap_fault_message('soapenv:Server', 'Exception');
verify(strpos($connect, 'TLS 1.2') !== false && strpos($other, 'TLS') === false, '모바일 오류 구분');
verify(kcp_soap_fault_message('HTTP', 'Internal Server Error') === $other, 'HTTP 상태 오류는 접속 실패가 아님');
verify(strpos($connect.$other, ',') === false && strpos($connect.$other, 'SOAP 모듈') === false, '모바일 문구 형식');

// 에스크로 주소
foreach (array('shop/kcp/orderform.4.php', 'mobile/shop/kcp/orderform.3.php') as $file) {
    $source = file_get_contents($root.'/'.$file);
    verify(substr_count($source, 'https://admin.kcp.co.kr/Modules/escrow/kcp_pop.jsp') === 2 && strpos($source, 'http://admin.kcp.co.kr') === false, $file);
}

// 관리자 처리기는 접속 전에 요청 방식·권한·토큰을 확인하고 접속 대상은 입력받지 않는다.
$ajax = file_get_contents($root.'/adm/shop_admin/ajax.kcp_tls_check.php');
$last = 0;
foreach (array('admin_require_post_request();', "auth_check_menu(", "\$is_admin !== 'super'", 'check_admin_token();', 'kcp_tls_check($api);') as $step) {
    $at = strpos($ajax, $step);
    verify($at !== false && $at > $last, "처리 순서 $step");
    $last = $at;
}
verify(preg_match_all('/\$_(?:POST|GET|REQUEST)\[\'(\w+)\'\]/', $ajax, $m) && array_unique($m[1]) === array('api'), '입력값은 api뿐');

// 실제 TLS 접속
$dir = sys_get_temp_dir().'/kcp-tls-'.getmypid();
mkdir($dir, 0700);
$servers = array();
function cleanup()
{
    global $servers, $dir;
    foreach ($servers as $p) { proc_terminate($p); proc_close($p); }
    foreach (glob($dir.'/*') as $f) unlink($f);
    rmdir($dir);
}
register_shutdown_function('cleanup');
exec('openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=localhost -addext subjectAltName=DNS:localhost -keyout '.escapeshellarg($dir.'/key').' -out '.escapeshellarg($dir.'/crt').' 2>/dev/null', $o, $rc);
verify($rc === 0, '시험 인증서 생성');
function free_port()
{
    $s = stream_socket_server('tcp://127.0.0.1:0'); $name = stream_socket_get_name($s, false); fclose($s);
    return (int)substr(strrchr($name, ':'), 1);
}
function serve($version)
{
    global $servers, $dir;
    $port = free_port();
    $servers[] = proc_open('exec openssl s_server -4 -quiet -accept '.$port.' -key '.escapeshellarg($dir.'/key').' -cert '.escapeshellarg($dir.'/crt').' -'.$version.' -cipher ALL:@SECLEVEL=0',
        array(array('pipe','r'), array('file','/dev/null','w'), array('file','/dev/null','w')), $pipes);
    $GLOBALS['pipes_keep'][] = $pipes;
    for ($i = 0; $i < 50; $i++) { $c = @stream_socket_client('tcp://127.0.0.1:'.$port, $e, $s, 1); if ($c) { fclose($c); return $port; } usleep(50000); }
    verify(false, 's_server 시작');
}
function probe($api, $port, $trust)
{
    global $dir;
    $ini = $trust ? ' -d openssl.cafile='.escapeshellarg($dir.'/crt').' -d curl.cainfo='.escapeshellarg($dir.'/crt') : '';
    return shell_exec(escapeshellarg(PHP_BINARY).$ini.' '.escapeshellarg(__FILE__).' probe '.$api.' '.$port.' 2>&1');
}
$tls12 = serve('tls1_2');
$tls11 = serve('tls1_1');
$closed = free_port();
foreach (array('legacy', 'rest') as $api) {
    if ($api === 'legacy' ? !class_exists('SoapClient') : !function_exists('curl_init')) { verify(probe($api, $tls12, true) === 'extension', "$api 확장모듈 없음"); continue; }
    foreach (array(array($tls12, true, 'ok'), array($tls12, false, 'certificate'), array($tls11, true, 'tls'), array($closed, true, 'connect')) as $case) {
        $got = probe($api, $case[0], $case[1]);
        verify($got === $case[2], "$api {$case[2]} (결과: $got)");
    }
}
echo "KCP TLS checks passed ($count)\n";
