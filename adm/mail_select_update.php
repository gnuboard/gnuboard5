<?php
$sub_menu = "200300";
require_once './_common.php';

auth_check_menu($auth, $sub_menu, 'w');

$html_title = '회원메일 발송';

check_demo();

$security_mail_url = g5_require_security_mail_url();

check_admin_token();

require_once './admin.head.php';
require_once G5_LIB_PATH . '/mailer.lib.php';

$countgap = 10; // 몇건씩 보낼지 설정
$maxscreen = 500; // 몇건씩 화면에 보여줄건지?
$sleepsec = 200;  // 천분의 몇초간 쉴지 설정

echo "<span style='font-size:9pt;'>";
echo "<p>메일 발송중 ...<p><font color=crimson><b>[끝]</b></font> 이라는 단어가 나오기 전에는 중간에 중지하지 마세요.<p>";
echo "</span>";
?>

<span id="cont"></span>

<?php
require_once './admin.tail.php';

flush();
ob_flush();

$ma_id = isset($_POST['ma_id']) ? (int) $_POST['ma_id'] : 0;
$select_member_list = isset($_POST['ma_list']) ? trim($_POST['ma_list']) : '';

//print_r2($_POST); EXIT;
// conv_unescape_nl()은 역슬래시+r 두 글자를 지워 addslashes의 역슬래시 짝을 어긋나게 하므로 쓰지 않는다.
$member_list = preg_split('/\r\n|\r|\n/', stripslashes($select_member_list));

// 메일내용 가져오기
$sql = "select ma_subject, ma_content from {$g5['mail_table']} where ma_id = '$ma_id' ";
$ma = sql_fetch($sql);

$subject = $ma['ma_subject'];

$cnt = 0;
for ($i = 0; $i < count($member_list); $i++) {
    list($to_email, $mb_id, $name, $nick, $datetime) = explode("||", trim($member_list[$i]));

    $sw = preg_match("/[0-9a-zA-Z_]+(\.[0-9a-zA-Z_]+)*@[0-9a-zA-Z_]+(\.[0-9a-zA-Z_]+)*/", $to_email);
    // 올바른 메일 주소만
    if ($sw == true) {
        $cnt++;

        $mb_md5 = md5($mb_id . $to_email . $datetime);

        $content = $ma['ma_content'];
        // 회원이 입력한 값이므로 HTML 메일 본문에 문자로 넣는다.
        $content = str_replace('{이름}', get_text($name), (string)$content);
        $content = str_replace('{닉네임}', get_text($nick), (string)$content);
        $content = str_replace('{회원아이디}', get_text($mb_id), (string)$content);
        $content = str_replace('{이메일}', get_text($to_email), (string)$content);

        $content = $content . "<hr size=0><p><span style='font-size:9pt; font-family:굴림'>▶ 더 이상 정보 수신을 원치 않으시면 [<a href='" . ($security_mail_url . '/' . G5_BBS_DIR) . "/email_stop.php?mb_id=" . urlencode($mb_id) . "&amp;mb_md5={$mb_md5}' target='_blank'>수신거부</a>] 해 주십시오.</span></p>";

        mailer($config['cf_admin_email_name'], $config['cf_admin_email'], $to_email, $subject, $content, 1);

        // 발송 목록은 HTML로 인코딩한 뒤 JS 문자열 리터럴로 출력한다.
        echo "<script> document.all.cont.innerHTML += " . get_js_safe_string(get_text($cnt . '. ' . $to_email . ' (' . $mb_id . ' : ' . $name . ')') . '<br>') . "; </script>\n";
        //echo "+";
        flush();
        ob_flush();
        ob_end_flush();
        usleep($sleepsec);
        if ($cnt % $countgap == 0) {
            echo "<script> document.all.cont.innerHTML += '<br>'; document.body.scrollTop += 1000; </script>\n";
        }

        // 화면을 지운다... 부하를 줄임
        if ($cnt % $maxscreen == 0) {
            echo "<script> document.all.cont.innerHTML = ''; document.body.scrollTop += 1000; </script>\n";
        }
    }
}
?>
<script>
    document.all.cont.innerHTML += "<br><br>총 <?php echo number_format($cnt) ?>건 발송<br><br><font color=crimson><b>[끝]</b></font>";
    document.body.scrollTop += 1000;
</script>