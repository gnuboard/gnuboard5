<?php
if (!defined('_GNUBOARD_')) exit;

// NHN KCP는 2027-01-04부터 HTTP와 TLS 1.2 미만 접속을 차단한다.
// 테스트 거래등록 서버는 이미 TLS 1.2 미만을 거부하므로, 결제 요청 없이 접속만으로 서버 환경을 확인할 수 있다.
define('KCP_TLS_CHECK_HOST', 'testsmpay.kcp.co.kr');

// 모바일 거래등록(SOAP) 실패 문구. 응답을 쉼표로 나누어 읽으므로 쉼표를 넣지 않는다.
function kcp_soap_fault_message($code, $message)
{
    // SoapClient는 접속과 TLS 협상 실패를 모두 아래 문구로 알린다.
    if ($code === 'HTTP' && preg_match('/could not connect|ssl/i', (string)$message))
        return 'KCP 결제 서버에 연결하지 못했습니다. 쇼핑몰 관리자에게 문의해 주십시오. (서버의 TLS 1.2 지원과 외부 접속 확인 필요)';

    return 'KCP 거래등록 중 오류가 발생했습니다. 잠시 후 다시 시도해 주십시오.';
}

// 접속 오류 문구로 원인을 나눈다. 구분할 수 없으면 unknown이다.
function kcp_tls_classify_error($error)
{
    $error = (string)$error;
    if (preg_match('/certificate|peer name|did not match|CN_match|cafile/i', $error)) return 'certificate';
    if (preg_match('/timed? ?out/i', $error)) return 'unknown';
    if (preg_match('/protocol|handshake|ssl routines|connection reset|unsupported|cipher/i', $error)) return 'tls';
    return 'unknown';
}

function kcp_tls_curl_status($errno)
{
    if ($errno === 0) return 'ok';
    if (in_array($errno, array(5, 6, 7, 28), true)) return 'connect';
    if (in_array($errno, array(51, 60, 77), true)) return 'certificate';
    if (in_array($errno, array(4, 35, 59), true)) return 'tls';
    return 'unknown';
}

// 경고 문구를 화면에 출력하지 않고 모아서 접속 결과와 함께 돌려준다.
function kcp_tls_open($address, $timeout)
{
    $GLOBALS['kcp_tls_warnings'] = '';
    set_error_handler('kcp_tls_collect_warning');
    $errno = 0;
    $errstr = '';
    // SoapClient와 같은 조건이 되도록 PHP 기본 인증서 설정을 그대로 쓴다.
    $socket = stream_socket_client($address, $errno, $errstr, $timeout);
    restore_error_handler();
    $error = $GLOBALS['kcp_tls_warnings'].' '.$errstr;
    unset($GLOBALS['kcp_tls_warnings']);
    if ($socket === false) return array(false, $error);
    fclose($socket);
    return array(true, $error);
}

function kcp_tls_collect_warning($errno, $errstr)
{
    $GLOBALS['kcp_tls_warnings'] .= ' '.$errstr;
    return true;
}

// 기존 결제 모듈의 모바일 SOAP은 PHP OpenSSL로 접속한다.
function kcp_tls_check_openssl($host, $port, $timeout)
{
    if (!extension_loaded('openssl') || !class_exists('SoapClient') || !function_exists('stream_socket_client')) return 'extension';
    list($opened, $error) = kcp_tls_open('ssl://'.$host.':'.$port, $timeout);
    if ($opened) return 'ok';
    // TLS 없이도 연결되지 않으면 방화벽이나 DNS 문제이다.
    list($reachable) = kcp_tls_open('tcp://'.$host.':'.$port, $timeout);
    return $reachable ? kcp_tls_classify_error($error) : 'connect';
}

// REST API는 cURL로 접속한다. 연결과 TLS 협상만 하고 HTTP 요청은 보내지 않는다.
function kcp_tls_check_curl($host, $port, $timeout)
{
    if (!function_exists('curl_init') || !extension_loaded('openssl')) return 'extension';
    $tls12 = kcp_rest_curl_tls12();
    if ($tls12 === false) return 'tls';
    $ch = curl_init('https://'.$host.':'.$port.'/');
    if (!$ch) return 'unknown';
    curl_setopt($ch, CURLOPT_CONNECT_ONLY, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_SSLVERSION, $tls12);
    curl_exec($ch);
    $status = kcp_tls_curl_status(curl_errno($ch));
    if (PHP_VERSION_ID < 80000) curl_close($ch);
    return $status;
}

function kcp_tls_check($api, $host = KCP_TLS_CHECK_HOST, $port = 443, $timeout = 5)
{
    return $api === 'rest' ? kcp_tls_check_curl($host, $port, $timeout) : kcp_tls_check_openssl($host, $port, $timeout);
}

function kcp_tls_check_message($status)
{
    $messages = array(
        'ok' => 'TLS 1.2 이상으로 KCP 서버에 접속할 수 있습니다.',
        'tls' => 'TLS 1.2 연결에 실패했습니다. 호스팅사에 PHP의 OpenSSL과 cURL이 TLS 1.2 이상을 지원하는지 문의해 주십시오.',
        'certificate' => 'KCP 서버 인증서를 확인하지 못했습니다. 호스팅사에 루트 인증서(CA) 갱신을 요청해 주십시오.',
        'connect' => 'KCP 서버에 연결하지 못했습니다. 호스팅사에 외부 443 포트 접속 허용 여부를 문의해 주십시오.',
        'extension' => '접속에 필요한 PHP 확장모듈이 없습니다. KCP 결제 모듈은 OpenSSL과 SOAP이, KCP REST API는 OpenSSL과 cURL이 필요합니다.'
    );
    return isset($messages[$status]) ? $messages[$status] : '접속에 실패했으나 원인을 확인하지 못했습니다. 잠시 후 다시 확인하고, 계속 실패하면 호스팅사에 TLS 1.2 외부 접속 지원 여부를 문의해 주십시오.';
}
