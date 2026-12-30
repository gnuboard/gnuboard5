<?php
if (!defined('_GNUBOARD_')) exit;

/**
 * 문자 발송 공통 함수
 *
 * 기본환경설정의 SMS 사용(cf_sms_use) 값에 따라 등록된 문자 업체의 발송 함수로 보낸다.
 * 업체 등록부(g5_sms_register_provider, g5_sms_provider 등)는 lib/common.lib.php에 있고,
 * 그누보드에 들어 있는 알리고(aligo)·비즈뿌리오(bizppurio)·솔라피(solapi)·아이코드(icode)의 업체 함수는 아래 네 파일에 있다.
 */

include_once(G5_LIB_PATH.'/aligo.lib.php');
include_once(G5_LIB_PATH.'/bizppurio.lib.php');
include_once(G5_LIB_PATH.'/solapi.lib.php');
include_once(G5_LIB_PATH.'/icode.lib.php');

// 카카오 알림톡(업체 공통 설정) 길이·개수 한도
define('G5_ALIMTALK_MAX_CHARS', 1300);
define('G5_ALIMTALK_TITLE_MAX_CHARS', 50);
define('G5_ALIMTALK_BUTTON_MAX', 5);
define('G5_ALIMTALK_BUTTON_NAME_MAX_CHARS', 28);
define('G5_ALIMTALK_TEMPLATE_MAX', 100);

// 자동 알림 발송 실패 기록 보관 일수(휴대폰번호가 들어 있어 기간이 지나면 지운다)
define('G5_SMS_FAILURE_KEEP_DAYS', 90);

// 발송 실패를 관리자에게 메일로 알리는 최소 간격(초)
define('G5_SMS_FAILURE_MAIL_INTERVAL', 3600);

/**
 * 관리자 화면에서 고를 수 있는 SMS 사용 값. 빈 값은 사용안함이다.
 *
 * @return array
 */
function g5_sms_providers()
{
    return array_merge(array(''), array_keys(g5_sms_api_providers()));
}

/**
 * SMS 기능을 쓰는 문자 업체(등록된 업체)가 선택되어 있는지 확인한다.
 *
 * @return bool
 */
function g5_sms_is_enabled()
{
    global $config;

    return isset($config['cf_sms_use']) && g5_sms_is_api_provider($config['cf_sms_use']);
}

/**
 * 선택한 문자 API 업체의 계정 설정이 있는지 확인한다.
 *
 * @param string|null $provider 생략하면 기본환경설정 값
 * @return bool
 */
function g5_sms_is_configured($provider = null)
{
    return g5_sms_provider_is_configured($provider);
}

/**
 * 문자열을 통신사 길이 기준(EUC-KR, 확장 완성형 CP949)으로 바꾼다.
 * CP949로 표현할 수 없는 문자(이모지 등)는 1바이트 '?'로 센다.
 *
 * @param string $str UTF-8 문자열
 * @return string
 */
function g5_sms_to_euckr($str)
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
function g5_sms_byte_length($str)
{
    return strlen(g5_sms_to_euckr($str));
}

/**
 * EUC-KR 기준 최대 바이트 수에 맞춰 문자 단위로 자른다.
 *
 * @param string $str UTF-8 문자열
 * @param int $max_bytes
 * @return string
 */
function g5_sms_cut_bytes($str, $max_bytes)
{
    if (g5_sms_byte_length($str) <= $max_bytes) {
        return $str;
    }

    $chars = preg_split('//u', $str, -1, PREG_SPLIT_NO_EMPTY);
    if ($chars === false) {
        return substr($str, 0, $max_bytes);
    }

    $result = '';
    $bytes = 0;
    foreach ($chars as $char) {
        $char_bytes = g5_sms_byte_length($char);
        if ($bytes + $char_bytes > $max_bytes) {
            break;
        }
        $result .= $char;
        $bytes += $char_bytes;
    }

    return $result;
}


/**
 * 문자 1건을 발송한다.
 *
 * 알림톡 설정(발신 프로필 키)이 있고 $options['alimtalk_event'] 알림에 템플릿이 있으면 알림톡으로 보낸다.
 * 이때 $message는 알림톡이 실패했을 때의 대체 문자(SMS/LMS) 본문이 된다.
 * 템플릿 변수를 채우지 못하는 등 알림톡을 만들 수 없으면 $message를 문자로 보낸다.
 * 업체가 알림톡 접수를 거부했다고 알려 주면(결과의 rejected) $message를 문자로 한 번 더 보낸다.
 * 응답을 받지 못한 경우는 이미 접수되었을 수 있으므로 다시 보내지 않는다.
 *
 * 실패와 문자로 대신 보낸 내역은 g5_sms_log_failure()로 남긴다.
 *
 * @param string $recv 수신번호
 * @param string $send 발신번호
 * @param string $message UTF-8 본문
 * @param array $options subject(LMS 제목), allow_lms(기본값: 전송유형이 LMS인지), sendtime(unixtime), refkey,
 *                       alimtalk_event(g5_alimtalk_events()의 키), alimtalk_vars(변수 이름 => 값),
 *                       alimtalk_fallback(false면 알림톡이 거부되어도 문자로 다시 보내지 않는다),
 *                       log_failure(false면 실패를 기록하지 않는다. 결과를 직접 보여 주거나 기록하는 화면용)
 * @return array success(bool), code, message(관리자용 문구), messagekey, refkey, type,
 *               alimtalk_code·alimtalk_message(알림톡 대신 문자로 보낸 이유. 해당할 때만)
 */
function g5_sms_send($recv, $send, $message, $options = array())
{
    global $config, $g5;

    $provider = isset($config['cf_sms_use']) ? $config['cf_sms_use'] : '';
    $alimtalk_error = '';

    if (g5_sms_provider_has($provider, 'alimtalk') && !empty($options['alimtalk_event']) && empty($options['alimtalk'])) {
        $alimtalk_vars = array();
        if (isset($options['alimtalk_vars']) && is_array($options['alimtalk_vars'])) {
            // 호출 지점의 값은 대부분 입력값(addslashes 된 값)이다. 알림톡 본문에 \'가 남지 않게 푼다.
            foreach ($options['alimtalk_vars'] as $name => $value) {
                $alimtalk_vars[$name] = is_scalar($value) ? stripslashes((string) $value) : '';
            }
        }
        $alimtalk = g5_alimtalk_build($options['alimtalk_event'], $alimtalk_vars, $alimtalk_error);

        if ($alimtalk) {
            $options['alimtalk'] = $alimtalk;
        } elseif ($alimtalk_error !== '') {
            // 템플릿은 있지만 본문을 만들지 못했다. 문자로 보내고 이유를 남긴다.
            run_event('g5_alimtalk_build_failed', $options['alimtalk_event'], $alimtalk_error, $recv);
        }
    }

    if (!g5_sms_is_api_provider($provider)) {
        return array(
            'success' => false,
            'code' => 'E_PROVIDER',
            'message' => '공통 발송 함수를 지원하지 않는 SMS 설정입니다.',
            'description' => '',
            'messagekey' => '',
            'refkey' => '',
            'type' => '',
        );
    }

    // 데모 사이트는 실제로 보내지 않고 접수된 것으로 기록한다.
    if (!empty($g5['sms5_demo_send'])) {
        $provider_definition = g5_sms_provider($provider);
        return array(
            'success' => true,
            'code' => (string) (isset($provider_definition['success_code']) ? $provider_definition['success_code'] : ''),
            'message' => '데모 사이트라 실제로 발송하지 않았습니다.',
            'description' => '',
            'messagekey' => '',
            'refkey' => '',
            'type' => !empty($options['alimtalk']) ? 'at' : (g5_sms_byte_length($message) > 90 ? 'lms' : 'sms'),
        );
    }

    if (empty($options['alimtalk']) || !g5_sms_provider_has($provider, 'alimtalk')) {
        unset($options['alimtalk']);
    }

    $result = g5_sms_provider_send($provider, $recv, $send, $message, $options);

    if ($alimtalk_error !== '') {
        $result['alimtalk_code'] = 'E_AT_BUILD';
        $result['alimtalk_message'] = $alimtalk_error;
    } elseif (!$result['success'] && !empty($result['rejected']) && !empty($options['alimtalk'])
        && (!isset($options['alimtalk_fallback']) || $options['alimtalk_fallback'])
        && (!isset($options['alimtalk']['resend']) || $options['alimtalk']['resend'])
        && trim((string) $message) !== '') {
        // 업체가 알림톡을 접수하지 않으면 업체의 대체 발송도 실행되지 않는다. 기존 문자 문구로 직접 보낸다.
        $rejected = $result;
        $text_options = $options;
        unset($text_options['alimtalk'], $text_options['refkey']);

        $result = g5_sms_provider_send($provider, $recv, $send, $message, $text_options);
        $result['alimtalk_code'] = $rejected['code'];
        $result['alimtalk_message'] = $rejected['message'];
    }

    if (!isset($options['log_failure']) || $options['log_failure']) {
        g5_sms_log_failure($result, $recv, $options, $provider);
    }

    return $result;
}

/**
 * 업체 발송 함수를 한 번 부르고 결과 형식을 맞춘다. 부를 때마다 g5_sms_send_after 훅을 실행한다.
 *
 * @param string $provider 업체 키
 * @param string $recv
 * @param string $send
 * @param string $message
 * @param array $options
 * @return array g5_sms_send()와 같은 결과
 */
function g5_sms_provider_send($provider, $recv, $send, $message, $options)
{
    $result = g5_sms_provider_call($provider, 'send', array($recv, $send, $message, $options), null);
    if (!is_array($result) || !isset($result['success'])) {
        $result = array(
            'success' => false,
            'code' => 'E_PROVIDER',
            'message' => g5_sms_provider_name($provider).' 발송 함수가 올바른 결과를 돌려주지 않았습니다.',
        );
    }
    $result += array('code' => '', 'message' => '', 'description' => '', 'messagekey' => '', 'refkey' => '', 'type' => '');

    run_event('g5_sms_send_after', $result, $recv, $send, $message, $options, $provider);

    return $result;
}

/**
 * 발송 실패 기록 테이블 이름.
 *
 * @return string
 */
function g5_sms_failure_table()
{
    return G5_TABLE_PREFIX.'sms_failure';
}

/**
 * 발송 결과의 기록 상태를 정한다.
 *
 * @param array $result g5_sms_send()의 결과
 * @return string failed(실패), unknown(응답을 받지 못해 접수 여부를 모름), fallback(알림톡 대신 문자로 접수), ''(기록할 것 없음)
 */
function g5_sms_failure_status($result)
{
    if (!empty($result['success'])) {
        return isset($result['alimtalk_code']) ? 'fallback' : '';
    }

    return in_array((string) $result['code'], array('E_HTTP', 'E_RESPONSE'), true) ? 'unknown' : 'failed';
}

/**
 * 발송 실패와 알림톡 대신 문자로 보낸 내역을 남긴다.
 *
 * 기록하지 못해도 주문·가입 처리를 막지 않는다. 휴대폰번호가 들어 있으므로 보관 기간이 지난 기록은 새 기록을 남길 때 지운다.
 * 본문은 저장하지 않는다.
 *
 * @param array $result g5_sms_send()의 결과
 * @param string $recv 수신번호
 * @param array $options g5_sms_send()의 옵션
 * @param string $provider 업체 키
 * @return void
 */
function g5_sms_log_failure($result, $recv, $options, $provider)
{
    $status = g5_sms_failure_status($result);
    if ($status === '') {
        return;
    }

    $code = (string) $result['code'];
    $message = (string) $result['message'];
    if ($status === 'fallback') {
        $code = (string) $result['alimtalk_code'];
        $message = (string) $result['alimtalk_message'];
    } elseif (isset($result['alimtalk_code'])) {
        $message .= ' / 알림톡: '.$result['alimtalk_message'];
    }

    $ref = '';
    foreach (array('주문번호', '번호', '회원아이디') as $name) {
        if (isset($options['alimtalk_vars'][$name]) && is_scalar($options['alimtalk_vars'][$name])) {
            $ref = stripslashes((string) $options['alimtalk_vars'][$name]);
            break;
        }
    }

    $values = array(
        'sf_datetime' => G5_TIME_YMDHIS,
        'sf_status' => $status,
        'sf_provider' => g5_sms_cut_chars($provider, 30),
        'sf_event' => g5_sms_cut_chars(isset($options['alimtalk_event']) ? $options['alimtalk_event'] : '', 50),
        'sf_ref' => g5_sms_cut_chars($ref, 50),
        'sf_type' => g5_sms_cut_chars($result['type'], 10),
        'sf_hp' => substr(preg_replace('/[^0-9]/', '', (string) $recv), 0, 20),
        'sf_code' => g5_sms_cut_chars($code, 50),
        'sf_message' => g5_sms_cut_chars($message, 255),
    );
    $set = array();
    foreach ($values as $name => $value) {
        $set[] = $name." = '".sql_real_escape_string($value)."'";
    }

    $table = g5_sms_failure_table();
    // DB업그레이드 전이라 테이블이 없으면 기록하지 않고 넘어간다.
    if (sql_query(" insert into `{$table}` set ".implode(', ', $set), false)) {
        $sf_id = (int) sql_insert_id();
        if ($status !== 'fallback') {
            g5_sms_reserve_failure_mail($sf_id);
        }

        $limit = date('Y-m-d H:i:s', strtotime(G5_TIME_YMDHIS) - 86400 * (int) G5_SMS_FAILURE_KEEP_DAYS);
        sql_query(" delete from `{$table}` where sf_datetime < '{$limit}' limit 100 ", false);
    }
}

/**
 * 발송 실패 메일을 받을 주소. g5_sms_failure_mail_to 필터로 바꾸거나 빈 값을 돌려주어 끌 수 있다.
 *
 * @return string
 */
function g5_sms_failure_mail_to()
{
    global $config;

    if (empty($config['cf_email_use'])) {
        return '';
    }

    return trim((string) run_replace('g5_sms_failure_mail_to', isset($config['cf_admin_email']) ? $config['cf_admin_email'] : ''));
}

/**
 * 최근 알린 적이 없으면 이 실패를 알림 대상으로 표시하고, 요청 처리가 끝날 때 관리자에게 메일을 보내게 한다.
 *
 * 끝날 때 보내므로 한 요청에서 여러 건이 실패해도 메일 한 통에 건수가 모두 들어가고, 주문·가입 처리를 막지 않는다.
 *
 * @param int $sf_id
 * @return void
 */
function g5_sms_reserve_failure_mail($sf_id)
{
    $sf_id = (int) $sf_id;
    if ($sf_id < 1 || g5_sms_failure_mail_to() === '') {
        return;
    }

    $table = g5_sms_failure_table();
    $limit = date('Y-m-d H:i:s', strtotime(G5_TIME_YMDHIS) - (int) G5_SMS_FAILURE_MAIL_INTERVAL);
    // 여러 요청이 동시에 실패해도 한 요청만 표시에 성공하도록 확인과 표시를 한 문장으로 처리한다.
    $marked = sql_query(" update `{$table}` set sf_mail = '1'
        where sf_id = '{$sf_id}'
          and not exists ( select 1 from ( select sf_id from `{$table}` where sf_mail = '1' and sf_datetime > '{$limit}' limit 1 ) as recent ) ", false);

    if ($marked && get_sql_affected_rows() > 0) {
        register_shutdown_function('g5_sms_send_failure_mail', $sf_id);
    }
}

/**
 * 지난 알림 이후의 발송 실패 건수와 사유를 관리자에게 메일로 보낸다. 휴대폰번호와 주문번호는 넣지 않는다.
 *
 * @param int $sf_id 알림 대상으로 표시한 기록
 * @return void
 */
function g5_sms_send_failure_mail($sf_id)
{
    global $config;

    $sf_id = (int) $sf_id;
    $to = g5_sms_failure_mail_to();
    if ($to === '') {
        return;
    }

    $table = g5_sms_failure_table();
    $row = sql_fetch(" select max(sf_id) as sf_id from `{$table}` where sf_mail = '1' and sf_id < '{$sf_id}' ", false);
    $where = " where sf_id > '".(isset($row['sf_id']) ? (int) $row['sf_id'] : 0)."' and sf_status in ('failed', 'unknown') ";
    $row = sql_fetch(" select count(*) as cnt, min(sf_datetime) as first_time from `{$table}` {$where} ", false);
    if (empty($row['cnt'])) {
        return;
    }
    $count = number_format($row['cnt']);

    $reasons = '';
    $result = sql_query(" select sf_provider, sf_message, count(*) as cnt from `{$table}` {$where} group by sf_provider, sf_message order by cnt desc limit 5 ", false);
    while ($result && $reason = sql_fetch_array($result)) {
        // 업체가 돌려준 문구에 번호가 들어 있을 수 있다.
        $message = preg_replace('/01[0-9][- ]?[0-9]{3,4}[- ]?[0-9]{4}/', '(번호 생략)', $reason['sf_message']);
        $reasons .= '<li>['.htmlspecialchars(g5_sms_provider_name($reason['sf_provider']), ENT_QUOTES, 'UTF-8').'] '
            .htmlspecialchars($message, ENT_QUOTES, 'UTF-8').' - '.number_format($reason['cnt']).'건</li>';
    }

    $menu = '관리자 &gt; SMS 관리 &gt; 자동 알림 실패내역';
    // 접속 주소(Host 헤더)는 바꿔 보낼 수 있으므로 G5_DOMAIN이 있을 때만 링크를 넣는다.
    $base_url = g5_security_mail_base_url();
    if ($base_url) {
        $url = rtrim($base_url, '/').'/'.G5_ADMIN_DIR.'/'.G5_SMS5_ADMIN_DIR.'/failure_list.php';
        $menu = '<a href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">'.$menu.'</a>';
    }

    $content = '<p>'.$row['first_time'].' 이후 자동으로 보내는 문자·알림톡 '.$count.'건이 업체에 접수되지 않았거나 결과를 확인하지 못했습니다.</p>'
        .'<ul>'.$reasons.'</ul>'
        .'<p>받는 번호와 주문번호는 '.$menu.'에서 확인해 주세요.</p>'
        .'<p>이 메일을 보낸 뒤 '.round(G5_SMS_FAILURE_MAIL_INTERVAL / 60).'분 동안은 실패가 더 생겨도 메일을 보내지 않습니다. 그동안의 실패는 다음 메일의 건수에 포함됩니다.</p>';

    include_once(G5_LIB_PATH.'/mailer.lib.php');
    mailer($config['cf_admin_email_name'], $config['cf_admin_email'], $to, '['.$config['cf_title'].'] 문자·알림톡 발송 실패 '.$count.'건', $content, 1);
}

/**
 * DB 컬럼 길이에 맞춰 글자 수로 자른다. UTF-8이 아닌 값은 저장할 수 없으므로 비운다.
 *
 * @param string $str
 * @param int $length
 * @return string
 */
function g5_sms_cut_chars($str, $length)
{
    return preg_match('/^.{0,'.(int) $length.'}/us', (string) $str, $match) ? $match[0] : '';
}

/**
 * 알림톡으로 보낼 수 있는 알림 목록.
 *
 * vars는 템플릿에 쓸 수 있는 변수 이름과 테스트 발송에 쓰는 예시 값이다.
 * 카카오 템플릿에는 #{이름}처럼 같은 이름으로 변수를 등록한다.
 *
 * @return array 키 => array('label', 'recipient', 'shop'(쇼핑몰 전용 여부), 'vars')
 */
function g5_alimtalk_events()
{
    $events = array(
        'member_register' => array(
            'label' => '회원가입',
            'recipient' => '가입한 회원',
            'shop' => true,
            'vars' => array('이름' => '홍길동', '회원아이디' => 'hong', '회사명' => '그누상사'),
        ),
        'shop_order' => array(
            'label' => '주문 완료',
            'recipient' => '주문자',
            'shop' => true,
            'vars' => array('이름' => '홍길동', '보낸분' => '홍길동', '받는분' => '김철수', '주문번호' => '2026121612000001', '주문금액' => '25,000', '회원아이디' => 'hong', '회사명' => '그누상사'),
        ),
        'shop_order_admin' => array(
            'label' => '주문 접수',
            'recipient' => '쇼핑몰 관리자',
            'shop' => true,
            'vars' => array('이름' => '홍길동', '보낸분' => '홍길동', '받는분' => '김철수', '주문번호' => '2026121612000001', '주문금액' => '25,000', '회원아이디' => 'hong', '회사명' => '그누상사'),
        ),
        'shop_bank_account' => array(
            'label' => '무통장 입금계좌 안내',
            'recipient' => '주문자',
            'shop' => true,
            'vars' => array('이름' => '홍길동', '주문번호' => '2026121612000001', '입금액' => '25,000', '계좌' => 'OO은행 12345-67-89012 예금주', '회사명' => '그누상사'),
        ),
        'shop_deposit' => array(
            'label' => '입금 확인',
            'recipient' => '주문자',
            'shop' => true,
            'vars' => array('이름' => '홍길동', '입금액' => '25,000', '주문번호' => '2026121612000001', '회사명' => '그누상사'),
        ),
        'shop_delivery' => array(
            'label' => '배송 시작',
            'recipient' => '주문자',
            'shop' => true,
            'vars' => array('이름' => '홍길동', '택배회사' => 'CJ대한통운', '운송장번호' => '123456789012', '주문번호' => '2026121612000001', '회사명' => '그누상사'),
        ),
        'shop_vbank_retry' => array(
            'label' => '가상계좌 재입금 안내(토스페이먼츠)',
            'recipient' => '주문자',
            'shop' => true,
            'vars' => array('이름' => '홍길동', '주문구분' => '주문번호', '번호' => '2026121612000001', '회사명' => '그누상사'),
        ),
        'shop_coupon' => array(
            'label' => '쿠폰 발행',
            'recipient' => '쿠폰을 받은 회원',
            'shop' => true,
            'vars' => array('이름' => '홍길동', '쿠폰명' => '신규회원 할인쿠폰', '쿠폰만료일' => '2026-12-31', '사이트주소' => 'www.example.com'),
        ),
        'shop_restock' => array(
            'label' => '재입고 알림',
            'recipient' => '재입고 알림 신청자',
            'shop' => true,
            'vars' => array('상품명' => '그누 티셔츠', '회사명' => '그누상사'),
        ),
        'shop_item_qa_answer' => array(
            'label' => '상품문의 답변',
            'recipient' => '문의한 사람',
            'shop' => true,
            'vars' => array('상품명' => '그누 티셔츠', '회사명' => '그누상사'),
        ),
        'qa_question' => array(
            'label' => '1:1문의 등록',
            'recipient' => '1:1문의 관리자',
            'shop' => false,
            'vars' => array('사이트명' => '그누보드5', '게시판명' => '1:1문의'),
        ),
        'qa_answer' => array(
            'label' => '1:1문의 답변',
            'recipient' => '질문한 사람',
            'shop' => false,
            'vars' => array('사이트명' => '그누보드5', '게시판명' => '1:1문의'),
        ),
    );

    return run_replace('g5_alimtalk_events', $events);
}

/**
 * 알림톡 버튼으로 받는 필드와 유형.
 *
 * @return array
 */
function g5_alimtalk_button_fields()
{
    return array('name', 'type', 'url_pc', 'url_mobile', 'scheme_ios', 'scheme_android', 'chat_extra', 'chat_event',
        'plugin_id', 'relay_id', 'oneclick_id', 'product_id', 'tel_number', 'biz_form_id', 'map_address', 'map_coordinates');
}

/**
 * 선택한 문자 업체가 보낼 수 있는 알림톡 버튼 유형.
 * 알리고 API는 채널 추가(AC), 배송조회(DS), 웹링크(WL), 앱링크(AL), 봇키워드(BK), 메시지전달(MD)만 받는다.
 *
 * @param string|null $provider 생략하면 기본환경설정 값
 * @return array
 */
function g5_alimtalk_button_types($provider = null)
{
    $definition = g5_sms_provider($provider);

    if ($definition !== null && !empty($definition['button_types']) && is_array($definition['button_types'])) {
        return array_values($definition['button_types']);
    }

    return array('WL', 'AL', 'DS', 'BK', 'MD', 'BC', 'BT', 'AC', 'P1', 'P2', 'P3', 'BF', 'TN', 'MP');
}

/**
 * 저장된 알림톡 설정(템플릿 목록과 알림별 연결)을 읽는다.
 *
 * cf_alimtalk에는 {"templates":[{템플릿}, ...], "events":{"알림 키":"템플릿 코드"}} 형식의 JSON을 저장한다.
 * 목록에 없는 템플릿 코드로 연결된 알림은 연결하지 않은 것으로 본다.
 *
 * @return array array('templates' => 코드 => 템플릿, 'events' => 알림 키 => 코드)
 */
function g5_alimtalk_settings()
{
    global $config;

    $settings = array('templates' => array(), 'events' => array());

    if (empty($config['cf_alimtalk'])) {
        return $settings;
    }

    $data = json_decode($config['cf_alimtalk'], true);
    if (!is_array($data)) {
        return $settings;
    }

    if (isset($data['templates']) && is_array($data['templates'])) {
        foreach ($data['templates'] as $template) {
            if (!is_array($template) || !isset($template['templatecode'], $template['message'])
                || !is_string($template['templatecode']) || !is_string($template['message'])) {
                continue;
            }
            $template += array('name' => '', 'title' => '', 'button' => array());
            if (!is_array($template['button'])) {
                $template['button'] = array();
            }
            $settings['templates'][$template['templatecode']] = array(
                'templatecode' => $template['templatecode'],
                'name' => (string) $template['name'],
                'title' => (string) $template['title'],
                'message' => $template['message'],
                'button' => $template['button'],
            );
        }
    }

    if (isset($data['events']) && is_array($data['events'])) {
        foreach ($data['events'] as $event => $code) {
            if (is_string($code) && isset($settings['templates'][$code])) {
                $settings['events'][(string) $event] = $code;
            }
        }
    }

    return $settings;
}

/**
 * 알림톡 설정을 저장할 JSON 문자열로 만든다.
 *
 * 템플릿 코드가 숫자뿐이어도 객체 키로 바뀌지 않도록 템플릿은 목록으로 저장한다.
 *
 * @param array $settings g5_alimtalk_settings() 형식
 * @return string 템플릿과 연결이 모두 없으면 빈 문자열
 */
function g5_alimtalk_settings_json($settings)
{
    $templates = isset($settings['templates']) ? array_values($settings['templates']) : array();
    $events = isset($settings['events']) ? $settings['events'] : array();

    if (!$templates && !$events) {
        return '';
    }

    return json_encode(array('templates' => $templates, 'events' => (object) $events), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * 등록한 알림톡 템플릿 목록.
 *
 * @return array 템플릿 코드 => array('templatecode', 'name', 'title', 'message', 'button'(배열))
 */
function g5_alimtalk_templates()
{
    $settings = g5_alimtalk_settings();

    return $settings['templates'];
}

/**
 * 알림에 연결된 템플릿을 돌려준다.
 *
 * @param string $event g5_alimtalk_events()의 키
 * @return array|null 연결하지 않았으면 null
 */
function g5_alimtalk_event_template($event)
{
    $settings = g5_alimtalk_settings();

    if (!isset($settings['events'][$event])) {
        return null;
    }

    return $settings['templates'][$settings['events'][$event]];
}

/**
 * 템플릿의 본문·강조표기 제목·버튼에 쓰인 #{변수} 이름 목록.
 *
 * @param array $template
 * @return array 나온 순서대로, 중복 없이
 */
function g5_alimtalk_template_vars($template)
{
    $text = (isset($template['message']) ? $template['message'] : '')."\n"
        .(isset($template['title']) ? $template['title'] : '')."\n"
        .json_encode(isset($template['button']) ? $template['button'] : array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!preg_match_all('/#\{([^}]*)\}/u', $text, $matches)) {
        return array();
    }

    return array_values(array_unique($matches[1]));
}

/**
 * 템플릿의 변수 중 알림에서 채울 수 없는 변수 목록.
 *
 * @param string $event
 * @param array $template
 * @return array 비어 있으면 이 알림에 연결할 수 있다
 */
function g5_alimtalk_missing_vars($event, $template)
{
    $events = g5_alimtalk_events();
    $available = isset($events[$event]['vars']) ? array_map('strval', array_keys($events[$event]['vars'])) : array();

    return array_values(array_diff(g5_alimtalk_template_vars($template), $available));
}

/**
 * 알림톡을 쓸 수 있는지(선택한 문자 업체가 알림톡을 지원하고 발신 프로필 키가 있는지) 확인한다.
 *
 * 발신 프로필 키와 템플릿 코드는 업체마다 따로 받으므로, 문자 업체를 바꾸면 알림톡 설정을 새 업체 값으로 다시 등록해야 한다.
 *
 * @return bool
 */
function g5_alimtalk_is_enabled()
{
    global $config;

    return g5_sms_provider_has(null, 'alimtalk') && !empty($config['cf_alimtalk_senderkey']);
}

/**
 * #{변수}를 값으로 바꾼다.
 *
 * @param string $str
 * @param array $vars 변수 이름 => 값
 * @return string
 */
function g5_alimtalk_replace($str, $vars)
{
    $pairs = array();
    foreach ($vars as $name => $value) {
        $pairs['#{'.$name.'}'] = (string) $value;
    }

    return strtr((string) $str, $pairs);
}

/**
 * 알림에 연결된 템플릿으로 알림톡 발송 정보를 만든다.
 *
 * 알림톡을 쓰지 않거나 이 알림에 연결한 템플릿이 없으면 $error 없이 null을 돌려준다(문자로 발송).
 * 템플릿은 있는데 변수를 다 채우지 못하거나 길이를 넘으면 $error에 이유를 넣고 null을 돌려준다.
 *
 * @param string $event g5_alimtalk_events()의 키
 * @param array $vars 변수 이름 => 값
 * @param string $error
 * @return array|null g5_sms_send()의 alimtalk 옵션(senderkey, templatecode, name, message, title, button, vars(템플릿에 쓰인 변수 이름 => 값))
 */
function g5_alimtalk_build($event, $vars, &$error)
{
    global $config;

    $error = '';

    if (!g5_alimtalk_is_enabled()) {
        return null;
    }

    $template = g5_alimtalk_event_template($event);
    if (!$template || trim($template['message']) === '') {
        return null;
    }

    $message = g5_alimtalk_replace($template['message'], $vars);
    $title = g5_alimtalk_replace($template['title'], $vars);

    $buttons = array();
    foreach ($template['button'] as $button) {
        if (!is_array($button)) {
            continue;
        }
        foreach ($button as $key => $value) {
            if (is_string($value)) {
                $button[$key] = g5_alimtalk_replace($value, $vars);
            }
        }
        $buttons[] = $button;
    }

    $unresolved = json_encode(array($message, $title, $buttons), JSON_UNESCAPED_UNICODE);
    if (preg_match('/#\{([^}]*)\}/u', $unresolved, $match)) {
        $error = '알림톡 템플릿의 변수 #{'.$match[1].'}에 넣을 값이 없습니다.';
        return null;
    }

    if (function_exists('mb_strlen')) {
        if (mb_strlen($message, 'UTF-8') > G5_ALIMTALK_MAX_CHARS) {
            $error = '알림톡 본문이 '.G5_ALIMTALK_MAX_CHARS.'자를 넘습니다.';
            return null;
        }
        if (mb_strlen($title, 'UTF-8') > G5_ALIMTALK_TITLE_MAX_CHARS) {
            $error = '알림톡 강조표기 제목이 '.G5_ALIMTALK_TITLE_MAX_CHARS.'자를 넘습니다.';
            return null;
        }
        foreach ($buttons as $button) {
            if (isset($button['name']) && mb_strlen((string) $button['name'], 'UTF-8') > G5_ALIMTALK_BUTTON_NAME_MAX_CHARS) {
                $error = '알림톡 버튼 이름이 '.G5_ALIMTALK_BUTTON_NAME_MAX_CHARS.'자를 넘습니다.';
                return null;
            }
        }
    }

    // 변수 값만 받는 업체(솔라피)용. 템플릿에 쓰인 변수만 넘긴다.
    $used_vars = array();
    foreach (g5_alimtalk_template_vars($template) as $name) {
        $used_vars[$name] = isset($vars[$name]) ? (string) $vars[$name] : '';
    }

    return array(
        'senderkey' => $config['cf_alimtalk_senderkey'],
        'templatecode' => $template['templatecode'],
        'name' => $template['name'],
        'message' => $message,
        'title' => $title,
        'button' => $buttons,
        'vars' => $used_vars,
    );
}

/**
 * 관리자에서 입력한 알림톡 버튼 JSON을 검사한다.
 *
 * @param string $json [{"name":"주문 조회","type":"WL","url_mobile":"https://..."}] 형식
 * @param string $error
 * @return array|null 검사한 버튼 배열(빈 입력은 빈 배열)
 */
function g5_alimtalk_parse_buttons($json, &$error)
{
    $error = '';
    $json = trim((string) $json);

    if ($json === '') {
        return array();
    }

    $buttons = json_decode($json, true);
    if (!is_array($buttons) || ($buttons && array_keys($buttons) !== range(0, count($buttons) - 1))) {
        $error = '버튼은 JSON 배열([{...}, ...])로 입력해 주세요.';
        return null;
    }

    if (count($buttons) > G5_ALIMTALK_BUTTON_MAX) {
        $error = '버튼은 '.G5_ALIMTALK_BUTTON_MAX.'개까지 넣을 수 있습니다.';
        return null;
    }

    $fields = g5_alimtalk_button_fields();
    $result = array();

    foreach ($buttons as $i => $button) {
        $no = $i + 1;
        if (!is_array($button)) {
            $error = $no.'번째 버튼이 객체({...})가 아닙니다.';
            return null;
        }

        $clean = array();
        foreach ($button as $key => $value) {
            if (!in_array($key, $fields, true)) {
                $error = $no.'번째 버튼의 '.$key.' 항목은 지원하지 않습니다.';
                return null;
            }
            if ($key === 'biz_form_id' && (is_int($value) || ctype_digit((string) $value))) {
                $clean[$key] = (int) $value;
            } elseif (is_string($value) || is_int($value)) {
                $clean[$key] = trim((string) $value);
            } else {
                $error = $no.'번째 버튼의 '.$key.' 값이 문자열이 아닙니다.';
                return null;
            }
        }

        if (!isset($clean['name']) || $clean['name'] === '' || !isset($clean['type']) || !in_array($clean['type'], g5_alimtalk_button_types(), true)) {
            $error = $no.'번째 버튼에 name과 '.g5_sms_provider_name().'에서 쓸 수 있는 type('.implode(', ', g5_alimtalk_button_types()).')이 있어야 합니다.';
            return null;
        }

        if (function_exists('mb_strlen') && mb_strlen($clean['name'], 'UTF-8') > G5_ALIMTALK_BUTTON_NAME_MAX_CHARS) {
            $error = $no.'번째 버튼 이름은 '.G5_ALIMTALK_BUTTON_NAME_MAX_CHARS.'자까지입니다.';
            return null;
        }

        if ($clean['type'] === 'WL' && empty($clean['url_mobile'])) {
            $error = $no.'번째 웹링크(WL) 버튼에는 url_mobile이 있어야 합니다.';
            return null;
        }

        $required = array(
            'BF' => array(array('biz_form_id'), '비즈니스폼(BF) 버튼에는 biz_form_id가 있어야 합니다.'),
            'TN' => array(array('tel_number'), '전화(TN) 버튼에는 tel_number가 있어야 합니다.'),
            'MP' => array(array('map_address', 'map_coordinates'), '지도(MP) 버튼에는 map_address나 map_coordinates가 있어야 합니다.'),
            'P3' => array(array('oneclick_id', 'product_id'), '원클릭 결제(P3) 버튼에는 oneclick_id나 product_id가 있어야 합니다.'),
        );
        if (isset($required[$clean['type']])) {
            $found = false;
            foreach ($required[$clean['type']][0] as $key) {
                if (isset($clean[$key]) && $clean[$key] !== '' && $clean[$key] !== 0) {
                    $found = true;
                }
            }
            if (!$found) {
                $error = $no.'번째 '.$required[$clean['type']][1];
                return null;
            }
        }

        if ($clean['type'] === 'AC' && $clean['name'] !== '채널 추가') {
            $error = $no.'번째 채널 추가(AC) 버튼의 이름은 "채널 추가"로 고정입니다.';
            return null;
        }

        if ($clean['type'] === 'AL') {
            $app_fields = 0;
            foreach (array('scheme_android', 'scheme_ios', 'url_mobile') as $key) {
                if (!empty($clean[$key])) {
                    $app_fields++;
                }
            }
            if ($app_fields < 2) {
                $error = $no.'번째 앱링크(AL) 버튼에는 scheme_android, scheme_ios, url_mobile 중 2가지 이상이 있어야 합니다.';
                return null;
            }
        }

        $result[] = $clean;
    }

    return $result;
}

/**
 * 템플릿 등록·수정 화면의 입력값을 검사한다.
 *
 * @param array $post $_POST(자동 addslashes 된 값)
 * @param string $error 첫 번째 오류 문구
 * @return array|null array('templatecode', 'name', 'title', 'message', 'button')
 */
function g5_alimtalk_template_values($post, &$error)
{
    $error = '';

    $get = function ($key) use ($post) {
        return isset($post[$key]) && is_string($post[$key]) ? str_replace(array("\r\n", "\r"), "\n", stripslashes($post[$key])) : '';
    };

    $code = trim($get('templatecode'));
    $name = trim($get('name'));
    $title = trim($get('title'));
    $message = $get('message');

    if (!preg_match('/^[A-Za-z0-9_\-]{1,32}$/', $code)) {
        $error = '템플릿 코드는 영문, 숫자, -, _ 32자까지 입력해야 합니다.';
        return null;
    }
    if (function_exists('mb_strlen') && mb_strlen($name, 'UTF-8') > 50) {
        $error = '템플릿 이름은 50자까지입니다.';
        return null;
    }
    if (trim($message) === '') {
        $error = '승인된 템플릿 본문을 입력해 주세요.';
        return null;
    }
    if (function_exists('mb_strlen') && mb_strlen($message, 'UTF-8') > G5_ALIMTALK_MAX_CHARS) {
        $error = '본문은 '.G5_ALIMTALK_MAX_CHARS.'자까지입니다.';
        return null;
    }
    if (function_exists('mb_strlen') && mb_strlen($title, 'UTF-8') > G5_ALIMTALK_TITLE_MAX_CHARS) {
        $error = '강조표기 제목은 '.G5_ALIMTALK_TITLE_MAX_CHARS.'자까지입니다.';
        return null;
    }

    $button_error = '';
    $buttons = g5_alimtalk_parse_buttons($get('button'), $button_error);
    if ($buttons === null) {
        $error = $button_error;
        return null;
    }

    return array(
        'templatecode' => $code,
        'name' => $name,
        'title' => $title,
        'message' => $message,
        'button' => $buttons,
    );
}

/**
 * 템플릿을 목록에 추가하거나 고친다.
 *
 * 코드를 바꾸면 그 템플릿에 연결된 알림도 새 코드로 옮긴다.
 * 고친 템플릿에 연결된 알림에서 채울 수 없는 변수가 생기면 저장하지 않는다.
 *
 * @param array $settings g5_alimtalk_settings() 형식
 * @param array $template g5_alimtalk_template_values()의 결과
 * @param string $old_code 고칠 템플릿의 기존 코드(새로 추가하면 빈 문자열)
 * @param string $error
 * @return array|null 바뀐 설정
 */
function g5_alimtalk_save_template($settings, $template, $old_code, &$error)
{
    $error = '';
    $code = $template['templatecode'];
    $old_code = (string) $old_code;

    if ($old_code === '') {
        if (isset($settings['templates'][$code])) {
            $error = '같은 코드('.$code.')의 템플릿이 이미 있습니다.';
            return null;
        }
        if (count($settings['templates']) >= G5_ALIMTALK_TEMPLATE_MAX) {
            $error = '템플릿은 '.G5_ALIMTALK_TEMPLATE_MAX.'개까지 등록할 수 있습니다.';
            return null;
        }
        $settings['templates'][$code] = $template;
        return $settings;
    }

    if (!isset($settings['templates'][$old_code])) {
        $error = '고칠 템플릿('.$old_code.')이 없습니다. 목록에서 다시 선택해 주세요.';
        return null;
    }
    if ($code !== $old_code && isset($settings['templates'][$code])) {
        $error = '같은 코드('.$code.')의 템플릿이 이미 있습니다.';
        return null;
    }

    $events = g5_alimtalk_events();
    foreach ($settings['events'] as $event => $linked) {
        if ($linked !== $old_code) {
            continue;
        }
        $missing = g5_alimtalk_missing_vars($event, $template);
        if ($missing) {
            $label = isset($events[$event]['label']) ? $events[$event]['label'] : $event;
            $error = '이 템플릿에 연결된 ['.$label.'] 알림에서는 #{'.implode('}, #{', $missing).'} 변수를 채울 수 없습니다. 알림 연결을 먼저 바꾸거나 변수를 고쳐 주세요.';
            return null;
        }
        $settings['events'][$event] = $code;
    }

    // 목록 순서를 유지하며 교체한다.
    $templates = array();
    foreach ($settings['templates'] as $key => $value) {
        if ((string) $key === $old_code) {
            $templates[$code] = $template;
        } else {
            $templates[$key] = $value;
        }
    }
    $settings['templates'] = $templates;

    return $settings;
}

/**
 * 템플릿을 목록에서 지운다. 연결된 알림은 문자로 보내도록 연결을 푼다.
 *
 * @param array $settings
 * @param array $codes 지울 템플릿 코드
 * @return array 바뀐 설정
 */
function g5_alimtalk_delete_templates($settings, $codes)
{
    $codes = array_map('strval', (array) $codes);

    foreach ($codes as $code) {
        unset($settings['templates'][$code]);
    }
    foreach ($settings['events'] as $event => $linked) {
        if (in_array($linked, $codes, true)) {
            unset($settings['events'][$event]);
        }
    }

    return $settings;
}

/**
 * 업체에서 가져온 승인 템플릿을 목록에 반영한다.
 *
 * 같은 코드는 내용을 새로 바꾸고, 없는 코드는 끝에 추가한다. 업체에 없는 템플릿은 지우지 않는다.
 * 바뀐 템플릿에 연결된 알림에서 채울 수 없는 변수가 생기면 그 알림의 연결을 푼다(문자로 발송).
 *
 * @param array $settings g5_alimtalk_settings() 형식
 * @param array $templates 공통 형식 템플릿 목록
 * @return array array('settings' => 바뀐 설정, 'added' => 수, 'updated' => 수, 'unlinked' => 연결을 푼 알림 이름, 'over' => 한도 초과로 못 넣은 수)
 */
function g5_alimtalk_import_templates($settings, $templates)
{
    $result = array('settings' => $settings, 'added' => 0, 'updated' => 0, 'unlinked' => array(), 'over' => 0, 'invalid' => 0);
    $events = g5_alimtalk_events();

    foreach ($templates as $template) {
        // 업체가 돌려준 템플릿도 관리자 입력과 같은 규칙(코드·길이·버튼)으로 검사한다.
        $checked = null;
        if (is_array($template)) {
            $post = array();
            foreach (array('templatecode', 'name', 'title', 'message') as $key) {
                $post[$key] = isset($template[$key]) && is_scalar($template[$key]) ? addslashes((string) $template[$key]) : '';
            }
            $buttons = isset($template['button']) && is_array($template['button']) ? $template['button'] : array();
            $post['button'] = $buttons ? addslashes(json_encode(array_values($buttons), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : '';
            $check_error = '';
            $checked = g5_alimtalk_template_values($post, $check_error);
        }
        if ($checked === null) {
            $result['invalid']++;
            continue;
        }
        $template = $checked;

        $code = (string) $template['templatecode'];
        if (isset($settings['templates'][$code])) {
            if ($settings['templates'][$code] != $template) {
                $settings['templates'][$code] = $template;
                $result['updated']++;
            }
        } elseif (count($settings['templates']) < G5_ALIMTALK_TEMPLATE_MAX) {
            $settings['templates'][$code] = $template;
            $result['added']++;
        } else {
            $result['over']++;
        }
    }

    foreach ($settings['events'] as $event => $code) {
        if (!isset($settings['templates'][$code]) || g5_alimtalk_missing_vars($event, $settings['templates'][$code])) {
            unset($settings['events'][$event]);
            $result['unlinked'][] = isset($events[$event]['label']) ? $events[$event]['label'] : $event;
        }
    }

    $result['settings'] = $settings;

    return $result;
}

/**
 * 알림톡 설정 화면(발신 프로필 키와 알림 연결)의 입력값을 검사한다.
 *
 * @param array $post $_POST(자동 addslashes 된 값). alimtalk_event[알림 키] = 템플릿 코드(빈 값은 문자로 발송)
 * @param array $settings 현재 설정
 * @param string $error 첫 번째 오류 문구
 * @return array|null array('senderkey' => ..., 'events' => 알림 키 => 코드)
 */
function g5_alimtalk_mapping_values($post, $settings, &$error)
{
    $error = '';

    $senderkey = isset($post['cf_alimtalk_senderkey']) && is_string($post['cf_alimtalk_senderkey']) ? trim(stripslashes($post['cf_alimtalk_senderkey'])) : '';
    if ($senderkey !== '' && !preg_match('/^[A-Za-z0-9_\-]{1,100}$/', $senderkey)) {
        $error = '발신 프로필 키는 영문, 숫자, -, _ 100자까지 입력할 수 있습니다.';
        return null;
    }

    $mapping = array();
    foreach (g5_alimtalk_events() as $event => $info) {
        $code = isset($post['alimtalk_event'][$event]) && is_string($post['alimtalk_event'][$event]) ? trim(stripslashes($post['alimtalk_event'][$event])) : '';
        if ($code === '') {
            continue;
        }

        $label = '['.$info['label'].'] ';
        if (!isset($settings['templates'][$code])) {
            $error = $label.'선택한 템플릿('.$code.')이 목록에 없습니다. 화면을 새로 고친 뒤 다시 선택해 주세요.';
            return null;
        }

        $missing = g5_alimtalk_missing_vars($event, $settings['templates'][$code]);
        if ($missing) {
            $error = $label.'템플릿 '.$code.'의 #{'.implode('}, #{', $missing).'} 변수는 이 알림에서 채울 수 없습니다.';
            return null;
        }

        $mapping[$event] = $code;
    }

    return array('senderkey' => $senderkey, 'events' => $mapping);
}

/**
 * 관리자 설정 저장 시 SMS 사용 값을 검사한다.
 * $_POST['cf_sms_use']가 허용하지 않는 값이면 빈 값(사용안함)으로 바꾼다.
 */
function g5_sms_admin_check_provider()
{
    if (isset($_POST['cf_sms_use']) && !in_array($_POST['cf_sms_use'], g5_sms_providers(), true)) {
        $_POST['cf_sms_use'] = '';
    }
}

/**
 * 관리자 설정 저장 시 SMS 사용 값을 검사하고 등록된 문자 업체의 계정 갱신 SQL 조각을 만든다.
 * 업체별 계정 입력란이 화면에 있을 때만 그 업체 값을 저장한다.
 * config_sql을 정의한 업체는 그 함수가, fields를 정의한 업체는 cf_sms_provider_config(JSON)에 공통으로 저장한다.
 *
 * @param array $ori_config 저장 전 g5_config 행
 * @return string ", cf_... = '...'" 형식
 */
function g5_sms_admin_config_sql($ori_config)
{
    g5_sms_admin_check_provider();

    $sql = '';
    foreach (g5_sms_api_providers() as $key => $name) {
        if (g5_sms_provider_has($key, 'config_sql')) {
            $sql .= (string) g5_sms_provider_call($key, 'config_sql', array($ori_config), '');
        }
    }

    return $sql.g5_sms_admin_fields_config_sql($ori_config);
}

/**
 * fields를 정의한 문자 업체의 설정 입력값을 cf_sms_provider_config(JSON)로 저장하는 SQL 조각.
 *
 * 입력란 이름은 sms_provider_config[업체 키][항목 이름]이다. 비밀번호 항목은 화면에 내보내지 않으므로
 * 빈 값이면 기존 값을 유지하고, sms_provider_config_delete[업체 키][항목 이름]을 체크하면 지운다.
 *
 * @param array $ori_config 저장 전 g5_config 행
 * @return string ", cf_sms_provider_config = '...'" 형식. 바꿀 값이 없으면 빈 문자열
 */
function g5_sms_admin_fields_config_sql($ori_config)
{
    $posted = isset($_POST['sms_provider_config']) && is_array($_POST['sms_provider_config']) ? $_POST['sms_provider_config'] : array();
    $deletes = isset($_POST['sms_provider_config_delete']) && is_array($_POST['sms_provider_config_delete']) ? $_POST['sms_provider_config_delete'] : array();
    $has_column = is_array($ori_config) && array_key_exists('cf_sms_provider_config', $ori_config);

    $all = ($has_column && $ori_config['cf_sms_provider_config'] !== '') ? json_decode($ori_config['cf_sms_provider_config'], true) : array();
    if (!is_array($all)) {
        $all = array();
    }

    $changed = false;
    foreach (g5_sms_api_providers() as $key => $name) {
        $provider = g5_sms_provider($key);
        if (empty($provider['fields']) || !is_array($provider['fields'])) {
            continue;
        }

        if (!$has_column) {
            if (isset($_POST['cf_sms_use']) && $_POST['cf_sms_use'] === $key) {
                alert('문자 업체 설정 컬럼이 없습니다. 관리자 > DB업그레이드를 먼저 실행해 주세요.');
            }
            continue;
        }

        // 이 업체 입력란이 없는 화면에서 저장할 때는 값을 건드리지 않는다.
        if (!isset($posted[$key]) || !is_array($posted[$key])) {
            continue;
        }

        $values = isset($all[$key]) && is_array($all[$key]) ? $all[$key] : array();
        foreach ($provider['fields'] as $field_name => $field) {
            $is_password = isset($field['type']) && $field['type'] === 'password';
            $max = isset($field['maxlength']) ? max(1, (int) $field['maxlength']) : 255;
            $value = isset($posted[$key][$field_name]) && is_string($posted[$key][$field_name])
                ? substr(str_replace(array("\r", "\n"), '', trim(stripslashes($posted[$key][$field_name]))), 0, $max) : '';

            if ($is_password) {
                if (!empty($deletes[$key][$field_name])) {
                    $values[$field_name] = '';
                } elseif ($value !== '') {
                    $values[$field_name] = $value;
                }
            } else {
                $values[$field_name] = $value;
            }
        }

        $all[$key] = $values;
        $changed = true;
    }

    if (!$changed) {
        return '';
    }

    $json = json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return ", cf_sms_provider_config = '".sql_real_escape_string($json === false ? '{}' : $json)."'";
}


/**
 * 관리자 설정 저장 시 SMS 업체 값을 검사하고 비즈뿌리오 계정 갱신 SQL 조각을 만든다.
 *
 * $_POST['cf_sms_use']가 허용하지 않는 값이면 빈 값(사용안함)으로 바꾼다.
 * 비밀번호는 화면에 내보내지 않으므로 빈 값이면 기존 값을 유지하고, 삭제 체크 시에만 지운다.
 *
 * @param array $ori_config 저장 전 g5_config 행
 * @return string ", cf_bizppurio_account = '...'" 형식. 컬럼이 없으면 빈 문자열
 */
function bizppurio_admin_config_sql($ori_config)
{
    g5_sms_admin_check_provider();

    $has_columns = is_array($ori_config) && array_key_exists('cf_bizppurio_account', $ori_config) && array_key_exists('cf_bizppurio_password', $ori_config);

    if (!$has_columns) {
        if (isset($_POST['cf_sms_use']) && $_POST['cf_sms_use'] === 'bizppurio') {
            alert('비즈뿌리오 설정 컬럼이 없습니다. 관리자 > DB업그레이드를 먼저 실행해 주세요.');
        }
        return '';
    }

    // 계정 입력란이 없는 화면에서 저장할 때는 계정을 건드리지 않는다.
    if (!isset($_POST['cf_bizppurio_account'])) {
        return '';
    }

    $account = substr(preg_replace('/[^A-Za-z0-9_\-\.@]/', '', stripslashes($_POST['cf_bizppurio_account'])), 0, 20);
    $sql = ", cf_bizppurio_account = '".sql_real_escape_string($account)."'";

    if (!empty($_POST['cf_bizppurio_password_delete'])) {
        $sql .= ", cf_bizppurio_password = ''";
    } elseif (isset($_POST['cf_bizppurio_password']) && $_POST['cf_bizppurio_password'] !== '') {
        $password = substr(str_replace(array("\r", "\n"), '', stripslashes($_POST['cf_bizppurio_password'])), 0, 255);
        $sql .= ", cf_bizppurio_password = '".sql_real_escape_string($password)."'";
    }

    return $sql;
}


/**
 * 관리자 설정 저장 시 SMS 업체 값을 검사하고 알리고 계정 갱신 SQL 조각을 만든다.
 *
 * API Key는 화면에 내보내지 않으므로 빈 값이면 기존 값을 유지하고, 삭제 체크 시에만 지운다.
 *
 * @param array $ori_config 저장 전 g5_config 행
 * @return string ", cf_aligo_user_id = '...'" 형식. 컬럼이 없으면 빈 문자열
 */
function aligo_admin_config_sql($ori_config)
{
    g5_sms_admin_check_provider();

    $has_columns = is_array($ori_config) && array_key_exists('cf_aligo_user_id', $ori_config) && array_key_exists('cf_aligo_api_key', $ori_config);

    if (!$has_columns) {
        if (isset($_POST['cf_sms_use']) && $_POST['cf_sms_use'] === 'aligo') {
            alert('알리고 설정 컬럼이 없습니다. 관리자 > DB업그레이드를 먼저 실행해 주세요.');
        }
        return '';
    }

    // 아이디 입력란이 없는 화면에서 저장할 때는 계정을 건드리지 않는다.
    if (!isset($_POST['cf_aligo_user_id'])) {
        return '';
    }

    $user_id = substr(preg_replace('/[^A-Za-z0-9_\-\.@]/', '', stripslashes($_POST['cf_aligo_user_id'])), 0, 50);
    $sql = ", cf_aligo_user_id = '".sql_real_escape_string($user_id)."'";

    if (!empty($_POST['cf_aligo_api_key_delete'])) {
        $sql .= ", cf_aligo_api_key = ''";
    } elseif (isset($_POST['cf_aligo_api_key']) && trim($_POST['cf_aligo_api_key']) !== '') {
        $api_key = substr(preg_replace('/\s+/', '', stripslashes($_POST['cf_aligo_api_key'])), 0, 255);
        $sql .= ", cf_aligo_api_key = '".sql_real_escape_string($api_key)."'";
    }

    return $sql;
}

/**
 * 수신자별 발송처럼 오래 걸리는 작업을 끝까지 진행할 수 있게 준비한다.
 *
 * - ignore_user_abort: 관리자가 창을 닫거나 다른 페이지로 이동해도 발송과 전송 내역 기록을 끝까지 진행한다.
 * - set_time_limit(0): PHP 실행 시간 제한을 푼다. 리눅스에서는 업체 응답을 기다리는 시간이 제한에 포함되지 않지만,
 *   수신자가 아주 많을 때를 대비한다.
 * - session_write_close: 발송하는 동안 같은 관리자의 다른 화면이 세션 파일 잠금으로 멈추지 않게 세션을 먼저 닫는다.
 *   이후 이 요청에서 바꾼 세션 값은 저장되지 않으므로 토큰 검사 등 세션을 쓰는 처리가 끝난 뒤에 부른다.
 *
 * 호스팅에서 함수가 막혀 있으면(disable_functions) 그 항목만 건너뛴다.
 * PHP-FPM request_terminate_timeout 같은 PHP 바깥의 제한 시간은 풀 수 없다.
 *
 * @return void
 */
function g5_sms_prepare_long_run()
{
    if (function_exists('ignore_user_abort')) {
        @ignore_user_abort(true);
    }
    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }
    if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

/**
 * SMS 관리(sms5) 문자보내기·재전송 목록을 문자 API 업체로 1건씩 발송 요청하고 전송 내역에 기록한다.
 *
 * 알리고·비즈뿌리오는 접수 결과만 바로 알려 주므로 hs_flag=1은 "발송 요청 접수"를 뜻한다.
 * 단말 도달 결과는 업체 사이트의 전송결과에서 확인한다. hs_log에는 업체 메시지 키(알리고 msg_id, 비즈뿌리오 messagekey)와 refkey를 남긴다.
 *
 * @param array $list bk_hp, bk_name, bg_no, mb_id, bk_no를 가진 수신자 목록
 * @param string $reply 회신(발신)번호
 * @param string $message 본문. {이름}은 수신자 이름으로 바꾼다.
 * @param int $wr_no
 * @param int $wr_renum
 * @param int $sendtime 예약 발송 unixtime. 0이면 즉시 발송
 * @return array array(성공 건수, 실패 건수)
 */
function g5_sms5_send_list($list, $reply, $message, $wr_no, $wr_renum, $sendtime = 0)
{
    global $g5, $config;

    g5_sms_prepare_long_run();

    $success = 0;
    $failure = 0;

    foreach ($list as $row) {
        $text = $message;
        if (!empty($row['bk_name'])) {
            $text = str_replace('{이름}', $row['bk_name'], $text);
        }

        // 결과를 전송 내역(sms5_history)에 남기므로 자동 알림 실패 기록에는 넣지 않는다.
        $result = g5_sms_send($row['bk_hp'], $reply, $text, array('sendtime' => $sendtime, 'log_failure' => false));
        $hp = get_hp($row['bk_hp'], 1);

        if ($result['success']) {
            $success++;
            $hs_flag = 1;
            $hs_memo = $hp.'로 발송을 요청했습니다.';
        } else {
            $failure++;
            $hs_flag = 0;
            $hs_memo = $result['message'];
        }

        $log = json_encode(array(
            'provider' => $config['cf_sms_use'],
            'type' => $result['type'],
            'refkey' => $result['refkey'],
            'messagekey' => $result['messagekey'],
        ));

        sql_query(" insert into {$g5['sms5_history_table']}
                        set wr_no = '".(int) $wr_no."',
                            wr_renum = '".(int) $wr_renum."',
                            bg_no = '".(int) (isset($row['bg_no']) ? $row['bg_no'] : 0)."',
                            mb_id = '".sql_real_escape_string(isset($row['mb_id']) ? $row['mb_id'] : '')."',
                            bk_no = '".(int) (isset($row['bk_no']) ? $row['bk_no'] : 0)."',
                            hs_name = '".sql_real_escape_string(isset($row['bk_name']) ? $row['bk_name'] : '')."',
                            hs_hp = '".sql_real_escape_string($hp)."',
                            hs_datetime = '".G5_TIME_YMDHIS."',
                            hs_flag = '{$hs_flag}',
                            hs_code = '".sql_real_escape_string(substr($result['code'], 0, 255))."',
                            hs_memo = '".sql_real_escape_string(mb_substr($hs_memo, 0, 120, 'UTF-8'))."',
                            hs_log = '".sql_real_escape_string(substr($log, 0, 255))."' ", false);
    }

    return array($success, $failure);
}

/**
 * SMS 관리 예약 일시(Y-m-d H:i)를 예약 시각(unixtime)으로 바꾼다.
 * 알리고는 현재 시각보다 10분 이후만, 비즈뿌리오는 30일 이내만 예약할 수 있다.
 *
 * @param string $wr_booking
 * @param string $error 실패 사유
 * @return int 즉시 발송이면 0, 잘못된 값이면 -1
 */
function g5_sms5_booking_time($wr_booking, &$error = '')
{
    global $config;

    $error = '';
    $wr_booking = trim((string) $wr_booking);

    if ($wr_booking === '') {
        return 0;
    }

    $time = strtotime($wr_booking.':00');
    if ($time === false || date('Y-m-d H:i', $time) !== $wr_booking) {
        $error = '예약 일시가 올바르지 않습니다.';
        return -1;
    }

    if ($time <= time()) {
        $error = '예약 일시가 지났습니다.';
        return -1;
    }

    $provider_error = (string) g5_sms_provider_call(null, 'booking_check', array($time), '');
    if ($provider_error !== '') {
        $error = $provider_error;
        return -1;
    }

    return $time;
}
