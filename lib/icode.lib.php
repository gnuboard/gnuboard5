<?php
if (!defined('_GNUBOARD_')) exit;

/**
 * 아이코드 문자(SMS/LMS) 소켓 연동
 *
 * 아이코드는 문자 전용 업체다. 알림톡은 보내지 않는다(업체 정의에 alimtalk이 없다).
 *
 * - 토큰키 방식(JSON): ICODE_JSON_SOCKET_HOST:ICODE_JSON_SOCKET_PORT
 *   요청 '06' + JSON 길이(4자리) + JSON(key, tel, cb, msg, title, date). 본문은 UTF-8, LMS는 2000바이트까지다.
 * - 구버전(아이디·비밀번호): cf_icode_server_ip. 고정 길이 EUC-KR 전문이며 SMS 80바이트, LMS 1500바이트까지다.
 *   접속 포트는 요금제(충전제·정액제)와 문자 종류에 따라 다르다.
 * - 응답: 명령(2) + 본문 길이(4) + 결과코드(2) + 수신번호(토큰키 12, 구버전 11) + 메시지 번호
 *   결과코드 00은 아이코드가 접수했다는 뜻이다. 단말 도달 결과는 아이코드 사이트에서 확인한다.
 *
 * lib/icode.sms.lib.php, lib/icode.lms.lib.php의 SMS·LMS 클래스는 직접 만든 스킨의 호환용이며 여기서는 쓰지 않는다.
 */

if (!defined('ICODE_JSON_SOCKET_HOST')) {
    define('ICODE_JSON_SOCKET_HOST', '211.172.232.124');
}
if (!defined('ICODE_JSON_SOCKET_PORT')) {
    define('ICODE_JSON_SOCKET_PORT', '9201');
}
if (!defined('G5_ICODE_TIMEOUT')) {
    define('G5_ICODE_TIMEOUT', 10);
}

// 대역 서버로 시험할 때만 먼저 정의한다. 아이코드가 인증서 확인이 되는 https를 제공하지 않아 기존처럼 http를 쓴다.
if (!defined('G5_ICODE_USERINFO_URL')) {
    define('G5_ICODE_USERINFO_URL', 'http://www.icodekorea.com/res/userinfo.php');
}

define('G5_ICODE_SERVER_IP', '211.172.232.124');
define('G5_ICODE_SMS_MAX_BYTES', 90);
define('G5_ICODE_OLD_SMS_MAX_BYTES', 80);
define('G5_ICODE_LMS_BYTES', 2000);
define('G5_ICODE_OLD_LMS_BYTES', 1500);
define('G5_ICODE_SUBJECT_MAX_BYTES', 30);
define('G5_ICODE_SUCCESS_CODE', '00');

/**
 * 저장된 아이코드 계정 값.
 *
 * @return array token, id, password
 */
function icode_credentials()
{
    global $config;

    return array(
        'token' => isset($config['cf_icode_token_key']) ? trim((string) $config['cf_icode_token_key']) : '',
        'id' => isset($config['cf_icode_id']) ? trim((string) $config['cf_icode_id']) : '',
        'password' => isset($config['cf_icode_pw']) ? (string) $config['cf_icode_pw'] : '',
    );
}

/**
 * 토큰키 또는 구버전 아이디·비밀번호가 있는지 확인한다.
 *
 * @return bool
 */
function icode_is_configured()
{
    $credentials = icode_credentials();

    return $credentials['token'] !== '' || ($credentials['id'] !== '' && $credentials['password'] !== '');
}

/**
 * 결과 코드의 관리자용 문구.
 *
 * @param string $code
 * @return string
 */
function icode_code_message($code)
{
    $messages = array(
        '00' => '접수되었습니다.',
        '02' => '형식이 잘못되어 아이코드가 접수하지 않았습니다.',
        '23' => '인증 정보, 발신번호, 전송 일시 등 데이터가 올바르지 않습니다.',
        '97' => '아이코드 잔여 코인이 부족합니다.',
        '98' => '아이코드 사용기간이 만료되었습니다.',
        '99' => '아이코드 인증에 실패했습니다. 계정 설정을 확인해 주세요.',
        'E_CONFIG' => '아이코드 토큰키 또는 아이디·비밀번호 설정이 없습니다.',
        'E_PARAM' => '수신번호, 발신번호 또는 내용이 올바르지 않습니다.',
        'E_CONNECT' => '아이코드 서버에 연결하지 못했습니다.',
        'E_RESPONSE' => '아이코드 응답을 받지 못했습니다. 접수되었을 수 있으니 아이코드 사이트의 전송내역을 확인해 주세요.',
    );

    return isset($messages[$code]) ? $messages[$code] : '아이코드가 발송을 접수하지 않았습니다. (결과코드 '.$code.')';
}

/**
 * 전문의 고정 길이 칸에 맞춰 뒤를 공백으로 채운다. 넘치면 자른다.
 *
 * @param string $value
 * @param int $size 바이트
 * @return string
 */
function icode_pad($value, $size)
{
    return str_pad(substr((string) $value, 0, $size), $size, ' ');
}

/**
 * 소켓에서 정해진 바이트 수를 읽는다. 연결이 끊기거나 제한 시간이 지나면 그때까지 읽은 값을 돌려준다.
 *
 * @param resource $socket
 * @param int $length
 * @param float $deadline microtime(true) 기준 마감 시각
 * @return string
 */
function icode_read($socket, $length, $deadline)
{
    $data = '';
    while (strlen($data) < $length) {
        $left = $deadline - microtime(true);
        if ($left <= 0) {
            break;
        }
        stream_set_timeout($socket, (int) $left, (int) (($left - (int) $left) * 1000000));
        $chunk = fread($socket, $length - strlen($data));
        if ($chunk === false || $chunk === '') {
            break;
        }
        $data .= $chunk;
    }

    return $data;
}

/**
 * 전문 1건을 보내고 응답을 해석한다.
 *
 * @param string $host
 * @param int $port
 * @param string $packet
 * @param int $recv_size 응답의 수신번호 칸 길이
 * @return array code, messagekey
 */
function icode_request($host, $port, $packet, $recv_size)
{
    $result = array('code' => 'E_CONNECT', 'messagekey' => '');

    if (!function_exists('fsockopen')) {
        return $result;
    }

    $timeout = max(1, (int) G5_ICODE_TIMEOUT);
    $errno = 0;
    $errstr = '';
    $socket = @fsockopen($host, (int) $port, $errno, $errstr, $timeout);
    if (!$socket) {
        return $result;
    }

    // 여기부터는 아이코드가 접수했을 수 있으므로 연결 실패와 구분한다.
    $result['code'] = 'E_RESPONSE';
    $deadline = microtime(true) + $timeout;
    stream_set_timeout($socket, $timeout);

    $sent = 0;
    $total = strlen($packet);
    while ($sent < $total) {
        $written = @fwrite($socket, substr($packet, $sent));
        if ($written === false || $written === 0) {
            fclose($socket);
            return $result;
        }
        $sent += $written;
    }

    $header = icode_read($socket, 6, $deadline);
    $length = strlen($header) === 6 ? (int) trim(substr($header, 2, 4)) : 0;
    $body = $length >= 2 && $length <= 1024 ? icode_read($socket, $length, $deadline) : '';
    fclose($socket);

    $code = substr($body, 0, 2);
    if (!preg_match('/^[0-9]{2}$/', $code)) {
        return $result;
    }

    $result['code'] = $code;
    if ($code === G5_ICODE_SUCCESS_CODE) {
        $result['messagekey'] = trim((string) substr($body, 2 + $recv_size));
    }

    return $result;
}

/**
 * 구버전 계정의 요금제와 잔액을 조회한다. 발송마다 조회하지 않도록 캐시한다.
 * 토큰키만으로는 조회할 수 없다.
 *
 * @return array success, payment(A 충전제, C 정액제), coin(잔액, 원)
 */
function icode_userinfo()
{
    static $results = array();

    $credentials = icode_credentials();
    $result = array('success' => false, 'payment' => '', 'coin' => 0);
    if ($credentials['id'] === '' || $credentials['password'] === '') {
        return $result;
    }

    $cache_key = 'icode-userinfo-'.md5($credentials['id'].'|'.$credentials['password']);
    if (isset($results[$cache_key])) {
        return $results[$cache_key];
    }
    $cached = function_exists('g5_get_cache') ? g5_get_cache($cache_key) : false;
    if (is_array($cached) && isset($cached['success'], $cached['payment'], $cached['coin'])) {
        return $results[$cache_key] = $cached;
    }

    $response = icode_userinfo_request($credentials['id'], $credentials['password']);
    $fields = explode(';', trim((string) $response));
    if (count($fields) >= 4 && (string) (int) $fields[0] === trim($fields[0]) && (int) $fields[0] === 0) {
        $result = array('success' => true, 'payment' => trim($fields[3]), 'coin' => (int) $fields[1]);
    }

    $results[$cache_key] = $result;
    if (function_exists('g5_set_cache')) {
        g5_set_cache($cache_key, $result, $result['success'] ? 600 : 60);
    }

    return $result;
}

/**
 * 아이코드 회원 정보 조회 요청.
 *
 * @param string $id
 * @param string $password
 * @return string 응답 본문. 실패하면 빈 문자열
 */
function icode_userinfo_request($id, $password)
{
    if (!function_exists('curl_init')) {
        return '';
    }

    $ch = curl_init(G5_ICODE_USERINFO_URL.'?userid='.rawurlencode($id).'&userpw='.rawurlencode($password));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    return is_string($body) && $status === 200 ? $body : '';
}

/**
 * 구버전 계정이 정액제인지 확인한다. 조회하지 못하면 예전에 저장된 포트(7296 정액제)로 판단한다.
 *
 * @return bool
 */
function icode_is_flat_rate()
{
    global $config;

    $userinfo = icode_userinfo();
    if ($userinfo['success'] && $userinfo['payment'] !== '') {
        return $userinfo['payment'] === 'C';
    }

    return isset($config['cf_icode_server_port']) && (string) $config['cf_icode_server_port'] === '7296';
}

/**
 * 토큰키 방식(JSON) 전문.
 *
 * @param string $token
 * @param string $recv
 * @param string $send
 * @param string $message UTF-8
 * @param string $subject UTF-8(LMS만)
 * @param string $date 예약 일시(YmdHi). 즉시 발송이면 빈 값
 * @return string 만들 수 없으면 빈 문자열
 */
function icode_json_packet($token, $recv, $send, $message, $subject, $date)
{
    $json = json_encode(array(
        'key' => $token,
        'tel' => $recv,
        'cb' => icode_pad($send, 11),
        'msg' => $message,
        'title' => $subject,
        'date' => $date,
    ));

    if ($json === false || strlen($json) > 9999) {
        return '';
    }

    return '06'.str_pad((string) strlen($json), 4, '0', STR_PAD_LEFT).$json;
}

/**
 * 아이코드로 문자 1건을 발송 요청한다.
 *
 * @param string $recv 수신번호
 * @param string $send 발신번호(아이코드에 사전 등록된 번호)
 * @param string $message UTF-8 본문
 * @param array $options subject(LMS 제목), allow_lms(기본값: 전송유형이 LMS인지), sendtime(unixtime)
 * @return array success, code, message, description, messagekey(아이코드 메시지 번호), refkey(사용 안 함), type
 */
function icode_send($recv, $send, $message, $options = array())
{
    global $config;

    $result = array(
        'success' => false,
        'code' => '',
        'message' => '',
        'description' => '',
        'messagekey' => '',
        'refkey' => '',
        'type' => '',
    );

    $credentials = icode_credentials();
    $use_token = $credentials['token'] !== '';
    $recv = preg_replace('/[^0-9]/', '', (string) $recv);
    $send = preg_replace('/[^0-9]/', '', (string) $send);
    $message = str_replace(array("\r\n", "\r"), "\n", (string) $message);

    if (!icode_is_configured()) {
        $result['code'] = 'E_CONFIG';
    } elseif (!preg_match('/^01[0-9]{8,9}$/', $recv) || strlen($send) < 8 || strlen($send) > 11
        || trim($message) === '' || !preg_match('//u', $message)) {
        $result['code'] = 'E_PARAM';
    }
    if ($result['code'] !== '') {
        $result['message'] = icode_code_message($result['code']);
        return $result;
    }

    $allow_lms = isset($options['allow_lms']) ? (bool) $options['allow_lms'] : (isset($config['cf_sms_type']) && $config['cf_sms_type'] === 'LMS');
    $is_lms = $allow_lms && g5_sms_byte_length($message) > G5_ICODE_SMS_MAX_BYTES;
    $result['type'] = $is_lms ? 'lms' : 'sms';

    // 제목의 꺾쇠와 줄바꿈은 일부 단말에서 수신 실패의 원인이 된다.
    $subject = '';
    if ($is_lms && isset($options['subject'])) {
        $subject = trim(str_replace(array("\r\n", "\r", "\n", '<', '>'), array(' ', ' ', ' ', '[', ']'), (string) $options['subject']));
        $subject = g5_sms_cut_bytes($subject, G5_ICODE_SUBJECT_MAX_BYTES);
    }

    // 지난 시각은 예약하지 않고 바로 보낸다.
    $date = !empty($options['sendtime']) && (int) $options['sendtime'] > time() ? date('YmdHi', (int) $options['sendtime']) : '';

    if ($use_token) {
        $message = g5_sms_cut_bytes($message, $is_lms ? G5_ICODE_LMS_BYTES : G5_ICODE_SMS_MAX_BYTES);
        $packet = icode_json_packet($credentials['token'], $recv, $send, $message, $subject, $date);
        if ($packet === '') {
            $result['code'] = 'E_PARAM';
            $result['message'] = icode_code_message('E_PARAM');
            return $result;
        }
        $response = icode_request(ICODE_JSON_SOCKET_HOST, ICODE_JSON_SOCKET_PORT, $packet, 12);
    } else {
        $host = !empty($config['cf_icode_server_ip']) ? trim($config['cf_icode_server_ip']) : G5_ICODE_SERVER_IP;
        $flat_rate = icode_is_flat_rate();
        $head = '01144 '.icode_pad($credentials['id'], 10).icode_pad($credentials['password'], 10).icode_pad($recv, 11).icode_pad($send, 11);

        if ($is_lms) {
            $port = $flat_rate ? 8300 : 8200;
            $body = icode_pad(g5_sms_to_euckr($subject), 30).icode_pad($date, 12)
                .icode_pad(g5_sms_to_euckr(g5_sms_cut_bytes($message, G5_ICODE_OLD_LMS_BYTES)), G5_ICODE_OLD_LMS_BYTES);
        } elseif ($allow_lms) {
            // 전송유형이 LMS인 구버전 계정의 단문은 90바이트를 받는 포트로 보낸다.
            $port = $flat_rate ? 6291 : 6295;
            $body = icode_pad($credentials['id'], 10).icode_pad($date, 12)
                .icode_pad(g5_sms_to_euckr(g5_sms_cut_bytes($message, G5_ICODE_SMS_MAX_BYTES)), G5_ICODE_SMS_MAX_BYTES);
        } else {
            $port = $flat_rate ? 7296 : 7295;
            $body = icode_pad($credentials['id'], 10).icode_pad($date, 12)
                .icode_pad(g5_sms_to_euckr(g5_sms_cut_bytes($message, G5_ICODE_OLD_SMS_MAX_BYTES)), G5_ICODE_OLD_SMS_MAX_BYTES);
        }
        $response = icode_request($host, $port, $head.$body, 11);
    }

    $result['code'] = $response['code'];
    $result['messagekey'] = $response['messagekey'];
    $result['success'] = $result['code'] === G5_ICODE_SUCCESS_CODE;
    $result['message'] = icode_code_message($result['code']);

    return $result;
}

/**
 * 쇼핑몰 현황의 SMS 잔여 문구(업체 정의 remain). 토큰키만 있으면 잔액을 조회할 수 없다.
 *
 * @return string
 */
function icode_remain_text()
{
    $credentials = icode_credentials();
    if ($credentials['id'] === '' || $credentials['password'] === '') {
        return '아이코드 사이트에서 확인';
    }

    $userinfo = icode_userinfo();
    if (!$userinfo['success']) {
        return '조회 실패';
    }

    return $userinfo['payment'] === 'C' ? '정액제' : '잔액 '.number_format($userinfo['coin']).'원';
}

/**
 * 관리자 설정 저장 시 아이코드 계정 갱신 SQL 조각을 만든다.
 *
 * 토큰키와 비밀번호는 화면에 내보내지 않으므로 빈 값이면 기존 값을 유지하고, 삭제 체크 시에만 지운다.
 *
 * @param array $ori_config 저장 전 g5_config 행
 * @return string ", cf_icode_id = '...'" 형식. 입력란이 없으면 빈 문자열
 */
function icode_admin_config_sql($ori_config)
{
    foreach (array('cf_icode_id', 'cf_icode_pw', 'cf_icode_server_ip', 'cf_icode_server_port', 'cf_icode_token_key') as $column) {
        if (!is_array($ori_config) || !array_key_exists($column, $ori_config)) {
            if (isset($_POST['cf_sms_use']) && $_POST['cf_sms_use'] === 'icode') {
                alert('아이코드 설정 컬럼이 없습니다. 관리자 > DB업그레이드를 먼저 실행해 주세요.');
            }
            return '';
        }
    }

    // 계정 입력란이 없는 화면에서 저장할 때는 계정을 건드리지 않는다.
    if (!isset($_POST['cf_icode_id']) || !is_string($_POST['cf_icode_id'])) {
        return '';
    }

    $id = substr(preg_replace('/[^A-Za-z0-9_\-\.@]/', '', stripslashes($_POST['cf_icode_id'])), 0, 50);
    $sql = ", cf_icode_id = '".sql_real_escape_string($id)."'";

    foreach (array('cf_icode_pw' => 255, 'cf_icode_token_key' => 100) as $column => $max) {
        if (!empty($_POST[$column.'_delete'])) {
            $sql .= ", {$column} = ''";
        } elseif (isset($_POST[$column]) && is_string($_POST[$column]) && trim($_POST[$column]) !== '') {
            $value = substr(str_replace(array("\r", "\n"), '', trim(stripslashes($_POST[$column]))), 0, $max);
            $sql .= ", {$column} = '".sql_real_escape_string($value)."'";
        }
    }

    // SMS·LMS 클래스를 직접 쓰는 예전 스킨이 접속 값을 설정에서 읽으므로 비어 있으면 기본값을 채운다.
    if (isset($_POST['cf_sms_use']) && $_POST['cf_sms_use'] === 'icode') {
        if ((string) $ori_config['cf_icode_server_ip'] === '') {
            $sql .= ", cf_icode_server_ip = '".G5_ICODE_SERVER_IP."'";
        }
        if ((string) $ori_config['cf_icode_server_port'] === '') {
            $sql .= ", cf_icode_server_port = '7295'";
        }
    }

    return $sql;
}
