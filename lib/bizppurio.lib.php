<?php
if (!defined('_GNUBOARD_')) exit;

/**
 * 비즈뿌리오(다우기술) 메시지 API v3 연동
 *
 * - 인증 토큰: POST {G5_BIZPPURIO_API_URL}/v1/token
 *   Authorization: Basic base64(계정:비밀번호), 응답 accesstoken·type(Bearer)·expired(yyyyMMddHHmmss), 24시간 유효
 * - 메시지 발송: POST {G5_BIZPPURIO_API_URL}/v3/message
 *   Authorization: Bearer {accesstoken}, 응답 code·description·messagekey·refkey
 * - 응답 code 1000은 비즈뿌리오가 요청을 접수했다는 뜻이다. 단말 도달 결과는 비즈뿌리오 리포트(웹훅·폴링)나 사이트에서 확인한다.
 * - SMS 본문은 EUC-KR 기준 90바이트, LMS 본문은 2000바이트, LMS 제목은 64바이트까지다.
 * - 비즈뿌리오 사이트 [비즈라운지] > [모듈연동 환경설정]의 IP주소에 이 서버의 접속 IP를 등록해야 한다(미등록 3000, 불일치 3010).
 *   계정은 비즈뿌리오 아이디, 비밀번호는 같은 화면에서 정하는 모듈 비밀번호(사이트 로그인 비밀번호와 별개)다.
 * - 발신번호는 비즈뿌리오에 사전 등록된 번호만 쓸 수 있다.
 * - 알림톡(type at)은 발신 프로필 키(senderkey)와 카카오 검수를 통과한 템플릿 코드로 보내며,
 *   본문(message)은 변수를 채운 결과가 승인된 템플릿과 글자 하나까지 같아야 한다(최대 1300자).
 *   실패하면 비즈뿌리오가 resend·recontent에 지정한 SMS/LMS로 자동 대체 발송한다.
 *
 * 참고: https://bizppurio.github.io/bizapi/ , https://biztech.gitbook.io/webapi
 */

// 검수(테스트) 서버를 쓰려면 config.php 등에서 먼저 'https://dev-api.bizppurio.com'으로 정의한다.
if (!defined('G5_BIZPPURIO_API_URL')) {
    define('G5_BIZPPURIO_API_URL', 'https://api.bizppurio.com');
}
if (!defined('G5_BIZPPURIO_TIMEOUT')) {
    define('G5_BIZPPURIO_TIMEOUT', 10);
}

define('G5_BIZPPURIO_SMS_MAX_BYTES', 90);
define('G5_BIZPPURIO_LMS_MAX_BYTES', 2000);
define('G5_BIZPPURIO_SUBJECT_MAX_BYTES', 64);
define('G5_BIZPPURIO_SUCCESS_CODE', '1000');

/**
 * 비즈뿌리오 계정과 비밀번호가 설정되어 있는지 확인한다.
 *
 * @return bool
 */
function bizppurio_is_configured()
{
    global $config;

    return !empty($config['cf_bizppurio_account']) && isset($config['cf_bizppurio_password']) && $config['cf_bizppurio_password'] !== '';
}

/**
 * 문자열을 비즈뿌리오 길이 기준(EUC-KR, 확장 완성형 CP949)으로 바꾼다.
 * CP949로 표현할 수 없는 문자(이모지 등)는 1바이트 '?'로 센다.
 *
 * @param string $str UTF-8 문자열
 * @return string
 */
function bizppurio_to_euckr($str)
{
    if (function_exists('mb_convert_encoding')) {
        $converted = mb_convert_encoding($str, 'CP949', 'UTF-8');
        if ($converted !== false) {
            return $converted;
        }
    }

    $converted = @iconv('UTF-8', 'CP949//TRANSLIT', $str);

    return $converted === false ? $str : $converted;
}

/**
 * EUC-KR 기준 바이트 수를 구한다.
 *
 * @param string $str UTF-8 문자열
 * @return int
 */
function bizppurio_byte_length($str)
{
    return strlen(bizppurio_to_euckr($str));
}

/**
 * EUC-KR 기준 최대 바이트 수에 맞춰 문자 단위로 자른다.
 *
 * @param string $str UTF-8 문자열
 * @param int $max_bytes
 * @return string
 */
function bizppurio_cut_bytes($str, $max_bytes)
{
    if (bizppurio_byte_length($str) <= $max_bytes) {
        return $str;
    }

    $chars = preg_split('//u', $str, -1, PREG_SPLIT_NO_EMPTY);
    if ($chars === false) {
        return substr($str, 0, $max_bytes);
    }

    $result = '';
    $bytes = 0;
    foreach ($chars as $char) {
        $char_bytes = bizppurio_byte_length($char);
        if ($bytes + $char_bytes > $max_bytes) {
            break;
        }
        $result .= $char;
        $bytes += $char_bytes;
    }

    return $result;
}

/**
 * 결과 코드를 관리자가 읽을 수 있는 문구로 바꾼다.
 *
 * @param string $code
 * @param string $description 비즈뿌리오 응답의 description
 * @return string
 */
function bizppurio_code_message($code, $description = '')
{
    $messages = array(
        '1000' => '비즈뿌리오에 발송 요청이 접수되었습니다.',
        '2000' => '메시지 형식이 올바르지 않습니다.',
        '3000' => '접속 허용 IP가 등록되지 않았습니다. 비즈뿌리오 [비즈라운지] > [모듈연동 환경설정]에 서버 IP를 등록해 주세요.',
        '3001' => 'Basic 인증 정보가 올바르지 않습니다.',
        '3002' => '인증 토큰이 올바르지 않습니다.',
        '3003' => '접속 IP가 올바르지 않습니다.',
        '3004' => '계정이 올바르지 않습니다.',
        '3005' => 'Bearer 인증 정보가 올바르지 않습니다.',
        '3006' => '비즈뿌리오 계정이 없습니다.',
        '3007' => '비즈뿌리오 비밀번호가 올바르지 않습니다. 사이트 로그인 비밀번호가 아니라 모듈 비밀번호를 입력해야 합니다.',
        '3008' => '동시 접속 수를 넘었습니다.',
        '3009' => '비즈뿌리오 계정이 중지되었습니다.',
        '3010' => '접속 허용 IP와 서버 IP가 다릅니다. 비즈뿌리오 [비즈라운지] > [모듈연동 환경설정]에 서버 IP를 등록해 주세요.',
        '3014' => '요청 데이터 형식이 올바르지 않습니다.',
        '3015' => '지원하지 않는 발송 유형입니다.',
        '5002' => '요청 한도를 넘었습니다. 잠시 뒤 다시 시도해 주세요.',
        '9000' => '비즈뿌리오에서 알 수 없는 오류가 발생했습니다.',
        '9014' => '알림톡 발신 프로필 키가 올바르지 않습니다.',
        '9015' => '알림톡 발신 프로필 키가 없습니다.',
        '9016' => '알림톡 템플릿 코드가 없습니다.',
        '7103' => '알림톡 발신 프로필 키가 올바르지 않습니다.',
        '7204' => '알림톡 본문이 승인된 템플릿과 다릅니다.',
        '7315' => '알림톡 템플릿을 찾을 수 없습니다.',
        '7327' => '알림톡 버튼이 승인된 템플릿과 다릅니다.',
        '7328' => '알림톡 강조표기 제목이 승인된 템플릿과 다릅니다.',
        '7414' => '유효한 알림톡 발신 프로필을 찾을 수 없습니다.',
        '9070' => '비즈뿌리오 선불 잔액이 부족합니다.',
        'E_CONFIG' => '비즈뿌리오 계정 설정이 없습니다.',
        'E_CURL' => 'PHP curl 확장이 없어 비즈뿌리오에 연결할 수 없습니다.',
        'E_PARAM' => '수신번호, 발신번호 또는 내용이 올바르지 않습니다.',
        'E_HTTP' => '비즈뿌리오 서버와 통신하지 못했습니다.',
        'E_RESPONSE' => '비즈뿌리오 응답을 해석하지 못했습니다.',
        'E_TOKEN' => '비즈뿌리오 인증 토큰을 받지 못했습니다.',
    );

    $code = (string) $code;
    if (isset($messages[$code])) {
        return $messages[$code];
    }

    return $description !== '' ? $description : '비즈뿌리오 발송이 실패했습니다.(코드 '.$code.')';
}

/**
 * 비즈뿌리오 API에 JSON POST 요청을 보낸다.
 *
 * @param string $path /v1/token 등
 * @param array $headers
 * @param string $body
 * @return array array('status' => int, 'data' => array|null, 'error' => string)
 */
function bizppurio_http_post($path, $headers, $body)
{
    $result = array('status' => 0, 'data' => null, 'error' => '');

    if (!function_exists('curl_init')) {
        $result['error'] = 'E_CURL';
        return $result;
    }

    $ch = curl_init(rtrim(G5_BIZPPURIO_API_URL, '/').$path);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, (int) G5_BIZPPURIO_TIMEOUT);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if (function_exists('g5_curl_tls_verify')) {
        g5_curl_tls_verify($ch); // 인증서·호스트명 검증, G5_TLS_CA_FILE 적용
    } else {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    }

    $response = curl_exec($ch);
    $result['status'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($response === false) {
        $result['error'] = 'E_HTTP';
        curl_close($ch);
        return $result;
    }
    curl_close($ch);

    $data = json_decode($response, true);
    if (!is_array($data)) {
        $result['error'] = 'E_RESPONSE';
        return $result;
    }

    $result['data'] = $data;

    return $result;
}

/**
 * 토큰 캐시 키. 계정·비밀번호·API 주소가 바뀌면 새 토큰을 받는다.
 *
 * @return string
 */
function bizppurio_token_cache_key()
{
    global $config;

    return 'bizppurio-token-'.md5(G5_BIZPPURIO_API_URL.'|'.$config['cf_bizppurio_account'].'|'.$config['cf_bizppurio_password']);
}

/**
 * 인증 토큰을 받는다. 같은 요청 안에서는 메모리에, 요청 사이에는 파일 캐시에 만료 1분 전까지 보관한다.
 *
 * @param bool $refresh true면 보관된 토큰을 버리고 새로 받는다.
 * @param string $error 실패 코드
 * @return string 실패하면 빈 문자열
 */
function bizppurio_get_token($refresh = false, &$error = '')
{
    global $config;
    static $tokens = array();

    $error = '';

    if (!bizppurio_is_configured()) {
        $error = 'E_CONFIG';
        return '';
    }

    $cache_key = bizppurio_token_cache_key();
    $now = time();

    if ($refresh) {
        unset($tokens[$cache_key]);
        if (function_exists('g5_delete_cache')) {
            g5_delete_cache($cache_key);
        }
    } else {
        if (isset($tokens[$cache_key]) && $tokens[$cache_key]['expires'] > $now) {
            return $tokens[$cache_key]['token'];
        }

        if (function_exists('g5_get_cache')) {
            $cached = g5_get_cache($cache_key);
            if (is_array($cached) && !empty($cached['token']) && isset($cached['expires']) && $cached['expires'] > $now) {
                $tokens[$cache_key] = $cached;
                return $cached['token'];
            }
        }
    }

    $headers = array(
        'Content-Type: application/json; charset=utf-8',
        'Authorization: Basic '.base64_encode($config['cf_bizppurio_account'].':'.$config['cf_bizppurio_password']),
    );

    $response = bizppurio_http_post('/v1/token', $headers, '');

    if ($response['error']) {
        $error = $response['error'];
        return '';
    }

    $data = $response['data'];
    if (empty($data['accesstoken'])) {
        $error = isset($data['code']) ? (string) $data['code'] : 'E_TOKEN';
        return '';
    }

    // expired는 yyyyMMddHHmmss(한국 시간)이다. 해석하지 못하면 24시간보다 짧게 23시간으로 본다.
    $expires = $now + 23 * 3600;
    if (isset($data['expired']) && preg_match('/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})$/', $data['expired'], $m)) {
        $parsed = mktime((int) $m[4], (int) $m[5], (int) $m[6], (int) $m[2], (int) $m[3], (int) $m[1]);
        if ($parsed && $parsed > $now) {
            $expires = $parsed;
        }
    }
    $expires -= 60;

    $tokens[$cache_key] = array('token' => $data['accesstoken'], 'expires' => $expires);

    if (function_exists('g5_set_cache') && $expires > $now) {
        g5_set_cache($cache_key, $tokens[$cache_key], $expires - $now);
    }

    return $data['accesstoken'];
}

/**
 * 발송 요청 본문을 만든다.
 *
 * @param string $recv 수신번호(숫자)
 * @param string $send 발신번호(숫자)
 * @param string $message UTF-8 본문
 * @param array $options subject, allow_lms, sendtime, refkey,
 *                       alimtalk(senderkey, templatecode, message, title, button, resend: 이 값이 있으면 알림톡으로 보내고 $message는 대체 문자로 쓴다)
 * @return array 요청 배열
 */
function bizppurio_build_message($recv, $send, $message, $options = array())
{
    global $config;

    $allow_lms = isset($options['allow_lms']) ? (bool) $options['allow_lms'] : (isset($config['cf_sms_type']) && $config['cf_sms_type'] === 'LMS');
    $subject = isset($options['subject']) ? trim((string) $options['subject']) : '';

    $message = str_replace(array("\r\n", "\r"), "\n", (string) $message);

    $refkey = isset($options['refkey']) && $options['refkey'] !== '' ? substr(preg_replace('/[^0-9A-Za-z_\-]/', '', $options['refkey']), 0, 32) : '';
    if ($refkey === '') {
        $refkey = bin2hex(random_bytes(16));
    }

    $request = array(
        'account' => $config['cf_bizppurio_account'],
        'refkey' => $refkey,
        'from' => $send,
        'to' => $recv,
    );

    $text_type = '';
    $text_content = array();
    if (trim($message) !== '') {
        if (bizppurio_byte_length($message) <= G5_BIZPPURIO_SMS_MAX_BYTES || !$allow_lms) {
            $text_type = 'sms';
            $text_content = array('message' => bizppurio_cut_bytes($message, G5_BIZPPURIO_SMS_MAX_BYTES));
        } else {
            $text_type = 'lms';
            $text_content = array('message' => bizppurio_cut_bytes($message, G5_BIZPPURIO_LMS_MAX_BYTES));
            if ($subject !== '') {
                $text_content['subject'] = bizppurio_cut_bytes($subject, G5_BIZPPURIO_SUBJECT_MAX_BYTES);
            }
        }
    }

    if (!empty($options['alimtalk']) && is_array($options['alimtalk'])) {
        // 알림톡: 실패하면 비즈뿌리오가 같은 문구의 SMS/LMS로 대체 발송한다.
        $alimtalk = $options['alimtalk'];
        $at = array(
            'senderkey' => (string) $alimtalk['senderkey'],
            'templatecode' => (string) $alimtalk['templatecode'],
            'message' => str_replace(array("\r\n", "\r"), "\n", (string) $alimtalk['message']),
        );
        if (isset($alimtalk['title']) && $alimtalk['title'] !== '') {
            $at['title'] = (string) $alimtalk['title'];
        }
        if (!empty($alimtalk['button']) && is_array($alimtalk['button'])) {
            $at['button'] = array_values($alimtalk['button']);
        }

        $request['type'] = 'at';
        $request['content'] = array('at' => $at);

        $resend = !isset($alimtalk['resend']) || $alimtalk['resend'];
        if ($resend && $text_type !== '') {
            // recontent.lms의 제목은 문서에 없으므로 본문만 보낸다.
            $request['resend'] = array('first' => $text_type);
            $request['recontent'] = array($text_type => array('message' => $text_content['message']));
        }
    } else {
        $request['type'] = $text_type !== '' ? $text_type : 'sms';
        $request['content'] = array($request['type'] => $text_content);
    }

    // 예약 발송: unixtime(초). 비즈뿌리오는 30일 이내만 받고 지난 시각은 즉시 발송한다.
    if (!empty($options['sendtime'])) {
        $sendtime = (int) $options['sendtime'];
        if ($sendtime > time()) {
            $request['sendtime'] = (string) $sendtime;
        }
    }

    return $request;
}

/**
 * 비즈뿌리오로 SMS/LMS 1건을 발송 요청한다.
 *
 * @param string $recv 수신번호
 * @param string $send 발신번호(비즈뿌리오에 사전 등록된 번호)
 * @param string $message UTF-8 본문
 * @param array $options subject(LMS 제목), allow_lms(기본값: 전송유형이 LMS인지), sendtime(unixtime), refkey,
 *                       alimtalk(bizppurio_build_message 참고)
 * @return array success, code, message, description, messagekey, refkey, type, rejected(접수를 거부했으면 true)
 */
function bizppurio_send($recv, $send, $message, $options = array())
{
    $result = array(
        'success' => false,
        'code' => '',
        'message' => '',
        'description' => '',
        'messagekey' => '',
        'refkey' => '',
        'type' => '',
    );

    $recv = preg_replace('/[^0-9]/', '', (string) $recv);
    $send = preg_replace('/[^0-9]/', '', (string) $send);

    if (!bizppurio_is_configured()) {
        $result['code'] = 'E_CONFIG';
    } elseif ($recv === '' || strlen($recv) > 16 || $send === '' || strlen($send) > 16
        || (trim((string) $message) === '' && (empty($options['alimtalk']['message']) || trim((string) $options['alimtalk']['message']) === ''))) {
        $result['code'] = 'E_PARAM';
    }

    if ($result['code'] !== '') {
        $result['message'] = bizppurio_code_message($result['code']);
        return $result;
    }

    $request = bizppurio_build_message($recv, $send, $message, $options);
    $request = run_replace('bizppurio_send_request', $request, $recv, $send, $message, $options);

    $result['refkey'] = $request['refkey'];
    $result['type'] = $request['type'];

    $body = json_encode($request, JSON_UNESCAPED_UNICODE);

    // 토큰이 만료·무효(3002, 3005)이면 새 토큰으로 한 번만 다시 보낸다.
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $token_error = '';
        $token = bizppurio_get_token($attempt > 0, $token_error);

        if ($token === '') {
            $result['code'] = $token_error;
            break;
        }

        $headers = array(
            'Content-Type: application/json; charset=utf-8',
            'Authorization: Bearer '.$token,
        );

        $response = bizppurio_http_post('/v3/message', $headers, $body);

        if ($response['error']) {
            $result['code'] = $response['error'];
            break;
        }

        $data = $response['data'];
        $result['code'] = isset($data['code']) ? (string) $data['code'] : 'E_RESPONSE';
        $result['description'] = isset($data['description']) ? (string) $data['description'] : '';
        $result['messagekey'] = isset($data['messagekey']) ? (string) $data['messagekey'] : '';

        if ($attempt === 0 && in_array($result['code'], array('3002', '3005'), true)) {
            continue;
        }

        break;
    }

    $result['success'] = ($result['code'] === G5_BIZPPURIO_SUCCESS_CODE);
    $result['message'] = bizppurio_code_message($result['code'], $result['description']);

    // 비즈뿌리오가 오류 코드로 접수를 거부했다. 대체 문자(resend)도 나가지 않는다.
    // 9000(알 수 없는 오류)과 응답을 받지 못한 경우는 접수 여부를 알 수 없으므로 뺀다.
    if (!$result['success'] && $result['code'] !== '9000' && preg_match('/^[0-9]+$/', $result['code'])
        && isset($response) && $response['status'] < 500) {
        $result['rejected'] = true;
    }

    return $result;
}

/**
 * 예약 발송 시각 검사(업체 정의 booking_check). 비즈뿌리오는 30일 이내만 예약할 수 있다.
 *
 * @param int $time 예약 unixtime
 * @return string 오류 문구. 문제가 없으면 빈 문자열
 */
function bizppurio_booking_check($time)
{
    return $time > time() + 30 * 86400 ? '비즈뿌리오 예약 발송은 30일 이내만 가능합니다.' : '';
}

/**
 * 쇼핑몰 현황의 SMS 잔여 문구(업체 정의 remain). 비즈뿌리오 API에는 잔액 조회가 없다.
 *
 * @return string
 */
function bizppurio_remain_text()
{
    return '비즈뿌리오 사이트에서 확인';
}
