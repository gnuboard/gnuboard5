<?php
if (!defined('_GNUBOARD_')) exit;

/**
 * 알리고(aligo) 문자 API 연동
 *
 * - 문자 발송: POST {G5_ALIGO_API_URL}/send/ (application/x-www-form-urlencoded)
 *   key(API Key), user_id(알리고 아이디), sender, receiver, msg, msg_type(SMS/LMS), title(LMS 제목), rdate·rtime(예약), testmode_yn
 *   응답 JSON: result_code(1이면 접수, 0보다 작으면 실패), message, msg_id, success_cnt, error_cnt, msg_type
 * - 발송 가능 건수: POST {G5_ALIGO_API_URL}/remain/ 응답 SMS_CNT, LMS_CNT, MMS_CNT
 * - 응답 result_code 1은 알리고가 요청을 접수했다는 뜻이다. 단말 도달 결과는 알리고 사이트의 전송결과에서 확인한다.
 * - 본문은 통신사 기준(EUC-KR) SMS 90바이트, LMS 2000바이트, LMS 제목은 44바이트까지다.
 * - 예약 발송은 현재 시각보다 10분 이후만 가능하다.
 * - 발신번호는 알리고 사이트에 사전 등록된 번호만 쓸 수 있다.
 *
 * 카카오 알림톡(같은 아이디·API Key를 userid·apikey 이름으로 보낸다)
 * - 발송: POST {G5_ALIGO_KAKAO_API_URL}/akv10/alimtalk/send/
 *   senderkey(발신 프로필 키), tpl_code, sender, receiver_1, subject_1, message_1, emtitle_1(강조표기 제목), button_1(JSON),
 *   failover=Y·fsubject_1·fmessage_1(실패 시 대체 문자), senddate(예약 YYYYMMDDHHIISS), testMode=Y
 *   응답 JSON: code(0이면 접수), message, info(mid, scnt, fcnt)
 * - 발신 프로필 목록: /akv10/profile/list/, 템플릿 목록: /akv10/template/list/(senderkey)
 * - message_1은 변수를 채운 결과가 승인된 템플릿과 글자 하나까지 같아야 한다.
 *
 * 참고: https://smartsms.aligo.in/admin/api/spec.html , https://smartsms.aligo.in/alimapi.html
 */

// 대역 서버로 시험할 때만 config.php 등에서 먼저 정의한다.
if (!defined('G5_ALIGO_API_URL')) {
    define('G5_ALIGO_API_URL', 'https://apis.aligo.in');
}
if (!defined('G5_ALIGO_KAKAO_API_URL')) {
    define('G5_ALIGO_KAKAO_API_URL', 'https://kakaoapi.aligo.in');
}
if (!defined('G5_ALIGO_TIMEOUT')) {
    define('G5_ALIGO_TIMEOUT', 10);
}
// true로 정의하면 문자는 testmode_yn=Y, 알림톡은 testMode=Y로 보낸다. 알리고가 요청을 검사·접수하지만 실제 발송과 과금은 하지 않는다.
if (!defined('G5_ALIGO_TESTMODE')) {
    define('G5_ALIGO_TESTMODE', false);
}

define('G5_ALIGO_SMS_MAX_BYTES', 90);
define('G5_ALIGO_LMS_MAX_BYTES', 2000);
define('G5_ALIGO_TITLE_MAX_BYTES', 44);
define('G5_ALIGO_SUCCESS_CODE', '1');
define('G5_ALIGO_BOOKING_MIN_SECONDS', 600);
define('G5_ALIGO_AT_SUCCESS_CODE', '0');

/**
 * 알리고 아이디와 API Key가 설정되어 있는지 확인한다.
 *
 * @return bool
 */
function aligo_is_configured()
{
    global $config;

    return !empty($config['cf_aligo_user_id']) && isset($config['cf_aligo_api_key']) && $config['cf_aligo_api_key'] !== '';
}

/**
 * 결과 코드를 관리자가 읽을 수 있는 문구로 바꾼다.
 * 알리고 실패 코드(음수)는 응답 message에 사유가 오므로 그대로 쓴다.
 *
 * @param string $code
 * @param string $description 알리고 응답의 message
 * @param string $success_code 문자 '1', 알림톡 '0'
 * @return string
 */
function aligo_code_message($code, $description = '', $success_code = G5_ALIGO_SUCCESS_CODE)
{
    $messages = array(
        'E_AT_BUTTON' => '알리고 알림톡이 지원하지 않는 버튼 유형입니다.',
        'E_CONFIG' => '알리고 아이디 또는 API Key 설정이 없습니다.',
        'E_CURL' => 'PHP curl 확장이 없어 알리고에 연결할 수 없습니다.',
        'E_PARAM' => '수신번호, 발신번호 또는 내용이 올바르지 않습니다.',
        'E_HTTP' => '알리고 서버와 통신하지 못했습니다.',
        'E_RESPONSE' => '알리고 응답을 해석하지 못했습니다.',
        'E_RECEIVER' => '알리고가 수신번호를 접수하지 않았습니다.',
    );

    $code = (string) $code;
    $description = trim((string) $description);

    if ($code === $success_code) {
        return '알리고에 발송 요청이 접수되었습니다.';
    }

    if ($description !== '') {
        return $description.'(코드 '.$code.')';
    }

    if (isset($messages[$code])) {
        return $messages[$code];
    }

    return '알리고 발송이 실패했습니다.(코드 '.$code.')';
}

/**
 * 알리고 API에 폼 POST 요청을 보낸다.
 *
 * @param string $path /send/ 등
 * @param array $params key·user_id를 뺀 요청 값
 * @param bool $kakao true면 카카오 API(알림톡) 주소로 apikey·userid 이름을 써서 보낸다.
 * @return array array('status' => int, 'data' => array|null, 'error' => string)
 */
function aligo_http_post($path, $params, $kakao = false)
{
    global $config;

    $result = array('status' => 0, 'data' => null, 'error' => '');

    if (!function_exists('curl_init')) {
        $result['error'] = 'E_CURL';
        return $result;
    }

    if ($kakao) {
        $params = array_merge(array(
            'apikey' => $config['cf_aligo_api_key'],
            'userid' => $config['cf_aligo_user_id'],
        ), $params);
        $url = rtrim(G5_ALIGO_KAKAO_API_URL, '/').$path;
    } else {
        $params = array_merge(array(
            'key' => $config['cf_aligo_api_key'],
            'user_id' => $config['cf_aligo_user_id'],
        ), $params);
        $url = rtrim(G5_ALIGO_API_URL, '/').$path;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params, '', '&'));
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/x-www-form-urlencoded; charset=utf-8'));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, (int) G5_ALIGO_TIMEOUT);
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
 * 발송 요청 값을 만든다.
 *
 * @param string $recv 수신번호(숫자)
 * @param string $send 발신번호(숫자)
 * @param string $message UTF-8 본문
 * @param array $options subject, allow_lms, sendtime
 * @return array 요청 배열(key·user_id 제외)
 */
function aligo_build_request($recv, $send, $message, $options = array())
{
    global $config;

    $allow_lms = isset($options['allow_lms']) ? (bool) $options['allow_lms'] : (isset($config['cf_sms_type']) && $config['cf_sms_type'] === 'LMS');
    $subject = isset($options['subject']) ? trim((string) $options['subject']) : '';

    $message = str_replace(array("\r\n", "\r"), "\n", (string) $message);

    $request = array(
        'sender' => $send,
        'receiver' => $recv,
    );

    // msg_type을 비우면 알리고가 90바이트 초과 시 LMS로 바꾸므로, 그누보드 기준으로 직접 정한다.
    if (g5_sms_byte_length($message) <= G5_ALIGO_SMS_MAX_BYTES || !$allow_lms) {
        $request['msg_type'] = 'SMS';
        $request['msg'] = g5_sms_cut_bytes($message, G5_ALIGO_SMS_MAX_BYTES);
    } else {
        $request['msg_type'] = 'LMS';
        $request['msg'] = g5_sms_cut_bytes($message, G5_ALIGO_LMS_MAX_BYTES);
        if ($subject !== '') {
            $request['title'] = g5_sms_cut_bytes($subject, G5_ALIGO_TITLE_MAX_BYTES);
        }
    }

    // 예약 발송: unixtime(초)을 예약일(YYYYMMDD)·예약시간(HHII)으로 보낸다.
    if (!empty($options['sendtime'])) {
        $sendtime = (int) $options['sendtime'];
        if ($sendtime > time()) {
            $request['rdate'] = date('Ymd', $sendtime);
            $request['rtime'] = date('Hi', $sendtime);
        }
    }

    if (G5_ALIGO_TESTMODE) {
        $request['testmode_yn'] = 'Y';
    }

    return $request;
}

/**
 * 알리고로 SMS/LMS 1건을 발송 요청한다.
 *
 * @param string $recv 수신번호
 * @param string $send 발신번호(알리고에 사전 등록된 번호)
 * @param string $message UTF-8 본문
 * @param array $options subject(LMS 제목), allow_lms(기본값: 전송유형이 LMS인지), sendtime(unixtime),
 *                       alimtalk(g5_alimtalk_build()의 결과: 이 값이 있으면 알림톡으로 보내고 $message는 대체 문자로 쓴다)
 * @return array success, code, message, description, messagekey(알리고 msg_id·알림톡 mid), refkey, type
 */
function aligo_send($recv, $send, $message, $options = array())
{
    if (!empty($options['alimtalk']) && is_array($options['alimtalk'])) {
        return aligo_alimtalk_send($recv, $send, $message, $options);
    }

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

    if (!aligo_is_configured()) {
        $result['code'] = 'E_CONFIG';
    } elseif ($recv === '' || strlen($recv) > 16 || $send === '' || strlen($send) > 16 || trim((string) $message) === '') {
        $result['code'] = 'E_PARAM';
    }

    if ($result['code'] !== '') {
        $result['message'] = aligo_code_message($result['code']);
        return $result;
    }

    $request = aligo_build_request($recv, $send, $message, $options);
    $request = run_replace('aligo_send_request', $request, $recv, $send, $message, $options);

    $result['type'] = strtolower($request['msg_type']);

    $response = aligo_http_post('/send/', $request);

    if ($response['error']) {
        $result['code'] = $response['error'];
    } else {
        $data = $response['data'];
        $result['code'] = isset($data['result_code']) ? (string) $data['result_code'] : 'E_RESPONSE';
        $result['description'] = isset($data['message']) ? (string) $data['message'] : '';
        $result['messagekey'] = isset($data['msg_id']) ? (string) $data['msg_id'] : '';

        // 수신번호 1건을 보냈으므로 접수 건수가 0이면 실패로 본다.
        if ($result['code'] === G5_ALIGO_SUCCESS_CODE && isset($data['success_cnt']) && (int) $data['success_cnt'] < 1) {
            $result['code'] = 'E_RECEIVER';
        }
    }

    $result['success'] = ($result['code'] === G5_ALIGO_SUCCESS_CODE);
    $result['message'] = aligo_code_message($result['code'], $result['description']);

    return $result;
}

/**
 * 남은 충전금으로 보낼 수 있는 유형별 건수를 조회한다. 관리자 화면 표시용으로 10분간 캐시한다.
 *
 * @param bool $refresh true면 캐시를 쓰지 않는다.
 * @return array success, code, message, sms, lms, mms
 */
function aligo_remain($refresh = false)
{
    global $config;

    $result = array('success' => false, 'code' => '', 'message' => '', 'sms' => 0, 'lms' => 0, 'mms' => 0);

    if (!aligo_is_configured()) {
        $result['code'] = 'E_CONFIG';
        $result['message'] = aligo_code_message('E_CONFIG');
        return $result;
    }

    $cache_key = 'aligo-remain-'.md5(G5_ALIGO_API_URL.'|'.$config['cf_aligo_user_id'].'|'.$config['cf_aligo_api_key']);

    if (!$refresh && function_exists('g5_get_cache')) {
        $cached = g5_get_cache($cache_key);
        if (is_array($cached) && !empty($cached['success'])) {
            return $cached;
        }
    }

    $response = aligo_http_post('/remain/', array());

    if ($response['error']) {
        $result['code'] = $response['error'];
    } else {
        $data = $response['data'];
        $result['code'] = isset($data['result_code']) ? (string) $data['result_code'] : 'E_RESPONSE';
        $result['sms'] = isset($data['SMS_CNT']) ? (int) $data['SMS_CNT'] : 0;
        $result['lms'] = isset($data['LMS_CNT']) ? (int) $data['LMS_CNT'] : 0;
        $result['mms'] = isset($data['MMS_CNT']) ? (int) $data['MMS_CNT'] : 0;
        $description = isset($data['message']) ? (string) $data['message'] : '';
    }

    $result['success'] = ($result['code'] === G5_ALIGO_SUCCESS_CODE);
    $result['message'] = $result['success'] ? '' : aligo_code_message($result['code'], isset($description) ? $description : '');

    if ($result['success'] && function_exists('g5_set_cache')) {
        g5_set_cache($cache_key, $result, 600);
    }

    return $result;
}

/**
 * 알리고 알림톡 버튼 유형 이름(알리고 button JSON의 linkTypeName).
 *
 * @return array
 */
function aligo_alimtalk_link_type_names()
{
    return array('AC' => '채널 추가', 'DS' => '배송조회', 'WL' => '웹링크', 'AL' => '앱링크', 'BK' => '봇키워드', 'MD' => '메시지전달');
}

/**
 * 공통 알림톡 버튼(name, type, url_mobile, url_pc, scheme_ios, scheme_android)을 알리고 형식으로 바꾼다.
 *
 * @param array $buttons
 * @return array|null 알리고가 받지 않는 유형이 있으면 null
 */
function aligo_alimtalk_buttons($buttons)
{
    $names = aligo_alimtalk_link_type_names();
    $result = array();

    foreach ((array) $buttons as $button) {
        if (!is_array($button) || !isset($button['type']) || !isset($names[$button['type']])) {
            return null;
        }
        $result[] = array(
            'name' => isset($button['name']) ? (string) $button['name'] : '',
            'linkType' => $button['type'],
            'linkTypeName' => $names[$button['type']],
            'linkMo' => isset($button['url_mobile']) ? (string) $button['url_mobile'] : '',
            'linkPc' => isset($button['url_pc']) ? (string) $button['url_pc'] : '',
            'linkIos' => isset($button['scheme_ios']) ? (string) $button['scheme_ios'] : '',
            'linkAnd' => isset($button['scheme_android']) ? (string) $button['scheme_android'] : '',
        );
    }

    return $result;
}

/**
 * 알림톡 발송 요청 값을 만든다.
 *
 * @param string $recv 수신번호(숫자)
 * @param string $send 발신번호(숫자, 대체 문자 발신번호)
 * @param string $message 대체 문자 본문(빈 값이면 대체 발송하지 않는다)
 * @param array $options alimtalk(senderkey, templatecode, name, message, title, button, resend), subject, allow_lms, sendtime
 * @return array|null 요청 배열(apikey·userid 제외). 버튼을 바꿀 수 없으면 null
 */
function aligo_alimtalk_build_request($recv, $send, $message, $options = array())
{
    global $config;

    $alimtalk = $options['alimtalk'];

    $request = array(
        'senderkey' => (string) $alimtalk['senderkey'],
        'tpl_code' => (string) $alimtalk['templatecode'],
        'sender' => $send,
        'receiver_1' => $recv,
        // subject_1은 필수지만 카카오톡 화면에는 나오지 않는다(알리고 전송내역 구분용).
        'subject_1' => isset($alimtalk['name']) && trim($alimtalk['name']) !== '' ? (string) $alimtalk['name'] : '알림톡',
        'message_1' => str_replace(array("\r\n", "\r"), "\n", (string) $alimtalk['message']),
    );

    if (isset($alimtalk['title']) && $alimtalk['title'] !== '') {
        $request['emtitle_1'] = (string) $alimtalk['title'];
    }

    if (!empty($alimtalk['button'])) {
        $buttons = aligo_alimtalk_buttons($alimtalk['button']);
        if ($buttons === null) {
            return null;
        }
        $request['button_1'] = json_encode(array('button' => $buttons), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // 알림톡이 실패하면 알리고가 대체 문자로 보낸다. 전송유형이 SMS면 90바이트로 잘라 LMS 요금이 들지 않게 한다.
    $resend = !isset($alimtalk['resend']) || $alimtalk['resend'];
    $message = str_replace(array("\r\n", "\r"), "\n", (string) $message);
    if ($resend && trim($message) !== '') {
        $allow_lms = isset($options['allow_lms']) ? (bool) $options['allow_lms'] : (isset($config['cf_sms_type']) && $config['cf_sms_type'] === 'LMS');
        $request['failover'] = 'Y';
        if (g5_sms_byte_length($message) <= G5_ALIGO_SMS_MAX_BYTES || !$allow_lms) {
            $request['fmessage_1'] = g5_sms_cut_bytes($message, G5_ALIGO_SMS_MAX_BYTES);
        } else {
            $request['fmessage_1'] = g5_sms_cut_bytes($message, G5_ALIGO_LMS_MAX_BYTES);
        }
        // 알리고는 failover=Y이면 대체 문자 제목(fsubject_1)을 SMS 대체 때도 필수로 받는다(없으면 -99).
        // 호출 지점의 제목, 템플릿 이름, 사이트 제목 순으로 채운다. SMS로 대체될 때는 제목이 표시되지 않는다.
        $subject = isset($options['subject']) ? trim((string) $options['subject']) : '';
        if ($subject === '' && isset($alimtalk['name'])) {
            $subject = trim((string) $alimtalk['name']);
        }
        if ($subject === '' && isset($config['cf_title'])) {
            $subject = trim((string) $config['cf_title']);
        }
        $request['fsubject_1'] = g5_sms_cut_bytes($subject !== '' ? $subject : '알림', G5_ALIGO_TITLE_MAX_BYTES);
    }

    if (!empty($options['sendtime'])) {
        $sendtime = (int) $options['sendtime'];
        if ($sendtime > time()) {
            $request['senddate'] = date('YmdHis', $sendtime);
        }
    }

    if (G5_ALIGO_TESTMODE) {
        $request['testMode'] = 'Y';
    }

    return $request;
}

/**
 * 알리고로 알림톡 1건을 발송 요청한다.
 *
 * @param string $recv 수신번호
 * @param string $send 발신번호(대체 문자용, 알리고에 등록된 번호)
 * @param string $message 대체 문자 본문
 * @param array $options aligo_alimtalk_build_request() 참고
 * @return array success, code, message, description, messagekey(mid), refkey, type(at), rejected(접수를 거부했으면 true)
 */
function aligo_alimtalk_send($recv, $send, $message, $options)
{
    $result = array(
        'success' => false,
        'code' => '',
        'message' => '',
        'description' => '',
        'messagekey' => '',
        'refkey' => '',
        'type' => 'at',
    );

    $recv = preg_replace('/[^0-9]/', '', (string) $recv);
    $send = preg_replace('/[^0-9]/', '', (string) $send);
    $alimtalk = $options['alimtalk'];

    if (!aligo_is_configured()) {
        $result['code'] = 'E_CONFIG';
    } elseif ($recv === '' || strlen($recv) > 16 || $send === '' || strlen($send) > 16
        || empty($alimtalk['senderkey']) || empty($alimtalk['templatecode'])
        || !isset($alimtalk['message']) || trim((string) $alimtalk['message']) === '') {
        $result['code'] = 'E_PARAM';
    }

    $request = null;
    if ($result['code'] === '') {
        $request = aligo_alimtalk_build_request($recv, $send, $message, $options);
        if ($request === null) {
            $result['code'] = 'E_AT_BUTTON';
            $result['rejected'] = true;
        }
    }

    if ($result['code'] !== '') {
        $result['message'] = aligo_code_message($result['code'], '', G5_ALIGO_AT_SUCCESS_CODE);
        return $result;
    }

    $request = run_replace('aligo_alimtalk_send_request', $request, $recv, $send, $message, $options);

    $response = aligo_http_post('/akv10/alimtalk/send/', $request, true);

    if ($response['error']) {
        $result['code'] = $response['error'];
    } else {
        $data = $response['data'];
        $result['code'] = isset($data['code']) ? (string) $data['code'] : 'E_RESPONSE';
        $result['description'] = isset($data['message']) ? (string) $data['message'] : '';
        $info = isset($data['info']) && is_array($data['info']) ? $data['info'] : array();
        $result['messagekey'] = isset($info['mid']) ? (string) $info['mid'] : '';

        // 수신번호 1건을 보냈으므로 정상 접수 건수가 0이면 실패로 본다.
        if ($result['code'] === G5_ALIGO_AT_SUCCESS_CODE && isset($info['scnt']) && (int) $info['scnt'] < 1) {
            $result['code'] = 'E_RECEIVER';
        } elseif ($response['status'] < 500 && $result['code'] !== 'E_RESPONSE' && $result['code'] !== G5_ALIGO_AT_SUCCESS_CODE) {
            // 알리고가 오류 코드로 접수를 거부했다. 대체 문자(failover)도 나가지 않는다.
            $result['rejected'] = true;
        }
    }

    $result['success'] = ($result['code'] === G5_ALIGO_AT_SUCCESS_CODE);
    $result['message'] = aligo_code_message($result['code'], $result['description'], G5_ALIGO_AT_SUCCESS_CODE);

    return $result;
}

/**
 * 알리고에 등록한 카카오채널(발신 프로필) 목록. 관리자 화면 표시용으로 10분간 캐시한다.
 *
 * @param bool $refresh true면 캐시를 쓰지 않는다.
 * @return array success, message, list(array of senderKey, uuid, name, status, profileStat)
 */
function aligo_alimtalk_profiles($refresh = false)
{
    global $config;

    $result = array('success' => false, 'message' => '', 'list' => array());

    if (!aligo_is_configured()) {
        $result['message'] = aligo_code_message('E_CONFIG');
        return $result;
    }

    $cache_key = 'aligo-profiles-'.md5(G5_ALIGO_KAKAO_API_URL.'|'.$config['cf_aligo_user_id'].'|'.$config['cf_aligo_api_key']);

    if (!$refresh && function_exists('g5_get_cache')) {
        $cached = g5_get_cache($cache_key);
        if (is_array($cached) && !empty($cached['success'])) {
            return $cached;
        }
    }

    $response = aligo_http_post('/akv10/profile/list/', array(), true);

    if ($response['error']) {
        $result['message'] = aligo_code_message($response['error']);
        return $result;
    }

    $data = $response['data'];
    $code = isset($data['code']) ? (string) $data['code'] : 'E_RESPONSE';
    if ($code !== G5_ALIGO_AT_SUCCESS_CODE) {
        $result['message'] = aligo_code_message($code, isset($data['message']) ? $data['message'] : '', G5_ALIGO_AT_SUCCESS_CODE);
        return $result;
    }

    foreach (isset($data['list']) && is_array($data['list']) ? $data['list'] : array() as $row) {
        if (!is_array($row) || empty($row['senderKey']) || !is_string($row['senderKey'])) {
            continue;
        }
        $result['list'][] = array(
            'senderKey' => $row['senderKey'],
            'uuid' => isset($row['uuid']) ? (string) $row['uuid'] : '',
            'name' => isset($row['name']) ? (string) $row['name'] : '',
            'status' => isset($row['status']) ? (string) $row['status'] : '',
            'profileStat' => isset($row['profileStat']) ? (string) $row['profileStat'] : '',
        );
    }

    $result['success'] = true;
    if (function_exists('g5_set_cache')) {
        g5_set_cache($cache_key, $result, 600);
    }

    return $result;
}

/**
 * 알리고에서 승인(APR)된 알림톡 템플릿을 공통 템플릿 형식으로 가져온다.
 *
 * @param string $senderkey 발신 프로필 키
 * @return array success, message, templates(공통 형식 배열), skipped(승인 전·중단·변환 불가 템플릿 수)
 */
function aligo_alimtalk_remote_templates($senderkey)
{
    $result = array('success' => false, 'message' => '', 'templates' => array(), 'skipped' => 0);

    if (!aligo_is_configured()) {
        $result['message'] = aligo_code_message('E_CONFIG');
        return $result;
    }
    if ((string) $senderkey === '') {
        $result['message'] = '발신 프로필 키를 먼저 저장해 주세요.';
        return $result;
    }

    $response = aligo_http_post('/akv10/template/list/', array('senderkey' => (string) $senderkey), true);

    if ($response['error']) {
        $result['message'] = aligo_code_message($response['error']);
        return $result;
    }

    $data = $response['data'];
    $code = isset($data['code']) ? (string) $data['code'] : 'E_RESPONSE';
    if ($code !== G5_ALIGO_AT_SUCCESS_CODE) {
        $result['message'] = aligo_code_message($code, isset($data['message']) ? $data['message'] : '', G5_ALIGO_AT_SUCCESS_CODE);
        return $result;
    }

    $types = array_keys(aligo_alimtalk_link_type_names());

    foreach (isset($data['list']) && is_array($data['list']) ? $data['list'] : array() as $row) {
        if (!is_array($row) || !isset($row['templtCode'], $row['templtContent']) || !is_string($row['templtCode']) || !is_string($row['templtContent'])
            || (isset($row['inspStatus']) && $row['inspStatus'] !== 'APR') || (isset($row['status']) && $row['status'] === 'S')
            || !preg_match('/^[A-Za-z0-9_\-]{1,32}$/', $row['templtCode'])) {
            $result['skipped']++;
            continue;
        }

        $buttons = array();
        $ok = true;
        foreach (isset($row['buttons']) && is_array($row['buttons']) ? $row['buttons'] : array() as $button) {
            if (!is_array($button) || !isset($button['linkType']) || !in_array($button['linkType'], $types, true)) {
                $ok = false;
                break;
            }
            $item = array('name' => isset($button['name']) ? (string) $button['name'] : '', 'type' => $button['linkType']);
            $map = array('linkMo' => 'url_mobile', 'linkPc' => 'url_pc', 'linkIos' => 'scheme_ios', 'linkAnd' => 'scheme_android');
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

        $title = '';
        if (isset($row['templateEmType']) && $row['templateEmType'] === 'TEXT' && isset($row['templtTitle']) && is_string($row['templtTitle'])) {
            $title = $row['templtTitle'];
        }

        $result['templates'][] = array(
            'templatecode' => $row['templtCode'],
            'name' => isset($row['templtName']) && is_string($row['templtName']) ? $row['templtName'] : '',
            'title' => $title,
            'message' => str_replace(array("\r\n", "\r"), "\n", $row['templtContent']),
            'button' => $buttons,
        );
    }

    $result['success'] = true;

    return $result;
}

/**
 * 예약 발송 시각 검사(업체 정의 booking_check). 알리고는 현재 시각보다 10분 이후만 예약할 수 있다.
 *
 * @param int $time 예약 unixtime
 * @return string 오류 문구. 문제가 없으면 빈 문자열
 */
function aligo_booking_check($time)
{
    return $time < time() + G5_ALIGO_BOOKING_MIN_SECONDS ? '알리고 예약 발송은 현재 시각보다 10분 이후만 가능합니다.' : '';
}

/**
 * 쇼핑몰 현황의 SMS 잔여 문구(업체 정의 remain).
 *
 * @return string
 */
function aligo_remain_text()
{
    $remain = aligo_remain();

    return $remain['success'] ? 'SMS '.number_format($remain['sms']).'건' : '조회 실패';
}
