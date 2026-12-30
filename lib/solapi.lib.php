<?php
if (!defined('_GNUBOARD_')) exit;

/**
 * 솔라피(SOLAPI) 메시지 API 연동
 *
 * - 인증: 요청마다 Authorization: HMAC-SHA256 apiKey=…, date=…, salt=…, signature=…
 *   signature는 date와 salt를 이은 문자열을 API Secret으로 만든 HMAC-SHA256이다. 서버 시각이 15분 넘게 어긋나면 거부된다.
 * - 발송: POST {G5_SOLAPI_API_URL}/messages/v4/send-many/detail (JSON)
 *   응답: groupInfo(groupId, count), failedMessageList(접수하지 못한 메시지), messageList(showMessageList=true일 때)
 *   HTTP 200이어도 failedMessageList에 들어 있으면 접수하지 못한 것이다. 인증·형식 오류는 errorCode, errorMessage로 온다.
 * - statusCode 2000은 솔라피가 접수했다는 뜻이다. 단말 도달 결과는 솔라피 콘솔의 발송 내역에서 확인한다.
 * - 본문은 통신사 기준(EUC-KR) SMS 90바이트, LMS 2000바이트, LMS 제목은 40바이트까지다.
 * - 발신번호는 솔라피에 사전 등록된 번호만 쓸 수 있다.
 *
 * 카카오 알림톡(type ATA)
 * - 발신 프로필 키 자리에 채널 ID(pfId), 템플릿 코드 자리에 템플릿 ID(templateId)를 쓴다.
 * - 본문·버튼은 솔라피에 등록된 템플릿을 쓰고, 그누보드는 변수 값(variables)만 보낸다.
 * - 실패하면 replacements에 넣은 문자(SMS/LMS)로 솔라피가 대체 발송한다. disableSms=true면 대체 발송하지 않는다.
 * - 채널 목록: GET /kakao/v2/channels, 발송 가능 템플릿: GET /kakao/v2/templates/sendable, 잔액: GET /cash/v1/balance
 *
 * 참고: https://solapi.com/developers/api/messages , https://solapi.com/developers/api/messages-ata
 */

// 대역 서버로 시험할 때만 config.php 등에서 먼저 정의한다.
if (!defined('G5_SOLAPI_API_URL')) {
    define('G5_SOLAPI_API_URL', 'https://api.solapi.com');
}
if (!defined('G5_SOLAPI_TIMEOUT')) {
    define('G5_SOLAPI_TIMEOUT', 10);
}

define('G5_SOLAPI_SMS_MAX_BYTES', 90);
define('G5_SOLAPI_LMS_MAX_BYTES', 2000);
define('G5_SOLAPI_SUBJECT_MAX_BYTES', 40);
define('G5_SOLAPI_ALIMTALK_MAX_CHARS', 1000);
define('G5_SOLAPI_SUCCESS_CODE', '2000');

/**
 * 저장된 솔라피 API Key와 API Secret.
 *
 * @return array array('api_key' => string, 'api_secret' => string)
 */
function solapi_credentials()
{
    $values = g5_sms_provider_config('solapi');

    return array(
        'api_key' => isset($values['api_key']) ? trim((string) $values['api_key']) : '',
        'api_secret' => isset($values['api_secret']) ? trim((string) $values['api_secret']) : '',
    );
}

/**
 * API Key와 API Secret이 설정되어 있는지 확인한다.
 *
 * @return bool
 */
function solapi_is_configured()
{
    $credentials = solapi_credentials();

    return $credentials['api_key'] !== '' && $credentials['api_secret'] !== '';
}

/**
 * 결과 코드를 관리자가 읽을 수 있는 문구로 바꾼다.
 *
 * @param string $code 메시지 상태 코드(숫자), API 오류 코드(영문) 또는 E_*
 * @param string $description 솔라피 응답의 statusMessage·errorMessage
 * @return string
 */
function solapi_code_message($code, $description = '')
{
    $messages = array(
        '2000' => '솔라피에 발송 요청이 접수되었습니다.',
        '1030' => '솔라피 잔액이 부족합니다.',
        '1041' => '카카오 채널 ID(발신 프로필 키)가 올바르지 않습니다.',
        '1042' => '알림톡 템플릿 ID(템플릿 코드)가 올바르지 않습니다.',
        '1057' => '알림톡 템플릿의 변수가 솔라피에 등록된 템플릿과 다릅니다. 템플릿을 다시 불러와 주세요.',
        '1060' => '차단된 발신번호입니다.',
        '1062' => '솔라피에 등록되지 않은 발신번호입니다.',
        'InvalidAPIKey' => '솔라피 API Key가 올바르지 않습니다.',
        'SignatureDoesNotMatch' => '솔라피 API Secret이 올바르지 않습니다.',
        'RequestTimeTooSkewed' => '서버 시각이 실제 시각과 15분 넘게 달라 솔라피 인증에 실패했습니다.',
        'TooManyRequests' => '솔라피 요청 한도를 넘었습니다. 잠시 뒤 다시 시도해 주세요.',
        'E_CONFIG' => '솔라피 API Key 또는 API Secret 설정이 없습니다.',
        'E_CURL' => 'PHP curl 확장이 없어 솔라피에 연결할 수 없습니다.',
        'E_PARAM' => '수신번호, 발신번호 또는 내용이 올바르지 않습니다.',
        'E_HTTP' => '솔라피 서버와 통신하지 못했습니다.',
        'E_RESPONSE' => '솔라피 응답을 해석하지 못했습니다.',
        'E_RECEIVER' => '솔라피가 메시지를 접수하지 않았습니다.',
        'E_AT_LENGTH' => '솔라피 알림톡은 강조표기 제목과 본문을 더해 '.G5_SOLAPI_ALIMTALK_MAX_CHARS.'자까지 보낼 수 있습니다.',
    );

    $code = (string) $code;
    $description = trim((string) $description);

    // 오류 코드의 대소문자가 문서(InvalidAPIKey)와 실제 응답(InvalidApiKey)이 다르다.
    foreach ($messages as $key => $message) {
        if (strcasecmp((string) $key, $code) === 0) {
            return $message;
        }
    }

    return ($description !== '' ? $description : '솔라피 요청이 실패했습니다.').'(코드 '.$code.')';
}

/**
 * Authorization 헤더 값을 만든다. 같은 서명은 다시 쓸 수 없으므로 요청마다 새로 만든다.
 *
 * @param string $api_key
 * @param string $api_secret
 * @param string $date ISO 8601 시각(생략하면 현재 UTC)
 * @param string $salt 12~64바이트 난수 문자열(생략하면 새로 만든다)
 * @return string
 */
function solapi_authorization($api_key, $api_secret, $date = '', $salt = '')
{
    if ($date === '') {
        $date = gmdate('Y-m-d\TH:i:s\Z');
    }
    if ($salt === '') {
        $salt = bin2hex(random_bytes(16));
    }

    return 'HMAC-SHA256 apiKey='.$api_key.', date='.$date.', salt='.$salt.', signature='.hash_hmac('sha256', $date.$salt, $api_secret);
}

/**
 * 솔라피 API를 호출한다.
 *
 * @param string $method GET 또는 POST
 * @param string $path /messages/v4/… 등
 * @param array $params GET은 쿼리, POST는 JSON 본문
 * @return array array('status' => int, 'data' => array|null, 'error' => 오류 코드, 'description' => 솔라피 오류 문구)
 */
function solapi_request($method, $path, $params = array())
{
    $result = array('status' => 0, 'data' => null, 'error' => '', 'description' => '');

    if (!solapi_is_configured()) {
        $result['error'] = 'E_CONFIG';
        return $result;
    }
    if (!function_exists('curl_init')) {
        $result['error'] = 'E_CURL';
        return $result;
    }

    $credentials = solapi_credentials();
    $url = rtrim(G5_SOLAPI_API_URL, '/').$path;
    $headers = array('Authorization: '.solapi_authorization($credentials['api_key'], $credentials['api_secret']));
    $body = '';

    if ($method === 'POST') {
        $body = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) { // UTF-8이 아닌 값
            $result['error'] = 'E_PARAM';
            return $result;
        }
        $headers[] = 'Content-Type: application/json; charset=utf-8';
    } elseif ($params) {
        $url .= '?'.http_build_query($params, '', '&');
    }

    $ch = curl_init($url);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, (int) G5_SOLAPI_TIMEOUT);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if (function_exists('g5_curl_tls_verify')) {
        g5_curl_tls_verify($ch); // 인증서·호스트명 검증, G5_TLS_CA_FILE 적용
    } else {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    }

    $response = curl_exec($ch);
    $result['status'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    unset($ch);

    if ($response === false) {
        $result['error'] = 'E_HTTP';
        return $result;
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        $result['error'] = 'E_RESPONSE';
        return $result;
    }

    if ($result['status'] !== 200 || isset($data['errorCode'])) {
        $result['error'] = isset($data['errorCode']) && is_scalar($data['errorCode']) ? (string) $data['errorCode'] : 'E_RESPONSE';
        foreach (array('errorMessage', 'message') as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $result['description'] = $data[$key];
                break;
            }
        }
        return $result;
    }

    $result['data'] = $data;

    return $result;
}

/**
 * 문자(SMS/LMS) 메시지 1건의 값을 만든다. 알림톡 대체 문자에도 같은 규칙을 쓴다.
 *
 * @param string $recv 수신번호(숫자)
 * @param string $send 발신번호(숫자)
 * @param string $message UTF-8 본문
 * @param array $options subject, allow_lms
 * @return array
 */
function solapi_text_message($recv, $send, $message, $options = array())
{
    global $config;

    $allow_lms = isset($options['allow_lms']) ? (bool) $options['allow_lms'] : (isset($config['cf_sms_type']) && $config['cf_sms_type'] === 'LMS');
    $subject = isset($options['subject']) ? trim((string) $options['subject']) : '';
    $message = str_replace(array("\r\n", "\r"), "\n", (string) $message);

    $item = array('to' => $recv, 'from' => $send);

    // type을 비우면 솔라피가 길이로 정하므로, 그누보드 기준으로 직접 정한다.
    if (g5_sms_byte_length($message) <= G5_SOLAPI_SMS_MAX_BYTES || !$allow_lms) {
        $item['type'] = 'SMS';
        $item['text'] = g5_sms_cut_bytes($message, G5_SOLAPI_SMS_MAX_BYTES);
    } else {
        $item['type'] = 'LMS';
        $item['text'] = g5_sms_cut_bytes($message, G5_SOLAPI_LMS_MAX_BYTES);
        if ($subject !== '') {
            $item['subject'] = g5_sms_cut_bytes($subject, G5_SOLAPI_SUBJECT_MAX_BYTES);
        }
    }

    return $item;
}

/**
 * 알림톡 메시지 1건의 값을 만든다.
 *
 * @param string $recv 수신번호(숫자)
 * @param string $send 발신번호(숫자, 대체 문자용)
 * @param string $message 대체 문자 본문(빈 값이면 대체 발송하지 않는다)
 * @param array $options alimtalk(senderkey, templatecode, vars, resend), subject, allow_lms
 * @return array
 */
function solapi_alimtalk_message($recv, $send, $message, $options)
{
    $alimtalk = $options['alimtalk'];

    $kakao = array(
        'pfId' => (string) $alimtalk['senderkey'],
        'templateId' => (string) $alimtalk['templatecode'],
    );

    $variables = array();
    foreach (isset($alimtalk['vars']) && is_array($alimtalk['vars']) ? $alimtalk['vars'] : array() as $name => $value) {
        $variables['#{'.$name.'}'] = str_replace(array("\r\n", "\r"), "\n", (string) $value);
    }
    if ($variables) {
        $kakao['variables'] = $variables;
    }

    $item = array('to' => $recv, 'from' => $send, 'type' => 'ATA');

    $resend = (!isset($alimtalk['resend']) || $alimtalk['resend']) && trim((string) $message) !== '';
    $kakao['disableSms'] = !$resend;
    $item['kakaoOptions'] = $kakao;
    if ($resend) {
        // 지정하지 않으면 템플릿 본문이 그대로 문자로 나가므로 기존 문자 문구를 넣는다.
        $item['replacements'] = array(solapi_text_message($recv, $send, $message, $options));
    }

    return $item;
}

/**
 * 솔라피로 문자 또는 알림톡 1건을 발송 요청한다.
 *
 * 알림톡이 솔라피 길이 한도를 넘으면 보내지 않고 $message를 문자로 보낸다.
 *
 * @param string $recv 수신번호
 * @param string $send 발신번호(솔라피에 사전 등록된 번호)
 * @param string $message UTF-8 본문(알림톡이면 대체 문자)
 * @param array $options subject(LMS 제목), allow_lms(기본값: 전송유형이 LMS인지), sendtime(unixtime), alimtalk(g5_alimtalk_build()의 결과)
 * @return array success, code, message, description, messagekey(솔라피 messageId), refkey(솔라피 groupId), type, rejected(접수를 거부했으면 true)
 */
function solapi_send($recv, $send, $message, $options = array())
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
    $has_text = trim((string) $message) !== '';
    $alimtalk = !empty($options['alimtalk']) && is_array($options['alimtalk']) ? $options['alimtalk'] : null;

    if ($alimtalk !== null) {
        $result['type'] = 'at';
    }

    if (!solapi_is_configured()) {
        $result['code'] = 'E_CONFIG';
    } elseif ($recv === '' || strlen($recv) > 16 || $send === '' || strlen($send) > 16
        || ($alimtalk === null && !$has_text)
        || ($alimtalk !== null && (empty($alimtalk['senderkey']) || empty($alimtalk['templatecode'])))) {
        $result['code'] = 'E_PARAM';
    } elseif ($alimtalk !== null) {
        $content = (isset($alimtalk['title']) ? $alimtalk['title'] : '').(isset($alimtalk['message']) ? $alimtalk['message'] : '');
        if (function_exists('mb_strlen') && mb_strlen($content, 'UTF-8') > G5_SOLAPI_ALIMTALK_MAX_CHARS) {
            $resend = !isset($alimtalk['resend']) || $alimtalk['resend'];
            if ($has_text && $resend) {
                run_event('g5_alimtalk_build_failed', isset($options['alimtalk_event']) ? $options['alimtalk_event'] : '', solapi_code_message('E_AT_LENGTH'), $recv);
                $result['alimtalk_code'] = 'E_AT_LENGTH';
                $result['alimtalk_message'] = solapi_code_message('E_AT_LENGTH');
                $result['type'] = '';
                $alimtalk = null;
            } else {
                $result['code'] = 'E_AT_LENGTH';
            }
        }
    }

    if ($result['code'] !== '') {
        $result['message'] = solapi_code_message($result['code']);
        return $result;
    }

    $item = $alimtalk !== null
        ? solapi_alimtalk_message($recv, $send, $message, $options)
        : solapi_text_message($recv, $send, $message, $options);
    $request = array('messages' => array($item), 'showMessageList' => true);

    // 예약 발송: 지난 시각은 보내지 않는다(솔라피도 즉시 발송으로 처리한다).
    if (!empty($options['sendtime']) && (int) $options['sendtime'] > time()) {
        $request['scheduledDate'] = gmdate('Y-m-d\TH:i:s\Z', (int) $options['sendtime']);
    }

    $request = run_replace('solapi_send_request', $request, $recv, $send, $message, $options);

    $types = array('ATA' => 'at', 'LMS' => 'lms', 'SMS' => 'sms');
    $type = isset($request['messages'][0]['type']) ? $request['messages'][0]['type'] : '';
    $result['type'] = isset($types[$type]) ? $types[$type] : strtolower($type);

    $response = solapi_request('POST', '/messages/v4/send-many/detail', $request);

    if ($response['error']) {
        $result['code'] = $response['error'];
        $result['description'] = $response['description'];
        // 솔라피가 4xx와 오류 코드로 요청을 거부했으면 접수되지 않은 것이다. 5xx나 응답이 없는 경우는 알 수 없다.
        $result['rejected'] = $response['status'] >= 400 && $response['status'] < 500 && $response['error'] !== 'E_RESPONSE';
    } else {
        $data = $response['data'];
        $group = isset($data['groupInfo']) && is_array($data['groupInfo']) ? $data['groupInfo'] : array();
        $count = isset($group['count']) && is_array($group['count']) ? $group['count'] : array();
        $result['refkey'] = isset($group['groupId']) ? (string) $group['groupId'] : '';

        if (!empty($data['failedMessageList'][0]) && is_array($data['failedMessageList'][0])) {
            $failed = $data['failedMessageList'][0];
            $result['code'] = isset($failed['statusCode']) ? (string) $failed['statusCode'] : 'E_RECEIVER';
            $result['description'] = isset($failed['statusMessage']) ? (string) $failed['statusMessage'] : '';
            $result['messagekey'] = isset($failed['messageId']) ? (string) $failed['messageId'] : '';
            // 접수 실패 목록에 있으면 코드와 관계없이 보내지 않은 메시지다.
            if ($result['code'] === G5_SOLAPI_SUCCESS_CODE) {
                $result['code'] = 'E_RECEIVER';
            }
            $result['rejected'] = true;
        } elseif (!isset($count['registeredSuccess'])) {
            $result['code'] = 'E_RESPONSE';
        } elseif ((int) $count['registeredSuccess'] < 1) {
            $result['code'] = 'E_RECEIVER';
            $result['rejected'] = true;
        } else {
            $result['code'] = G5_SOLAPI_SUCCESS_CODE;
            if (isset($data['messageList'][0]['messageId'])) {
                $result['messagekey'] = (string) $data['messageList'][0]['messageId'];
            }
        }
    }

    $result['success'] = ($result['code'] === G5_SOLAPI_SUCCESS_CODE);
    $result['message'] = solapi_code_message($result['code'], $result['description']);

    return $result;
}

/**
 * 계정별 조회 결과 캐시 키.
 *
 * @param string $name
 * @return string
 */
function solapi_cache_key($name)
{
    $credentials = solapi_credentials();

    return 'solapi-'.$name.'-'.md5(G5_SOLAPI_API_URL.'|'.$credentials['api_key'].'|'.$credentials['api_secret']);
}

/**
 * 잔액과 포인트를 조회한다. 관리자 화면 표시용으로 10분간 캐시한다.
 *
 * @param bool $refresh true면 캐시를 쓰지 않는다.
 * @return array success, message, balance(원), point(원)
 */
function solapi_balance($refresh = false)
{
    $result = array('success' => false, 'message' => '', 'balance' => 0, 'point' => 0);
    $cache_key = solapi_cache_key('balance');

    if (!$refresh && function_exists('g5_get_cache')) {
        $cached = g5_get_cache($cache_key);
        if (is_array($cached) && !empty($cached['success'])) {
            return $cached;
        }
    }

    $response = solapi_request('GET', '/cash/v1/balance');
    if (!$response['error'] && !isset($response['data']['balance'])) {
        $response['error'] = 'E_RESPONSE';
    }
    if ($response['error']) {
        $result['message'] = solapi_code_message($response['error'], $response['description']);
        return $result;
    }

    $result['success'] = true;
    $result['balance'] = (float) $response['data']['balance'];
    $result['point'] = isset($response['data']['point']) ? (float) $response['data']['point'] : 0;

    if (function_exists('g5_set_cache')) {
        g5_set_cache($cache_key, $result, 600);
    }

    return $result;
}

/**
 * 쇼핑몰 현황의 SMS 잔여 문구(업체 정의 remain).
 *
 * @return string
 */
function solapi_remain_text()
{
    $balance = solapi_balance();

    return $balance['success'] ? '잔액 '.number_format($balance['balance']).'원, 포인트 '.number_format($balance['point']).'원' : '조회 실패';
}

/**
 * 솔라피에 연동한 카카오채널 목록(업체 정의 alimtalk_profiles). 관리자 화면 표시용으로 10분간 캐시한다.
 *
 * @param bool $refresh true면 캐시를 쓰지 않는다.
 * @return array success, message, list(array of senderKey(채널 ID), uuid(검색용 아이디), name, status, profileStat)
 */
function solapi_alimtalk_profiles($refresh = false)
{
    $result = array('success' => false, 'message' => '', 'list' => array());
    $cache_key = solapi_cache_key('channels');

    if (!$refresh && function_exists('g5_get_cache')) {
        $cached = g5_get_cache($cache_key);
        if (is_array($cached) && !empty($cached['success'])) {
            return $cached;
        }
    }

    $response = solapi_request('GET', '/kakao/v2/channels', array('limit' => 100));
    if (!$response['error'] && (!isset($response['data']['channelList']) || !is_array($response['data']['channelList']))) {
        $response['error'] = 'E_RESPONSE';
    }
    if ($response['error']) {
        $result['message'] = solapi_code_message($response['error'], $response['description']);
        return $result;
    }

    foreach ($response['data']['channelList'] as $row) {
        if (!is_array($row) || empty($row['channelId']) || !is_string($row['channelId'])) {
            continue;
        }
        $search_id = isset($row['searchId']) && is_string($row['searchId']) ? $row['searchId'] : '';
        $name = isset($row['channelName']) && is_string($row['channelName']) ? $row['channelName'] : '';
        $result['list'][] = array(
            'senderKey' => $row['channelId'],
            'uuid' => $name !== '' ? $search_id : '',
            'name' => $name !== '' ? $name : $search_id,
            'status' => 'A', // 솔라피 채널 목록에는 상태 값이 없다. 알림톡 설정 화면은 A를 사용 가능으로 본다.
            'profileStat' => '',
        );
    }

    $result['success'] = true;
    // 채널이 없을 때는 연동 직후 바로 보이도록 캐시하지 않는다.
    if ($result['list'] && function_exists('g5_set_cache')) {
        g5_set_cache($cache_key, $result, 600);
    }

    return $result;
}

/**
 * 솔라피에서 지금 발송할 수 있는 알림톡 템플릿을 공통 템플릿 형식으로 가져온다(업체 정의 alimtalk_templates).
 *
 * 이미지형·아이템 리스트형·바로연결 템플릿과 공통 화면이 지원하지 않는 버튼이 있는 템플릿은 건너뛴다.
 *
 * @param string $senderkey 채널 ID(pfId)
 * @return array success, message, templates(공통 형식 배열), skipped(건너뛴 템플릿 수)
 */
function solapi_alimtalk_remote_templates($senderkey)
{
    $result = array('success' => false, 'message' => '', 'templates' => array(), 'skipped' => 0);

    if ((string) $senderkey === '') {
        $result['message'] = '발신 프로필 키(솔라피 채널 ID)를 먼저 저장해 주세요.';
        return $result;
    }

    $response = solapi_request('GET', '/kakao/v2/templates/sendable', array('channelId' => (string) $senderkey));
    if ($response['error']) {
        $result['message'] = solapi_code_message($response['error'], $response['description']);
        return $result;
    }

    $types = g5_alimtalk_button_types('solapi');
    $map = array('linkMo' => 'url_mobile', 'linkPc' => 'url_pc', 'linkIos' => 'scheme_ios', 'linkAnd' => 'scheme_android');

    foreach ($response['data'] as $row) {
        // 채널 그룹 템플릿은 channelId가 비어 있다. 다른 채널의 템플릿은 이 채널로 보낼 수 없다.
        if (!is_array($row) || !isset($row['templateId'], $row['content']) || !is_string($row['templateId']) || !is_string($row['content'])
            || (isset($row['status']) && $row['status'] !== 'APPROVED')
            || (!empty($row['channelId']) && $row['channelId'] !== (string) $senderkey)
            || (isset($row['emphasizeType']) && !in_array($row['emphasizeType'], array('NONE', 'TEXT'), true))
            || !empty($row['quickReplies'])) {
            $result['skipped']++;
            continue;
        }

        $buttons = array();
        $ok = true;
        foreach (isset($row['buttons']) && is_array($row['buttons']) ? $row['buttons'] : array() as $button) {
            if (!is_array($button) || !isset($button['buttonType']) || !in_array($button['buttonType'], $types, true)) {
                $ok = false;
                break;
            }
            $item = array('name' => isset($button['buttonName']) ? (string) $button['buttonName'] : '', 'type' => $button['buttonType']);
            foreach ($map as $from => $to) {
                if (isset($button[$from]) && is_string($button[$from]) && $button[$from] !== '') {
                    $item[$to] = $button[$from];
                }
            }
            $buttons[] = $item;
        }
        if (!$ok) {
            $result['skipped']++;
            continue;
        }

        $result['templates'][] = array(
            'templatecode' => $row['templateId'],
            'name' => isset($row['name']) && is_string($row['name']) ? $row['name'] : '',
            'title' => isset($row['emphasizeType'], $row['emphasizeTitle']) && $row['emphasizeType'] === 'TEXT' && is_string($row['emphasizeTitle']) ? $row['emphasizeTitle'] : '',
            'message' => str_replace(array("\r\n", "\r"), "\n", $row['content']),
            'button' => $buttons,
        );
    }

    $result['success'] = true;

    return $result;
}
