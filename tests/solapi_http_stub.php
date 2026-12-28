<?php
// 솔라피 API 대역 서버: php -S 127.0.0.1:<port> tests/solapi_http_stub.php
// 상태 파일 경로는 SOLAPI_STUB_STATE 환경변수로 받는다. 인증 서명을 실제 규칙대로 검사한다.
$state_file = getenv('SOLAPI_STUB_STATE');
$state = is_file($state_file) ? json_decode(file_get_contents($state_file), true) : array();
$state += array('requests' => array(), 'mode' => '', 'signatures' => array());

function stub_reply($data, $status = 200, $raw = null)
{
    global $state, $state_file;
    file_put_contents($state_file, json_encode($state));
    http_response_code($status);
    header('Content-Type: application/json;charset=UTF-8');
    echo $raw !== null ? $raw : json_encode($data);
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$auth = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
$json = json_decode(file_get_contents('php://input'), true);
$state['requests'][] = array('method' => $_SERVER['REQUEST_METHOD'], 'path' => $path, 'query' => $_GET, 'json' => $json,
    'content_type' => isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '');

if (!preg_match('/^HMAC-SHA256 apiKey=([^,]+), date=([^,]+), salt=([^,]+), signature=([0-9a-f]{64})$/', $auth, $m)) {
    stub_reply(array('errorCode' => 'Unauthorized', 'errorMessage' => '권한이 없습니다.'), 401);
}
if ($m[1] !== 'solapi-key') {
    stub_reply(array('errorCode' => 'InvalidApiKey', 'errorMessage' => 'apiKey정보가 올바르지 않습니다'), 400);
}
if (abs(time() - strtotime($m[2])) > 900) {
    stub_reply(array('errorCode' => 'RequestTimeTooSkewed', 'errorMessage' => '시간 차이'), 403);
}
if (strlen($m[3]) < 12 || strlen($m[3]) > 64 || !hash_equals(hash_hmac('sha256', $m[2].$m[3], 'solapi-secret'), $m[4])) {
    stub_reply(array('errorCode' => 'SignatureDoesNotMatch', 'errorMessage' => '서명 불일치'), 403);
}
if (in_array($m[4], $state['signatures'], true)) {
    stub_reply(array('errorCode' => 'DuplicatedSignature', 'errorMessage' => '중복된 서명'), 403);
}
$state['signatures'][] = $m[4];

if ($state['mode'] === 'broken') {
    stub_reply(null, 200, '<html>not json</html>');
}
if ($state['mode'] === 'rate') {
    stub_reply(array('errorCode' => 'TooManyRequests', 'message' => '잦은 호출로 제한되었습니다.'), 429);
}
if ($state['mode'] === 'empty') {
    stub_reply(array('ok' => true));
}

if ($path === '/messages/v4/send-many/detail' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $failed = array('sender' => array('1062', '발신번호 미등록'), 'balance' => array('1030', '잔액 부족'), 'other' => array('1099', '새 오류'), 'odd' => array('2000', '정상 접수'));
    $group = array('groupId' => 'G4V-test', 'count' => array('total' => 1, 'registeredFailed' => 0, 'registeredSuccess' => 1));
    if (isset($failed[$state['mode']])) {
        $group['count'] = array('total' => 1, 'registeredFailed' => 1, 'registeredSuccess' => 0);
        stub_reply(array('groupInfo' => $group, 'failedMessageList' => array(array('messageId' => 'M4V-fail', 'statusCode' => $failed[$state['mode']][0], 'statusMessage' => $failed[$state['mode']][1])), 'messageList' => array()));
    }
    if ($state['mode'] === 'none') {
        $group['count']['registeredSuccess'] = 0;
        stub_reply(array('groupInfo' => $group, 'failedMessageList' => array()));
    }
    stub_reply(array('groupInfo' => $group, 'failedMessageList' => array(), 'messageList' => array(array('messageId' => 'M4V-ok', 'statusCode' => '2000', 'statusMessage' => '정상 접수'))));
}

if ($path === '/cash/v1/balance') {
    stub_reply(array('balance' => 240000, 'point' => 300));
}

if ($path === '/kakao/v2/channels') {
    if ($state['mode'] === 'no_channel') {
        stub_reply(array('channelList' => array(), 'startKey' => null));
    }
    stub_reply(array('channelList' => array(
        array('channelId' => 'KA01PF1', 'searchId' => '@gnu', 'channelName' => '그누상사'),
        array('channelId' => 'KA01PF2', 'searchId' => '@noname'),
        array('searchId' => '@noid'),
    )));
}

if ($path === '/kakao/v2/templates/sendable') {
    $base = array('channelId' => 'KA01PF1', 'status' => 'APPROVED', 'emphasizeType' => 'NONE', 'emphasizeTitle' => null, 'buttons' => array(), 'quickReplies' => array());
    stub_reply(array(
        array('templateId' => 'KA01TP2301260109382045fWJtLZUIab', 'name' => '주문 완료', 'content' => "#{이름}님 주문(#{주문번호})이 접수되었습니다.\r\n#{회사명}", 'emphasizeType' => 'TEXT', 'emphasizeTitle' => '#{주문금액}원',
            'buttons' => array(array('buttonType' => 'WL', 'buttonName' => '주문 조회', 'linkMo' => 'https://example.com/o?id=#{주문번호}', 'linkPc' => null, 'targetOut' => false))) + $base,
        array('templateId' => 'TP_GROUP', 'name' => '그룹', 'content' => '#{이름}님', 'channelId' => null, 'channelGroupId' => 'KA01GI1') + $base,
        array('templateId' => 'TP_OTHER', 'name' => '다른 채널', 'content' => 'x', 'channelId' => 'KA01PF9') + $base,
        array('templateId' => 'TP_PEND', 'name' => '검수 중', 'content' => 'x', 'status' => 'INSPECTING') + $base,
        array('templateId' => 'TP_IMG', 'name' => '이미지', 'content' => 'x', 'emphasizeType' => 'IMAGE') + $base,
        array('templateId' => 'TP_ITEM', 'name' => '아이템', 'content' => 'x', 'emphasizeType' => 'ITEM_LIST') + $base,
        array('templateId' => 'TP_QUICK', 'name' => '바로연결', 'content' => 'x', 'quickReplies' => array(array('name' => 'x', 'linkType' => 'WL'))) + $base,
        array('templateId' => 'TP_BTN', 'name' => '이상한 버튼', 'content' => 'x', 'buttons' => array(array('buttonType' => 'ZZ', 'buttonName' => 'x'))) + $base,
    ));
}

stub_reply(array('errorCode' => 'NotFound', 'errorMessage' => 'not found'), 404);
