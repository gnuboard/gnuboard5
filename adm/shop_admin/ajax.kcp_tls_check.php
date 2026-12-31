<?php
$sub_menu = '400100';
include_once('./_common.php');
include_once(G5_LIB_PATH.'/kcp_rest.lib.php');
include_once(G5_LIB_PATH.'/kcp_tls.lib.php');

admin_require_post_request();
auth_check_menu($auth, $sub_menu, 'r');
if ($is_admin !== 'super') alert('최고관리자만 접근 가능합니다.');
check_admin_token();

// 접속을 기다리는 동안 관리자의 다른 화면이 세션 잠금으로 멈추지 않게 한다.
session_write_close();

$api = isset($_POST['api']) && $_POST['api'] === 'rest' ? 'rest' : 'legacy';
$status = kcp_tls_check($api);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
die(json_encode(array('ok' => $status === 'ok', 'message' => kcp_tls_check_message($status))));
