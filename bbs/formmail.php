<?php
include_once('./_common.php');
include_once(G5_CAPTCHA_PATH.'/captcha.lib.php');

if (!$config['cf_email_use'])
    alert_close('환경설정에서 "메일발송 사용"에 체크하셔야 메일을 발송할 수 있습니다.\\n\\n관리자에게 문의하시기 바랍니다.');

if (!$is_member && $config['cf_formmail_is_member'])
    alert_close('회원만 이용하실 수 있습니다.');

$mb_id = isset($mb_id) ? get_search_string($mb_id) : '';

if ($is_member && !$member['mb_open'] && $is_admin != "super" && (string)$member['mb_id'] !== (string)$mb_id)
    alert_close('자신의 정보를 공개하지 않으면 다른분에게 메일을 보낼 수 없습니다.\\n\\n정보공개 설정은 회원정보수정에서 하실 수 있습니다.');

// KVE-2026-3787: 수신 주소는 요청에서 받지 않는다. 회원은 DB에서 조회하고,
// 비회원 글쓴이·주문자는 get_sideview()가 만든 인증 암호문만 받는다.
$recipient_name = '';
if ($mb_id)
{
    $mb = g5_formmail_recipient_member($mb_id);
    if (!is_array($mb))
        alert_close($mb);

    $email = g5_formmail_recipient_encode('m', $mb['mb_id']);
    $recipient_name = get_text($mb['mb_nick']);
}
else
{
    $recipient = g5_formmail_recipient_decode(isset($email) ? $email : '');
    if (!$recipient || $recipient[0] !== 'e' || !get_email_address($recipient[1]))
        alert_close('이메일이 올바르지 않습니다.');

    $email = g5_formmail_recipient_encode('e', get_email_address($recipient[1]));
}
if (!$email)
    alert_close('메일 수신 정보를 만들 수 없습니다. 관리자에게 문의하시기 바랍니다.');

$sendmail_count = (int)get_session('ss_sendmail_count') + 1;
if ($sendmail_count > 3)
    alert_close('한번 접속후 일정수의 메일만 발송할 수 있습니다.\\n\\n계속해서 메일을 보내시려면 다시 로그인 또는 접속하여 주십시오.');

$g5['title'] = '메일 쓰기';
include_once(G5_PATH.'/head.sub.php');

if (!$name || !is_string($name))
    $name = $recipient_name !== '' ? $recipient_name : '글쓴이';
else
    $name = get_text(stripslashes($name), true);

if (!isset($type))
    $type = 0;

$type_checked[0] = $type_checked[1] = $type_checked[2] = "";
$type_checked[$type] = 'checked';

include_once($member_skin_path.'/formmail.skin.php');

include_once(G5_PATH.'/tail.sub.php');
