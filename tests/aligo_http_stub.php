<?php
// 알리고 API 대역 서버: php -S 127.0.0.1:<port> tests/aligo_http_stub.php
// 상태 파일 경로는 ALIGO_STUB_STATE 환경변수로 받는다.
$state_file = getenv('ALIGO_STUB_STATE');
$state = is_file($state_file) ? json_decode(file_get_contents($state_file), true) : array();
$state += array('requests' => array(), 'mode' => '');

function stub_reply($data, $raw = null)
{
    global $state, $state_file;
    file_put_contents($state_file, json_encode($state));
    header('Content-Type: application/json;charset=UTF-8');
    echo $raw !== null ? $raw : json_encode($data);
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    stub_reply(array('result_code' => -999, 'message' => 'method'));
}

$state['requests'][] = array('path' => $path, 'post' => $_POST, 'content_type' => isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '');

// 카카오 알림톡 API(kakaoapi.aligo.in)
if (strpos($path, '/akv10/') === 0) {
    if (!isset($_POST['apikey'], $_POST['userid']) || $_POST['apikey'] !== 'aligo-key' || $_POST['userid'] !== 'aligouser') {
        stub_reply(array('code' => -99, 'message' => '인증오류입니다.'));
    }
    if ($path === '/akv10/alimtalk/send/') {
        if ($state['mode'] === 'at_no_point') {
            stub_reply(array('code' => -99, 'message' => '포인트가 부족합니다.'));
        }
        $scnt = $state['mode'] === 'at_receiver_error' ? 0 : 1;
        stub_reply(array('code' => 0, 'message' => '성공적으로 전송요청 하였습니다.', 'info' => array('type' => 'AT', 'mid' => 987654321, 'current' => 100, 'unit' => 8, 'total' => 8, 'scnt' => $scnt, 'fcnt' => 1 - $scnt)));
    }
    if ($path === '/akv10/profile/list/') {
        stub_reply(array('code' => 0, 'message' => '정상적으로 호출하였습니다.', 'list' => array(
            array('senderKey' => 'sk1234567890', 'uuid' => '@gnu', 'name' => '그누상사', 'status' => 'A', 'profileStat' => 'A', 'catCode' => '000'),
            array('senderKey' => '', 'name' => '키 없음'),
        )));
    }
    if ($path === '/akv10/template/list/') {
        if (!isset($_POST['senderkey']) || $_POST['senderkey'] !== 'sk1234567890') {
            stub_reply(array('code' => -99, 'message' => '발신 프로파일 키가 올바르지 않습니다.'));
        }
        stub_reply(array('code' => 0, 'message' => '정상적으로 호출하였습니다.', 'list' => array(
            array('templtCode' => 'TA_0001', 'templtName' => '주문 완료', 'templtContent' => "#{이름}님 주문(#{주문번호})이 접수되었습니다.\r\n#{회사명}", 'templateEmType' => 'TEXT', 'templtTitle' => '#{주문금액}원',
                'status' => 'R', 'inspStatus' => 'APR', 'buttons' => array(array('ordering' => '1', 'name' => '주문 조회', 'linkType' => 'WL', 'linkTypeName' => '웹링크', 'linkMo' => 'https://example.com/o?id=#{주문번호}', 'linkPc' => '', 'linkIos' => '', 'linkAnd' => '')),
            ),
            array('templtCode' => 'TA_0002', 'templtName' => '심사 중', 'templtContent' => 'x', 'status' => 'R', 'inspStatus' => 'REQ', 'buttons' => array()),
            array('templtCode' => 'TA_0003', 'templtName' => '중단', 'templtContent' => 'x', 'status' => 'S', 'inspStatus' => 'APR', 'buttons' => array()),
            array('templtCode' => 'TA_0004', 'templtName' => '배송', 'templtContent' => '#{이름}님 #{택배회사} #{운송장번호}', 'templateEmType' => 'NONE', 'templtTitle' => '무시',
                'status' => 'R', 'inspStatus' => 'APR', 'buttons' => array(array('name' => '배송 조회', 'linkType' => 'DS', 'linkMo' => '', 'linkPc' => ''))),
            array('templtCode' => 'TA_0005', 'templtName' => '이상한 버튼', 'templtContent' => 'x', 'status' => 'R', 'inspStatus' => 'APR', 'buttons' => array(array('name' => 'x', 'linkType' => 'ZZ'))),
        ), 'info' => array('REG' => 0, 'REQ' => 1, 'APR' => 4, 'REJ' => 0)));
    }
    http_response_code(404);
    stub_reply(array('code' => -404, 'message' => 'not found'));
}

if (!isset($_POST['key'], $_POST['user_id']) || $_POST['key'] !== 'aligo-key' || $_POST['user_id'] !== 'aligouser') {
    stub_reply(array('result_code' => -101, 'message' => '인증오류입니다.'));
}

if ($state['mode'] === 'broken') {
    stub_reply(null, '<html>not json</html>');
}

if ($path === '/send/') {
    if ($state['mode'] === 'receiver_error') {
        stub_reply(array('result_code' => 1, 'message' => '', 'msg_id' => 0, 'success_cnt' => 0, 'error_cnt' => 1, 'msg_type' => $_POST['msg_type']));
    }
    if ($state['mode'] === 'no_point') {
        stub_reply(array('result_code' => -201, 'message' => '잔여포인트가 부족합니다.'));
    }
    stub_reply(array('result_code' => 1, 'message' => '', 'msg_id' => 123456789, 'success_cnt' => 1, 'error_cnt' => 0, 'msg_type' => $_POST['msg_type']));
}

if ($path === '/remain/') {
    stub_reply(array('result_code' => 1, 'message' => '', 'SMS_CNT' => 5555, 'LMS_CNT' => 1930, 'MMS_CNT' => 833));
}

http_response_code(404);
stub_reply(array('result_code' => -404, 'message' => 'not found'));
