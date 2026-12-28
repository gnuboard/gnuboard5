<?php
// 비즈뿌리오 API 대역 서버: php -S 127.0.0.1:<port> tests/bizppurio_http_stub.php
// 상태 파일 경로는 BIZPPURIO_STUB_STATE 환경변수로 받는다.
$state_file = getenv('BIZPPURIO_STUB_STATE');
$state = is_file($state_file) ? json_decode(file_get_contents($state_file), true) : array();
$state += array('token_count' => 0, 'revoked' => array(), 'requests' => array());

function stub_reply($status, $data)
{
    global $state, $state_file;
    file_put_contents($state_file, json_encode($state));
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$auth = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
$body = file_get_contents('php://input');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    stub_reply(405, array('code' => 5001));
}

if ($path === '/v1/token') {
    if ($auth === 'Basic '.base64_encode('bizuser:wrong')) {
        stub_reply(400, array('code' => 3007, 'description' => 'invalid password'));
    }
    if ($auth !== 'Basic '.base64_encode('bizuser:p@ss:word')) {
        stub_reply(400, array('code' => 3001, 'description' => 'invalid basic'));
    }
    $state['token_count']++;
    stub_reply(200, array(
        'accesstoken' => 'tok'.$state['token_count'],
        'type' => 'Bearer',
        'expired' => date('YmdHis', time() + 86400),
    ));
}

if ($path === '/v3/message') {
    $token = preg_replace('/^Bearer /', '', $auth);
    if ($token === $auth || $token === '') {
        stub_reply(400, array('code' => 3005, 'description' => 'invalid bearer'));
    }
    if (in_array($token, $state['revoked'], true)) {
        stub_reply(400, array('code' => 3002, 'description' => 'invalid token'));
    }

    $request = json_decode($body, true);
    $state['requests'][] = array(
        'token' => $token,
        'content_type' => isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '',
        'raw' => $body,
        'body' => $request,
    );

    if (isset($request['content']['at']['senderkey']) && $request['content']['at']['senderkey'] === 'badkey') {
        stub_reply(400, array('code' => 9014, 'description' => 'invalid senderkey', 'refkey' => $request['refkey']));
    }

    if (isset($request['to']) && $request['to'] === '01000000000') {
        stub_reply(400, array('code' => 2000, 'description' => 'invalid message', 'refkey' => $request['refkey']));
    }

    stub_reply(200, array(
        'code' => 1000,
        'description' => 'Success',
        'messagekey' => 'mk-'.$request['refkey'],
        'refkey' => $request['refkey'],
    ));
}

stub_reply(404, array('code' => 5001));
