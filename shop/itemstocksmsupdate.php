<?php
include_once('./_common.php');

// 다른 사이트에서 보낸 신청은 받지 않는다.
check_request_origin(G5_SHOP_URL);

$it_id = isset($_POST['it_id']) ? safe_replace_regex($_POST['it_id'], 'it_id') : '';
$ss_hp = (isset($_POST['ss_hp']) && is_string($_POST['ss_hp'])) ? $_POST['ss_hp'] : '';

// 상품정보
$it = get_shop_item($it_id, true);

if(! (isset($it['it_id']) && $it['it_id']))
    alert_close('상품정보가 존재하지 않습니다.');

if(!$it['it_soldout'] || !$it['it_stock_sms'])
    alert_close('재입고SMS 알림을 신청할 수 없는 상품입니다.');

$ss_hp = hyphen_hp_number($ss_hp);
if(!$ss_hp)
    alert('휴대폰번호를 입력해 주십시오.');

// 번호 앞뒤에 숫자를 붙여 중복 확인을 피하지 못하도록 형식을 확인한다.
if(!preg_match('/^01[0-9]{8,9}$/', str_replace('-', '', $ss_hp)))
    alert('휴대폰번호를 올바르게 입력해 주십시오.');

if(!$agree)
    alert('개인정보처리방침안내에 동의해 주십시오.');

// 대소문자 등 표기가 다른 요청도 같은 상품으로 다루도록 DB의 상품코드를 쓴다.
$it_id = sql_escape_string($it['it_id']);

// 중복 확인과 저장을 상품·번호 단위 잠금 안에서 처리해, 동시 요청이 함께 중복 확인을 통과하지 못하게 한다.
// 이름 잠금은 DB 서버 전체에서 공유되므로 DB명과 테이블명을 포함한다.
$ss_lock_name = 'g5_stocksms_'.md5(G5_MYSQL_DB.'|'.$g5['g5_shop_item_stocksms_table'].'|'.$it['it_id'].'|'.$ss_hp);
if(!g5_get_named_lock($ss_lock_name))
    alert('재입고SMS 알림 요청이 처리 중입니다. 잠시 후 다시 시도해 주십시오.');

// 중복등록 체크
$sql = " select count(*) as cnt
            from {$g5['g5_shop_item_stocksms_table']}
            where it_id = '$it_id'
              and ss_hp = '$ss_hp'
              and ss_send = '0' ";
$row = sql_fetch($sql);

if($row['cnt']) {
    g5_release_named_lock($ss_lock_name);
    alert_close('해당 상품에 대하여 이전에 알림 요청을 등록한 내역이 있습니다.');
}

// 여러 상품에 같은 번호를 반복해서 등록하지 못하도록 빈도를 제한한다.
if(!shop_stocksms_rate_allow($ss_hp)) {
    g5_release_named_lock($ss_lock_name);
    alert('재입고SMS 알림 요청이 너무 많습니다. 잠시 후 다시 시도해 주십시오.');
}

// 정보입력
$sql = " insert into {$g5['g5_shop_item_stocksms_table']}
            set it_id       = '$it_id',
                ss_hp       = '$ss_hp',
                ss_ip       = '{$_SERVER['REMOTE_ADDR']}',
                ss_datetime = '".G5_TIME_YMDHIS."' ";
sql_query($sql);

g5_release_named_lock($ss_lock_name);

alert_close('재입고SMS 알림 요청 등록이 완료됐습니다.');