<?php
include_once('_common.php');

// 연동 해제는 상태를 바꾸므로 같은 사이트의 POST 요청만 받는다.
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST')
    die("{\"error\":\"올바른 방법으로 이용해 주십시오.\"}");

check_request_origin();

$mp_no = isset($_POST['mp_no']) ? (int) $_POST['mp_no'] : 0;
$nonce = isset($_POST['nonce']) ? preg_replace('/[^\da-z]/i', '',$_POST['nonce']) : 0;
$provider = social_get_request_provider();

if( !($mp_no || $provider) || !$member['mb_id'] )
    die("{\"error\":\"회원이 아니거나 해당값이 넘어오지 않았습니다.\"}");

$mb_id = $member['mb_id'];

// 최고관리자가 관리자 회원수정 화면에서 보낸 요청(관리자용 nonce)만 다른 회원을 대상으로 지정할 수 있다.
if($is_admin == 'super' && social_nonce_is_valid($nonce, 'admin_unlink', session_id())){
    if( isset($_POST['mb_id']) && !empty($_POST['mb_id']) ){      //mb_id 요청이 있다면
        $mb_id = addslashes(strip_tags($_POST['mb_id']));
    }
} else {
    // 본인 연동 해제는 nonce를 체크한다.

    if( ! social_nonce_is_valid($nonce, strtolower($provider), session_id()) ){
        die("{\"error\":\"권한이 없거나 잘못된 요청입니다.\"}");
    }
}

if($mp_no){
    $sql = "SELECT * from {$g5['social_profile_table']} where mb_id= '".$mb_id."' and mp_no= $mp_no";
    $row = sql_fetch($sql);
} else if($provider){
    $sql = "SELECT * from {$g5['social_profile_table']} where mb_id= '".$mb_id."' and provider= '".sql_real_escape_string($provider)."'";
    $row = sql_fetch($sql);
}

if( $row['mp_no'] ){

    social_member_link_delete($mb_id, $row['mp_no']);
    
    if( $provider === get_session('ss_social_provider') ){
        set_session('ss_social_provider', '');
    }

    die("{\"error\":\"\", \"mp_no\":".$row['mp_no']."}");

} else {

    die("{\"error\":\"잘못된 요청입니다.\"}");

}