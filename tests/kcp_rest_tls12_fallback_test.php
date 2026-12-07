<?php
if (PHP_SAPI !== 'cli') exit;
// cURL 확장을 로딩하지 않은 독립 프로세스: php -n tests/kcp_rest_tls12_fallback_test.php
// PHP curl 확장이 cURL 7.34 미만 헤더로 빌드되어 CURL_SSLVERSION_TLSv1_2 상수가 없는 서버를 재현한다.
if (extension_loaded('curl')) { fwrite(STDERR, "Run with php -n\n"); exit(1); }
define('_GNUBOARD_', true);
require dirname(dirname(__FILE__)).'/lib/kcp_rest.lib.php';
foreach (array('CURLOPT_POST','CURLOPT_POSTFIELDS','CURLOPT_HTTPHEADER','CURLOPT_RETURNTRANSFER',
    'CURLOPT_CONNECTTIMEOUT','CURLOPT_TIMEOUT','CURLOPT_SSL_VERIFYPEER','CURLOPT_SSL_VERIFYHOST',
    'CURLOPT_SSLVERSION','CURLOPT_FOLLOWLOCATION','CURLINFO_HTTP_CODE') as $n=>$name) define($name, $n+1);
$calls = 0; $options = array(); $library = 0x075000;
function curl_version() { return array('version_number'=>$GLOBALS['library'], 'version'=>'stub'); }
function curl_init($url) { return true; }
function curl_setopt_array($ch, $value) { $GLOBALS['options'] = $value; }
function curl_exec($ch) { $GLOBALS['calls']++; return '{"res_cd":"0000"}'; }
function curl_getinfo($ch, $option) { return 200; }
function curl_close($ch) {}
$count = 0;
function verify($ok) { global $count; if (!$ok) throw new Exception('TLS 1.2 fallback check failed'); $count++; }

verify(!defined('CURL_SSLVERSION_TLSv1_2'));
$client = new G5_KCP_REST_Client(array('test'=>true));

// 상수가 없어도 실행 중인 libcurl이 7.34 이상이면 libcurl의 TLS 1.2 값으로 전송한다.
foreach (array(0x072200, 0x075000) as $library) {
    $before = $calls;
    $result = $client->post('payment', array('ordr_mony'=>'1004'));
    verify($calls === $before + 1 && $result['res_cd'] === '0000');
    verify($options[CURLOPT_SSLVERSION] === 6);
    verify($options[CURLOPT_SSL_VERIFYPEER] === true && $options[CURLOPT_SSL_VERIFYHOST] === 2);
}

// TLS 1.2를 지정할 수 없는 libcurl이면 KCP로 전송하지 않는다.
foreach (array(0x072100, 0x071d00) as $library) {
    $before = $calls; $failed = false;
    try { $client->post('payment', array('ordr_mony'=>'1004')); } catch (Exception $e) { $failed = $e->getMessage() === 'KCP requires cURL TLS 1.2'; }
    verify($failed && $calls === $before);
}
echo 'OK '.$count." TLS 1.2 fallback checks\n";
