<?php
if (!defined('_GNUBOARD_')) exit;

include_once(dirname(__FILE__) .'/pbkdf2.compat.php');
include_once(dirname(__FILE__) .'/attachment.lib.php');
include_once(dirname(__FILE__) .'/board_access.lib.php');
include_once(dirname(__FILE__) .'/sql_rows.lib.php');

/*************************************************************************
**
**  일반 함수 모음
**
*************************************************************************/

/**
 * 마이크로타임을 반환
 * @return float
 * @deprecated use `microtime(true)`
 */
function get_microtime()
{
    return microtime(true);
}


// 게시판/그룹 관리자 문맥을 제외하고 최고관리자 권한만 반환
function get_super_admin_type($admin_type)
{
    return $admin_type === 'super' ? 'super' : '';
}


// 한페이지에 보여줄 행, 현재페이지, 총페이지수, URL
function get_paging($write_pages, $cur_page, $total_page, $url, $add="")
{
    //$url = preg_replace('#&amp;page=[0-9]*(&amp;page=)$#', '$1', $url);
    $url = preg_replace('#(&amp;)?page=[0-9]*#', '', $url);
	$url .= substr($url, -1) === '?' ? 'page=' : '&amp;page=';
    $url = preg_replace('|[^\w\-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\\xff]|i', '', clean_xss_tags($url));

    $str = '';
    if ($cur_page > 1) {
        $str .= '<a href="'.$url.'1'.$add.'" class="pg_page pg_start">처음</a>'.PHP_EOL;
    }

    $start_page = ( ( (int)( ($cur_page - 1 ) / $write_pages ) ) * $write_pages ) + 1;
    $end_page = $start_page + $write_pages - 1;

    if ($end_page >= $total_page) $end_page = $total_page;

    if ($start_page > 1) $str .= '<a href="'.$url.($start_page-1).$add.'" class="pg_page pg_prev">이전</a>'.PHP_EOL;

    if ($total_page > 1) {
        for ($k=$start_page;$k<=$end_page;$k++) {
            if ($cur_page != $k)
                $str .= '<a href="'.$url.$k.$add.'" class="pg_page">'.$k.'<span class="sound_only">페이지</span></a>'.PHP_EOL;
            else
                $str .= '<span class="sound_only">열린</span><strong class="pg_current">'.$k.'</strong><span class="sound_only">페이지</span>'.PHP_EOL;
        }
    }

    if ($total_page > $end_page) $str .= '<a href="'.$url.($end_page+1).$add.'" class="pg_page pg_next">다음</a>'.PHP_EOL;

    if ($cur_page < $total_page) {
        $str .= '<a href="'.$url.$total_page.$add.'" class="pg_page pg_end">맨끝</a>'.PHP_EOL;
    }

    if ($str)
        return "<nav class=\"pg_wrap\"><span class=\"pg\">{$str}</span></nav>";
    else
        return "";
}

// 페이징 코드의 <nav><span> 태그 다음에 코드를 삽입
function page_insertbefore($paging_html, $insert_html)
{
    if(!$paging_html)
        $paging_html = '<nav class="pg_wrap"><span class="pg"></span></nav>';

    return preg_replace("/^(<nav[^>]+><span[^>]+>)/", '$1'.$insert_html.PHP_EOL, $paging_html);
}

// 페이징 코드의 </span></nav> 태그 이전에 코드를 삽입
function page_insertafter($paging_html, $insert_html)
{
    if(!$paging_html)
        $paging_html = '<nav class="pg_wrap"><span class="pg"></span></nav>';

    if(preg_match("#".PHP_EOL."</span></nav>#", $paging_html))
        $php_eol = '';
    else
        $php_eol = PHP_EOL;

    return preg_replace("#(</span></nav>)$#", $php_eol.$insert_html.'$1', $paging_html);
}

// 변수 또는 배열의 이름과 값을 얻어냄. print_r() 함수의 변형
function print_r2($var)
{
    ob_start();
    print_r($var);
    $str = ob_get_contents();
    ob_end_clean();
    $str = str_replace(" ", "&nbsp;", $str);
    echo nl2br("<span style='font-family:Tahoma, 굴림; font-size:9pt;'>$str</span>");
}


// 메타태그를 이용한 URL 이동
// header("location:URL") 을 대체
function goto_url($url)
{
    run_event('goto_url', $url);

    if (function_exists('safe_filter_url_host')) {
        $url = safe_filter_url_host($url);
    }

    $url = str_replace("&amp;", "&", $url);
    //echo "<script> location.replace('$url'); </script>";

    // 이동 주소에 제어문자(C0·DEL)가 남으면 브라우저가 앞쪽 제어문자를 무시하고 외부 주소로 해석할 수 있으므로
    // 그 주소로 보내지 않고 사이트 첫 화면으로 보낸다. 정상 이동 주소에는 제어문자가 없다. (KVE-2026-3383)
    if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
        $url = (defined('G5_URL') && G5_URL) ? G5_URL : '/';
    }

    if (!headers_sent())
        header('Location: '.$url);
    else {
        $js_replace = array('\\' => '\\\\', '"' => '\\"', "'" => '\\u0027', '/' => '\\/', "\r" => '\\r', "\n" => '\\n', "\t" => '\\t', '<' => '\\u003C', '>' => '\\u003E', '&' => '\\u0026', "\xE2\x80\xA8" => '\\u2028', "\xE2\x80\xA9" => '\\u2029');
        $js_url = function_exists('get_js_safe_string') ? get_js_safe_string($url) : '"'.strtr((string)$url, $js_replace).'"';
        $html_url = htmlspecialchars($url, ENT_QUOTES);
        echo '<script>';
        echo 'location.replace('.$js_url.');';
        echo '</script>';
        echo '<noscript>';
        echo '<meta http-equiv="refresh" content="0;url='.$html_url.'" />';
        echo '</noscript>';
    }
    exit;
}


// 세션변수 생성
function set_session($session_name, $value)
{
	global $g5;

	static $check_cookie = null;
	
	if( $check_cookie === null ){
		$cookie_session_name = session_name();
		if( ! isset($g5['session_cookie_samesite']) && ! ($cookie_session_name && isset($_COOKIE[$cookie_session_name]) && $_COOKIE[$cookie_session_name]) && ! headers_sent() ){
			@session_regenerate_id(false);
		}

		$check_cookie = 1;
	}

    if (PHP_VERSION < '5.3.0')
        session_register($session_name);
    // PHP 버전별 차이를 없애기 위한 방법
    $$session_name = $_SESSION[$session_name] = $value;
}


// 세션변수값 얻음
function get_session($session_name)
{
    return isset($_SESSION[$session_name]) ? $_SESSION[$session_name] : '';
}


// 쿠키변수 생성
function set_cookie($cookie_name, $value, $expire, $path='/', $domain=G5_COOKIE_DOMAIN, $secure=false, $httponly=true)
{
    global $g5;
    
    $c = run_replace('set_cookie_params', array('path'=>$path, 'domain'=>$domain, 'secure'=>$secure, 'httponly'=>$httponly), $cookie_name);
    
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off') {
        $c['secure'] = true;
    }

    setcookie(md5($cookie_name), base64_encode($value), G5_SERVER_TIME + $expire, $c['path'], $c['domain'], $c['secure'], $c['httponly']);
}


// 쿠키변수값 얻음
function get_cookie($cookie_name)
{
    $cookie = md5($cookie_name);
    if (array_key_exists($cookie, $_COOKIE))
        return base64_decode($_COOKIE[$cookie]);
    else
        return "";
}


// JavaScript 문자열 컨텍스트에 삽입할 값을 안전하게 이스케이프하여 따옴표를 포함한 JS 리터럴로 반환
// PHP 5.3+ 에서는 json_encode 의 JSON_HEX_* 플래그를 사용하고, 5.2 환경에서는 직접 치환으로 폴백
if (!function_exists('get_js_safe_string')) {
    function get_js_safe_string($s)
    {
        $s = (string)$s;
        if (defined('JSON_HEX_TAG')) {
            $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
            if (defined('JSON_UNESCAPED_UNICODE')) {
                $flags |= JSON_UNESCAPED_UNICODE;
            }
            $encoded = @json_encode($s, $flags);
            if ($encoded !== false && $encoded !== null) {
                return $encoded;
            }
        }
        return '"' . strtr($s, array(
            '\\' => '\\\\',
            '"'  => '\\"',
            "'"  => '\\u0027',
            '/'  => '\\/',
            "\r" => '\\r',
            "\n" => '\\n',
            "\t" => '\\t',
            '<'  => '\\u003C',
            '>'  => '\\u003E',
            '&'  => '\\u0026',
            "\xE2\x80\xA8" => '\\u2028',
            "\xE2\x80\xA9" => '\\u2029',
        )) . '"';
    }
}


// CSV/Excel 셀에 출력할 값을 안전하게 변환 (수식 인젝션 방지)
// 값이 = + - @ TAB CR 로 시작하면 작은따옴표를 prefix 해 수식 해석을 차단
if (!function_exists('csv_safe_cell')) {
    function csv_safe_cell($v)
    {
        if ($v === null || $v === '') {
            return $v;
        }
        $s = (string)$v;
        $first = substr($s, 0, 1);
        if ($first === '=' || $first === '+' || $first === '-' || $first === '@'
            || $first === "\t" || $first === "\r") {
            return "'" . $s;
        }
        return $s;
    }
}

// CSV 셀 하나를 출력용 문자열로 만든다. csv_safe_cell()로 수식 시작 문자를 중화한 뒤
// 값 안의 큰따옴표를 ""로 바꾸고 큰따옴표로 감싸 셀 경계를 지킨다(RFC 4180).
// 쉼표·줄바꿈은 따옴표 안에서 그대로 두므로 셀 안 줄바꿈 뒤의 = 등은 같은 셀의 문자열로 남는다.
// fputcsv()는 PHP 7.4 미만에서 escape 문자(\)를 끌 수 없어 \" 다음 경계가 깨질 수 있으므로 쓰지 않는다.
// 문자셋 변환(EUC-KR 등)은 호출 쪽에서 셀 값마다 먼저 한다. EUC-KR/UHC 다바이트 문자에는 0x22·0x2C 바이트가 없다.
if (!function_exists('csv_quote_cell')) {
    function csv_quote_cell($v)
    {
        return '"' . str_replace('"', '""', (string)csv_safe_cell($v)) . '"';
    }
}

// 셀 배열을 CSV 한 행으로 만든다. 모든 셀에 csv_quote_cell()을 적용한다.
if (!function_exists('csv_build_row')) {
    function csv_build_row($cells, $eol = "\n")
    {
        $out = array();
        foreach ((array)$cells as $v) {
            $out[] = csv_quote_cell($v);
        }
        return implode(',', $out) . $eol;
    }
}


// 경고메세지를 경고창으로
function alert($msg='', $url='', $error=true, $post=false)
{
    global $g5, $config, $member, $is_member, $is_admin, $board;

    run_event('alert', $msg, $url, $error, $post);

    if (function_exists('safe_filter_url_host')) {
        $url = safe_filter_url_host($url);
    }

    $msg = $msg ? strip_tags($msg, '<br>') : '올바른 방법으로 이용해 주십시오.';

    $header = '';
    if (isset($g5['title'])) {
        $header = $g5['title'];
    }
    include_once(G5_BBS_PATH.'/alert.php');
    exit;
}


// 경고메세지 출력후 창을 닫음
function alert_close($msg, $error=true)
{
    global $g5, $config, $member, $is_member, $is_admin, $board;
    
    run_event('alert_close', $msg, $error);

    $msg = strip_tags($msg, '<br>');

    $header = '';
    if (isset($g5['title'])) {
        $header = $g5['title'];
    }
    include_once(G5_BBS_PATH.'/alert_close.php');
    exit;
}

// confirm 창
function confirm($msg, $url1='', $url2='', $url3='')
{
    global $g5, $config, $member, $is_member, $is_admin, $board;

    if (!$msg) {
        $msg = '올바른 방법으로 이용해 주십시오.';
        alert($msg);
    }

    if (function_exists('safe_filter_url_host')) {
        $url1 = safe_filter_url_host($url1);
        $url2 = safe_filter_url_host($url2);
        $url3 = safe_filter_url_host($url3);
    }

    if(!trim($url1) || !trim($url2)) {
        $msg = '$url1 과 $url2 를 지정해 주세요.';
        alert($msg);
    }

    if (!$url3) $url3 = clean_xss_tags($_SERVER['HTTP_REFERER']);

    $msg = str_replace("\\n", "<br>", $msg);

    $header = '';
    if (isset($g5['title'])) {
        $header = $g5['title'];
    }
    include_once(G5_BBS_PATH.'/confirm.php');
    exit;
}


// way.co.kr 의 wayboard 참고
function url_auto_link($str)
{
    global $g5;
    global $config;

    if ($replace_str = run_replace('url_auto_link_before', '', $str)) {
        return $replace_str;
    }

    $ori_str = $str;

    // 140326 유창화님 제안코드로 수정
    // http://sir.kr/pg_lecture/461
    // http://sir.kr/pg_lecture/463

    // 각 패턴의 존재 여부를 빠르게 체크하여 preg_replace 호출을 최소화한다.
    // 일반 텍스트 게시글(URL/이메일이 없는 대부분의 경우)에서는 fast path로 즉시 반환.
    // strpos(x5) ~= 1~2ms vs preg_replace(x3) ~= 20~50ms 이므로 핫패스에서 큰 이득.
    $has_url_scheme = strpos($str, '://') !== false;
    $has_www        = stripos($str, 'www.') !== false;
    $has_at         = strpos($str, '@') !== false;
    $has_amp        = strpos($str, '&') !== false;
    $has_quote      = strpos($str, "'") !== false;

    if (!$has_url_scheme && !$has_www && !$has_at && !$has_amp && !$has_quote) {
        return run_replace('url_auto_link', $str, $ori_str);
    }

    $attr_nofollow = (function_exists('check_html_link_nofollow') && check_html_link_nofollow('url_auto_link')) ? ' rel="nofollow"' : '';
    $str = str_replace(array("&lt;", "&gt;", "&amp;", "&quot;", "&nbsp;", "&#039;"), array("\t_lt_\t", "\t_gt_\t", "&", "\"", "\t_nbsp_\t", "'"), $str);

    // 주소·www·이메일 규칙을 하나의 정규식으로 한 번만 치환한다.
    // 규칙을 차례로 적용하면 앞 규칙이 만든 링크의 HREF 값 안을 다음 규칙이 다시 바꿔
    // 따옴표가 속성을 닫고 나머지 글자가 이벤트 속성이 되는 문제가 있었다.
    $patterns = array();
    if ($has_url_scheme) {
        $patterns[] = "(?P<url_prefix>[^(href=\"?'?)|(src=\"?'?)]|\(|^)(?P<url>(?:http|https|ftp|telnet|news|mms):\/\/[a-zA-Z0-9\.-]+\.[가-힣\xA1-\xFEa-zA-Z0-9\.:&#!=_\?\/~\+%@;\-\|\,\(\)]+)";
    }
    if ($has_www) {
        $patterns[] = "(?P<www_prefix>^|[\"'\s(])(?P<www>www\.[^\"'\s()]+)";
    }
    if ($has_at) {
        $patterns[] = "(?P<email>[0-9a-z_-]+@[a-z0-9._-]{4,})";
    }

    if ($patterns) {
        $link_target = htmlspecialchars((string) $config['cf_link_target'], ENT_QUOTES, 'UTF-8');
        $str = preg_replace_callback('/'.implode('|', $patterns).'/i', function ($m) use ($link_target, $attr_nofollow) {
            if (isset($m['url']) && $m['url'] !== '') {
                $url = url_auto_link_escape($m['url']);
                return $m['url_prefix'].'<A HREF="'.$url.'" TARGET="'.$link_target.'" '.$attr_nofollow.'>'.$url.'</A>';
            }
            if (isset($m['www']) && $m['www'] !== '') {
                $url = url_auto_link_escape($m['www']);
                return $m['www_prefix'].'<A HREF="http://'.$url.'" TARGET="'.$link_target.'" '.$attr_nofollow.'>'.$url.'</A>';
            }
            if (isset($m['email']) && $m['email'] !== '') {
                $email = url_auto_link_escape($m['email']);
                return '<a href="mailto:'.$email.'" '.$attr_nofollow.'>'.$email.'</a>';
            }
            return $m[0];
        }, $str);
    }
    $str = str_replace(array("\t_nbsp_\t", "\t_lt_\t", "\t_gt_\t", "'"), array("&nbsp;", "&lt;", "&gt;", "&#039;"), $str);

    /*
    // 속도 향상 031011
    $str = preg_replace("/&lt;/", "\t_lt_\t", $str);
    $str = preg_replace("/&gt;/", "\t_gt_\t", $str);
    $str = preg_replace("/&amp;/", "&", $str);
    $str = preg_replace("/&quot;/", "\"", $str);
    $str = preg_replace("/&nbsp;/", "\t_nbsp_\t", $str);
    $str = preg_replace("/([^(http:\/\/)]|\(|^)(www\.[^[:space:]]+)/i", "\\1<A HREF=\"http://\\2\" TARGET='{$config['cf_link_target']}'>\\2</A>", $str);
    //$str = preg_replace("/([^(HREF=\"?'?)|(SRC=\"?'?)]|\(|^)((http|https|ftp|telnet|news|mms):\/\/[a-zA-Z0-9\.-]+\.[\xA1-\xFEa-zA-Z0-9\.:&#=_\?\/~\+%@;\-\|\,]+)/i", "\\1<A HREF=\"\\2\" TARGET='$config['cf_link_target']'>\\2</A>", $str);
    // 100825 : () 추가
    // 120315 : CHARSET 에 따라 링크시 글자 잘림 현상이 있어 수정
    $str = preg_replace("/([^(HREF=\"?'?)|(SRC=\"?'?)]|\(|^)((http|https|ftp|telnet|news|mms):\/\/[a-zA-Z0-9\.-]+\.[가-힣\xA1-\xFEa-zA-Z0-9\.:&#=_\?\/~\+%@;\-\|\,\(\)]+)/i", "\\1<A HREF=\"\\2\" TARGET='{$config['cf_link_target']}'>\\2</A>", $str);

    // 이메일 정규표현식 수정 061004
    //$str = preg_replace("/(([a-z0-9_]|\-|\.)+@([^[:space:]]*)([[:alnum:]-]))/i", "<a href='mailto:\\1'>\\1</a>", $str);
    $str = preg_replace("/([0-9a-z]([-_\.]?[0-9a-z])*@[0-9a-z]([-_\.]?[0-9a-z])*\.[a-z]{2,4})/i", "<a href='mailto:\\1'>\\1</a>", $str);
    $str = preg_replace("/\t_nbsp_\t/", "&nbsp;" , $str);
    $str = preg_replace("/\t_lt_\t/", "&lt;", $str);
    $str = preg_replace("/\t_gt_\t/", "&gt;", $str);
    */

    return run_replace('url_auto_link', $str, $ori_str);
}

// 자동 링크의 주소·글자를 속성과 본문에 안전하게 넣는다.
// 본문에 입력한 문자 참조(&#x28; 등)는 기존처럼 그대로 두고, 따옴표·꺾쇠는 문자 참조로 바꾼다.
function url_auto_link_escape($str)
{
    return htmlspecialchars((string) $str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
}


// url에 http:// 를 붙인다
function set_http($url, $protocol="http://")
{
    if (!trim($url)) return;

    if (!preg_match("/^(http|https|ftp|telnet|news|mms)\:\/\//i", $url))
        $url = $protocol. $url;

    return $url;
}


// 파일의 용량을 구한다.
//function get_filesize($file)
function get_filesize($size)
{
    //$size = @filesize(addslashes($file));
    if ($size >= 1048576) {
        $size = number_format($size/1048576, 1) . "M";
    } else if ($size >= 1024) {
        $size = number_format($size/1024, 1) . "K";
    } else {
        $size = number_format($size, 0) . "byte";
    }
    return $size;
}

// 파일다운로드 링크 생성시 nonce 키 추가, 7200은 2시간동안 유효
function download_file_nonce_key($bo_table, $wr_id, $timeoutSeconds=7200)
{
    $secret = get_token_encryption_key(sha1($bo_table.session_id().$wr_id));
    $salt = get_random_token_string(10);
    $maxTime = G5_SERVER_TIME + $timeoutSeconds;
    $nonce = $salt . '|' . $maxTime . '|' . sha1($salt . $secret . $maxTime);

    return $nonce;
}

// 파일다운로드시 nonce key를 체크한다.
function download_file_nonce_is_valid($nonce, $bo_table, $wr_id)
{
    if (! is_string($nonce)) return false;
    $secret = get_token_encryption_key(sha1($bo_table.session_id().$wr_id));
    $a = explode('|', $nonce);
    if (count($a) !== 3) return false;
    list($salt, $maxTime, $hash) = $a;
    if (sha1($salt . $secret . $maxTime) !== $hash) return false;
    if (G5_SERVER_TIME > (int) $maxTime) return false;

    return true;
}

// 게시글에 첨부된 파일을 얻는다. (배열로 반환)
function get_file($bo_table, $wr_id)
{
    global $g5, $qstr, $board;

    $file['count'] = 0;
    $sql = " select * from {$g5['board_file_table']} where bo_table = '$bo_table' and wr_id = '$wr_id' order by bf_no ";
    $result = sql_query($sql);
    $nonce = download_file_nonce_key($bo_table, $wr_id);
    while ($row = sql_fetch_array($result))
    {
        $no = (int) $row['bf_no'];
        $bf_content = $row['bf_content'] ? html_purifier($row['bf_content']) : '';
        $file[$no]['href'] = G5_BBS_URL."/download.php?bo_table=$bo_table&amp;wr_id=$wr_id&amp;no=$no&amp;nonce=$nonce" . $qstr;
        $file[$no]['download'] = $row['bf_download'];
        // 4.00.11 - 파일 path 추가
        $file[$no]['path'] = G5_DATA_URL.'/file/'.$bo_table;
        $file[$no]['size'] = get_filesize($row['bf_filesize']);
        $file[$no]['datetime'] = $row['bf_datetime'];
        $file[$no]['source'] = addslashes($row['bf_source']);
        $file[$no]['bf_content'] = $bf_content;
        $file[$no]['content'] = get_text($bf_content);
        //$file[$no]['view'] = view_file_link($row['bf_file'], $file[$no]['content']);
        $file[$no]['view'] = view_file_link($row['bf_file'], $row['bf_width'], $row['bf_height'], $file[$no]['content']);
        $file[$no]['file'] = $row['bf_file'];
        $file[$no]['image_width'] = $row['bf_width'] ? $row['bf_width'] : 640;
        $file[$no]['image_height'] = $row['bf_height'] ? $row['bf_height'] : 480;
        $file[$no]['image_type'] = $row['bf_type'];
        $file[$no]['bf_fileurl'] = $row['bf_fileurl'];
        $file[$no]['bf_thumburl'] = $row['bf_thumburl'];
        $file[$no]['bf_storage'] = $row['bf_storage'];
        $file['count']++;
    }

    return run_replace('get_files', $file, $bo_table, $wr_id);
}


// 폴더의 용량 ($dir는 / 없이 넘기세요)
function get_dirsize($dir)
{
    $size = 0;
    $d = dir($dir);
    while ($entry = $d->read()) {
        if ($entry != '.' && $entry != '..') {
            $size += filesize($dir.'/'.$entry);
        }
    }
    $d->close();
    return $size;
}


/*************************************************************************
**
**  그누보드 관련 함수 모음
**
*************************************************************************/


// 게시물 정보($write_row)를 출력하기 위하여 $list로 가공된 정보를 복사 및 가공
function get_list($write_row, $board, $skin_url, $subject_len=40)
{
    global $g5, $config, $g5_object;
    global $qstr, $page;

    //$t = get_microtime();

    $g5_object->set('bbs', $write_row['wr_id'], $write_row, $board['bo_table']);

    // 배열전체를 복사
    $list = $write_row;
    unset($write_row);

    $board_notice = array_map('trim', explode(',', $board['bo_notice']));
    $list['is_notice'] = in_array($list['wr_id'], $board_notice);

    if ($subject_len)
        $list['subject'] = conv_subject($list['wr_subject'], $subject_len, '…');
    else
        $list['subject'] = conv_subject($list['wr_subject'], $board['bo_subject_len'], '…');

    if( ! (isset($list['wr_seo_title']) && $list['wr_seo_title']) && $list['wr_id'] ){
        seo_title_update(get_write_table_name($board['bo_table']), $list['wr_id'], 'bbs');
    }

    // 목록에서 내용 미리보기 사용한 게시판만 내용을 변환함 (속도 향상) : kkal3(커피)님께서 알려주셨습니다.
    if ($board['bo_use_list_content'])
	{
		$html = 0;
		if (strpos($list['wr_option'], 'html1') !== false)
			$html = 1;
		else if (strpos($list['wr_option'], 'html2') !== false)
			$html = 2;

        $list['content'] = conv_content($list['wr_content'], $html);
	}

    $list['comment_cnt'] = '';
    if ($list['wr_comment'])
        $list['comment_cnt'] = "<span class=\"cnt_cmt\">".$list['wr_comment']."</span>";

    // 당일인 경우 시간으로 표시함
    $list['datetime'] = substr($list['wr_datetime'],0,10);
    $list['datetime2'] = $list['wr_datetime'];
    if ($list['datetime'] == G5_TIME_YMD)
        $list['datetime2'] = substr($list['datetime2'],11,5);
    else
        $list['datetime2'] = substr($list['datetime2'],5,5);
    // 4.1
    $list['last'] = substr($list['wr_last'],0,10);
    $list['last2'] = $list['wr_last'];
    if ($list['last'] == G5_TIME_YMD)
        $list['last2'] = substr($list['last2'],11,5);
    else
        $list['last2'] = substr($list['last2'],5,5);

    $list['wr_homepage'] = get_text($list['wr_homepage']);

    $tmp_name = get_text(cut_str($list['wr_name'], $config['cf_cut_name'])); // 설정된 자리수 만큼만 이름 출력
    $tmp_name2 = cut_str($list['wr_name'], $config['cf_cut_name']); // 설정된 자리수 만큼만 이름 출력
    if ($board['bo_use_sideview'])
        $list['name'] = get_sideview($list['mb_id'], $tmp_name2, $list['wr_email'], $list['wr_homepage']);
    else
        $list['name'] = '<span class="'.($list['mb_id']?'sv_member':'sv_guest').'">'.$tmp_name.'</span>';

    $reply = $list['wr_reply'];

    $list['reply'] = strlen($reply)*20;

    $list['icon_reply'] = '';
    if ($list['reply'])
        $list['icon_reply'] = '<img src="'.$skin_url.'/img/icon_reply.gif" class="icon_reply" alt="답변글">';

    $list['icon_link'] = '';
    if ($list['wr_link1'] || $list['wr_link2'])
        $list['icon_link'] = '<i class="fa fa-link" aria-hidden="true"></i> ';

    // 분류명 링크
    $list['ca_name_href'] = get_pretty_url($board['bo_table'], '', 'sca='.urlencode($list['ca_name']));

    $list['href'] = get_pretty_url($board['bo_table'], $list['wr_id'], $qstr);
    $list['comment_href'] = $list['href'];

    $list['icon_new'] = '';
    if ($board['bo_new'] && $list['wr_datetime'] >= date("Y-m-d H:i:s", G5_SERVER_TIME - ($board['bo_new'] * 3600)))
        $list['icon_new'] = '<img src="'.$skin_url.'/img/icon_new.gif" class="title_icon" alt="새글"> ';

    $list['icon_hot'] = '';
    if ($board['bo_hot'] && $list['wr_hit'] >= $board['bo_hot'])
        $list['icon_hot'] = '<i class="fa fa-heart" aria-hidden="true"></i> ';

    $list['icon_secret'] = '';
    if (strpos($list['wr_option'], 'secret') !== false)
        $list['icon_secret'] = '<i class="fa fa-lock" aria-hidden="true"></i> ';

    // 링크
    for ($i=1; $i<=G5_LINK_COUNT; $i++) {
        $list['link'][$i] = set_http(get_text($list["wr_link{$i}"]));
        $list['link_href'][$i] = G5_BBS_URL.'/link.php?bo_table='.$board['bo_table'].'&amp;wr_id='.$list['wr_id'].'&amp;no='.$i.$qstr;
        $list['link_hit'][$i] = (int)$list["wr_link{$i}_hit"];
    }

    // 가변 파일
    if ($board['bo_use_list_file'] || ($list['wr_file'] && $subject_len == 255) /* view 인 경우 */) {
        $list['file'] = get_file($board['bo_table'], $list['wr_id']);
    } else {
        $list['file']['count'] = $list['wr_file'];
    }

    if ($list['file']['count'])
        $list['icon_file'] = '<i class="fa fa-download" aria-hidden="true"></i> ';

    return $list;
}

// get_list 의 alias
function get_view($write_row, $board, $skin_url)
{
    return get_list($write_row, $board, $skin_url, 255);
}


// set_search_font(), get_search_font() 함수를 search_font() 함수로 대체
function search_font($stx, $str)
{
    global $config;

    // 문자앞에 \ 를 붙입니다.
    $src = array('/', '|');
    $dst = array('\/', '\|');

    if (!trim($stx) && $stx !== '0') return $str;

    // 검색어 전체를 공란으로 나눈다
    $s = explode(' ', $stx);

    // "/(검색1|검색2)/i" 와 같은 패턴을 만듬
    $pattern = '';
    $bar = '';
    $s_cnt = count($s);
    for ($m=0; $m<$s_cnt; $m++) {
        if (trim($s[$m]) == '') continue;
        // 태그는 포함하지 않아야 하는데 잘 안되는군. ㅡㅡa
        //$pattern .= $bar . '([^<])(' . quotemeta($s[$m]) . ')';
        //$pattern .= $bar . quotemeta($s[$m]);
        //$pattern .= $bar . str_replace("/", "\/", quotemeta($s[$m]));
        $tmp_str = quotemeta($s[$m]);
        $tmp_str = str_replace($src, $dst, $tmp_str);
        $pattern .= $bar . $tmp_str . "(?![^<]*>)";
        $bar = "|";
    }

    // 지정된 검색 폰트의 색상, 배경색상으로 대체
    $replace = "<b class=\"sch_word\">\\1</b>";

    return preg_replace("/($pattern)/i", $replace, $str);
}


// 제목을 변환
function conv_subject($subject, $len, $suffix='')
{
    return get_text(cut_str($subject, $len, $suffix));
}

// 내용을 변환
function conv_content($content, $html, $filter=true)
{
    global $config, $board;

    if ($html)
    {
        $source = array();
        $target = array();

        $source[] = "//";
        $target[] = "";

        if ($html == 2) { // 자동 줄바꿈
            $source[] = "/\n/";
            $target[] = "<br/>";
        }

        // 테이블 태그의 개수를 세어 테이블이 깨지지 않도록 한다.
        $table_begin_count = substr_count(strtolower($content), "<table");
        $table_end_count = substr_count(strtolower($content), "</table");
        for ($i=$table_end_count; $i<$table_begin_count; $i++)
        {
            $content .= "</table>";
        }

        $content = preg_replace($source, $target, $content);

        if($filter)
            $content = html_purifier($content);
    }
    else // text 이면
    {
        // & 처리 : &amp; &nbsp; 등의 코드를 정상 출력함
        $content = html_symbol($content);

        // 공백 처리
		//$content = preg_replace("/  /", "&nbsp; ", $content);
		$content = str_replace("  ", "&nbsp; ", $content);
		$content = str_replace("\n ", "\n&nbsp;", $content);

        $content = get_text($content, 1);
        $content = url_auto_link($content);
    }

    return $content;
}

function check_html_link_nofollow($type=''){
    return true;
}

/**
 * HTMLPurifier 필터를 거친 HTML 코드를 반환
 * 
 * http://htmlpurifier.org/
 * Standards-Compliant HTML Filtering
 * Safe  : HTML Purifier defeats XSS with an audited whitelist
 * Clean : HTML Purifier ensures standards-compliant output
 * Open  : HTML Purifier is open-source and highly customizable
 *
 * @param string $html
 * @return string
 */
function html_purifier($html)
{
    global $is_admin, $write;

    // 요청 단위로 HTMLPurifier 인스턴스를 캐싱한다.
    // HTMLPurifier 인스턴스 하나는 약 10~15MB의 메모리를 사용하므로,
    // 같은 요청 내에서 여러 번 호출되는 경우(예: 게시글 목록의 첨부파일 설명)
    // 매번 새 인스턴스를 만드는 것은 메모리 사용량을 수십~수백 MB까지 증가시킨다.
    //
    // config에 영향을 주는 변수는 "글쓴이가 관리자인지" 하나뿐이므로
    // 캐시 키를 admin/normal 두 가지로 분리하여 최대 2개의 인스턴스만 유지한다.
    //
    // 캐싱이 동작 변경을 일으키는 경우(html_purifier_config / html_purifier_safeiframes
    // hook이 $html 내용에 따라 동적으로 config를 바꾸는 플러그인을 사용하는 경우)
    // G5_HTMLPURIFIER_NO_CACHE 상수를 정의하여 비활성화할 수 있다.
    static $purifier_cache = array();
    static $domains_cache = null;

    $cache_enabled = !(defined('G5_HTMLPURIFIER_NO_CACHE') && G5_HTMLPURIFIER_NO_CACHE);
    $is_admin_post = (isset($write['mb_id']) && $write['mb_id'] && is_admin($write['mb_id']));
    $cache_key = $is_admin_post ? 'admin' : 'normal';

    // 캐시 적중 시 인스턴스 재사용
    if ($cache_enabled && isset($purifier_cache[$cache_key])) {
        $purifier = $purifier_cache[$cache_key];
        return run_replace('html_purifier_result', $purifier->purify($html), $purifier, $html);
    }

    // safeiframe.txt 파싱 결과를 요청 단위로 캐싱 (파일 I/O + 정규식 비용 절감)
    if ($domains_cache === null) {
        $domains_cache = array();
        $f = @file(G5_PLUGIN_PATH . '/htmlpurifier/safeiframe.txt');
        if ($f !== false) {
            foreach ($f as $domain) {
                // 첫행이 # 이면 주석 처리
                if (preg_match("/^#/", $domain)) continue;
                $domain = trim($domain);
                if ($domain !== '') {
                    $domains_cache[] = $domain;
                }
            }
            unset($f);
        }
    }

    $domains = $domains_cache;
    // 글쓴이가 관리자인 경우에만 현재 사이트 도메인을 허용
    if ($is_admin_post) {
        $domains[] = $_SERVER['HTTP_HOST'] . '/';
    }
    $safeiframe = implode('|', run_replace('html_purifier_safeiframes', $domains, $html));

    include_once(G5_PLUGIN_PATH . '/htmlpurifier/HTMLPurifier.standalone.php');
    include_once(G5_PLUGIN_PATH . '/htmlpurifier/extend.video.php');

    $config = HTMLPurifier_Config::createDefault();
    // data/cache 디렉토리에 CSS, HTML, URI 디렉토리 등을 만든다.
    $config->set('Cache.SerializerPath', G5_DATA_PATH . '/cache');
    $config->set('HTML.SafeEmbed', false);
    $config->set('HTML.SafeObject', false);
    $config->set('Output.FlashCompat', false);
    $config->set('HTML.SafeIframe', true);
    if ((function_exists('check_html_link_nofollow') && check_html_link_nofollow('html_purifier'))) {
        $config->set('HTML.Nofollow', true); // rel=nofollow 으로 스팸유입을 줄임
    }
    $config->set('URI.SafeIframeRegexp', '%^(https?:)?//(' . preg_replace('/\\\?\./', '\.', $safeiframe) . ')%');
    $config->set('Attr.AllowedFrameTargets', array('_blank'));
    //유튜브, 비메오 전체화면 가능하게 하기
    $config->set('Filter.Custom', array(new HTMLPurifier_Filter_Iframevideo()));

    /*
     * HTMLPurifier 설정을 변경할 수 있는 Event hook
     * 리스너에서는 첫번째 인자($config)로 `HTMLPurifier_Config` 객체를 받을 수 있다.
     * NB: 인스턴스 캐싱이 활성화된 경우(기본값) 이 hook은 캐시 미스 시점에만 실행됨
     *     (요청당 최대 2회). $html 내용에 따라 동적으로 config를 변경해야 한다면
     *     G5_HTMLPURIFIER_NO_CACHE 상수를 정의해 캐시를 비활성화하라.
     */
    run_event('html_purifier_config', $config, array(
        'html' => $html,
        'write' => $write,
        'is_admin' => $is_admin
    )
    );

    // 커스텀 URI 필터 등록
    $def = $config->getDefinition('URI', true); // URI 정의 가져오기
    $def->addFilter(new HTMLPurifierContinueParamFilter(), $config); // 커스텀 필터 추가

    $purifier = new HTMLPurifier($config);

    // 인스턴스 캐싱
    if ($cache_enabled) {
        $purifier_cache[$cache_key] = $purifier;
    }

    return run_replace('html_purifier_result', $purifier->purify($html), $purifier, $html);
}


// 검색 구문을 얻는다.
// 게시판 검색에서 제목 외 컬럼으로 찾을 때 비밀글과 비밀 원글의 댓글을 빼는 조건. (KVE-2026-3438)
// 관리자(최고·그룹·게시판)는 빼지 않고, 로그인 회원은 본인이 쓴 글을 찾을 수 있다.
// $write_table을 주면 원글이 비밀인 댓글도 뺀다(원글 작성자 본인은 제외). 빈 문자열이면 조건이 필요 없다.
function g5_search_secret_sql($write_table = '')
{
    global $is_admin, $member;

    if ($is_admin) return '';

    $mb_id = (isset($member['mb_id']) && $member['mb_id'] !== '') ? sql_real_escape_string($member['mb_id']) : '';
    $own = $mb_id !== '' ? " OR mb_id = '{$mb_id}'" : '';
    $sql = "(wr_option NOT LIKE '%secret%'{$own})";
    if ($write_table !== '') {
        $parent_own = $mb_id !== '' ? " AND g5_secret_parent.mb_id <> '{$mb_id}'" : '';
        $sql .= " AND (wr_is_comment = 0{$own} OR wr_parent NOT IN (SELECT g5_secret_parent.wr_id FROM {$write_table} g5_secret_parent"
              ." WHERE g5_secret_parent.wr_is_comment = 0 AND g5_secret_parent.wr_option LIKE '%secret%'{$parent_own}))";
    }
    return $sql;
}

// 게시판 목록 검색에 쓸 수 있는 컬럼. 화면에 공개되는 항목과 기존 숫자 비교 항목만 허용한다. (KVE-2026-3438)
// 사용자 스킨이 여분필드 등을 공개 검색 항목으로 쓰면 get_sql_search_allowed_fields 훅으로 추가한다.
function get_sql_search_allowed_fields($search_field = '')
{
    $fields = array('wr_subject', 'wr_content', 'mb_id', 'wr_name', 'wr_hit', 'wr_good', 'wr_nogood', 'wr_num', 'ca_name');
    $fields = run_replace('get_sql_search_allowed_fields', $fields, $search_field);
    return is_array($fields) ? array_values(array_diff(array_map('strtolower', $fields), array('wr_ip', 'wr_password'))) : array();
}

function get_sql_search($search_ca_name, $search_field, $search_text, $search_operator='and', $write_table='')
{
    global $g5;

    $str = "";
    if ($search_ca_name)
        $str = " ca_name = '$search_ca_name' ";

    $search_text = strip_tags(($search_text));
    $search_text = trim(stripslashes($search_text));

    if (!$search_text && $search_text !== '0') {
        if ($search_ca_name) {
            return $str;
        } else {
            return '0';
        }
    }

    if ($str)
        $str .= " and ";

    // 쿼리의 속도를 높이기 위하여 ( ) 는 최소화 한다.
    $op1 = "";

    // 검색어를 구분자로 나눈다. 여기서는 공백
    $s = array();
    $s = explode(" ", $search_text);

    // 검색필드를 구분자로 나눈다. 여기서는 +
    $tmp = array();
    $tmp = explode(",", trim($search_field));
    $field = explode("||", $tmp[0]);
    $not_comment = "";
    if (isset($tmp[1]))
        $not_comment = $tmp[1];

    // 허용하지 않은 컬럼은 항상 거짓으로 둔다. 제목·분류 외 컬럼은 비밀글을 뺀다. (KVE-2026-3438)
    $allowed_fields = get_sql_search_allowed_fields($search_field);
    $is_allowed_search = true;
    foreach ($field as $f) {
        if (!in_array(strtolower(trim($f)), $allowed_fields, true)) $is_allowed_search = false;
    }
    $secret_sql = g5_search_secret_sql($write_table);

    $str .= "(";
    $s_cnt = count($s);
    $field_cnt = count($field);
    for ($i=0; $i<$s_cnt; $i++) {
        // 검색어
        $search_str = trim($s[$i]);
        if ($search_str == "") continue;

        // 인기검색어 (허용한 컬럼 검색만 기록한다)
        if ($is_allowed_search) insert_popular($field, $search_str);

        $str .= $op1;
        $str .= "(";

        $op2 = "";
        for ($k=0; $k<$field_cnt; $k++) { // 필드의 수만큼 다중 필드 검색 가능 (필드1+필드2...)

            // SQL Injection 방지
            // 필드값에 a-z A-Z 0-9 _ , | 이외의 값이 있다면 검색필드를 wr_subject 로 설정한다.
            $field[$k] = preg_match("/^[\w\,\|]+$/", $field[$k]) ? strtolower($field[$k]) : "wr_subject";

            $str .= $op2;
            if (!in_array($field[$k], $allowed_fields, true)) {
                $str .= "1=0"; // 허용하지 않은 컬럼 (KVE-2026-3438)
                $op2 = " or ";
                continue;
            }
            switch ($field[$k]) {
                case "mb_id" :
                case "wr_name" :
                    $str .= " $field[$k] = '$s[$i]' ";
                    break;
                case "wr_hit" :
                case "wr_good" :
                case "wr_nogood" :
                    $str .= " $field[$k] >= '$s[$i]' ";
                    break;
                // 번호는 해당 검색어에 -1 을 곱함
                case "wr_num" :
                    $str .= "$field[$k] = ".((-1)*$s[$i]);
                    break;
                case "wr_ip" :
                case "wr_password" :
                    $str .= "1=0"; // 항상 거짓
                    break;
                // LIKE 보다 INSTR 속도가 빠름
                default :
                    if (preg_match("/[a-zA-Z]/", $search_str))
                        $cond = "INSTR(LOWER($field[$k]), LOWER('$search_str'))";
                    else
                        $cond = "INSTR($field[$k], '$search_str')";
                    // 목록에 공개되는 제목·분류 외 컬럼은 비밀글을 검색 대상에서 뺀다. (KVE-2026-3438)
                    if ($secret_sql !== '' && $field[$k] !== 'wr_subject' && $field[$k] !== 'ca_name')
                        $cond = "({$cond} AND {$secret_sql})";
                    $str .= $cond;
                    break;
            }
            $op2 = " or ";
        }
        $str .= ")";

        $op1 = " $search_operator ";
    }
    $str .= " ) ";
    if ($not_comment === '1') {
        $str .= " and wr_is_comment = '0' ";
    } else if ($not_comment === '0') {
        $str .= " and wr_is_comment = '1' ";
    }

    return $str;
}

// 게시판 테이블에서 하나의 행을 읽음
function get_write($write_table, $wr_id, $is_cache=false)
{
    global $g5, $g5_object;

    $wr_id = (int) $wr_id;

    $wr_bo_table = preg_replace('/^'.preg_quote($g5['write_prefix']).'/i', '', $write_table);

    $write = $g5_object->get('bbs', $wr_id, $wr_bo_table);

    if( !$write || $is_cache == false ){
        $sql = " select * from {$write_table} where wr_id = '{$wr_id}' ";
        $write = sql_fetch($sql);

        $g5_object->set('bbs', $wr_id, $write, $wr_bo_table);
    }

    return $write;
}

// 게시판의 다음글 번호를 얻는다.
function get_next_num($table)
{
    // 가장 작은 번호를 얻어
    $sql = " select min(wr_num) as min_wr_num from $table ";
    $row = sql_fetch($sql);
    // 가장 작은 번호에 1을 빼서 넘겨줌
    return isset($row['min_wr_num']) ? (int)($row['min_wr_num'] - 1) : -1;
}


// 그룹 설정 테이블에서 하나의 행을 읽음
function get_group($gr_id, $is_cache=false)
{
    global $g5;
    
    if( is_array($gr_id) ){
        return array();
    }

    static $cache = array();

    $gr_id = preg_replace('/[^a-z0-9_]/i', '', $gr_id);
    $cache = run_replace('get_group_db_cache', $cache, $gr_id, $is_cache);
    $key = md5($gr_id);

    if( $is_cache && isset($cache[$key]) ){
        return $cache[$key];
    }

    $sql = " select * from {$g5['group_table']} where gr_id = '$gr_id' ";

    $group = run_replace('get_group', sql_fetch($sql), $gr_id, $is_cache);
    $cache[$key] = array_merge(array('gr_device'=>'', 'gr_subject'=>''), (array) $group);

    return $cache[$key];
}


/**
 * 회원 정보를 얻는다
 * 
 * @param string $mb_id
 * @param string $fields
 * @param bool $is_cache
 * 
 * @return array
 */
function get_member($mb_id, $fields = '*', $is_cache = false)
{
    global $g5;

    $mb_id = trim($mb_id);
    if (preg_match("/[^0-9a-z_]+/i", $mb_id)) {
        return array();
    }

    static $cache = array();

    $key = md5($fields);

    if ($is_cache && isset($cache[$mb_id]) && isset($cache[$mb_id][$key])) {
        return $cache[$mb_id][$key];
    }

    $sql = " SELECT {$fields} from {$g5['member_table']} where mb_id = '{$mb_id}' ";

    $cache[$mb_id][$key] = run_replace('get_member', sql_fetch($sql), $mb_id, $fields, $is_cache);

    return $cache[$mb_id][$key];
}


// 날짜, 조회수의 경우 높은 순서대로 보여져야 하므로 $flag 를 추가
// $flag : asc 낮은 순서 , desc 높은 순서
// 제목별로 컬럼 정렬하는 QUERY STRING
function subject_sort_link($col, $query_string='', $flag='asc')
{
    global $sst, $sod, $sfl, $stx, $page, $sca;

    $q1 = "sst=$col";
    if ($flag == 'asc')
    {
        $q2 = 'sod=asc';
        if ($sst == $col)
        {
            if ($sod == 'asc')
            {
                $q2 = 'sod=desc';
            }
        }
    }
    else
    {
        $q2 = 'sod=desc';
        if ($sst == $col)
        {
            if ($sod == 'desc')
            {
                $q2 = 'sod=asc';
            }
        }
    }

    $arr_query = array();
    $arr_query[] = $query_string;
    $arr_query[] = $q1;
    $arr_query[] = $q2;
    $arr_query[] = 'sfl='.$sfl;
    $arr_query[] = 'stx='.$stx;
    $arr_query[] = 'sca='.$sca;
    $arr_query[] = 'page='.$page;
    $qstr = implode("&amp;", $arr_query);

    parse_str(html_entity_decode($qstr), $qstr_array);
    $url = short_url_clean(get_params_merge_url($qstr_array));

    return '<a href="'.$url.'">';
}


// 관리자 정보를 얻음
function get_admin($admin='super', $fields='*')
{
    global $config, $group, $board;
    global $g5;

    $is = false;
    if ($admin == 'board') {
        $mb = sql_fetch("select {$fields} from {$g5['member_table']} where mb_id in ('{$board['bo_admin']}') limit 1 ");
        $is = true;
    }

    // if (($is && !$mb['mb_id']) || $admin == 'group') {
    if (($is && !isset($mb['mb_id'])) || $admin == 'group') {
        $mb = sql_fetch("select {$fields} from {$g5['member_table']} where mb_id in ('{$group['gr_admin']}') limit 1 ");
        $is = true;
    }

    // if (($is && !$mb['mb_id']) || $admin == 'super') {
    if (($is && !isset($mb['mb_id'])) || $admin == 'super') {
        $mb = sql_fetch("select {$fields} from {$g5['member_table']} where mb_id in ('{$config['cf_admin']}') limit 1 ");
    }

    return $mb;
}


// 관리자인가?
function is_admin($mb_id)
{
    global $config, $group, $board;

    if (!$mb_id) return '';

    $is_authority = '';

    if ((string)$config['cf_admin'] === (string)$mb_id){
        $is_authority = 'super';
    } else if (isset($group['gr_admin']) && ((string)$group['gr_admin'] === (string)$mb_id)){
        $is_authority = 'group';
    } else if (isset($board['bo_admin']) && ((string)$board['bo_admin'] === (string)$mb_id)){
        $is_authority = 'board';
    }

    return run_replace('is_admin', $is_authority, $mb_id);
}


// 분류 옵션을 얻음
// 4.00 에서는 카테고리 테이블을 없애고 보드테이블에 있는 내용으로 대체
function get_category_option($bo_table='', $ca_name='')
{
    global $g5, $board, $is_admin;

    $categories = explode("|", $board['bo_category_list'].($is_admin?"|공지":"")); // 구분자가 | 로 되어 있음
    $str = "";
    $categories_cnt = count($categories);
    for ($i=0; $i<$categories_cnt; $i++) {
        $category = trim($categories[$i]);
        if (!$category) continue;

        $str .= "<option value=\"$categories[$i]\"";
        if ($category == $ca_name) {
            $str .= ' selected="selected"';
        }
        $str .= ">$categories[$i]</option>\n";
    }

    return $str;
}


// 게시판 그룹을 SELECT 형식으로 얻음
function get_group_select($name, $selected='', $event='')
{
    global $g5, $is_admin, $member;

    $sql = " select gr_id, gr_subject from {$g5['group_table']} a ";
    // 최고관리자가 아니면 본인이 그룹 관리자인 그룹만 보여 준다.
    if ($is_admin != "super") {
        $mb_id = isset($member['mb_id']) ? (string)$member['mb_id'] : '';
        if ($mb_id === '') {
            $sql .= " where 0 ";
        } else {
            $sql .= " where a.gr_admin = '".sql_real_escape_string($mb_id)."' ";
        }
    }
    $sql .= " order by a.gr_id ";

    $result = sql_query($sql);
    $str = "<select id=\"$name\" name=\"$name\" $event>\n";
    for ($i=0; $row=sql_fetch_array($result); $i++) {
        if ($i == 0) $str .= "<option value=\"\">선택</option>";
        $str .= option_selected($row['gr_id'], $selected, $row['gr_subject']);
    }
    $str .= "</select>";
    return $str;
}


function option_selected($value, $selected, $text='')
{
    if (!$text) $text = $value;
    if ($value == $selected)
        return "<option value=\"$value\" selected=\"selected\">$text</option>\n";
    else
        return "<option value=\"$value\">$text</option>\n";
}


// '예', '아니오'를 SELECT 형식으로 얻음
function get_yn_select($name, $selected='1', $event='')
{
    $str = "<select name=\"$name\" $event>\n";
    if ($selected) {
        $str .= "<option value=\"1\" selected>예</option>\n";
        $str .= "<option value=\"0\">아니오</option>\n";
    } else {
        $str .= "<option value=\"1\">예</option>\n";
        $str .= "<option value=\"0\" selected>아니오</option>\n";
    }
    $str .= "</select>";
    return $str;
}


// 포인트 차감. 회원 단위 잠금 안에서 잔액을 다시 확인해 모자라면 차감하지 않는다(KVE-2026-3948).
// 반환: 1 차감(적립), -1 이미 처리한 내역, -2 잔액 부족 또는 차감 중 잠금 실패, 0 포인트 미사용 등 처리 안 함
// 적립(양수)은 잔액과 무관하므로 잠금을 얻지 못해도 기존 insert_point처럼 기록한다.
function insert_point_if_enough($mb_id, $point, $content='', $rel_table='', $rel_id='', $rel_action='', $expire=0)
{
    return insert_point($mb_id, $point, $content, $rel_table, $rel_id, $rel_action, $expire, true);
}

// 포인트 부여
// $require_enough: true면 차감 후 잔액이 음수가 되는 경우 차감하지 않고 -2를 돌려준다.
function insert_point($mb_id, $point, $content='', $rel_table='', $rel_id='', $rel_action='', $expire=0, $require_enough=false)
{
    global $config;
    global $g5;
    global $is_admin;

    // 포인트 사용을 하지 않는다면 return
    if (!$config['cf_use_point']) { return 0; }

    // 포인트가 없다면 업데이트 할 필요 없음
    if ($point == 0) { return 0; }

    // 회원아이디가 없다면 업데이트 할 필요 없음
    if ($mb_id == '') { return 0; }
    $mb = sql_fetch(" select mb_id from {$g5['member_table']} where mb_id = '$mb_id' ");
    if (!$mb['mb_id']) { return 0; }

    // 레이스 컨디션 방지: MyISAM은 트랜잭션을 지원하지 않으므로 MySQL named lock(GET_LOCK)으로
    // 중복 확인·잔액 조회·INSERT·회원 포인트 갱신 구간을 회원 단위로 직렬화한다(KVE-2026-3948).
    // 글별 잠금이면 서로 다른 글의 동시 차감이 모두 잔액 확인을 통과하고 mb_point 갱신이 덮어써진다.
    $point_lock_name = 'g5pt_m_' . md5($mb_id);
    $lock_row = sql_fetch(" select get_lock('$point_lock_name', 5) as got_lock ");
    // 차감일 때만 잠금 실패를 거부한다. 적립 게시판(글읽기·다운로드 포인트 양수)까지 막지 않는다.
    if ($require_enough && $point < 0 && empty($lock_row['got_lock'])) {
        return -2;
    }

    // 이미 등록된 내역이라면 건너뜀
    if ($rel_table || $rel_id || $rel_action)
    {
        $sql = " select count(*) as cnt from {$g5['point_table']}
                  where mb_id = '$mb_id'
                    and po_rel_table = '$rel_table'
                    and po_rel_id = '$rel_id'
                    and po_rel_action = '$rel_action' ";
        $row = sql_fetch($sql);
        if ($row['cnt']) {
            sql_query(" select release_lock('$point_lock_name') ");
            return -1;
        }
    }

    // 회원포인트(잠금 안에서 조회)
    $mb_point = get_point_sum($mb_id);
    if ($require_enough && $point < 0 && $mb_point + $point < 0) {
        sql_query(" select release_lock('$point_lock_name') ");
        return -2;
    }

    // 포인트 건별 생성
    $po_expire_date = '9999-12-31';
    if($config['cf_point_term'] > 0) {
        if($expire > 0)
            $po_expire_date = date('Y-m-d', strtotime('+'.($expire - 1).' days', G5_SERVER_TIME));
        else
            $po_expire_date = date('Y-m-d', strtotime('+'.($config['cf_point_term'] - 1).' days', G5_SERVER_TIME));
    }

    $po_expired = 0;
    if($point < 0) {
        $po_expired = 1;
        $po_expire_date = G5_TIME_YMD;
    }
    $po_mb_point = $mb_point + $point;

    $sql = " insert into {$g5['point_table']}
                set mb_id = '$mb_id',
                    po_datetime = '".G5_TIME_YMDHIS."',
                    po_content = '".addslashes($content)."',
                    po_point = '$point',
                    po_use_point = '0',
                    po_mb_point = '$po_mb_point',
                    po_expired = '$po_expired',
                    po_expire_date = '$po_expire_date',
                    po_rel_table = '$rel_table',
                    po_rel_id = '$rel_id',
                    po_rel_action = '$rel_action' ";
    sql_query($sql);

    // 포인트를 사용한 경우 포인트 내역에 사용금액 기록
    if($point < 0) {
        insert_use_point($mb_id, $point);
    }

    // 포인트 UPDATE
    $sql = " update {$g5['member_table']} set mb_point = '$po_mb_point' where mb_id = '$mb_id' ";
    sql_query($sql);

    // named lock 해제
    sql_query(" select release_lock('$point_lock_name') ");

    return 1;
}

// 사용포인트 입력
function insert_use_point($mb_id, $point, $po_id='')
{
    global $g5, $config;

    if ($replace_insert = run_replace('insert_use_point_before', '', $mb_id, $point, $po_id)) {
        return $replace_insert;
    }

    // 레이스 컨디션 방지: 매 단계마다 가장 오래된 행 1개를 SELECT한 후
    // WHERE 절에 사전 검증 조건을 포함한 원자적 UPDATE로 차감한다.
    // affected_rows로 성공/실패를 판별하고 실패 시 재시도하므로 락 없이 무결성 보장.
    // (MyISAM/InnoDB 모두 호환, FOR UPDATE 불필요)
    if($config['cf_point_term'])
        $sql_order = " order by po_expire_date asc, po_id asc ";
    else
        $sql_order = " order by po_id asc ";

    $remaining = abs($point);
    $max_iter = 1000; // 무한루프 안전장치 (정상 케이스는 차감 행 수만큼만 반복)

    while ($remaining > 0 && $max_iter-- > 0) {
        // 사용 가능한 가장 오래된 행 1개 조회
        $sql = " select po_id, po_point, po_use_point
                    from {$g5['point_table']}
                    where mb_id = '$mb_id'
                      and po_id <> '$po_id'
                      and po_expired = '0'
                      and po_point > po_use_point
                    $sql_order
                    limit 1 ";
        $row = sql_fetch($sql);
        if (!$row || empty($row['po_id'])) {
            break; // 더 이상 사용 가능한 포인트 없음
        }

        $available = $row['po_point'] - $row['po_use_point'];

        if ($available > $remaining) {
            // 이 행만으로 충분 (부분 차감)
            // WHERE 절에서 "현재도 충분한 잔여가 있는가"를 원자적으로 재검증
            $sql = " update {$g5['point_table']}
                        set po_use_point = po_use_point + '$remaining'
                        where po_id = '{$row['po_id']}'
                          and po_expired = '0'
                          and (po_point - po_use_point) > '$remaining' ";
            sql_query($sql);

            if (get_sql_affected_rows() > 0) {
                $remaining = 0;
                break;
            }
            // 0건 = 다른 프로세스가 이 행을 먼저 차감 → 다시 SELECT로 재시도
        } else {
            // 이 행을 완전 소진 + expired 마킹
            // WHERE 절에서 SELECT 시점의 po_use_point 값과 일치할 때만 UPDATE
            $consume = $available;
            $sql = " update {$g5['point_table']}
                        set po_use_point = po_use_point + '$consume',
                            po_expired = '100'
                        where po_id = '{$row['po_id']}'
                          and po_use_point = '{$row['po_use_point']}'
                          and po_expired = '0' ";
            sql_query($sql);

            if (get_sql_affected_rows() > 0) {
                $remaining -= $consume;
            }
            // 0건 = 다른 프로세스가 이 행을 먼저 변경 → 다시 SELECT로 재시도
        }
    }
}

// 사용포인트 삭제
function delete_use_point($mb_id, $point)
{
    global $g5, $config;

    // 레이스 컨디션 방지: 매 단계마다 사용된 가장 최근 행 1개를 조회한 후
    // WHERE 절에 SELECT 시점의 상태를 검증하는 원자적 UPDATE로 환원한다.
    if($config['cf_point_term'])
        $sql_order = " order by po_expire_date desc, po_id desc ";
    else
        $sql_order = " order by po_id desc ";

    $remaining = abs($point);
    $max_iter = 1000;

    while ($remaining > 0 && $max_iter-- > 0) {
        // 사용분이 있는 가장 최근 행 1개 조회
        $sql = " select po_id, po_use_point, po_expired, po_expire_date
                    from {$g5['point_table']}
                    where mb_id = '$mb_id'
                      and po_expired <> '1'
                      and po_use_point > 0
                    $sql_order
                    limit 1 ";
        $row = sql_fetch($sql);
        if (!$row || empty($row['po_id'])) {
            break;
        }

        $row_used = $row['po_use_point'];

        // 만료 마커(100) 복구 여부 결정
        $po_expired_new = $row['po_expired'];
        if ($row['po_expired'] == 100 && ($row['po_expire_date'] == '9999-12-31' || $row['po_expire_date'] >= G5_TIME_YMD))
            $po_expired_new = 0;

        if ($row_used > $remaining) {
            // 부분 환원
            // WHERE에 현재 po_use_point가 차감 가능한 수준인지와 expired 상태를 함께 검증
            $sql = " update {$g5['point_table']}
                        set po_use_point = po_use_point - '$remaining',
                            po_expired = '$po_expired_new'
                        where po_id = '{$row['po_id']}'
                          and po_use_point >= '$remaining'
                          and po_expired = '{$row['po_expired']}' ";
            sql_query($sql);

            if (get_sql_affected_rows() > 0) {
                $remaining = 0;
                break;
            }
            // 0건 = 다른 프로세스가 이 행을 먼저 변경 → 재시도
        } else {
            // 사용분 전체 환원
            $consume = $row_used;
            $sql = " update {$g5['point_table']}
                        set po_use_point = '0',
                            po_expired = '$po_expired_new'
                        where po_id = '{$row['po_id']}'
                          and po_use_point = '{$row['po_use_point']}'
                          and po_expired = '{$row['po_expired']}' ";
            sql_query($sql);

            if (get_sql_affected_rows() > 0) {
                $remaining -= $consume;
            }
            // 0건 = 다른 프로세스가 이 행을 먼저 변경 → 재시도
        }
    }
}

// 소멸포인트 삭제
function delete_expire_point($mb_id, $point)
{
    global $g5, $config;

    // 레이스 컨디션 방지: 매 단계마다 소멸된 가장 최근 행 1개를 조회한 후
    // WHERE 절에 SELECT 시점의 상태를 검증하는 원자적 UPDATE로 환원한다.
    $remaining = abs($point);
    $max_iter = 1000;

    while ($remaining > 0 && $max_iter-- > 0) {
        // 소멸 처리된 가장 최근 행 1개 조회
        $sql = " select po_id, po_use_point, po_expired, po_expire_date
                    from {$g5['point_table']}
                    where mb_id = '$mb_id'
                      and po_expired = '1'
                      and po_point >= 0
                      and po_use_point > 0
                    order by po_expire_date desc, po_id desc
                    limit 1 ";
        $row = sql_fetch($sql);
        if (!$row || empty($row['po_id'])) {
            break;
        }

        $row_used = $row['po_use_point'];
        $po_expire_date = '9999-12-31';
        if ($config['cf_point_term'] > 0)
            $po_expire_date = date('Y-m-d', strtotime('+'.($config['cf_point_term'] - 1).' days', G5_SERVER_TIME));

        if ($row_used > $remaining) {
            // 부분 환원
            $sql = " update {$g5['point_table']}
                        set po_use_point = po_use_point - '$remaining',
                            po_expired = '0',
                            po_expire_date = '$po_expire_date'
                        where po_id = '{$row['po_id']}'
                          and po_expired = '1'
                          and po_use_point >= '$remaining' ";
            sql_query($sql);

            if (get_sql_affected_rows() > 0) {
                $remaining = 0;
                break;
            }
            // 0건 = 다른 프로세스가 이 행을 먼저 변경 → 재시도
        } else {
            // 사용분 전체 환원
            $consume = $row_used;
            $sql = " update {$g5['point_table']}
                        set po_use_point = '0',
                            po_expired = '0',
                            po_expire_date = '$po_expire_date'
                        where po_id = '{$row['po_id']}'
                          and po_expired = '1'
                          and po_use_point = '{$row['po_use_point']}' ";
            sql_query($sql);

            if (get_sql_affected_rows() > 0) {
                $remaining -= $consume;
            }
            // 0건 = 다른 프로세스가 이 행을 먼저 변경 → 재시도
        }
    }
}

// 포인트 내역 합계
function get_point_sum($mb_id)
{
    global $g5, $config;

    if($config['cf_point_term'] > 0) {
        // 소멸포인트가 있으면 내역 추가
        $expire_point = get_expire_point($mb_id);
        if($expire_point > 0) {
            $mb = get_member($mb_id, 'mb_point');
            $content = '포인트 소멸';
            $rel_table = '@expire';
            $rel_id = $mb_id;
            $rel_action = 'expire'.'-'.uniqid('');
            $point = $expire_point * (-1);
            $po_mb_point = $mb['mb_point'] + $point;
            $po_expire_date = G5_TIME_YMD;
            $po_expired = 1;

            $sql = " insert into {$g5['point_table']}
                        set mb_id = '$mb_id',
                            po_datetime = '".G5_TIME_YMDHIS."',
                            po_content = '".addslashes($content)."',
                            po_point = '$point',
                            po_use_point = '0',
                            po_mb_point = '$po_mb_point',
                            po_expired = '$po_expired',
                            po_expire_date = '$po_expire_date',
                            po_rel_table = '$rel_table',
                            po_rel_id = '$rel_id',
                            po_rel_action = '$rel_action' ";
            sql_query($sql);

            // 포인트를 사용한 경우 포인트 내역에 사용금액 기록
            if($point < 0) {
                insert_use_point($mb_id, $point);
            }
        }

        // 유효기간이 있을 때 기간이 지난 포인트 expired 체크
        $sql = " update {$g5['point_table']}
                    set po_expired = '1'
                    where mb_id = '$mb_id'
                      and po_expired <> '1'
                      and po_expire_date <> '9999-12-31'
                      and po_expire_date < '".G5_TIME_YMD."' ";
        sql_query($sql);
    }

    // 포인트합
    $sql = " select sum(po_point) as sum_po_point
                from {$g5['point_table']}
                where mb_id = '$mb_id' ";
    $row = sql_fetch($sql);

    return $row['sum_po_point'];
}

// 소멸 포인트
function get_expire_point($mb_id)
{
    global $g5, $config;

    if($config['cf_point_term'] == 0)
        return 0;

    $sql = " select sum(po_point - po_use_point) as sum_point
                from {$g5['point_table']}
                where mb_id = '$mb_id'
                  and po_expired = '0'
                  and po_expire_date <> '9999-12-31'
                  and po_expire_date < '".G5_TIME_YMD."' ";
    $row = sql_fetch($sql);

    return $row['sum_point'];
}

// 포인트 삭제
function delete_point($mb_id, $rel_table, $rel_id, $rel_action)
{
    global $g5;

    $result = false;
    if ($rel_table || $rel_id || $rel_action)
    {
        // 포인트 내역정보
        $sql = " select * from {$g5['point_table']}
                    where mb_id = '$mb_id'
                      and po_rel_table = '$rel_table'
                      and po_rel_id = '$rel_id'
                      and po_rel_action = '$rel_action' ";
        $row = sql_fetch($sql);

        if (! (isset($row['po_id']) && $row['po_id'])) {
            return true;
        }

        if(isset($row['po_point']) && $row['po_point'] < 0) {
            $mb_id = $row['mb_id'];
            $po_point = abs($row['po_point']);

            delete_use_point($mb_id, $po_point);
        } else {
            if(isset($row['po_use_point']) && $row['po_use_point'] > 0) {
                insert_use_point($row['mb_id'], $row['po_use_point'], $row['po_id']);
            }
        }

        $result = sql_query(" delete from {$g5['point_table']}
                     where mb_id = '$mb_id'
                       and po_rel_table = '$rel_table'
                       and po_rel_id = '$rel_id'
                       and po_rel_action = '$rel_action' ", false);

        // po_mb_point에 반영
        if(isset($row['po_point'])) {
            $sql = " update {$g5['point_table']}
                        set po_mb_point = po_mb_point - '{$row['po_point']}'
                        where mb_id = '$mb_id'
                          and po_id > '{$row['po_id']}' ";
            sql_query($sql);
        }

        // 포인트 내역의 합을 구하고
        $sum_point = get_point_sum($mb_id);

        // 포인트 UPDATE
        $sql = " update {$g5['member_table']} set mb_point = '$sum_point' where mb_id = '$mb_id' ";
        $result = sql_query($sql);
    }

    return $result;
}

// 회원 레이어
function get_sideview($mb_id, $name='', $email='', $homepage='')
{
    global $config;
    global $g5;
    global $bo_table, $sca, $is_admin, $member;

    static $cache = array();

    $name = get_text($name, 0, true);
    $namekey = ($mb_id && $name) ? $mb_id."\t".$name : '';
    
    // id는 유니크하지만 닉네임 또는 이름은 변경이 가능하다
    // name의 경우 비회원은 게시판에 동일한 이름을 등록할수 있다.
    if ($namekey && isset($cache['idname:' . $namekey]) && $cache['idname:' . $namekey]) {
        return $cache['idname:' . $namekey];
    } else if (isset($cache['id:' . $mb_id]) && $cache['id:' . $mb_id]) {
        return $cache['id:' . $mb_id];
    }

    // KVE-2026-3787: 메일보내기 링크에 이메일(복호화 가능한 암호문 포함)을 넣지 않는다.
    // 회원은 아이디만 넣고 수신 주소는 formmail.php가 DB에서 조회한다.
    // 비회원 글쓴이·주문자는 서버 비밀키로 인증한 일회 암호문(무작위 IV)만 넣는다.
    $email_link = '';
    if ($email) {
        $email_link = $mb_id ? 'mb_id=' . urlencode($mb_id) : g5_formmail_recipient_encode('e', $email);
        $email_link = $email_link === '' ? '' : ($mb_id ? $email_link : 'email=' . $email_link);
    }

    $homepage = set_http(clean_xss_tags($homepage));
    $homepage = get_text($homepage);

    $en_mb_id = $mb_id;

    $name_tag = array();
    $menus = array();

    if ($mb_id) {
        // $tmp_name = "<a href=\"".G5_BBS_URL."/profile.php?mb_id=".$mb_id."\" class=\"sv_member\" title=\"$name 자기소개\" rel="nofollow" target=\"_blank\" onclick=\"return false;\">$name</a>";
        $name_tag_open = '<a href="' . G5_BBS_URL . '/profile.php?mb_id=' . $mb_id . '" class="sv_member" title="' . $name . ' 자기소개" target="_blank" rel="nofollow" onclick="return false;">';

        if ($config['cf_use_member_icon']) {
            $mb_dir = substr($mb_id, 0, 2);
            $icon_file = G5_DATA_PATH . '/member/' . $mb_dir . '/' . get_mb_icon_name($mb_id) . '.gif';

            if (file_exists($icon_file)) {
                $icon_filemtile = (defined('G5_USE_MEMBER_IMAGE_FILETIME') && G5_USE_MEMBER_IMAGE_FILETIME) ? '?' . filemtime($icon_file) : '';
                $width = $config['cf_member_icon_width'];
                $height = $config['cf_member_icon_height'];
                $icon_file_url = G5_DATA_URL . '/member/' . $mb_dir . '/' . get_mb_icon_name($mb_id) . '.gif' . $icon_filemtile;
                $name_tag['profile_image'] = '<span class="profile_img"><img src="' . $icon_file_url . '" width="' . $width . '" height="' . $height . '" alt=""></span>';

                // 회원아이콘+이름
                if ($config['cf_use_member_icon'] == 2) {
                    $name_tag['name'] = $name;
                }
            } else {
                if (defined('G5_THEME_NO_PROFILE_IMG')) {
                    $name_tag['profile_image'] = G5_THEME_NO_PROFILE_IMG;
                } else if (defined('G5_NO_PROFILE_IMG')) {
                    $name_tag['profile_image'] = G5_NO_PROFILE_IMG;
                }

                // 회원아이콘+이름
                if ($config['cf_use_member_icon'] == 2) {
                    $name_tag['name'] = $name;
                }
            }
        } else {
            $name_tag['name'] = $name;
        }
    } else {
        if (!$bo_table) {
            return $name;
        }

        $name_tag_open = '<a href="' . get_pretty_url($bo_table, '', 'sca=' . $sca . '&amp;sfl=wr_name,1&amp;stx=' . $name) . '" title="' . $name . ' 이름으로 검색" class="sv_guest" rel="nofollow" onclick="return false;">';
        $name_tag['name'] = $name;
    }

    if ($mb_id) {
        $menus['memo'] = '<a href="' . G5_BBS_URL . '/memo_form.php?me_recv_mb_id=' . $mb_id . '" rel="nofollow" onclick="win_memo(this.href); return false;">쪽지보내기</a>';
    }

    if ($email_link) {
        $menus['email'] = '<a href="' . G5_BBS_URL . '/formmail.php?' . $email_link . '&amp;name=' . urlencode($name) . '" onclick="win_email(this.href); return false;" rel="nofollow">메일보내기</a>';
    }

    if ($homepage) {
        $menus['homepage'] = '<a href="' . $homepage . '" rel="nofollow noopener" target="_blank">홈페이지</a>';
    }

    if ($mb_id) {
        $menus['profile'] = '<a href="' . G5_BBS_URL . '/profile.php?mb_id=' . $mb_id . '" onclick="win_profile(this.href); return false;" rel="nofollow">자기소개</a>';
    }

    if ($bo_table) {
        if ($mb_id) {
            $menus['search_id'] = '<a href="' . get_pretty_url($bo_table, '', 'sca=' . $sca . '&amp;sfl=mb_id,1&amp;stx=' . $en_mb_id) . '" rel="nofollow">아이디로 검색</a>';
        } else {
            $menus['search_name'] = '<a href="' . get_pretty_url($bo_table, '', 'sca=' . $sca . '&amp;sfl=wr_name,1&amp;stx=' . $name) . '" rel="nofollow">이름으로 검색</a>';
        }
    }

    if ($mb_id) {
        $menus['search_all'] = '<a href="' . G5_BBS_URL . '/new.php?mb_id=' . $mb_id . '" class="link_new_page" onclick="check_goto_new(this.href, event);" rel="nofollow">전체게시물</a>';

        if ($is_admin == 'super') {
            $menus['admin_member_modify'] = '<a href="' . G5_ADMIN_URL . '/member_form.php?w=u&amp;mb_id=' . $mb_id . '" target="_blank" rel="nofollow">회원정보변경</a>';
            $menus['admin_member_point'] = '<a href="' . G5_ADMIN_URL . '/point_list.php?sfl=mb_id&amp;stx=' . $mb_id . '" target="_blank" rel="nofollow">포인트내역</a>';
        }
    }

    $name_tag_close = '</a>';

    $items = run_replace('member_sideview_items', array(
        'name_tag_open' => $name_tag_open,
        'name_tag_close' => $name_tag_close,
        'name_tag' => $name_tag,
        'menus' => $menus
    ), array(
            'mb_id' => $mb_id,
            'name' => $name,
            'bo_table' => $bo_table,
        )
    );

    $str = '<span class="sv_wrap">';
    $str .= $items['name_tag_open'] . implode(' ', $items['name_tag']) . $items['name_tag_close'];

    $str2 = '<span class="sv">';
    $str2 .= implode("\n", $items['menus']);
    $str2 .= '</span>';

    $str .= $str2;
    $str .= '<noscript class="sv_nojs">' . $str2 . '</noscript>';
    $str .= "</span>";
    
    if ($namekey) {
        $cache['idname:' . $namekey] = $str;
    } else if ($mb_id && !$name) {
        $cache['id:' . $mb_id] = $str;
    }

    return $str;
}


// 파일을 보이게 하는 링크 (이미지, 플래쉬, 동영상)
function view_file_link($file, $width, $height, $content='')
{
    global $config, $board;
    global $g5;
    static $ids;

    if (!$file) return;

    $ids++;

    // 파일의 폭이 게시판설정의 이미지폭 보다 크다면 게시판설정 폭으로 맞추고 비율에 따라 높이를 계산
    if ($board && $width > $board['bo_image_width'] && $board['bo_image_width'])
    {
        $rate = $board['bo_image_width'] / $width;
        $width = $board['bo_image_width'];
        $height = (int)($height * $rate);
    }

    // 폭이 있는 경우 폭과 높이의 속성을 주고, 없으면 자동 계산되도록 코드를 만들지 않는다.
    if ($width)
        $attr = ' width="'.$width.'" height="'.$height.'" ';
    else
        $attr = '';

    if (preg_match("/\.({$config['cf_image_extension']})$/i", $file) && isset($board['bo_table'])) {
        $attr_href = run_replace('thumb_view_image_href', G5_BBS_URL.'/view_image.php?bo_table='.$board['bo_table'].'&amp;fn='.urlencode($file), $file, $board['bo_table'], $width, $height, $content);
        $img = '<a href="'.$attr_href.'" target="_blank" class="view_image">';
        $img .= '<img src="'.G5_DATA_URL.'/file/'.$board['bo_table'].'/'.urlencode($file).'" alt="'.$content.'" '.$attr.'>';
        $img .= '</a>';

        return $img;
    }
}


// view_file_link() 함수에서 넘겨진 이미지를 보이게 합니다.
// {img:0} ... {img:n} 과 같은 형식
function view_image($view, $number, $attribute)
{
    if ($view['file'][$number]['view'])
        return preg_replace("/>$/", " $attribute>", $view['file'][$number]['view']);
    else
        //return "{".$number."번 이미지 없음}";
        return "";
}


/*
// {link:0} ... {link:n} 과 같은 형식
function view_link($view, $number, $attribute)
{
    global $config;

    if ($view['link'][$number]['link'])
    {
        if (!preg_match("/target/i", $attribute))
            $attribute .= " target='$config['cf_link_target']'";
        return "<a href='{$view['link'][$number]['href']}' $attribute>{$view['link'][$number]['link']}</a>";
    }
    else
        return "{".$number."번 링크 없음}";
}
*/


function cut_str($str, $len, $suffix="…")
{
    // 빠른 경로: 바이트 길이가 이미 제한 이내라면 문자 수 계산 불필요
    // UTF-8의 모든 문자는 최소 1바이트이므로 bytes <= len이면 chars <= len이 보장됨
    if (strlen($str) <= $len) {
        return $str;
    }

    // mbstring 확장 사용 (PHP 4.0.6+ 기본 내장): 문자 배열 생성 없이 길이/슬라이스 처리
    if (function_exists('mb_strlen')) {
        if (mb_strlen($str, 'UTF-8') > $len) {
            return mb_substr($str, 0, $len, 'UTF-8') . $suffix;
        }
        return $str;
    }

    // mbstring 미설치 환경 폴백 (기존 동작 유지)
    $arr_str = preg_split("//u", $str, -1, PREG_SPLIT_NO_EMPTY);
    $str_len = count($arr_str);
    if ($str_len > $len) {
        return join("", array_slice($arr_str, 0, $len)) . $suffix;
    }
    return join("", $arr_str);
}


// TEXT 형식으로 변환
function get_text($str, $html=0, $restore=false)
{
    $source[] = "<";
    $target[] = "&lt;";
    $source[] = ">";
    $target[] = "&gt;";
    $source[] = "\"";
    $target[] = "&#034;";
    $source[] = "\'";
    $target[] = "&#039;";

    if($restore)
        $str = str_replace($target, $source, $str);

    // 3.31
    // TEXT 출력일 경우 &amp; &nbsp; 등의 코드를 정상으로 출력해 주기 위함
    if ($html == 0) {
        $str = html_symbol($str);
    }

    if ($html) {
        $source[] = "\n";
        $target[] = "<br/>";
    }

    return str_replace($source, $target, $str);
}


/*
// HTML 특수문자 변환 htmlspecialchars
function hsc($str)
{
    $trans = array("\"" => "&#034;", "'" => "&#039;", "<"=>"&#060;", ">"=>"&#062;");
    $str = strtr($str, $trans);
    return $str;
}
*/

// 3.31
// HTML SYMBOL 변환
// &nbsp; &amp; &middot; 등을 정상으로 출력
function html_symbol($str)
{
    return $str ? preg_replace("/\&([a-z0-9]{1,20}|\#[0-9]{0,3});/i", "&#038;\\1;", $str) : "";
}


/*************************************************************************
**
**  SQL 관련 함수 모음
**
*************************************************************************/

// DB 연결
function sql_connect($host, $user, $pass, $db=G5_MYSQL_DB)
{
    global $g5;

    // G5_MYSQLI_USE 상수는 호환을 위해 선언만 남아 있으며, 값과 관계없이 mysqli를 사용한다.
    if (!function_exists('mysqli_connect')) {
        die('PHP mysqli 확장이 설치되어 있지 않아 DB에 연결할 수 없습니다.');
    }

    mysqli_report(MYSQLI_REPORT_OFF);
    $link = @mysqli_connect($host, $user, $pass, $db) or die('MySQL Host, User, Password, DB 정보에 오류가 있습니다.');

    // 연결 오류 발생 시 스크립트 종료
    if (mysqli_connect_errno()) {
        die('Connect Error: '.mysqli_connect_error());
    }

    return $link;
}


// DB 선택
function sql_select_db($db, $connect)
{
    global $g5;

    return @mysqli_select_db($connect, $db);
}


function sql_set_charset($charset, $link=null)
{
    global $g5;

    if(!$link)
        $link = $g5['connect_db'];

    mysqli_set_charset($link, $charset);
}

function sql_data_seek($result, $offset=0)
{
    if ($result instanceof G5_sql_rows) return $result->seek($offset);
    if ( ! $result ) return;

    mysqli_data_seek($result, $offset);
}

// mysqli_query 와 mysqli_error 를 한꺼번에 처리
// mysql connect resource 지정 - 명랑폐인님 제안
function sql_query($sql, $error=G5_DISPLAY_SQL_ERROR, $link=null)
{
    global $g5, $g5_debug;

    if(!$link)
        $link = $g5['connect_db'];

    // Blind SQL Injection 취약점 해결
    $sql = trim($sql);
    // union의 사용을 허락하지 않습니다.
    //$sql = preg_replace("#^select.*from.*union.*#i", "select 1", $sql);
    //$sql = preg_replace("#^select.*from.*[\s\(]+union[\s\)]+.*#i ", "select 1", $sql);
    $sql = preg_replace("#^select.*from.*([\s\(]+union[\s\)]+|/\*.*union.*\*/).*#i", "select 1", $sql);
    // `information_schema` DB로의 접근을 허락하지 않습니다.
    $sql = preg_replace("#^select.*from.*where.*`?information_schema`?.*#i", "select 1", $sql);

    $is_debug = get_permission_debug_show();
    
    $start_time = ($is_debug || G5_COLLECT_QUERY) ? get_microtime() : 0;

    if ($error) {
        $result = @mysqli_query($link, $sql);
        if (!$result) {
            $err_no   = mysqli_errno($link);
            $err_msg  = mysqli_error($link);
            $err_file = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';

            // 서버 로그에는 항상 상세 기록 (운영자가 추적 가능하도록)
            @error_log("[g5 sql_query] {$err_no}: {$err_msg} | SQL: {$sql} | file: {$err_file}");

            if ($is_debug) {
                // 디버그 모드: 상세 표시 (XSS 방지를 위해 escape)
                die("<p>" . htmlspecialchars($sql, ENT_QUOTES, 'UTF-8')
                    . "<p>" . (int)$err_no . " : " . htmlspecialchars($err_msg, ENT_QUOTES, 'UTF-8')
                    . "<p>error file : " . htmlspecialchars($err_file, ENT_QUOTES, 'UTF-8'));
            }
            // 운영 환경: 일반 메시지로만 처리하여 DB 구조/경로 정보 노출 방지
            die('데이터베이스 처리 중 오류가 발생했습니다.');
        }
    } else {
        try {
            $result = @mysqli_query($link, $sql);
        } catch (Exception $e) {
            $result = null;
        }
    }

    $end_time = ($is_debug || G5_COLLECT_QUERY) ? get_microtime() : 0;

    $error = null;
    $source = array();
    if ($is_debug || G5_COLLECT_QUERY) {
        $error = array(
            'error_code' => mysqli_errno($link),
            'error_message' => mysqli_error($link),
        );

        $stack = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
        $found = false;

        foreach ($stack as $index => $trace) {
            if ($trace['function'] === 'sql_query') {
                $found = true;
            }
            if (isset($stack[$index + 1]) && $stack[$index + 1]['function'] === 'sql_fetch') {
                continue;
            }

            if ($found) {
                $trace['file'] = str_replace($_SERVER['DOCUMENT_ROOT'], '', $trace['file']);
                $source['file'] = $trace['file'];
                $source['line'] = $trace['line'];

                $parent = (isset($stack[$index + 1])) ? $stack[$index + 1] : array();
                if (isset($parent['function'])) {
                    if (in_array($trace['function'], array('sql_query', 'sql_fetch')) && (isset($parent['function']) && !in_array($parent['function'], array('sql_fetch', 'include', 'include_once', 'require', 'require_once')))) {
                        if (isset($parent['class']) && $parent['class']) {
                            $source['class'] = $parent['class'];
                            $source['function'] = $parent['function'];
                            $source['type'] = $parent['type'];
                        } else {
                            $source['function'] = $parent['function'];
                        }
                    }
                }
                break;
            }
        }

        $g5_debug['sql'][] = array(
            'sql' => $sql,
            'result' => $result,
            'success' => !!$result,
            'source' => $source,
            'error_code' => $error['error_code'],
            'error_message' => $error['error_message'],
            'start_time' => $start_time,
            'end_time' => $end_time,
        );
    }

    run_event('sql_query_after', $result, $sql, $start_time, $end_time, $error, $source);

    return $result;
}


// 쿼리를 실행한 후 결과값에서 한행을 얻는다.
function sql_fetch($sql, $error=G5_DISPLAY_SQL_ERROR, $link=null)
{
    global $g5;

    if(!$link)
        $link = $g5['connect_db'];

    $result = sql_query($sql, $error, $link);
    //$row = @sql_fetch_array($result) or die("<p>$sql<p>" . mysqli_errno() . " : " .  mysqli_error() . "<p>error file : $_SERVER['SCRIPT_NAME']");
    $row = sql_fetch_array($result);
    return $row;
}


// 결과값에서 한행 연관배열(이름으로)로 얻는다.
function sql_fetch_array($result)
{
    if ($result instanceof G5_sql_rows) return $result->fetch();
    if( ! $result) return array();

    try {
        $row = @mysqli_fetch_assoc($result);
    } catch (Exception $e) {
        $row = null;
    }

    return $row;
}


// $result에 대한 메모리(memory)에 있는 내용을 모두 제거한다.
// sql_free_result()는 결과로부터 얻은 질의 값이 커서 많은 메모리를 사용할 염려가 있을 때 사용된다.
// 단, 결과 값은 스크립트(script) 실행부가 종료되면서 메모리에서 자동적으로 지워진다.
function sql_free_result($result)
{
    if ($result instanceof G5_sql_rows) return $result->free();
    if ( ! ($result instanceof mysqli_result)) return;

    try {
        @mysqli_free_result($result);
    } catch (Throwable $e) {
        // 이미 해제한 결과를 다시 넘겨도 PHP 8에서 중단되지 않게 한다.
    }
}


/**
 * MySQL PASSWORD() 함수로 생성된 비밀번호의 hash 값을 반환
 * 
 * MySQL 버전에 따라 결과가 다르게 나올 수 있음.
 * MySQL 8.0.11 버전 이상에서는 오류 발생(PASSWORD 함수가 제거됨)으로 사용할 수 없음.
 * 
 * @deprecated 이 함수는 안전하지 않으므로 사용하지 않는 것을 권장 함
 * @see get_encrypt_string() and check_password()
 * @param string $value
 * @return string
 */
function sql_password($value)
{
    // mysql 4.0x 이하 버전에서는 password() 함수의 결과가 16bytes
    // mysql 4.1x 이상 버전에서는 password() 함수의 결과가 41bytes
    $row = sql_fetch(" SELECT password('{$value}') as pass ");

    return $row['pass'];
}


function sql_insert_id($link=null)
{
    global $g5;

    if(!$link)
        $link = $g5['connect_db'];

    return mysqli_insert_id($link);
}


function sql_num_rows($result)
{
    if ($result instanceof G5_sql_rows) return $result->count();
    return mysqli_num_rows($result);
}


function sql_field_names($table, $link=null)
{
    global $g5;

    if(!$link)
        $link = $g5['connect_db'];

    $columns = array();

    $sql = " select * from `$table` limit 1 ";
    $result = sql_query($sql, $link);

    while($field = mysqli_fetch_field($result)) {
        $columns[] = $field->name;
    }

    return $columns;
}


function sql_error_info($link=null)
{
    global $g5;

    if(!$link)
        $link = $g5['connect_db'];

    return mysqli_errno($link) . ' : ' . mysqli_error($link);
}


// PHPMyAdmin 참고
function get_table_define($table, $crlf="\n")
{
    global $g5;

    // For MySQL < 3.23.20
    $schema_create = 'CREATE TABLE ' . $table . ' (' . $crlf;

    $sql = 'SHOW FIELDS FROM ' . $table;
    $result = sql_query($sql);
    while ($row = sql_fetch_array($result))
    {
        $schema_create .= '    ' . $row['Field'] . ' ' . $row['Type'];
        if (isset($row['Default']) && $row['Default'] != '')
        {
            $schema_create .= ' DEFAULT \'' . $row['Default'] . '\'';
        }
        if ($row['Null'] != 'YES')
        {
            $schema_create .= ' NOT NULL';
        }
        if ($row['Extra'] != '')
        {
            $schema_create .= ' ' . $row['Extra'];
        }
        $schema_create     .= ',' . $crlf;
    } // end while
    sql_free_result($result);

    $schema_create = preg_replace('/,' . $crlf . '$/', '', $schema_create);

    $sql = 'SHOW KEYS FROM ' . $table;
    $result = sql_query($sql);
    while ($row = sql_fetch_array($result))
    {
        $kname    = $row['Key_name'];
        $comment  = (isset($row['Comment'])) ? $row['Comment'] : '';
        $sub_part = (isset($row['Sub_part'])) ? $row['Sub_part'] : '';

        if ($kname != 'PRIMARY' && $row['Non_unique'] == 0) {
            $kname = "UNIQUE|$kname";
        }
        if ($comment == 'FULLTEXT') {
            $kname = 'FULLTEXT|$kname';
        }
        if (!isset($index[$kname])) {
            $index[$kname] = array();
        }
        if ($sub_part > 1) {
            $index[$kname][] = $row['Column_name'] . '(' . $sub_part . ')';
        } else {
            $index[$kname][] = $row['Column_name'];
        }
    } // end while
    sql_free_result($result);

    foreach((array) $index as $x => $columns){
        $schema_create     .= ',' . $crlf;
        if ($x == 'PRIMARY') {
            $schema_create .= '    PRIMARY KEY (';
        } else if (substr($x, 0, 6) == 'UNIQUE') {
            $schema_create .= '    UNIQUE ' . substr($x, 7) . ' (';
        } else if (substr($x, 0, 8) == 'FULLTEXT') {
            $schema_create .= '    FULLTEXT ' . substr($x, 9) . ' (';
        } else {
            $schema_create .= '    KEY ' . $x . ' (';
        }
        $schema_create     .= implode(', ', $columns) . ')';
    } // end while

    $schema_create .= $crlf . ') ENGINE=MyISAM DEFAULT CHARSET=utf8';

    return get_db_create_replace($schema_create);
} // end of the 'PMA_getTableDef()' function


// 리퍼러 체크
function referer_check($url='')
{
    /*
    // 제대로 체크를 하지 못하여 주석 처리함
    global $g5;

    if (!$url)
        $url = G5_URL;

    if (!preg_match("/^http['s']?:\/\/".$_SERVER['HTTP_HOST']."/", $_SERVER['HTTP_REFERER']))
        alert("제대로 된 접근이 아닌것 같습니다.", $url);
    */
}


// 한글 요일
function get_yoil($date, $full=0)
{
    $arr_yoil = array ('일', '월', '화', '수', '목', '금', '토');

    $yoil = date("w", strtotime($date));
    $str = $arr_yoil[$yoil];
    if ($full) {
        $str .= '요일';
    }
    return $str;
}


// 날짜를 select 박스 형식으로 얻는다
function date_select($date, $name='')
{
    global $g5;

    $s = '';
    if (substr($date, 0, 4) == "0000") {
        $date = G5_TIME_YMDHIS;
    }
    preg_match("/([0-9]{4})-([0-9]{2})-([0-9]{2})/", $date, $m);

    // 년
    $s .= "<select name='{$name}_y'>";
    for ($i=$m['0']-3; $i<=$m['0']+3; $i++) {
        $s .= "<option value='$i'";
        if ($i == $m['0']) {
            $s .= " selected";
        }
        $s .= ">$i";
    }
    $s .= "</select>년 \n";

    // 월
    $s .= "<select name='{$name}_m'>";
    for ($i=1; $i<=12; $i++) {
        $s .= "<option value='$i'";
        if ($i == $m['2']) {
            $s .= " selected";
        }
        $s .= ">$i";
    }
    $s .= "</select>월 \n";

    // 일
    $s .= "<select name='{$name}_d'>";
    for ($i=1; $i<=31; $i++) {
        $s .= "<option value='$i'";
        if ($i == $m['3']) {
            $s .= " selected";
        }
        $s .= ">$i";
    }
    $s .= "</select>일 \n";

    return $s;
}


// 시간을 select 박스 형식으로 얻는다
// 1.04.00
// 경매에 시간 설정이 가능하게 되면서 추가함
function time_select($time, $name="")
{
    preg_match("/([0-9]{2}):([0-9]{2}):([0-9]{2})/", $time, $m);

    // 시
    $s = "<select name='{$name}_h'>";
    for ($i=0; $i<=23; $i++) {
        $s .= "<option value='$i'";
        if ($i == $m['0']) {
            $s .= " selected";
        }
        $s .= ">$i";
    }
    $s .= "</select>시 \n";

    // 분
    $s .= "<select name='{$name}_i'>";
    for ($i=0; $i<=59; $i++) {
        $s .= "<option value='$i'";
        if ($i == $m['2']) {
            $s .= " selected";
        }
        $s .= ">$i";
    }
    $s .= "</select>분 \n";

    // 초
    $s .= "<select name='{$name}_s'>";
    for ($i=0; $i<=59; $i++) {
        $s .= "<option value='$i'";
        if ($i == $m['3']) {
            $s .= " selected";
        }
        $s .= ">$i";
    }
    $s .= "</select>초 \n";

    return $s;
}


// DEMO 라는 파일이 있으면 데모 화면으로 인식함
function check_demo()
{
    global $is_admin;
    if ($is_admin != 'super' && file_exists(G5_PATH.'/DEMO'))
        alert('데모 화면에서는 하실(보실) 수 없는 작업입니다.');
}


// 문자열이 한글, 영문, 숫자, 특수문자로 구성되어 있는지 검사
function check_string($str, $options)
{
    global $g5;

    $s = '';
    for($i=0;$i<strlen($str);$i++) {
        $c = $str[$i];
        $oc = ord($c);

        // 한글
        if ($oc >= 0xA0 && $oc <= 0xFF) {
            if ($options & G5_HANGUL) {
                $s .= $c . $str[$i+1] . $str[$i+2];
            }
            $i+=2;
        }
        // 숫자
        else if ($oc >= 0x30 && $oc <= 0x39) {
            if ($options & G5_NUMERIC) {
                $s .= $c;
            }
        }
        // 영대문자
        else if ($oc >= 0x41 && $oc <= 0x5A) {
            if (($options & G5_ALPHABETIC) || ($options & G5_ALPHAUPPER)) {
                $s .= $c;
            }
        }
        // 영소문자
        else if ($oc >= 0x61 && $oc <= 0x7A) {
            if (($options & G5_ALPHABETIC) || ($options & G5_ALPHALOWER)) {
                $s .= $c;
            }
        }
        // 공백
        else if ($oc == 0x20) {
            if ($options & G5_SPACE) {
                $s .= $c;
            }
        }
        else {
            if ($options & G5_SPECIAL) {
                $s .= $c;
            }
        }
    }

    // 넘어온 값과 비교하여 같으면 참, 틀리면 거짓
    return ($str == $s);
}


// 한글(2bytes)에서 마지막 글자가 1byte로 끝나는 경우
// 출력시 깨지는 현상이 발생하므로 마지막 완전하지 않은 글자(1byte)를 하나 없앰
function cut_hangul_last($hangul)
{
    global $g5;

    // 한글이 반쪽나면 ?로 표시되는 현상을 막음
    $cnt = 0;
    for($i=0;$i<strlen($hangul);$i++) {
        // 한글만 센다
        if (ord($hangul[$i]) >= 0xA0) {
            $cnt++;
        }
    }

    return $hangul;
}


// 테이블에서 INDEX(키) 사용여부 검사
function explain($sql)
{
    if (preg_match("/^(select)/i", trim($sql))) {
        $q = "explain $sql";
        echo $q;
        $row = sql_fetch($q);
        if (!$row['key']) $row['key'] = "NULL";
        echo " <font color=blue>(type={$row['type']} , key={$row['key']})</font>";
    }
}

// 악성태그 변환
function bad_tag_convert($code)
{
    global $view;
    global $member, $is_admin;

    if ($is_admin && $member['mb_id'] !== $view['mb_id']) {
        //$code = preg_replace_callback("#(\<(embed|object)[^\>]*)\>(\<\/(embed|object)\>)?#i",
        // embed 또는 object 태그를 막지 않는 경우 필터링이 되도록 수정
        $code = preg_replace_callback("#(\<(embed|object)[^\>]*)\>?(\<\/(embed|object)\>)?#i", '_callback_bad_tag_convert', $code);
    }

    return preg_replace("/\<([\/]?)(script|iframe|form)([^\>]*)\>?/i", "&lt;$1$2$3&gt;", $code);
}

function _callback_bad_tag_convert($matches){
    return "<div class=\"embedx\">보안문제로 인하여 관리자 아이디로는 embed 또는 object 태그를 볼 수 없습니다. 확인하시려면 관리권한이 없는 다른 아이디로 접속하세요.</div>";
}

function normalize_utf8_string($string) {
    // utf8mb4 환경과 mb_ord 함수가 지원되지 않는 환경에서는 제외한다.
    if (G5_DB_CHARSET === 'utf8mb4' || !function_exists('mb_ord')) {
        return $string;
    }
    
    // Unicode 특수 문자를 일반 문자로 변환
    $normalized = preg_replace_callback('/[\x{1D400}-\x{1D7FF}]/u', '_callback_normalizeString', $string);

    return $normalized;
}

function _callback_normalizeString($matches){
    $charCode = mb_ord($matches[0], 'UTF-8');
    // 변환 테이블에서 일반 문자로 매핑
    return chr(($charCode - 0x1D400) % 26 + ord('A'));
}

// 토큰 생성
function _token()
{
    return get_random_token_string(16);
}


// 불법접근을 막도록 토큰을 생성하면서 토큰값을 리턴
// HMAC 기반 — 세션 내부 비밀값 사용, 타임스탬프 포함, 다중 탭 호환
// 토큰 형식: 타임스탬프.HMAC
function get_token()
{
    $key = _get_token_key();
    $secret = _get_token_secret();
    $time = time();

    $hmac = hash_hmac('sha256', $secret . '|csrf_token|' . $time, $key);

    return $time . '.' . $hmac;
}


// get_token() 값의 HMAC 및 만료 시간을 검증하고 오류 메시지를 반환한다. 통과하면 빈 문자열.
// alert()를 쓸 수 없는 JSON 응답 엔드포인트에서 사용한다.
function get_token_error($token, $expire = 7200)
{
    $token = is_string($token) ? $token : '';

    $dot = strpos($token, '.');
    if ($token === '' || $dot === false) {
        return '올바른 방법으로 이용해 주십시오.';
    }

    $time = (int)substr($token, 0, $dot);
    $hmac = substr($token, $dot + 1);

    // 만료 검증
    if (abs(time() - $time) > $expire) {
        return '토큰이 만료되었습니다. 페이지를 새로고침 해주십시오.';
    }

    // HMAC 검증
    $key = _get_token_key();
    $secret = _get_token_secret();
    $expected = hash_hmac('sha256', $secret . '|csrf_token|' . $time, $key);

    if (!slow_equals($expected, $hmac)) {
        return '올바른 방법으로 이용해 주십시오.';
    }

    return '';
}


// POST로 넘어온 토큰의 HMAC 및 만료 시간 검증
// 기본 만료: 7200초(2시간)
function check_token($expire = 7200)
{
    $error = get_token_error(isset($_POST['token']) ? $_POST['token'] : '', $expire);
    if ($error !== '') {
        alert($error);
        return false;
    }

    return true;
}


// 토큰 암호화 키 반환 (내부용)
function _get_token_key()
{
    return (defined('G5_TOKEN_ENCRYPTION_KEY') && G5_TOKEN_ENCRYPTION_KEY)
         ? G5_TOKEN_ENCRYPTION_KEY
         : (defined('G5_TABLE_PREFIX') ? G5_TABLE_PREFIX : '');
}


// 세션 내부 비밀값 반환 (내부용, 서버측에만 존재)
function _get_token_secret()
{
    $secret = get_session('ss_token_secret');
    if (!$secret) {
        $secret = get_random_token_string(16);
        set_session('ss_token_secret', $secret);
    }
    return $secret;
}

/**
 * 세션 기반 단순 Rate Limit. 자동화 도구의 무차별 호출을 늦추기 위한 용도.
 *
 * 같은 키에 대해 $window 초 동안 $max 회까지만 허용. 초과 시 false 반환.
 * 세션 쿠키를 무시하는 정교한 봇은 우회 가능하지만, 세션 생성 비용으로 attack rate가 떨어지고
 * 가장 흔한 form-only enumeration 시나리오는 효과적으로 차단된다.
 *
 * @param string $key    레이트 리밋 식별자 (예: 'ajax_mb_id_check')
 * @param int    $max    윈도우당 최대 허용 횟수
 * @param int    $window 윈도우 크기 (초)
 * @return bool true = 허용, false = 차단
 */
function check_rate_limit($key, $max = 30, $window = 60)
{
    $session_key = 'ss_rate_' . $key;
    $now = time();

    $data = get_session($session_key);
    if (!is_array($data) || !isset($data['reset']) || $data['reset'] < $now) {
        $data = array('count' => 0, 'reset' => $now + $window);
    }

    $data['count']++;
    set_session($session_key, $data);

    return $data['count'] <= $max;
}

// 본인인증 비밀번호 찾기 완료 상태의 유효 시간(초). (KVE-2026-3199)
if (!defined('G5_CERT_FIND_TTL')) define('G5_CERT_FIND_TTL', 600);

// 본인인증 비밀번호 찾기 결과로 찾은 회원을 세션에 기록한다. 인증 시각을 함께 남겨 만료를 판정한다.
function g5_set_cert_find_member($mb_id)
{
    set_session('ss_cert_mb_id', $mb_id);
    set_session('ss_cert_find_time', G5_SERVER_TIME);
}

// 본인인증 비밀번호 찾기 완료 상태와 재설정 토큰을 비운다.
function g5_clear_cert_find()
{
    set_session('ss_cert_mb_id', '');
    set_session('ss_cert_dupinfo', '');
    set_session('ss_cert_find_time', '');
    set_session('ss_password_reset_token', '');
}

// 최고관리자 계정은 본인인증 비밀번호 재설정 대상에서 제외한다.
function g5_is_cert_find_excluded($mb_id)
{
    global $config;
    $admin = isset($config['cf_admin']) ? (string)$config['cf_admin'] : '';
    return $admin !== '' && strtolower(trim((string)$mb_id)) === strtolower(trim($admin));
}

// 유효한 본인인증 비밀번호 찾기 완료 세션의 회원 ID. 없거나 만료되었거나 제외 대상이면 상태를 비우고 빈 문자열을 반환한다.
function g5_cert_find_member_id()
{
    $mb_id = get_session('ss_cert_mb_id');
    $mb_id = is_string($mb_id) ? trim($mb_id) : '';
    $time = (int)get_session('ss_cert_find_time');
    if ($mb_id === '' || $time <= 0 || abs(G5_SERVER_TIME - $time) > G5_CERT_FIND_TTL || g5_is_cert_find_excluded($mb_id)) {
        if ($mb_id !== '') g5_clear_cert_find();
        return '';
    }
    return $mb_id;
}

// 비밀번호 재설정 폼에 넣을 1회용 토큰을 발급한다. 회원 ID와 발급 시각을 세션에 함께 저장한다.
function g5_get_password_reset_token($mb_id)
{
    $token = bin2hex(get_random_token_string(32));
    set_session('ss_password_reset_token', array('token' => $token, 'mb_id' => (string)$mb_id, 'time' => G5_SERVER_TIME));
    return $token;
}

// 제출된 재설정 토큰을 검증한다. 결과와 관계없이 토큰은 한 번 쓰면 폐기한다.
function g5_check_password_reset_token($mb_id, $token)
{
    $saved = get_session('ss_password_reset_token');
    set_session('ss_password_reset_token', '');
    if (!is_array($saved) || !isset($saved['token'], $saved['mb_id'], $saved['time'])) return false;
    if (!is_string($token) || $token === '' || !is_string($saved['token']) || $saved['token'] === '') return false;
    if ((string)$mb_id === '' || $saved['mb_id'] !== (string)$mb_id) return false;
    if (abs(G5_SERVER_TIME - (int)$saved['time']) > G5_CERT_FIND_TTL) return false;
    return slow_equals($saved['token'], $token);
}

// 화면에서 발급해 같은 회원의 처리 요청에서 한 번만 쓰는 용도별 토큰.
// $bind에 회원 ID 등 대상 값을 묶어 다른 대상의 요청에 쓰지 못하게 한다. (KVE-2026-3201, KVE-2026-3202, KVE-2026-3203)
function g5_get_form_token($name, $bind)
{
    $token = get_random_token_string(32);
    set_session('ss_form_token_'.$name, array('token' => $token, 'bind' => (string)$bind, 'time' => G5_SERVER_TIME));
    return $token;
}

// 제출된 용도별 토큰을 검증한다. 결과와 관계없이 한 번 쓰면 폐기한다.
function g5_check_form_token($name, $bind, $token, $ttl = 1800)
{
    $key = 'ss_form_token_'.$name;
    $saved = get_session($key);
    set_session($key, '');
    if (!is_array($saved) || !isset($saved['token'], $saved['bind'], $saved['time'])) return false;
    if (!is_string($token) || $token === '' || !is_string($saved['token']) || $saved['token'] === '') return false;
    if ((string)$bind === '' || $saved['bind'] !== (string)$bind) return false;
    if (abs(G5_SERVER_TIME - (int)$saved['time']) > $ttl) return false;
    return slow_equals($saved['token'], $token);
}

// 용도별 토큰을 폐기하지 않고 미리 확인한다. 입력값 검증 실패로 폼에 되돌아가도 같은 토큰으로
// 다시 제출할 수 있게 하고, 실제 변경 직전에 g5_check_form_token()으로 소모한다. (KVE-2026-3252)
function g5_peek_form_token($name, $bind, $token, $ttl = 1800)
{
    $saved = get_session('ss_form_token_'.$name);
    if (!is_array($saved) || !isset($saved['token'], $saved['bind'], $saved['time'])) return false;
    if (!is_string($token) || $token === '' || !is_string($saved['token']) || $saved['token'] === '') return false;
    if ((string)$bind === '' || $saved['bind'] !== (string)$bind) return false;
    if (abs(G5_SERVER_TIME - (int)$saved['time']) > $ttl) return false;
    return slow_equals($saved['token'], $token);
}

// 회원정보 수정 화면에서 현재 비밀번호(소셜 회원은 소셜 재인증)를 확인한 회원과 시각을 남긴다. (KVE-2026-3252)
function g5_set_member_reconfirm($mb_id)
{
    set_session('ss_member_reconfirm', array('mb_id' => (string)$mb_id, 'time' => G5_SERVER_TIME));
}

// 같은 회원이 $ttl초 안에 재확인을 통과했는지 확인한다. 비밀번호·이메일 변경에 쓴다. (KVE-2026-3252)
function g5_check_member_reconfirm($mb_id, $ttl = 600)
{
    $saved = get_session('ss_member_reconfirm');
    if (!is_array($saved) || !isset($saved['mb_id'], $saved['time'])) return false;
    if ((string)$mb_id === '' || $saved['mb_id'] !== (string)$mb_id) return false;
    $age = G5_SERVER_TIME - (int)$saved['time'];
    return $age >= 0 && $age <= $ttl;
}

// MySQL 이름 잠금(GET_LOCK). MySQL 5.7 미만은 연결당 잠금을 하나만 유지하므로,
// 다른 잠금을 얻는 함수(insert_point 등)를 부르기 전에 풀어야 한다.
function g5_get_named_lock($name, $timeout = 5)
{
    $name = sql_escape_string(substr((string)$name, 0, 64));
    $row = sql_fetch(" select get_lock('{$name}', ".(int)$timeout.") as got_lock ");
    return !empty($row['got_lock']);
}

function g5_release_named_lock($name)
{
    $name = sql_escape_string(substr((string)$name, 0, 64));
    sql_query(" do release_lock('{$name}') ", false);
}

/**
 * 이메일 미인증 회원의 메일주소 변경 페이지 접근 토큰을 생성한다.
 *
 * HMAC-SHA256 + 서버 시크릿(G5_TOKEN_ENCRYPTION_KEY)
 * @param string $mb_id
 * @param string $mb_datetime
 * @return string 64자 hex
 */
function get_email_cert_key($mb_id, $mb_datetime)
{
    $key = (defined('G5_TOKEN_ENCRYPTION_KEY') && G5_TOKEN_ENCRYPTION_KEY)
         ? G5_TOKEN_ENCRYPTION_KEY
         : (defined('G5_TABLE_PREFIX') ? G5_TABLE_PREFIX : '');

    $payload = 'email_cert|' . $mb_id . '|' . $mb_datetime;

    return hash_hmac('sha256', $payload, $key);
}

// 보안 메일은 요청 헤더가 아닌 운영자가 지정한 공개 URL만 사용한다.
function g5_security_mail_base_url($domain = null)
{
    if ($domain === null) {
        $domain = defined('G5_DOMAIN') ? G5_DOMAIN : '';
    }
    if (!is_string($domain) || $domain === '' || preg_match('/[\x00-\x20\x7f\\\\<>"\']/', $domain)) {
        return false;
    }
    $parts = @parse_url($domain);
    if (!$parts || empty($parts['scheme']) || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['query']) || isset($parts['fragment'])) {
        return false;
    }
    // 호스트에는 포트 구분용 IPv6 대괄호 외의 URL 구문을 허용하지 않는다.
    $host = $parts['host'];
    if ($host[0] === '[') {
        if (substr($host, -1) !== ']' || !filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) return false;
    } elseif (!preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9.])?$/i', $host)) {
        return false;
    }
    if ($host[0] !== '[') {
        if (strlen($host) > 254) return false;
        $hostname = substr($host, -1) === '.' ? substr($host, 0, -1) : $host;
        foreach (explode('.', $hostname) as $label) {
            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $label)) return false;
        }
    }
    if (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535)) return false;
    if (isset($parts['path']) && (preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f|2f|5c)/i', $parts['path'])
        || preg_match('~(?:^|/)(?:\.|%2e){1,2}(?:/|$)~i', $parts['path']))) return false;

    return rtrim($domain, '/');
}

function g5_require_security_mail_url()
{
    $url = g5_security_mail_base_url();
    if ($url === false) {
        error_log('[g5 security mail] Valid G5_DOMAIN is required.');
        alert('메일 인증을 위한 사이트 주소가 설정되지 않았습니다. 사이트 관리자에게 문의해 주십시오.');
    }
    return $url;
}

// 발급 시각을 포함한 메일 인증용 일회용 토큰을 생성한다.
function get_email_certify_token()
{
    return get_random_token_string(16) . '.' . G5_SERVER_TIME;
}

// 기존 형식 또는 폐기된 토큰은 회원가입 시각을 기준으로 한다.
function get_email_certify_issued_at($stored_token, $mb_datetime)
{
    if (preg_match('/\.([0-9]{10})$/', $stored_token, $matches)) {
        return (int) $matches[1];
    }

    return strtotime($mb_datetime);
}

/**
 * 메일 인증 토큰의 일치 여부와 유효시간을 확인한다.
 *
 * 발급 시각이 없는 기존 토큰은 회원가입 시각을 기준으로 만료 여부를 확인한다.
 *
 * @param string $token
 * @param string $stored_token
 * @param string $mb_datetime
 * @param int $valid_minutes
 * @param int|null $now
 * @return bool
 */
function is_valid_email_certify_token($token, $stored_token, $mb_datetime, $valid_minutes, $now = null)
{
    if (!$token || !$stored_token || !slow_equals((string) $stored_token, (string) $token)) {
        return false;
    }

    $valid_minutes = (int) $valid_minutes;
    if ($valid_minutes < 1) {
        return true;
    }

    $issued_at = get_email_certify_issued_at($stored_token, $mb_datetime);

    if (!$issued_at) {
        return false;
    }

    $now = $now === null ? G5_SERVER_TIME : (int) $now;

    return $issued_at + ($valid_minutes * 60) >= $now;
}

// 인증 완료·탈퇴·삭제 회원과 만료시간을 사용하지 않는 사이트는 제외한다.
function is_expired_email_certify_member($mb, $now = null)
{
    global $config;

    $valid_minutes = isset($config['cf_email_certify_minutes']) ? (int) $config['cf_email_certify_minutes'] : 60;
    if (!$config['cf_use_email_certify'] || $valid_minutes < 1 || empty($mb['mb_id'])
        || $mb['mb_id'] === $config['cf_admin'] || !empty($mb['mb_leave_date'])
        || preg_match('/[1-9]/', $mb['mb_email_certify'])
        || preg_match('#^[0-9]{8}.*삭제함#', $mb['mb_memo'])) {
        return false;
    }

    $issued_at = get_email_certify_issued_at($mb['mb_email_certify2'], $mb['mb_datetime']);
    $now = $now === null ? G5_SERVER_TIME : (int) $now;

    return $issued_at > 0 && $issued_at + ($valid_minutes * 60) < $now;
}

/**
 * CSRF 방지용 Origin/Referer 검증 (OWASP 권장 패턴).
 *
 * 브라우저가 자동으로 보내는 Origin 헤더를 우선 확인하고, 없으면 Referer를 사용해
 * 요청이 현재 사이트에서 발생했는지 검증한다. 크로스 오리진에서 유입된 요청은
 * 두 헤더 모두 공격자가 제어할 수 없으므로 위조가 불가능하다.
 *
 * 폼 파일(스킨) 수정 없이 처리 파일에만 호출을 추가하면 되므로 적용 범위가 넓고
 * 커스텀 테마 호환성에 영향이 없다.
 *
 * 특수 환경(프록시 등)에서 헤더가 유실되는 경우 G5_DISABLE_ORIGIN_CHECK 상수로
 * 비활성화할 수 있다.
 *
 * @param string $redirect_url 검증 실패 시 리다이렉트할 URL (기본: G5_URL)
 * @return bool
 */
function check_request_origin($redirect_url = '')
{
    // 환경에 따라 opt-out 가능
    if (defined('G5_DISABLE_ORIGIN_CHECK') && G5_DISABLE_ORIGIN_CHECK) {
        return true;
    }

    // GET 요청은 검증하지 않음 (CSRF는 상태 변경 요청에만 의미 있음)
    $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
    if ($method === 'GET' || $method === 'HEAD') {
        return true;
    }

    if (!$redirect_url) {
        $redirect_url = defined('G5_URL') ? G5_URL : '/';
    }

    // Origin 우선, 없으면 Referer 사용
    $origin  = isset($_SERVER['HTTP_ORIGIN'])  ? trim($_SERVER['HTTP_ORIGIN'])  : '';
    $referer = isset($_SERVER['HTTP_REFERER']) ? trim($_SERVER['HTTP_REFERER']) : '';
    $source  = $origin !== '' ? $origin : $referer;

    if ($source === '') {
        alert('올바른 경로로 접근해 주십시오.', $redirect_url);
    }

    $source_host = @parse_url($source, PHP_URL_HOST);
    if (!$source_host) {
        alert('올바른 경로로 접근해 주십시오.', $redirect_url);
    }

    // config.php의 G5_URL에서 호스트 추출 (HTTP_HOST보다 신뢰할 수 있음)
    $server_host = defined('G5_URL') ? @parse_url(G5_URL, PHP_URL_HOST) : '';
    if (!$server_host) {
        $server_host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
        $colon = strpos($server_host, ':');
        if ($colon !== false) {
            $server_host = substr($server_host, 0, $colon);
        }
    }

    // www. 접두사 제거하여 비교 (www.example.com == example.com)
    $source_host = preg_replace('/^www\./i', '', $source_host);
    $server_host = preg_replace('/^www\./i', '', $server_host);

    if (!$server_host || strcasecmp($source_host, $server_host) !== 0) {
        alert('올바른 경로로 접근해 주십시오.', $redirect_url);
    }

    return true;
}

/**
 * 브라우저 검증을 위한 세션 반환 및 재생성
 * @param array $member 로그인 된 회원의 정보. 가입일시(mb_datetime)를 반드시 포함해야 한다.
 * @param bool $regenerate true 이면 재생성
 * @return string
 */
function ss_mb_key($member, $regenerate = false)
{
    $client_key = ($regenerate) ? null : get_cookie('mb_client_key');

    if (!$client_key) {
        $client_key = get_random_token_string(16);
        set_cookie('mb_client_key', $client_key, G5_SERVER_TIME * -1);
    }

    $mb_key = md5($member['mb_datetime'] . $client_key) . run_replace('ss_mb_key_user_agent', md5($_SERVER['HTTP_USER_AGENT']));

    return $mb_key;
}

/**
 * 회원의 클라이언트 검증
 * @param array $member 로그인 된 회원의 정보. 가입일시(mb_datetime)를 반드시 포함해야 한다.
 * @return bool
 */
function verify_mb_key($member)
{
    $mb_key = ss_mb_key($member);
    $verified = get_session('ss_mb_key') === $mb_key;

    if (!$verified) {
        ss_mb_key($member, true);
    }

    return $verified;
}

/**
 * 회원의 클라이언트 검증 키 생성
 * 클라이언트 키를 다시 생성하여 생성된 키는 `ss_mb_key` 세션에 저장됨
 * @param array $member 로그인 된 회원의 정보. 가입일시(mb_datetime)를 반드시 포함해야 한다.
 */
function generate_mb_key($member)
{
    $mb_key = ss_mb_key($member, true);
    set_session('ss_mb_key', $mb_key);
}

// 문자열에 utf8 문자가 들어 있는지 검사하는 함수
// 코드 : http://in2.php.net/manual/en/function.mb-check-encoding.php#95289
function is_utf8($str)
{
    $len = strlen($str);
    for($i = 0; $i < $len; $i++) {
        $c = ord($str[$i]);
        if ($c > 128) {
            if (($c > 247)) return false;
            elseif ($c > 239) $bytes = 4;
            elseif ($c > 223) $bytes = 3;
            elseif ($c > 191) $bytes = 2;
            else return false;
            if (($i + $bytes) > $len) return false;
            while ($bytes > 1) {
                $i++;
                $b = ord($str[$i]);
                if ($b < 128 || $b > 191) return false;
                $bytes--;
            }
        }
    }
    return true;
}


// UTF-8 문자열 자르기
// 출처 : https://www.google.co.kr/search?q=utf8_strcut&aq=f&oq=utf8_strcut&aqs=chrome.0.57j0l3.826j0&sourceid=chrome&ie=UTF-8
function utf8_strcut( $str, $size, $suffix='...' )
{
    if( function_exists('mb_strlen') && function_exists('mb_substr') ){
        
        if(mb_strlen($str)<=$size) {
            return $str;
        } else {
            $str = mb_substr($str, 0, $size, 'utf-8');
            $str .= $suffix;
        }

    } else {
        $substr = substr( $str, 0, $size * 2 );
        $multi_size = preg_match_all( '/[\x80-\xff]/', $substr, $multi_chars );

        if ( $multi_size > 0 )
            $size = $size + intval( $multi_size / 3 ) - 1;

        if ( strlen( $str ) > $size ) {
            $str = substr( $str, 0, $size );
            $str = preg_replace( '/(([\x80-\xff]{3})*?)([\x80-\xff]{0,2})$/', '$1', $str );
            $str .= $suffix;
        }
    }

    return $str;
}


/*
-----------------------------------------------------------
    Charset 을 변환하는 함수
-----------------------------------------------------------
iconv 함수가 있으면 iconv 로 변환하고
없으면 mb_convert_encoding 함수를 사용한다.
둘다 없으면 사용할 수 없다.
*/
function convert_charset($from_charset, $to_charset, $str)
{

    if( function_exists('iconv') )
        return iconv($from_charset, $to_charset, $str);
    elseif( function_exists('mb_convert_encoding') )
        return mb_convert_encoding($str, $to_charset, $from_charset);
    else
        die("Not found 'iconv' or 'mbstring' library in server.");
}


// mysqli_real_escape_string 의 alias 기능을 한다.
function sql_real_escape_string($str, $link=null)
{
    global $g5;

    if(!$link)
        $link = $g5['connect_db'];
    
    return mysqli_real_escape_string($link, $str);
}

function escape_trim($field)
{
    $str = call_user_func(G5_ESCAPE_FUNCTION, $field);
    return $str;
}


// $_POST 형식에서 checkbox 엘리먼트의 checked 속성에서 checked 가 되어 넘어 왔는지를 검사
function is_checked($field)
{
    return !empty($_POST[$field]);
}


function abs_ip2long($ip='')
{
    $ip = $ip ? $ip : $_SERVER['REMOTE_ADDR'];
    return abs(ip2long($ip));
}


function get_selected($field, $value)
{
    if( is_int($value) ){
        return ((int) $field===$value) ? ' selected="selected"' : '';
    }

    return ($field===$value) ? ' selected="selected"' : '';
}


function get_checked($field, $value)
{
    if( is_int($value) ){
        return ((int) $field===$value) ? ' checked="checked"' : '';
    }

    return ($field===$value) ? ' checked="checked"' : '';
}


function is_mobile()
{
    if (isset($_SERVER['HTTP_USER_AGENT']))
        return  preg_match('/'.G5_MOBILE_AGENT.'/i', $_SERVER['HTTP_USER_AGENT']);
    else
        return '';
}


/*******************************************************************************
    유일한 키를 얻는다.

    결과 :

        년월일시분초00 ~ 년월일시분초99
        년(4) 월(2) 일(2) 시(2) 분(2) 초(2) 100분의1초(2)
        총 16자리이며 년도는 2자리로 끊어서 사용해도 됩니다.
        예) 2008062611570199 또는 08062611570199 (2100년까지만 유일키)

    사용하는 곳 :
    1. 게시판 글쓰기시 미리 유일키를 얻어 파일 업로드 필드에 넣는다.
    2. 주문번호 생성시에 사용한다.
    3. 기타 유일키가 필요한 곳에서 사용한다.
*******************************************************************************/
// 기존의 get_unique_id() 함수를 사용하지 않고 get_uniqid() 를 사용한다.
function get_uniqid()
{
    global $g5;

    if ($get_uniqid_key = run_replace('get_uniqid_key', '')) {
        return $get_uniqid_key;
    }
    
    sql_query(" LOCK TABLE {$g5['uniqid_table']} WRITE ");
    while (1) {
        // 년월일시분초에 100분의 1초 두자리를 추가함 (1/100 초 앞에 자리가 모자르면 0으로 채움)
        $key = date('YmdHis', time()) . str_pad((int)((float)microtime()*100), 2, "0", STR_PAD_LEFT);

        $result = sql_query(" insert into {$g5['uniqid_table']} set uq_id = '$key', uq_ip = '{$_SERVER['REMOTE_ADDR']}' ", false);
        if ($result) break; // 쿼리가 정상이면 빠진다.

        // insert 하지 못했으면 일정시간 쉰다음 다시 유일키를 만든다.
        usleep(10000); // 100분의 1초를 쉰다
    }
    sql_query(" UNLOCK TABLES ");

    return $key;
}


// CHARSET 변경 : euc-kr -> utf-8
function iconv_utf8($str)
{
    return iconv('euc-kr', 'utf-8', $str);
}


// CHARSET 변경 : utf-8 -> euc-kr
function iconv_euckr($str)
{
    return iconv('utf-8', 'euc-kr', $str);
}


// PC 또는 모바일 사용인지를 검사
function check_device($device)
{
    global $is_admin;

    if ($is_admin) return;

    if ($device=='pc' && G5_IS_MOBILE) {
        alert('PC 전용 게시판입니다.', G5_URL);
    } else if ($device=='mobile' && !G5_IS_MOBILE) {
        alert('모바일 전용 게시판입니다.', G5_URL);
    }
}


/**
 * 게시판 최신글 캐시 파일 삭제
 * @param string $bo_table 게시판 ID
 */
function delete_cache_latest($bo_table)
{
    if (!preg_match("/^([A-Za-z0-9_]{1,20})$/", $bo_table)) {
        return;
    }

    run_event('delete_cache_latest', $bo_table);

    g5_delete_cache_by_prefix('latest-' . $bo_table . '-');
}

// 게시판 첨부파일 썸네일 삭제
function delete_board_thumbnail($bo_table, $file)
{
    if(!$bo_table || !$file)
        return;

    $fn = preg_replace("/\.[^\.]+$/i", "", basename($file));
    $files = glob(G5_DATA_PATH.'/file/'.$bo_table.'/thumb-'.$fn.'*');
    if (is_array($files)) {
        foreach ($files as $filename)
            unlink($filename);
    }
}

// 에디터 이미지 얻기
function get_editor_image($contents, $view=true)
{
    if(!$contents)
        return false;

    // $contents 중 img 태그 추출
    if ($view)
        $pattern = "/<img([^>]*)>/iS";
    else
        $pattern = "/<img[^>]*src=[\'\"]?([^>\'\"]+[^>\'\"]+)[\'\"]?[^>]*>/i";
    preg_match_all($pattern, $contents, $matchs);

    return $matchs;
}

// 에디터 썸네일 삭제
function delete_editor_thumbnail($contents)
{
    if(!$contents)
        return;
    
    run_event('delete_editor_thumbnail_before', $contents);

    // $contents 중 img 태그 추출
    $matchs = get_editor_image($contents, false);

    if(!$matchs)
        return;

    $matchs_cnt = count($matchs[1]);
    for($i=0; $i<$matchs_cnt; $i++) {
        // 이미지 path 구함
        $imgurl = @parse_url($matchs[1][$i]);
        if(empty($imgurl['path'])) continue;

        // 하위 폴더에 설치한 경우 썸네일 생성(get_view_thumbnail)과 같은 방식으로 설치 폴더 경로를 제외
        $data_path = $imgurl['path'];
        if(strpos($data_path, '/'.G5_DATA_DIR.'/') != 0)
            $data_path = preg_replace('/^\/.*\/'.G5_DATA_DIR.'/', '/'.G5_DATA_DIR, $data_path);

        $srcfile = G5_PATH.$data_path;
        if(!preg_match('/(\.jpe?g|\.gif|\.png|\.webp)$/i', $srcfile)) continue;
        $filename = preg_replace("/\.[^\.]+$/i", "", basename($srcfile));
        $filepath = dirname($srcfile);
        $thumb_prefix = $filepath.'/thumb-'.$filename.'_';

        // 본문에 입력된 경로이므로 glob 특수문자를 일반 문자로 처리하고, 이 이미지의 썸네일(thumb-파일명_가로x세로.확장자)만 삭제
        $files = glob(preg_replace('/[*?\[]/', '[$0]', $thumb_prefix).'*');
        if (is_array($files)) {
            foreach($files as $file) {
                if(preg_match('/^[\d.]*x[\d.]*\.(jpe?g|gif|png|webp)$/i', substr($file, strlen($thumb_prefix))))
                    unlink($file);
            }
        }
    }

    run_event('delete_editor_thumbnail_after', $contents, $matchs);
}

// 1:1문의 첨부파일 썸네일 삭제
function delete_qa_thumbnail($file)
{
    if(!$file)
        return;

    $fn = preg_replace("/\.[^\.]+$/i", "", basename($file));
    $files = glob(G5_DATA_PATH.'/qa/thumb-'.$fn.'*');
    if (is_array($files)) {
        foreach ($files as $filename)
            unlink($filename);
    }
}

// 스킨 style sheet 파일 얻기
function get_skin_stylesheet($skin_path, $dir='')
{
    if(!$skin_path)
        return "";

    $str = "";
    $files = array();

    if($dir)
        $skin_path .= '/'.$dir;

    $skin_url = G5_URL.str_replace("\\", "/", str_replace(G5_PATH, "", $skin_path));

    if(is_dir($skin_path)) {
        if($dh = opendir($skin_path)) {
            while(($file = readdir($dh)) !== false) {
                if($file == "." || $file == "..")
                    continue;

                if(is_dir($skin_path.'/'.$file))
                    continue;

                if(preg_match("/\.(css)$/i", $file))
                    $files[] = $file;
            }
            closedir($dh);
        }
    }

    if(!empty($files)) {
        sort($files);

        foreach($files as $file) {
            $str .= '<link rel="stylesheet" href="'.$skin_url.'/'.$file.'?='.date("md").'">'."\n";
        }
    }

    return $str;

    /*
    // glob 를 이용한 코드
    if (!$skin_path) return '';
    $skin_path .= $dir ? '/'.$dir : '';

    $str = '';
    $skin_url = G5_URL.str_replace('\\', '/', str_replace(G5_PATH, '', $skin_path));

    foreach (glob($skin_path.'/*.css') as $filepath) {
        $file = str_replace($skin_path, '', $filepath);
        $str .= '<link rel="stylesheet" href="'.$skin_url.'/'.$file.'?='.date('md').'">'."\n";
    }
    return $str;
    */
}

// 스킨 javascript 파일 얻기
function get_skin_javascript($skin_path, $dir='')
{
    if(!$skin_path)
        return "";

    $str = "";
    $files = array();

    if($dir)
        $skin_path .= '/'.$dir;

    $skin_url = G5_URL.str_replace("\\", "/", str_replace(G5_PATH, "", $skin_path));

    if(is_dir($skin_path)) {
        if($dh = opendir($skin_path)) {
            while(($file = readdir($dh)) !== false) {
                if($file == "." || $file == "..")
                    continue;

                if(is_dir($skin_path.'/'.$file))
                    continue;

                if(preg_match("/\.(js)$/i", $file))
                    $files[] = $file;
            }
            closedir($dh);
        }
    }

    if(!empty($files)) {
        sort($files);

        foreach($files as $file) {
            $str .= '<script src="'.$skin_url.'/'.$file.'"></script>'."\n";
        }
    }

    return $str;
}

if (!function_exists('get_called_class')) {
    function get_called_class() {
        $bt = debug_backtrace();
        $lines = file($bt[1]['file']);
        preg_match(
            '/([a-zA-Z0-9\_]+)::'.$bt[1]['function'].'/',
            $lines[$bt[1]['line']-1],
            $matches
        );
        return $matches[1];
    }
}

function get_html_process_cls() {
    return html_process::getInstance();
}

// HTML 마지막 처리
function html_end()
{
    return get_html_process_cls()->run();
}

function add_stylesheet($stylesheet, $order=0)
{
    if(trim($stylesheet))
        get_html_process_cls()->merge_stylesheet($stylesheet, $order);
}

function add_javascript($javascript, $order=0)
{
    if(trim($javascript))
        get_html_process_cls()->merge_javascript($javascript, $order);
}

// 로컬 정적 자산 URL에 파일 수정시간을 버전으로 추가
function get_versioned_asset_url($url)
{
    if (!is_string($url) || $url === '' || !defined('G5_PATH') || G5_PATH === '') {
        return $url;
    }

    $asset_url = preg_replace('/[?#].*$/', '', $url);
    $g5_url = defined('G5_URL') ? rtrim(G5_URL, '/') : '';
    $relative_path = '';

    if ($g5_url !== '' && strpos($asset_url, $g5_url.'/') === 0) {
        $relative_path = substr($asset_url, strlen($g5_url) + 1);
    } else {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $asset_url) || strpos($asset_url, '//') === 0 || substr($asset_url, 0, 1) !== '/') {
            return $url;
        }

        $g5_url_path = $g5_url !== '' ? parse_url($g5_url, PHP_URL_PATH) : '';
        $g5_url_path = rtrim((string) $g5_url_path, '/');

        if ($g5_url_path !== '') {
            if (strpos($asset_url, $g5_url_path.'/') !== 0) {
                return $url;
            }

            $relative_path = substr($asset_url, strlen($g5_url_path) + 1);
        } else {
            $relative_path = ltrim($asset_url, '/');
        }
    }

    $relative_path = str_replace('\\', '/', rawurldecode($relative_path));
    if ($relative_path === '' || strpos($relative_path, "\0") !== false) {
        return $url;
    }

    $root_path = @realpath(G5_PATH);
    $file_path = @realpath(G5_PATH.'/'.$relative_path);
    if ($root_path === false || $file_path === false || !is_file($file_path)) {
        return $url;
    }

    $root_path = rtrim(str_replace('\\', '/', $root_path), '/');
    $file_path = str_replace('\\', '/', $file_path);
    if (strpos($file_path, $root_path.'/') !== 0) {
        return $url;
    }

    $filetime = @filemtime($file_path);
    if ($filetime === false) {
        return $url;
    }

    $fragment = '';
    $fragment_pos = strpos($url, '#');
    if ($fragment_pos !== false) {
        $fragment = substr($url, $fragment_pos);
        $url = substr($url, 0, $fragment_pos);
    }

    if (preg_match('/([?&](?:amp;)?)ver=[^&#]*/i', $url)) {
        $url = preg_replace('/([?&](?:amp;)?)ver=[^&#]*/i', '${1}ver='.$filetime, $url, 1);
    } else {
        $url .= (strpos($url, '?') === false ? '?' : '&').'ver='.$filetime;
    }

    return $url.$fragment;
}

function _callback_version_asset_url($matches)
{
    return $matches[1].get_versioned_asset_url($matches[2]).$matches[3];
}

function add_filetime_version_to_html($html)
{
    return preg_replace_callback(
        '~(<(?:script|link)\b[^>]*\b(?:src|href)\s*=\s*[\'"])([^\'"]+?\.(?:js|css)(?:[?#][^\'"]*)?)([\'"])~i',
        '_callback_version_asset_url',
        $html
    );
}

class html_process {
    protected static $id = '0';
    private static $instances = array();
    protected static $is_end = '0';
    protected static $css = array();
    protected static $js  = array();

    public static function getInstance($id = '0')
    {
        self::$id = $id;
        if (isset(self::$instances[self::$id])) {
            return self::$instances[self::$id];
        }
        return self::$instances[self::$id] = new self;
    }

    public static function merge_stylesheet($stylesheet, $order)
    {
        $links = self::$css;
        $is_merge = true;

        foreach($links as $link) {
            if($link[1] == $stylesheet) {
                $is_merge = false;
                break;
            }
        }

        if($is_merge)
            self::$css[] = array($order, $stylesheet);
    }

    public static function merge_javascript($javascript, $order)
    {
        $scripts = self::$js;
        $is_merge = true;

        foreach($scripts as $script) {
            if($script[1] == $javascript) {
                $is_merge = false;
                break;
            }
        }

        if($is_merge)
            self::$js[] = array($order, $javascript);
    }

    public static function run()
    {
        global $config, $g5, $member;

        if (self::$is_end) return;  // 여러번 호출해도 한번만 실행되게 합니다.

        self::$is_end = 1;

        // 현재접속자 처리
        // 접속자 수 집계만 하며 위치(lo_location)와 주소(lo_url)는 기록하지 않는다. (KVE-2026-3200)
        // 테마의 head.sub.php가 값을 채워도 저장하지 않도록 여기서 비운다.
        $g5['lo_location'] = '';
        $g5['lo_url'] = '';
        $tmp_sql = " select count(*) as cnt from {$g5['login_table']} where lo_ip = '{$_SERVER['REMOTE_ADDR']}' ";
        $tmp_row = sql_fetch($tmp_sql);
        if (!isset($member['mb_id'])) {
            $member['mb_id'] = '';
        }
        
        if (!empty($tmp_row['cnt'])) {
            $tmp_sql = " update {$g5['login_table']} set mb_id = '{$member['mb_id']}', lo_datetime = '".G5_TIME_YMDHIS."', lo_location = '{$g5['lo_location']}', lo_url = '{$g5['lo_url']}' where lo_ip = '{$_SERVER['REMOTE_ADDR']}' ";
            sql_query($tmp_sql, FALSE);
        } else {
            $tmp_sql = " insert into {$g5['login_table']} ( lo_ip, mb_id, lo_datetime, lo_location, lo_url ) values ( '{$_SERVER['REMOTE_ADDR']}', '{$member['mb_id']}', '".G5_TIME_YMDHIS."', '{$g5['lo_location']}',  '{$g5['lo_url']}' ) ";
            sql_query($tmp_sql, FALSE);

            // 시간이 지난 접속은 삭제한다
            sql_query(" delete from {$g5['login_table']} where lo_datetime < '".date("Y-m-d H:i:s", G5_SERVER_TIME - (60 * $config['cf_login_minutes']))."' ");

            // 부담(overhead)이 있다면 테이블 최적화
            //$row = sql_fetch(" SHOW TABLE STATUS FROM `$mysql_db` LIKE '$g5['login_table']' ");
            //if ($row['Data_free'] > 0) sql_query(" OPTIMIZE TABLE $g5['login_table'] ");
        }

        $buffer = ob_get_contents();
        ob_end_clean();

        $stylesheet = '';
        $links = self::$css;

        if(!empty($links)) {
            foreach ($links as $key => $row) {
                $order[$key] = $row[0];
                $index[$key] = $key;
                $style[$key] = $row[1];
            }

            array_multisort($order, SORT_ASC, $index, SORT_ASC, $links);
            
            $links = run_replace('html_process_css_files', $links);

            foreach($links as $link) {
                if(!trim($link[1]))
                    continue;

                $link[1] = add_filetime_version_to_html($link[1]);

                $stylesheet .= PHP_EOL.$link[1];
            }
        }

        $javascript = '';
        $scripts = self::$js;
        $php_eol = '';

        unset($order);
        unset($index);

        if(!empty($scripts)) {
            foreach ($scripts as $key => $row) {
                $order[$key] = $row[0];
                $index[$key] = $key;
                $script[$key] = $row[1];
            }

            array_multisort($order, SORT_ASC, $index, SORT_ASC, $scripts);
            
            $scripts = run_replace('html_process_script_files', $scripts);

            foreach($scripts as $js) {
                if(!trim($js[1]))
                    continue;

                $js[1] = add_filetime_version_to_html($js[1]);

                $javascript .= $php_eol.$js[1];
                $php_eol = PHP_EOL;
            }
        }

        /*
        </title>
        <link rel="stylesheet" href="default.css">
        밑으로 스킨의 스타일시트가 위치하도록 하게 한다.
        */
        $title_find_pattern = '#(</title>[^<]*<link[^>]+>)#';
        if (preg_match($title_find_pattern, $buffer)) {
            $buffer = preg_replace($title_find_pattern, "$1$stylesheet", $buffer);
        } else {    // 패턴이 없다면 자바스크립트 코드 위에 위치하게 합니다.
            $javascript = $stylesheet. PHP_EOL. $javascript;
        }

        /*
        </head>
        <body>
        전에 스킨의 자바스크립트가 위치하도록 하게 한다.
        */
        $nl = '';
        if($javascript)
            $nl = "\n";
        $buffer = preg_replace('#(</head>[^<]*<body[^>]*>)#', "$javascript{$nl}$1", $buffer);
        
        $meta_tag = run_replace('html_process_add_meta', '');
        
        if( $meta_tag ){
            /*
            </title>content<body>
            전에 메타태그가 위치 하도록 하게 한다.
            */
            $nl = "\n";
            $buffer = preg_replace('#(<title[^>]*>.*?</title>)#', "$meta_tag{$nl}$1", $buffer);
        }

        $buffer = run_replace('html_process_buffer', $buffer);

        return $buffer;
    }
}

// 휴대폰번호의 숫자만 취한 후 중간에 하이픈(-)을 넣는다.
function hyphen_hp_number($hp)
{
    $hp = preg_replace("/[^0-9]/", "", $hp);
    return preg_replace("/([0-9]{3})([0-9]{3,4})([0-9]{4})$/", "\\1-\\2-\\3", $hp);
}


// 로그인 후 이동할 URL
function login_url($url='')
{
    if (!$url) $url = G5_URL;

    return urlencode(clean_xss_tags(urldecode($url)));
}


// $dir 을 포함하여 https 또는 http 주소를 반환한다.
function https_url($dir, $https=true)
{
    if ($https) {
        if (G5_HTTPS_DOMAIN) {
            $url = G5_HTTPS_DOMAIN.'/'.$dir;
        } else {
            $url = G5_URL.'/'.$dir;
        }
    } else {
        if (G5_DOMAIN) {
            $url = G5_DOMAIN.'/'.$dir;
        } else {
            $url = G5_URL.'/'.$dir;
        }
    }

    return $url;
}


// 게시판의 공지사항을 , 로 구분하여 업데이트 한다.
function board_notice($bo_notice, $wr_id, $insert=false)
{
    $notice_array = explode(",", trim($bo_notice));

    if($insert && in_array($wr_id, $notice_array))
        return $bo_notice;

    $notice_array = array_merge(array($wr_id), $notice_array);
    $notice_array = array_unique($notice_array);
    foreach ($notice_array as $key=>$value) {
        if (!trim($value))
            unset($notice_array[$key]);
    }
    if (!$insert) {
        foreach ($notice_array as $key=>$value) {
            if ((int)$value == (int)$wr_id)
                unset($notice_array[$key]);
        }
    }
    return implode(",", $notice_array);
}


// goo.gl 짧은주소 만들기
function googl_short_url($longUrl)
{
    global $config;
    
    // 구글 짧은 주소는 서비스가 종료 되었습니다.
    return function_exists('run_replace') ? run_replace('googl_short_url', $longUrl) : $longUrl;
}


// 임시 저장된 글 수
function autosave_count($mb_id)
{
    global $g5;

    if ($mb_id) {
        $row = sql_fetch(" select count(*) as cnt from {$g5['autosave_table']} where mb_id = '$mb_id' ");
        return (int)$row['cnt'];
    } else {
        return 0;
    }
}

// 본인확인내역 기록
function insert_cert_history($mb_id, $company, $method)
{
    global $g5;

    $sql = " insert into {$g5['cert_history_table']}
                set mb_id = '$mb_id',
                    cr_company = '$company',
                    cr_method = '$method',
                    cr_ip = '{$_SERVER['REMOTE_ADDR']}',
                    cr_date = '".G5_TIME_YMD."',
                    cr_time = '".G5_TIME_HIS."' ";
    sql_query($sql);
}

// 본인확인 변경내역 기록
function insert_member_cert_history($mb_id, $name, $hp, $birth, $type)
{
    global $g5;

    // 본인인증 내역 테이블 정보가 dbconfig에 없으면 소셜 테이블 정의
    if( !isset($g5['member_cert_history']) ){
        $g5['member_cert_history_table'] = G5_TABLE_PREFIX.'member_cert_history';
    }
    
    $sql = " insert into {$g5['member_cert_history_table']}
                set mb_id = '{$mb_id}',
                    ch_name = '{$name}',
                    ch_hp = '{$hp}',
                    ch_birth = '{$birth}',
                    ch_type = '{$type}',
                    ch_datetime = '".G5_TIME_YMD." ".G5_TIME_HIS."'";
    sql_query($sql);
}

// 인증시도회수 체크
function certify_count_check($mb_id, $type)
{
    global $g5, $config;

    if($config['cf_cert_use'] != 2)
        return;

    if($config['cf_cert_limit'] == 0)
        return;

    $sql = " select count(*) as cnt from {$g5['cert_history_table']} ";

    if($mb_id) {
        $sql .= " where mb_id = '$mb_id' ";
    } else {
        $sql .= " where cr_ip = '{$_SERVER['REMOTE_ADDR']}' ";
    }

    $sql .= " and cr_method = '".$type."' and cr_date = '".G5_TIME_YMD."' ";

    $row = sql_fetch($sql);

    switch($type) {
        case 'simple' :
            $cert = '간편인증';
            break;
        case 'hp':
            $cert = '휴대폰';
            break;
        case 'ipin':
            $cert = '아이핀';
            break;
        default:
            break;
    }

    if((int)$row['cnt'] >= (int)$config['cf_cert_limit'])
        alert_close('오늘 '.$cert.' 본인확인을 '.$row['cnt'].'회 이용하셔서 더 이상 이용할 수 없습니다.');
}

// 1:1문의 설정로드
function get_qa_config($fld='*', $is_cache=false)
{
    global $g5;

    static $cache = array();

    if( $is_cache && !empty($cache) ){
        return $cache;
    }

    $sql = " select * from {$g5['qa_config_table']} ";
    $cache = run_replace('get_qa_config', sql_fetch($sql));

    return $cache;
}

// get_sock 함수 대체
if (!function_exists("get_sock")) {
    function get_sock($url, $timeout=30)
    {
        // host 와 uri 를 분리
        //if (ereg("http://([a-zA-Z0-9_\-\.]+)([^<]*)", $url, $res))
        if (preg_match("/http:\/\/([a-zA-Z0-9_\-\.]+)([^<]*)/", $url, $res))
        {
            $host = $res[1];
            $get  = $res[2];
        }
        
        $header = '';

        // 80번 포트로 소캣접속 시도
        $fp = fsockopen ($host, 80, $errno, $errstr, $timeout);
        if (!$fp)
        {
            //die("$errstr ($errno)\n");

            echo "$errstr ($errno)\n";
            return null;
        }
        else
        {
            fputs($fp, "GET $get HTTP/1.0\r\n");
            fputs($fp, "Host: $host\r\n");
            fputs($fp, "\r\n");

            // header 와 content 를 분리한다.
            while (trim($buffer = fgets($fp,1024)) != "")
            {
                $header .= $buffer;
            }
            while (!feof($fp))
            {
                $buffer .= fgets($fp,1024);
            }
        }
        fclose($fp);

        // content 만 return 한다.
        return $buffer;
    }
}

// 인증, 결제 모듈 실행 체크
function module_exec_check($exe, $type)
{
    $error = '';
    $is_linux = false;
    if(strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN')
        $is_linux = true;

    // 모듈 파일 존재하는지 체크
    if(!is_file($exe)) {
        $error = $exe.' 파일이 존재하지 않습니다.';
    } else {
        // 실행권한 체크
        if(!is_executable($exe)) {
            if($is_linux)
                $error = $exe.'\n파일의 실행권한이 없습니다.\n\nchmod 755 '.basename($exe).' 과 같이 실행권한을 부여해 주십시오.';
            else
                $error = $exe.'\n파일의 실행권한이 없습니다.\n\n'.basename($exe).' 파일에 실행권한을 부여해 주십시오.';
        } else {
            // 바이너리 파일인지
            if($is_linux && !function_exists('exec')) {
                // 설정 화면을 종료하거나 이전 페이지로 이동시키지 않고 경고를 반환한다.
                $error = $type === 'pp_cli'
                    ? "서버에서 PHP exec 함수가 차단되어 NHN KCP 결제 모듈 (기본)을 사용할 수 없습니다.\n서버 관리자에게 exec 함수 허용을 요청하거나, 서비스 인증서와 개인키를 설정한 뒤 KCP REST API를 선택해 주세요."
                    : '서버에서 PHP exec 함수가 차단되어 인증 모듈을 사용할 수 없습니다. 서버 관리자에게 exec 함수 허용을 요청해 주세요.';
            } else if($is_linux) {
                $search = false;
                $isbinary = true;
                $executable = true;

                switch($type) {
                    case 'ct_cli':
                        exec($exe.' -h 2>&1', $out, $return_var);

                        if($return_var == 139) {
                            $isbinary = false;
                            break;
                        }

                        $out_cnt = count($out);
                        for($i=0; $i<$out_cnt; $i++) {
                            if(strpos($out[$i], 'KCP ENC') !== false) {
                                $search = true;
                                break;
                            }
                        }
                        break;
                    case 'pp_cli':
                        exec($exe.' -h 2>&1', $out, $return_var);

                        if($return_var == 139) {
                            $isbinary = false;
                            break;
                        }

                        $out_cnt = count($out);
                        for($i=0; $i<$out_cnt; $i++) {
                            if(strpos($out[$i], 'CLIENT') !== false) {
                                $search = true;
                                break;
                            }
                        }
                        break;
                }

                if(!$isbinary || !$search) {
                    $error = $exe.'\n파일을 바이너리 타입으로 다시 업로드하여 주십시오.';
                }
            }
        }
    }

    if($error) {
        $js_replace = array('\\' => '\\\\', '"' => '\\"', "'" => '\\u0027', '/' => '\\/', "\r" => '\\r', "\n" => '\\n', "\t" => '\\t', '<' => '\\u003C', '>' => '\\u003E', '&' => '\\u0026', "\xE2\x80\xA8" => '\\u2028', "\xE2\x80\xA9" => '\\u2029');
        $js_error = function_exists('get_js_safe_string') ? get_js_safe_string($error) : '"'.strtr((string)$error, $js_replace).'"';
        $error = '<script>alert('.$js_error.');</script>';
    }

    return $error;
}

// 주소출력
function print_address($addr1, $addr2, $addr3, $addr4)
{
    $address = get_text(trim($addr1));
    $addr2   = get_text(trim($addr2));
    $addr3   = get_text(trim($addr3));

    if($addr4 == 'N') {
        if($addr2)
            $address .= ' '.$addr2;
    } else {
        if($addr2)
            $address .= ', '.$addr2;
    }

    if($addr3)
        $address .= ' '.$addr3;

    return $address;
}

// input vars 체크
function check_input_vars()
{
    $max_input_vars = ini_get('max_input_vars');

    if($max_input_vars) {
        $post_vars = count($_POST, COUNT_RECURSIVE);
        $get_vars = count($_GET, COUNT_RECURSIVE);
        $cookie_vars = count($_COOKIE, COUNT_RECURSIVE);

        $input_vars = $post_vars + $get_vars + $cookie_vars;

        if($input_vars > $max_input_vars) {
            alert('폼에서 전송된 변수의 개수가 max_input_vars 값보다 큽니다.\\n전송된 값중 일부는 유실되어 DB에 기록될 수 있습니다.\\n\\n문제를 해결하기 위해서는 서버 php.ini의 max_input_vars 값을 변경하십시오.');
        }
    }
}

// HTML 특수문자 변환 htmlspecialchars
function htmlspecialchars2($str)
{
    $trans = array("\"" => "&#034;", "'" => "&#039;", "<"=>"&#060;", ">"=>"&#062;");
    $str = strtr($str, $trans);
    return $str;
}

// date 형식 변환
function conv_date_format($format, $date, $add='')
{
    if($add)
        $timestamp = strtotime($add, strtotime($date));
    else
        $timestamp = strtotime($date);

    return date($format, $timestamp);
}

// 검색어 특수문자 제거
function get_search_string($stx)
{
    $stx_pattern = array();
    $stx_pattern[] = '#\.*/+#';
    $stx_pattern[] = '#\\\*#';
    $stx_pattern[] = '#\.{2,}#';
    $stx_pattern[] = '#[/\'\"%=*\#\(\)\|\+\&\!\$~\{\}\[\]`;:\?\^\,]+#';

    $stx_replace = array();
    $stx_replace[] = '';
    $stx_replace[] = '';
    $stx_replace[] = '.';
    $stx_replace[] = '';

    $stx = preg_replace($stx_pattern, $stx_replace, $stx);

    return $stx;
}

// XSS 관련 태그 제거
function clean_xss_tags($str, $check_entities=0, $is_remove_tags=0, $cur_str_len=0, $is_trim_both=1)
{
    if( $is_trim_both ) {
        // tab('\t'), formfeed('\f'), vertical tab('\v'), newline('\n'), carriage return('\r') 를 제거한다.
        $str = preg_replace("#[\t\f\v\n\r]#", '', $str);
    }

    if( $is_remove_tags ){
        $str = strip_tags($str);
    }

    if( $cur_str_len ){
        $str = utf8_strcut($str, $cur_str_len, '');
    }

    $str_len = strlen($str);
    
    $i = 0;
    while($i <= $str_len){
        $result = preg_replace('#</*(?:applet|b(?:ase|gsound|link)|embed|frame(?:set)?|i(?:frame|layer)|l(?:ayer|ink)|meta|object|s(?:cript|tyle)|title|xml)[^>]*+>#i', '', $str);
        
        if( $check_entities ){
            $result = str_replace(array('&colon;', '&lpar;', '&rpar;', '&NewLine;', '&Tab;'), '', $result);
        }
        
        $result = preg_replace('#([^\p{L}]|^)(?:javascript|jar|applescript|vbscript|vbs|wscript|jscript|behavior|mocha|livescript|view-source)\s*:(?:.*?([/\\\;()\'">]|$))#ius',
                '$1$2', $result);

        // 따옴표 + 속성으로 강제 진입 차단 (예: "style=..., 'onerror=...)
        $result = preg_replace('/["\']\s*(?:on\w+|style)\s*=\s*/i', '', $result);
        
        if((string)$result === (string)$str) break;

        $str = $result;
        $i++;
    }

    return $str;
}

// XSS 어트리뷰트 태그 제거
function clean_xss_attributes($str)
{
    $xss_attributes_string = 'onAbort|onActivate|onAttribute|onAfterPrint|onAfterScriptExecute|onAfterUpdate|onAnimationCancel|onAnimationEnd|onAnimationIteration|onAnimationStart|onAriaRequest|onAutoComplete|onAutoCompleteError|onAuxClick|onBeforeActivate|onBeforeCopy|onBeforeCut|onBeforeDeactivate|onBeforeEditFocus|onBeforePaste|onBeforePrint|onBeforeScriptExecute|onBeforeUnload|onBeforeUpdate|onBegin|onBlur|onBounce|onCancel|onCanPlay|onCanPlayThrough|onCellChange|onChange|onClick|onClose|onCommand|onCompassNeedsCalibration|onContextMenu|onControlSelect|onCopy|onCueChange|onCut|onDataAvailable|onDataSetChanged|onDataSetComplete|onDblClick|onDeactivate|onDeviceLight|onDeviceMotion|onDeviceOrientation|onDeviceProximity|onDrag|onDragDrop|onDragEnd|onDragEnter|onDragLeave|onDragOver|onDragStart|onDrop|onDurationChange|onEmptied|onEnd|onEnded|onError|onErrorUpdate|onExit|onFilterChange|onFinish|onFocus|onFocusIn|onFocusOut|onFormChange|onFormInput|onFullScreenChange|onFullScreenError|onGotPointerCapture|onHashChange|onHelp|onInput|onInvalid|onKeyDown|onKeyPress|onKeyUp|onLanguageChange|onLayoutComplete|onLoad|onLoadedData|onLoadedMetaData|onLoadStart|onLoseCapture|onLostPointerCapture|onMediaComplete|onMediaError|onMessage|onMouseDown|onMouseEnter|onMouseLeave|onMouseMove|onMouseOut|onMouseOver|onMouseUp|onMouseWheel|onMove|onMoveEnd|onMoveStart|onMozFullScreenChange|onMozFullScreenError|onMozPointerLockChange|onMozPointerLockError|onMsContentZoom|onMsFullScreenChange|onMsFullScreenError|onMsGestureChange|onMsGestureDoubleTap|onMsGestureEnd|onMsGestureHold|onMsGestureStart|onMsGestureTap|onMsGotPointerCapture|onMsInertiaStart|onMsLostPointerCapture|onMsManipulationStateChanged|onMsPointerCancel|onMsPointerDown|onMsPointerEnter|onMsPointerLeave|onMsPointerMove|onMsPointerOut|onMsPointerOver|onMsPointerUp|onMsSiteModeJumpListItemRemoved|onMsThumbnailClick|onOffline|onOnline|onOutOfSync|onPage|onPageHide|onPageShow|onPaste|onPause|onPlay|onPlaying|onPointerCancel|onPointerDown|onPointerEnter|onPointerLeave|onPointerLockChange|onPointerLockError|onPointerMove|onPointerOut|onPointerOver|onPointerUp|onPopState|onProgress|onPropertyChange|onqt_error|onRateChange|onReadyStateChange|onReceived|onRepeat|onReset|onResize|onResizeEnd|onResizeStart|onResume|onReverse|onRowDelete|onRowEnter|onRowExit|onRowInserted|onRowsDelete|onRowsEnter|onRowsExit|onRowsInserted|onScroll|onSearch|onSeek|onSeeked|onSeeking|onSelect|onSelectionChange|onSelectStart|onStalled|onStorage|onStorageCommit|onStart|onStop|onShow|onSyncRestored|onSubmit|onSuspend|onSynchRestored|onTimeError|onTimeUpdate|onTimer|onTrackChange|onTransitionEnd|onToggle|onTouchCancel|onTouchEnd|onTouchLeave|onTouchMove|onTouchStart|onTransitionCancel|onTransitionEnd|onUnload|onURLFlip|onUserProximity|onVolumeChange|onWaiting|onWebKitAnimationEnd|onWebKitAnimationIteration|onWebKitAnimationStart|onWebKitFullScreenChange|onWebKitFullScreenError|onWebKitTransitionEnd|onWheel';
    
    do {
        $count = $temp_count = 0;

        $str = preg_replace(
            '/(.*)(?:' . $xss_attributes_string . ')(?:\s*=\s*)(?:\'(?:.*?)\'|"(?:.*?)")(.*)/ius',
            '$1-$2-$3-$4',
            $str,
            -1,
            $temp_count
        );
        $count += $temp_count;

        $str = preg_replace(
            '/(.*)(?:' . $xss_attributes_string . ')\s*=\s*(?:[^\s>]*)(.*)/ius',
            '$1$2',
            $str,
            -1,
            $temp_count
        );
        $count += $temp_count;

    } while ($count);

    return $str;
}

function clean_relative_paths($path){
    $path_len = strlen($path);
    
    $i = 0;
    while($i <= $path_len){
        $result = str_replace('../', '', str_replace('\\', '/', $path));

        if((string)$result === (string)$path) break;

        $path = $result;
        $i++;
    }

    return $path;
}

// unescape nl 얻기
function conv_unescape_nl($str)
{
    $search = array('\\r', '\r', '\\n', '\n');
    $replace = array('', '', "\n", "\n");

    return str_replace($search, $replace, $str);
}

// 자진 탈퇴와 메일 미인증 만료 정리에서 동일한 탈퇴 처리를 사용한다.
function g5_leave_member($mb_id, $expired_email_only = false)
{
    global $config, $g5;

    $mb = get_member($mb_id);
    if (empty($mb['mb_id']) || $mb['mb_id'] === $config['cf_admin'] || !empty($mb['mb_leave_date'])
        || preg_match('#^[0-9]{8}.*삭제함#', $mb['mb_memo'])) {
        return false;
    }

    $condition = '';
    if ($expired_email_only) {
        if (!is_expired_email_certify_member($mb)) {
            return false;
        }

        // 조회 이후 인증 완료·재발송·회원정보 변경이 있었다면 탈퇴시키지 않는다.
        foreach (array('mb_email_certify', 'mb_email_certify2', 'mb_datetime', 'mb_email') as $field) {
            $condition .= " and {$field} = '".sql_real_escape_string($mb[$field])."'";
        }
    }

    $date = date('Ymd', G5_SERVER_TIME);
    $memo = $date . ($expired_email_only ? ' 메일 미인증 만료로 탈퇴함' : ' 탈퇴함') . "\n";
    $esc_mb_id = sql_real_escape_string($mb['mb_id']);
    $sql = " update {$g5['member_table']}
                set mb_leave_date = '{$date}',
                    mb_memo = CONCAT('".sql_real_escape_string($memo)."', IFNULL(mb_memo, '')),
                    mb_certify = '', mb_adult = 0, mb_dupinfo = '',
                    mb_email_certify2 = '', mb_lost_certify = ''
              where mb_id = '{$esc_mb_id}' and mb_leave_date = '' {$condition} ";
    if (!sql_query($sql) || get_sql_affected_rows() < 1) {
        return false;
    }

    run_event('member_leave', $mb);
    if (function_exists('social_member_link_delete')) {
        social_member_link_delete($mb['mb_id']);
    }

    return true;
}

// 회원 삭제
function member_delete($mb_id)
{
    global $config;
    global $g5;

    $sql = " select mb_name, mb_nick, mb_ip, mb_recommend, mb_memo, mb_level from {$g5['member_table']} where mb_id= '".$mb_id."' ";
    $mb = sql_fetch($sql);

    // 이미 삭제된 회원은 제외
    if(preg_match('#^[0-9]{8}.*삭제함#', $mb['mb_memo']))
        return;

    if ($mb['mb_recommend']) {
        $row = sql_fetch(" select count(*) as cnt from {$g5['member_table']} where mb_id = '".addslashes($mb['mb_recommend'])."' ");
        if ($row['cnt'])
            insert_point($mb['mb_recommend'], $config['cf_recommend_point'] * (-1), $mb_id.'님의 회원자료 삭제로 인한 추천인 포인트 반환', "@member", $mb['mb_recommend'], $mb_id.' 추천인 삭제');
    }

    // 회원자료는 정보만 없앤 후 아이디는 보관하여 다른 사람이 사용하지 못하도록 함 : 061025
    $sql = " update {$g5['member_table']} set mb_password = '', mb_level = 1, mb_email = '', mb_homepage = '', mb_tel = '', mb_hp = '', mb_zip1 = '', mb_zip2 = '', mb_addr1 = '', mb_addr2 = '', mb_addr3 = '', mb_point = 0, mb_profile = '', mb_birth = '', mb_sex = '', mb_signature = '', mb_memo = '".date('Ymd', G5_SERVER_TIME)." 삭제함\n".sql_real_escape_string($mb['mb_memo'])."', mb_certify = '', mb_adult = 0, mb_dupinfo = '' where mb_id = '{$mb_id}' ";

    sql_query($sql);

    // 포인트 테이블에서 삭제
    sql_query(" delete from {$g5['point_table']} where mb_id = '$mb_id' ");

    // 그룹접근가능 삭제
    sql_query(" delete from {$g5['group_member_table']} where mb_id = '$mb_id' ");

    // 쪽지 삭제
    sql_query(" delete from {$g5['memo_table']} where me_recv_mb_id = '$mb_id' or me_send_mb_id = '$mb_id' ");

    // 스크랩 삭제
    sql_query(" delete from {$g5['scrap_table']} where mb_id = '$mb_id' ");

    // 관리권한 삭제
    sql_query(" delete from {$g5['auth_table']} where mb_id = '$mb_id' ");

    // 그룹관리자인 경우 그룹관리자를 공백으로
    sql_query(" update {$g5['group_table']} set gr_admin = '' where gr_admin = '$mb_id' ");

    // 게시판관리자인 경우 게시판관리자를 공백으로
    sql_query(" update {$g5['board_table']} set bo_admin = '' where bo_admin = '$mb_id' ");

    //소셜로그인에서 삭제 또는 해제
    if(function_exists('social_member_link_delete')){
        social_member_link_delete($mb_id);
    }

    // 아이콘 삭제
    @unlink(G5_DATA_PATH.'/member/'.substr($mb_id,0,2).'/'.$mb_id.'.gif');

    // 프로필 이미지 삭제
    @unlink(G5_DATA_PATH.'/member_image/'.substr($mb_id,0,2).'/'.$mb_id.'.gif');

    run_event('member_delete_after', $mb_id);
}

// 이메일 주소 추출
function get_email_address($email)
{
    preg_match("/[0-9a-z._-]+@[a-z0-9._-]{4,}/i", $email, $matches);

    return isset($matches[0]) ? $matches[0] : '';
}

// 파일명에서 특수문자 제거
function get_safe_filename($name)
{
    $pattern = '/["\'<>=#&!%\\\\(\)\*\+\?]/';
    $name = preg_replace($pattern, '', $name);

    return $name;
}

// 브라우저에서 실행될 수 있는 첨부 확장자를 저장 전에 거부한다.
function is_disallowed_active_filename($filename)
{
    if (!is_string($filename)) return true;
    if (preg_match('/[\x00-\x1f\x7f]/', $filename)) return true;
    $filename = basename(str_replace('\\', '/', $filename));
    $filename = rtrim($filename, ' .');
    // 다중 확장자 및 Windows 대체 데이터 스트림 표기도 차단한다.
    return (bool) preg_match('/\.(?:svgz?|xhtml|xht|xml|xsl|xslt|mht|mhtml|htc)(?:[. :]|$)/i', $filename);
}

// 관리자 화면의 이미지 슬롯 업로드를 검사하고, 허용된 이미지면 확장자를 돌려준다(아니면 빈 문자열).
// FAQ·내용·이벤트·배너·로고 이미지는 확장자 없는 이름으로 data/에 저장되어 웹 서버가 Content-Type을 붙이지 않으므로,
// 파일 앞부분이 실제 이미지 서명인지와 브라우저·PHP가 실행할 수 있는 태그가 없는지를 함께 확인한다. (KVE-2026-3495)
function get_admin_upload_image_ext($tmp_file)
{
    if (!is_string($tmp_file) || $tmp_file === '' || !@is_file($tmp_file) || @filesize($tmp_file) < 12) {
        return '';
    }

    $size = @getimagesize($tmp_file);
    if (!is_array($size) || empty($size[2])) {
        return '';
    }

    // 기존 배너·쿠폰 이미지가 BMP를 받아 왔으므로 호환을 위해 BMP도 허용한다.
    $allowed = array(IMAGETYPE_GIF => 'gif', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_BMP => 'bmp');
    if (defined('IMAGETYPE_WEBP')) {
        $allowed[IMAGETYPE_WEBP] = 'webp';
    }
    if (!isset($allowed[$size[2]])) {
        return '';
    }

    $head = @file_get_contents($tmp_file, false, null, 0, 8192);
    if (!is_string($head) || strlen($head) < 12) {
        return '';
    }

    // getimagesize()와 별개로 파일 첫 바이트가 형식 서명과 일치해야 브라우저가 문서로 해석하지 않는다.
    $signatures = array(
        'gif' => '/^GIF8[79]a/',
        'jpg' => '/^\xFF\xD8\xFF/',
        'png' => '/^\x89PNG\r\n\x1A\n/',
        'bmp' => '/^BM/',
        'webp' => '/^RIFF.{4}WEBP/s',
    );
    $ext = $allowed[$size[2]];
    if (!preg_match($signatures[$ext], $head)) {
        return '';
    }

    // 이미지 헤더 안팎에 문서·스크립트 태그를 섞은 파일(폴리글랏)도 거부한다.
    // 압축된 이미지 자료에서 우연히 나올 수 있는 두 글자 '<?'는 오탐이 잦아 검사하지 않는다.
    if (preg_match('/<\?php|<\?=|<script|<html|<body|<svg|<iframe|<!doctype|<\?xml-stylesheet/i', $head)) {
        return '';
    }

    return $ext;
}

// 기존 스킨 및 플러그인과의 호환을 위한 SVG 검사 함수
function is_disallowed_svg_filename($filename)
{
    if (!is_string($filename) || $filename === '') {
        return false;
    }

    $filename = str_replace(array("\0", '\\'), array('', '/'), $filename);
    $filename = basename($filename);
    $filename = rtrim($filename, " .\t\n\r\0\x0B");

    if ($filename === '') {
        return false;
    }

    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

    return in_array($extension, array('svg', 'svgz'), true);
}

// 파일명 치환
function replace_filename($name)
{
    @session_start();
    $ss_id = session_id();
    $usec = get_microtime();
    $file_path = pathinfo($name);
    $ext = $file_path['extension'];
    $return_filename = sha1($ss_id.$_SERVER['REMOTE_ADDR'].$usec); 
    if( $ext )
        $return_filename .= '.'.$ext;

    return $return_filename;
}

// 아이코드 사용자정보(SMS·LMS 클래스를 직접 쓰는 예전 스킨 호환용)
function get_icode_userinfo($id, $pass)
{
    $res = get_sock('http://www.icodekorea.com/res/userinfo.php?userid='.$id.'&userpw='.$pass, 2);
    $res = explode(';', $res);
    $userinfo = array(
        'code'      => $res[0], // 결과코드
        'coin'      => $res[1], // 고객 잔액 (충전제만 해당)
        'gpay'      => $res[2], // 고객의 건수 별 차감액 표시 (충전제만 해당)
        'payment'   => $res[3]  // 요금제 표시, A:충전제, C:정액제
    );

    return $userinfo;
}

// 인기검색어 입력
function insert_popular($field, $str)
{
    global $g5;

    if(!in_array('mb_id', $field)) {
        $sql = " insert into {$g5['popular_table']} set pp_word = '{$str}', pp_date = '".G5_TIME_YMD."', pp_ip = '{$_SERVER['REMOTE_ADDR']}' ";
        sql_query($sql, FALSE);
    }
}

// 문자열 암호화
function get_encrypt_string($str)
{
    if(defined('G5_STRING_ENCRYPT_FUNCTION') && G5_STRING_ENCRYPT_FUNCTION) {
        $encrypt = call_user_func(G5_STRING_ENCRYPT_FUNCTION, $str);
    } else {
        $encrypt = sql_password($str);
    }

    return $encrypt;
}

// 비밀번호 비교
function check_password($pass, $hash)
{
    if(defined('G5_STRING_ENCRYPT_FUNCTION') && G5_STRING_ENCRYPT_FUNCTION === 'create_hash') {
        return validate_password($pass, $hash);
    }

    $password = get_encrypt_string($pass);

    return ($password === $hash);
}

// 로그인 패스워드 체크
function login_password_check($mb, $pass, $hash)
{
    global $g5;

    $mb_id = isset($mb['mb_id']) ? $mb['mb_id'] : '';

    if(!$mb_id)
        return false;

    return check_password($pass, $hash);
}

function safe_filter_url_host($url) {

    $regex = run_replace('safe_filter_url_regex', '\\', $url);

    return $regex ? preg_replace('#'. preg_quote($regex, '#') .'#iu', '', $url) : '';
}

// 브라우저가 해석할 URL과 parse_url() 결과가 어긋나는 절대 URL인지 확인한다. (KVE-2026-3246)
// 상대 경로(/bbs/..., ./..., board.php?...)는 대상이 아니다. 브라우저처럼 탭·개행을 지우고
// 앞쪽 제어문자·공백을 무시하며 역슬래시를 슬래시로 본 값이 프로토콜 상대(//) 또는 scheme:으로
// 시작하는데 호스트가 없거나, 포트가 숫자 5자리 이하가 아니거나, 호스트가 parse_url() 결과와 다르면 참이다.
function g5_is_malformed_url_host($url, $p)
{
    $s = preg_replace('/[\t\r\n]+/', '', (string)$url);
    $s = str_replace('\\', '/', ltrim($s, "\x00..\x20"));
    if (!preg_match('#^[a-z][a-z0-9+.\-]*:#i', $s) && substr($s, 0, 2) !== '//') return false;
    if (!is_array($p) || !isset($p['host']) || $p['host'] === '') return true;
    if (!preg_match('#^(?:[a-z][a-z0-9+.\-]*:)?//([^/?\#]*)#i', $s, $m)) return true;
    $authority = $m[1];
    $at = strrpos($authority, '@');
    if ($at !== false) $authority = substr($authority, $at + 1);
    $colon = strrpos($authority, ':');
    $bracket = strrpos($authority, ']');
    if ($colon !== false && ($bracket === false || $colon > $bracket)) {
        if (!preg_match('/^[0-9]{0,5}$/', substr($authority, $colon + 1))) return true;
        $authority = substr($authority, 0, $colon);
    }
    return strtolower($authority) !== strtolower($p['host']);
}

// 동일한 host url 인지
function check_url_host($url, $msg='', $return_url=G5_URL, $is_redirect=false)
{
    if(!$msg)
        $msg = 'url에 타 도메인을 지정할 수 없습니다.';

    if(run_replace('check_url_host_before', '', $url, $msg, $return_url, $is_redirect) === 'is_checked'){
        return;
    }

    // KVE-2021-1277 Open Redirect 취약점 해결
    if (preg_match('#\\\0#', $url) || preg_match('/^\/{1,}\\\/', $url)) {
        alert('url 에 올바르지 않은 값이 포함되어 있습니다.');
    }

    if (preg_match('#//[^/@]+@#', $url)) {
        alert('url에 사용자 정보가 포함되어 있어 접근할 수 없습니다.');
    }

    while ( ( $replace_url = preg_replace(array('/\/{2,}/', '/\\@/'), array('//', ''), urldecode($url)) ) != $url ) {
        $url = $replace_url;
    }

    $p = @parse_url(trim(str_replace('\\', '', $url)));
    $host = preg_replace('/:[0-9]+$/', '', $_SERVER['HTTP_HOST']);
    $is_host_check = false;

    // parse_url()이 해석하지 못한 값(예: 0을 채운 6자리 이상 포트)은 브라우저가 외부 주소로 이동할 수 있으므로 거부한다. (KVE-2026-3246)
    if (!is_array($p)) {
        $p = array();
        $is_host_check = true;
    }
    
    // url을 urlencode 를 2번이상하면 parse_url 에서 scheme와 host 값을 가져올수 없는 취약점이 존재함
    if ( $is_redirect && !isset($p['host']) && urldecode($url) != $url ){
        $i = 0;
        while($i <= 3){
            $url = urldecode($url);
            if( urldecode($url) == $url ) break;
            $i++;
        }

        if( urldecode($url) == $url ){
            $p = @parse_url($url);
            if (!is_array($p)) {
                $p = array();
                $is_host_check = true;
            }
        } else {
            $is_host_check = true;
        }
    }

    // if(stripos($url, 'http:') !== false) {
    //     if(!isset($p['scheme']) || !$p['scheme'] || !isset($p['host']) || !$p['host'])
    //         alert('url 정보가 올바르지 않습니다.', $return_url);
    // }

    //php 5.6.29 이하 버전에서는 parse_url 버그가 존재함
    //php 7.0.1 ~ 7.0.5 버전에서는 parse_url 버그가 존재함
    if ( $is_redirect && (isset($p['host']) && $p['host']) ) {
        $bool_ch = false;
        foreach( array('user','host') as $key) {
            if ( isset( $p[ $key ] ) && strpbrk( $p[ $key ], ':/?#@' ) ) {
                $bool_ch = true;
            }
        }
        if( $bool_ch ){
            $regex = '/https?\:\/\/'.$host.'/i';
            if( ! preg_match($regex, $url) ){
                $is_host_check = true;
            }
        }
    }

    if (!$is_host_check && g5_is_malformed_url_host($url, $p)) {
        $is_host_check = true;
    }

    // 디코드한 주소에 제어문자(C0·DEL)가 있으면 거부한다. 브라우저는 앞쪽 제어문자를 무시해 "\x01//외부"를
    // 외부 주소로 해석하지만 parse_url()은 호스트를 찾지 못한다. 역슬래시와 섞은 형태도 막는다. (KVE-2026-3383)
    if (!$is_host_check && preg_match('/[\x00-\x1F\x7F]/', $url)) {
        $is_host_check = true;
    }

    if ((isset($p['scheme']) && $p['scheme']) || (isset($p['host']) && $p['host']) || $is_host_check) {
        //if ($p['host'].(isset($p['port']) ? ':'.$p['port'] : '') != $_SERVER['HTTP_HOST']) {
        if (run_replace('check_same_url_host', (((isset($p['host']) ? $p['host'] : '') != $host) || $is_host_check), $p, $host, $is_host_check, $return_url, $is_redirect)) {
            $js_replace = array('\\' => '\\\\', '"' => '\\"', "'" => '\\u0027', '/' => '\\/', "\r" => '\\r', "\n" => '\\n', "\t" => '\\t', '<' => '\\u003C', '>' => '\\u003E', '&' => '\\u0026', "\xE2\x80\xA8" => '\\u2028', "\xE2\x80\xA9" => '\\u2029');
            $js_return_url = function_exists('get_js_safe_string') ? get_js_safe_string($return_url) : '"'.strtr((string)$return_url, $js_replace).'"';
            $html_return_url = htmlspecialchars($return_url, ENT_QUOTES);
            echo '<script>'.PHP_EOL;
            echo 'alert("url에 타 도메인을 지정할 수 없습니다.");'.PHP_EOL;
            echo 'document.location.href = '.$js_return_url.';'.PHP_EOL;
            echo '</script>'.PHP_EOL;
            echo '<noscript>'.PHP_EOL;
            echo '<p>'.$msg.'</p>'.PHP_EOL;
            echo '<p><a href="'.$html_return_url.'">돌아가기</a></p>'.PHP_EOL;
            echo '</noscript>'.PHP_EOL;
            exit;
        }
    }
}

// QUERY STRING 에 포함된 XSS 태그 제거
function clean_query_string($query, $amp=true)
{
    $qstr = trim($query);

    parse_str($qstr, $out);

    if(is_array($out)) {
        $q = array();

        foreach($out as $key=>$val) {
            if(($key && is_array($key)) || ($val && is_array($val))){
                $q[$key] = $val;
                continue;
            }

            $key = strip_tags(trim($key));
            $val = trim($val);

            switch($key) {
                case 'wr_id':
                    $val = (int)preg_replace('/[^0-9]/', '', $val);
                    $q[$key] = $val;
                    break;
                case 'sca':
                    $val = clean_xss_tags($val);
                    $q[$key] = $val;
                    break;
                case 'sfl':
                    $val = preg_replace("/[\<\>\'\"\\\'\\\"\%\=\(\)\s]/", "", $val);
                    $q[$key] = $val;
                    break;
                case 'stx':
                    $val = get_search_string($val);
                    $q[$key] = $val;
                    break;
                case 'sst':
                    $val = preg_replace("/[\<\>\'\"\\\'\\\"\%\=\(\)\s]/", "", $val);
                    $q[$key] = $val;
                    break;
                case 'sod':
                    $val = preg_match("/^(asc|desc)$/i", $val) ? $val : '';
                    $q[$key] = $val;
                    break;
                case 'sop':
                    $val = preg_match("/^(or|and)$/i", $val) ? $val : '';
                    $q[$key] = $val;
                    break;
                case 'spt':
                    $val = (int)preg_replace('/[^0-9]/', '', $val);
                    $q[$key] = $val;
                    break;
                case 'page':
                    $val = (int)preg_replace('/[^0-9]/', '', $val);
                    $q[$key] = $val;
                    break;
                case 'w':
                    $val = substr($val, 0, 2);
                    $q[$key] = $val;
                    break;
                case 'bo_table':
                    $val = preg_replace('/[^a-z0-9_]/i', '', $val);
                    $val = substr($val, 0, 20);
                    $q[$key] = $val;
                    break;
                case 'gr_id':
                    $val = preg_replace('/[^a-z0-9_]/i', '', $val);
                    $q[$key] = $val;
                    break;
                default:
                    $val = clean_xss_tags($val);
                    $q[$key] = $val;
                    break;
            }
        }

        if($amp)
            $sep = '&amp;';
        else
            $sep ='&';

        $str = http_build_query($q, '', $sep);
    } else {
        $str = clean_xss_tags($qstr);
    }

    return $str;
}

function get_params_merge_url($params, $url=''){
    $str_url = $url ? $url : G5_URL;
    $p = @parse_url($str_url);
    $href = (isset($p['scheme']) ? "{$p['scheme']}://" : '')
        . (isset($p['user']) ? $p['user']
        . (isset($p['pass']) ? ":{$p['pass']}" : '').'@' : '')
        . (isset($p['host']) ? $p['host'] : '')
        . ((isset($p['path']) && $url) ? $p['path'] : '')
        . ((isset($p['port']) && $p['port']) ? ":{$p['port']}" : '');
    
    $ori_params = '';
    if( $url ){
        $ori_params = !empty($p['query']) ? $p['query'] : '';
    } else if( $tmp = explode('?', $_SERVER['REQUEST_URI']) ){
        if( isset($tmp[0]) && $tmp[0] ) {
            $href .= $tmp[0];
            $ori_params = isset($tmp[1]) ? $tmp[1] : '';
        }
        if( $freg = strstr($ori_params, '#') ) {
            $p['fragment'] = preg_replace('/^#/', '', $freg);
        }
    }
    
    $q = array();
    if( $ori_params ){
        parse_str( $ori_params, $q );
    }
    
    if( is_array($params) && $params ){
        $q = array_merge($q, $params);
    }

    $query = http_build_query($q, '', '&amp;');
    $qc = (strpos( $href, '?' ) !== false) ? '&amp;' : '?';
    $href .= $qc.$query.(isset($p['fragment']) ? "#{$p['fragment']}" : '');

    return $href;
}

function get_device_change_url()
{
    $q = array();
    $device = (G5_IS_MOBILE ? 'pc' : 'mobile');
    $q['device'] = $device;

    return get_params_merge_url($q);
}

// 스킨 path
function get_skin_path($dir, $skin)
{
    global $config;

    if(preg_match('#^theme/(.+)$#', $skin, $match)) { // 테마에 포함된 스킨이라면
        $theme_path = '';
        $cf_theme = trim($config['cf_theme']);

        $theme_path = G5_PATH.'/'.G5_THEME_DIR.'/'.$cf_theme;
        if(G5_IS_MOBILE) {
            $skin_path = $theme_path.'/'.G5_MOBILE_DIR.'/'.G5_SKIN_DIR.'/'.$dir.'/'.$match[1];
            if(!is_dir($skin_path))
                $skin_path = $theme_path.'/'.G5_SKIN_DIR.'/'.$dir.'/'.$match[1];
        } else {
            $skin_path = $theme_path.'/'.G5_SKIN_DIR.'/'.$dir.'/'.$match[1];
        }
    } else {
        if(G5_IS_MOBILE)
            $skin_path = G5_MOBILE_PATH.'/'.G5_SKIN_DIR.'/'.$dir.'/'.$skin;
        else
            $skin_path = G5_SKIN_PATH.'/'.$dir.'/'.$skin;
    }

    return $skin_path;
}

// 스킨 url
function get_skin_url($dir, $skin)
{
    $skin_path = get_skin_path($dir, $skin);

    return str_replace(G5_PATH, G5_URL, $skin_path);
}

// 발신번호 유효성 체크
function check_vaild_callback($callback){
   $_callback = preg_replace('/[^0-9]/','', $callback);

   /**
   * 1588 로시작하면 총8자리인데 7자리라 차단
   * 02 로시작하면 총9자리 또는 10자리인데 11자리라차단
   * 1366은 그자체가 원번호이기에 다른게 붙으면 차단
   * 030으로 시작하면 총10자리 또는 11자리인데 9자리라차단
   */

   if( substr($_callback,0,4) == '1588') if( strlen($_callback) != 8) return false;
   if( substr($_callback,0,2) == '02')   if( strlen($_callback) != 9  && strlen($_callback) != 10 ) return false;
   if( substr($_callback,0,3) == '030')  if( strlen($_callback) != 10 && strlen($_callback) != 11 ) return false;

   if( !preg_match("/^(02|0[3-6]\d|01(0|1|3|5|6|7|8|9)|070|080|007)\-?\d{3,4}\-?\d{4,5}$/",$_callback) &&
       !preg_match("/^(15|16|18)\d{2}\-?\d{4,5}$/",$_callback) ){
             return false;
   } else if( preg_match("/^(02|0[3-6]\d|01(0|1|3|5|6|7|8|9)|070|080)\-?0{3,4}\-?\d{4}$/",$_callback )) {
             return false;
   } else {
             return true;
   }
}

// KVE-2026-3787: 폼메일 수신자 암호문. 고정 키 덧셈 방식(str_encrypt)은 평문을 아는 암호문 하나로
// 키가 드러나므로, 서버 비밀키에서 나눈 키로 AES-256-CBC(무작위 IV) 암호화 후 HMAC-SHA256으로 인증한다.
// $type은 'm'(회원 아이디) 또는 'e'(비회원 이메일). 비밀키나 openssl이 없으면 만들지 않는다.
function g5_formmail_recipient_keys()
{
    $secret = (defined('G5_TOKEN_ENCRYPTION_KEY') && G5_TOKEN_ENCRYPTION_KEY) ? G5_TOKEN_ENCRYPTION_KEY
        : ((defined('G5_MYSQL_PASSWORD') && G5_MYSQL_PASSWORD) ? G5_MYSQL_PASSWORD : '');
    if ($secret === '' || !function_exists('openssl_encrypt') || !function_exists('random_bytes')) {
        return false;
    }
    return array(
        hash_hmac('sha256', 'g5_formmail_recipient_enc', $secret, true),
        hash_hmac('sha256', 'g5_formmail_recipient_mac', $secret, true),
    );
}

function g5_formmail_recipient_encode($type, $value)
{
    $keys = g5_formmail_recipient_keys();
    if (!$keys || !in_array($type, array('m', 'e'), true) || !is_string($value) || $value === '') {
        return '';
    }
    try {
        $iv = random_bytes(16);
    } catch (Exception $e) {
        return '';
    }
    $cipher = openssl_encrypt($type . ':' . $value, 'aes-256-cbc', $keys[0], OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
        return '';
    }
    $mac = hash_hmac('sha256', $iv . $cipher, $keys[1], true);
    return rtrim(strtr(base64_encode($iv . $mac . $cipher), '+/', '-_'), '=');
}

// 인증에 성공하면 array(type, value), 아니면 false
function g5_formmail_recipient_decode($token)
{
    $keys = g5_formmail_recipient_keys();
    if (!$keys || !is_string($token) || $token === '' || strlen($token) > 1024 || !preg_match('/\A[A-Za-z0-9_-]+\z/', $token)) {
        return false;
    }
    $raw = base64_decode(strtr($token, '-_', '+/'), true);
    if ($raw === false || strlen($raw) < 64 || (strlen($raw) - 48) % 16 !== 0) {
        return false;
    }
    $iv = substr($raw, 0, 16);
    $mac = substr($raw, 16, 32);
    $cipher = substr($raw, 48);
    if (!hash_equals(hash_hmac('sha256', $iv . $cipher, $keys[1], true), $mac)) {
        return false;
    }
    $plain = openssl_decrypt($cipher, 'aes-256-cbc', $keys[0], OPENSSL_RAW_DATA, $iv);
    if (!is_string($plain) || !preg_match('/\A([me]):(.+)\z/s', $plain, $m)) {
        return false;
    }
    return array($m[1], $m[2]);
}

// 폼메일 수신 회원을 확인한다. 보낼 수 있으면 회원 정보, 아니면 오류 문구.
function g5_formmail_recipient_member($mb_id)
{
    global $is_admin;

    $mb = get_member($mb_id);
    if (empty($mb['mb_id'])) {
        return '회원정보가 존재하지 않습니다.\\n\\n탈퇴한 회원일 수 있습니다.';
    }
    if ($is_admin != 'super' && (!$mb['mb_open'] || $mb['mb_leave_date'] || $mb['mb_intercept_date'])) {
        return '정보공개를 하지 않았거나 메일을 받을 수 없는 회원입니다.';
    }
    if (!get_email_address($mb['mb_email'])) {
        return '이메일이 올바르지 않습니다.';
    }
    return $mb;
}

// 문자열 암복호화
class str_encrypt
{
    var $salt;
    var $length;

    function __construct($salt='')
    {
        global $config;
        
        if (!$salt) {
            $config_hash = md5(serialize(array($config['cf_title'], $config['cf_theme'], $config['cf_admin_email_name'], $config['cf_login_point'], $config['cf_memo_send_point'])));
            
            //$this->salt = md5(preg_replace('/[^0-9A-Za-z]/', substr($config_hash, -1), $_SERVER['SERVER_SOFTWARE'].$config_hash.$_SERVER['DOCUMENT_ROOT']));
            $this->salt = hash('sha256', preg_replace('/[^0-9A-Za-z]/', substr($config_hash, -1), $_SERVER['SERVER_SOFTWARE'].$config_hash.$_SERVER['DOCUMENT_ROOT']));
        } else {
            $this->salt = $salt;
        }

        $this->length = strlen($this->salt);
    }

    function encrypt($str)
    {
        $length = strlen($str);
        $result = '';

        for($i=0; $i<$length; $i++) {
            $char    = substr($str, $i, 1);
            $keychar = substr($this->salt, ($i % $this->length) - 1, 1);
            $char    = chr(ord($char) + ord($keychar));
            $result .= $char;
        }

        return strtr(base64_encode($result) , '+/=', '._-');
    }

    function decrypt($str) {
        $result = '';
        $str    = base64_decode(strtr($str, '._-', '+/='));
        $length = strlen($str);

        for($i=0; $i<$length; $i++) {
            $char    = substr($str, $i, 1);
            $keychar = substr($this->salt, ($i % $this->length) - 1, 1);
            $char    = chr(ord($char) - ord($keychar));
            $result .= $char;
        }

        return $result;
    }
}

// 26년도에 너무 늦게 만들어서 기존의 사용자들과 충돌을 피하기 위해 get_sql_affected_rows 이라 네이밍함
function get_sql_affected_rows($link=null)
{
    global $g5;

    if (!$link) {
        $link = $g5['connect_db'];
    }

    return @mysqli_affected_rows($link);
}

// 비회원의 기존 비밀번호 확인 이력을 게시판과 게시물에 결합한다.
function g5_write_edit_auth_key($bo_table, $wr_id)
{
    return 'ss_write_edit_'.hash('sha256', $bo_table.':'.(int)$wr_id);
}

function g5_grant_write_edit_auth($bo_table, $write)
{
    set_session(g5_write_edit_auth_key($bo_table, $write['wr_id']), array(
        'expires' => G5_SERVER_TIME + 1800,
        'password' => hash('sha256', $write['wr_password'])
    ));
}

function g5_has_write_edit_auth($bo_table, $write)
{
    $auth = get_session(g5_write_edit_auth_key($bo_table, $write['wr_id']));
    return empty($write['mb_id']) && is_array($auth) && isset($auth['expires'], $auth['password'])
        && $auth['expires'] >= G5_SERVER_TIME
        && slow_equals(hash('sha256', $write['wr_password']), $auth['password']);
}

// 글쓰기 요청의 CSRF 토큰을 발급한다. 수정 권한은 별도로 확인한다.
function get_write_token($bo_table)
{
    $token = get_random_token_string(16);
    set_session('ss_write_'.$bo_table.'_token', $token);

    return $token;
}


// POST로 넘어온 토큰과 세션에 저장된 토큰 비교
function check_write_token($bo_table)
{
    if(!$bo_table)
        alert('올바른 방법으로 이용해 주십시오.', G5_URL);

    $token = get_session('ss_write_'.$bo_table.'_token');
    set_session('ss_write_'.$bo_table.'_token', '');

    if (!is_string($token) || !$token || !isset($_POST['token']) || !is_string($_POST['token'])
        || !slow_equals($token, $_POST['token']))
        alert('올바른 방법으로 이용해 주십시오.', G5_URL);

    return true;
}

function get_member_profile_img($mb_id='', $width='', $height='', $alt='profile_image', $title=''){
    global $member;

    static $no_profile_cache = '';
    static $member_cache = array();
    
    $src = '';

    if( $mb_id ){
        if( isset($member_cache[$mb_id]) ){
            $src = $member_cache[$mb_id];
        } else {
            $member_img = G5_DATA_PATH.'/member_image/'.substr($mb_id,0,2).'/'.get_mb_icon_name($mb_id).'.gif';
            if (is_file($member_img)) {
                if(defined('G5_USE_MEMBER_IMAGE_FILETIME') && G5_USE_MEMBER_IMAGE_FILETIME) {
                    $member_img .= '?'.filemtime($member_img);
                }
                $member_cache[$mb_id] = $src = str_replace(G5_DATA_PATH, G5_DATA_URL, $member_img);
            }
        }
    }

    if( !$src ){
        if( !empty($no_profile_cache) ){
            $src = $no_profile_cache;
        } else {
            // 프로필 이미지가 없을때 기본 이미지
            $no_profile_img = (defined('G5_THEME_NO_PROFILE_IMG') && G5_THEME_NO_PROFILE_IMG) ? G5_THEME_NO_PROFILE_IMG : G5_NO_PROFILE_IMG;
            $tmp = array();
            preg_match( '/src="([^"]*)"/i', $no_profile_img, $tmp );
            $no_profile_cache = $src = isset($tmp[1]) ? $tmp[1] : G5_IMG_URL.'/no_profile.gif';
        }
    }

    if( $src ){
        $attributes = array('src'=>$src, 'width'=>$width, 'height'=>$height, 'alt'=>$alt, 'title'=>$title);

        $output = '<img';
        foreach ($attributes as $name => $value) {
            if (!empty($value)) {
                $output .= sprintf(' %s="%s"', $name, $value);
            }
        }
        $output .= '>';

        return $output;
    }

    return '';
}

function get_head_title($title){
    global $g5;

    if( isset($g5['board_title']) && $g5['board_title'] ){
        $title = strip_tags($g5['board_title']);
    }

    return $title;
}

/**
 * 문자 업체 등록부.
 *
 * 문자 업체는 업체 정의 배열로 등록한다. 공통 코드(발송·관리자 화면·설정 저장·알림톡)는 등록된 업체만 보고 동작하므로
 * 새 업체는 extend/ 파일에서 g5_sms_register_provider()를 호출해 붙인다(docs/sms-provider.md).
 * 알리고·비즈뿌리오·솔라피·아이코드도 같은 형식으로 g5_sms_builtin_providers()에 정의되어 있다.
 *
 * 업체 정의 키
 * - name(필수): 관리자 화면에 보일 이름
 * - send(필수): function($recv, $send, $message, $options) 발송 함수. 반환값은 g5_sms_send()와 같은 배열
 * - signup_url: 관리자 설정 화면에 [가입하기] 버튼으로 보여 줄 업체 가입·안내 페이지 주소(http, https)
 * - file: 함수를 부르기 전에 include_once할 파일
 * - fields: 계정 설정 항목. 항목 이름 => array('label', 'type'(text|password), 'help', 'required', 'maxlength')
 *           값은 cf_sms_provider_config(JSON)에 업체별로 저장되며 g5_sms_provider_config()로 읽는다.
 * - config_rows, config_sql: fields 대신 직접 만든 설정 화면 파일(전체 경로, 파일명만 쓰면 adm/ 기준)과
 *   저장 SQL 조각 함수(function($ori_config), ", cf_... = '...'" 형식)
 * - is_configured: function() 계정 설정 여부. 없으면 fields의 required 항목이 모두 있는지 본다.
 * - success_code: 데모 사이트에서 접수로 기록할 성공 코드
 * - alimtalk: 알림톡을 보낼 수 있으면 true(send가 $options['alimtalk']를 처리해야 한다)
 * - button_types: 보낼 수 있는 알림톡 버튼 유형 배열(기본: 카카오 전체)
 * - booking_check: function($time) 예약 발송 시각 검사. 문제가 있으면 오류 문구를 돌려준다.
 * - remain: function() 쇼핑몰 현황의 SMS 잔여 문구
 * - alimtalk_profiles: function() 카카오채널(발신 프로필) 목록 array('success', 'message', 'list')
 * - alimtalk_templates: function($senderkey) 승인된 템플릿 목록 array('success', 'message', 'templates', 'skipped')
 */

/**
 * 그누보드에 들어 있는 문자 업체 정의.
 *
 * @return array 업체 키 => 업체 정의
 */
function g5_sms_builtin_providers()
{
    return array(
        'aligo' => array(
            'name' => '알리고',
            'signup_url' => 'https://smartsms.aligo.in/',
            'file' => G5_LIB_PATH.'/sms.lib.php',
            'send' => 'aligo_send',
            'is_configured' => 'aligo_is_configured',
            'config_rows' => 'aligo_config_rows.inc.php',
            'config_sql' => 'aligo_admin_config_sql',
            'success_code' => '1',
            'alimtalk' => true,
            'button_types' => array('WL', 'AL', 'DS', 'BK', 'MD', 'AC'),
            'booking_check' => 'aligo_booking_check',
            'remain' => 'aligo_remain_text',
            'alimtalk_profiles' => 'aligo_alimtalk_profiles',
            'alimtalk_templates' => 'aligo_alimtalk_remote_templates',
        ),
        'bizppurio' => array(
            'name' => '비즈뿌리오',
            'signup_url' => 'https://sir.kr/services/message/bizppurio',
            'file' => G5_LIB_PATH.'/sms.lib.php',
            'send' => 'bizppurio_send',
            'is_configured' => 'bizppurio_is_configured',
            'config_rows' => 'bizppurio_config_rows.inc.php',
            'config_sql' => 'bizppurio_admin_config_sql',
            'success_code' => '1000',
            'alimtalk' => true,
            'booking_check' => 'bizppurio_booking_check',
            'remain' => 'bizppurio_remain_text',
        ),
        'solapi' => array(
            'name' => '솔라피',
            'signup_url' => 'https://solapi.com/',
            'file' => G5_LIB_PATH.'/sms.lib.php',
            'send' => 'solapi_send',
            'is_configured' => 'solapi_is_configured',
            'fields' => array(
                'api_key' => array('label' => '솔라피 API Key', 'type' => 'text', 'required' => true, 'maxlength' => 100,
                    'help' => '솔라피 콘솔의 [개발] > [API Key]에서 만든 API Key를 입력합니다. 문자 발송 외에 알림톡은 kakao:read, 잔액 표시는 cash:read 권한이 필요합니다. 발신번호는 솔라피에 사전 등록된 번호여야 합니다.'),
                'api_secret' => array('label' => '솔라피 API Secret', 'type' => 'password', 'required' => true, 'maxlength' => 255,
                    'help' => 'API Key와 함께 발급된 API Secret을 입력합니다.'),
            ),
            'success_code' => '2000',
            'alimtalk' => true,
            'button_types' => array('WL', 'AL', 'DS', 'BK', 'MD', 'BC', 'BT', 'AC'),
            'remain' => 'solapi_remain_text',
            'alimtalk_profiles' => 'solapi_alimtalk_profiles',
            'alimtalk_templates' => 'solapi_alimtalk_remote_templates',
        ),
        // 아이코드는 문자 전용이다. alimtalk을 정의하지 않아 알림톡 설정과 발송이 모두 막힌다.
        'icode' => array(
            'name' => '아이코드',
            'file' => G5_LIB_PATH.'/sms.lib.php',
            'send' => 'icode_send',
            'is_configured' => 'icode_is_configured',
            'config_rows' => 'icode_config_rows.inc.php',
            'config_sql' => 'icode_admin_config_sql',
            'success_code' => '00',
            'remain' => 'icode_remain_text',
        ),
    );
}

/**
 * 등록된 문자 업체 정의를 읽거나 새 업체를 더한다(내부용, g5_sms_register_provider()를 쓴다).
 *
 * @param string|null $key 등록할 업체 키
 * @param array|null $provider 업체 정의
 * @return array 업체 키 => 업체 정의
 */
function g5_sms_provider_registry($key = null, $provider = null)
{
    static $providers = null;

    if ($providers === null) {
        $providers = g5_sms_builtin_providers();
    }

    if ($key !== null) {
        $providers[$key] = $provider;
    }

    return $providers;
}

/**
 * 문자 업체를 등록한다. 같은 키로 다시 등록하면 정의를 바꾼다(기본 업체 포함).
 *
 * @param string $key cf_sms_use에 저장할 업체 키(영소문자로 시작, 영소문자·숫자·_ 30자까지)
 * @param array $provider 업체 정의(g5_sms_builtin_providers() 참고)
 * @return bool 등록 여부
 */
function g5_sms_register_provider($key, $provider)
{
    if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,29}$/', $key)
        || !is_array($provider) || empty($provider['name']) || !is_string($provider['name']) || empty($provider['send'])) {
        return false;
    }

    if (isset($provider['fields']) && is_array($provider['fields'])) {
        foreach ($provider['fields'] as $name => $field) {
            if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]{0,49}$/', $name) || !is_array($field)) {
                return false;
            }
        }
    }

    g5_sms_provider_registry($key, $provider);

    return true;
}

/**
 * 문자 업체 정의를 돌려준다.
 *
 * @param string|null $key 생략하면 기본환경설정의 SMS 사용 값
 * @return array|null
 */
function g5_sms_provider($key = null)
{
    global $config;

    if ($key === null) {
        $key = isset($config['cf_sms_use']) ? $config['cf_sms_use'] : '';
    }

    $providers = g5_sms_provider_registry();

    return (is_string($key) && isset($providers[$key])) ? $providers[$key] : null;
}

/**
 * 업체 정의에 해당 기능(함수 키)이 있는지 확인한다.
 *
 * @param string|null $key 업체 키(생략하면 기본환경설정 값)
 * @param string $hook 정의 키(alimtalk_templates 등)
 * @return bool
 */
function g5_sms_provider_has($key, $hook)
{
    $provider = g5_sms_provider($key);

    return $provider !== null && !empty($provider[$hook]);
}

/**
 * 업체 정의의 함수를 부른다. 정의에 file이 있으면 먼저 불러온다.
 *
 * @param string|null $key 업체 키(생략하면 기본환경설정 값)
 * @param string $hook 정의 키
 * @param array $args 인자
 * @param mixed $default 업체나 함수가 없을 때 돌려줄 값
 * @return mixed
 */
function g5_sms_provider_call($key, $hook, $args = array(), $default = null)
{
    $provider = g5_sms_provider($key);

    if ($provider === null || empty($provider[$hook])) {
        return $default;
    }

    if (!empty($provider['file']) && is_string($provider['file'])) {
        include_once($provider['file']);
    }

    if (!is_callable($provider[$hook])) {
        return $default;
    }

    return call_user_func_array($provider[$hook], $args);
}

/**
 * 공통 발송 함수(lib/sms.lib.php의 g5_sms_send)로 보내는 문자 업체 목록.
 *
 * @return array cf_sms_use 값 => 업체 이름
 */
function g5_sms_api_providers()
{
    $list = array();

    foreach (g5_sms_provider_registry() as $key => $provider) {
        $list[$key] = $provider['name'];
    }

    return $list;
}

/**
 * 등록된 문자 업체인지 확인한다.
 *
 * @param string|null $provider 생략하면 기본환경설정 값
 * @return bool
 */
function g5_sms_is_api_provider($provider = null)
{
    return g5_sms_provider($provider) !== null;
}

/**
 * 문자 업체 이름(관리자 안내 문구용).
 *
 * @param string|null $provider 생략하면 기본환경설정 값
 * @return string
 */
function g5_sms_provider_name($provider = null)
{
    $definition = g5_sms_provider($provider);

    return $definition !== null ? $definition['name'] : '문자 업체';
}

/**
 * fields로 정의한 업체의 저장된 계정 설정(cf_sms_provider_config의 업체 항목).
 *
 * @param string|null $key 업체 키(생략하면 기본환경설정 값)
 * @return array 항목 이름 => 값
 */
function g5_sms_provider_config($key = null)
{
    global $config;

    if ($key === null) {
        $key = isset($config['cf_sms_use']) ? $config['cf_sms_use'] : '';
    }

    $all = (isset($config['cf_sms_provider_config']) && $config['cf_sms_provider_config'] !== '') ? json_decode($config['cf_sms_provider_config'], true) : array();

    return (is_array($all) && isset($all[$key]) && is_array($all[$key])) ? $all[$key] : array();
}

/**
 * 문자 업체의 계정 설정이 있어 발송을 시도할 수 있는지 확인한다.
 *
 * @param string|null $key 업체 키(생략하면 기본환경설정 값)
 * @return bool
 */
function g5_sms_provider_is_configured($key = null)
{
    $provider = g5_sms_provider($key);

    if ($provider === null) {
        return false;
    }

    if (!empty($provider['is_configured'])) {
        return (bool) g5_sms_provider_call($key, 'is_configured', array(), false);
    }

    $values = g5_sms_provider_config($key);
    foreach (isset($provider['fields']) && is_array($provider['fields']) ? $provider['fields'] : array() as $name => $field) {
        if (!empty($field['required']) && (!isset($values[$name]) || (string) $values[$name] === '')) {
            return false;
        }
    }

    return true;
}

/**
 * 선택한 문자 업체의 계정 설정이 있어 발송을 시도할 수 있는지 확인한다.
 * 잔액 부족 등은 발송 응답으로만 알 수 있다.
 *
 * @param string $is_type 호출 지점 구분(사용하지 않음, 호환용)
 * @return bool
 */
function is_sms_send($is_type=''){
    return g5_sms_provider_is_configured();
}

function is_use_email_certify(){
    global $config;

    if( $config['cf_use_email_certify'] && function_exists('social_is_login_check') ){
        if( $config['cf_social_login_use'] && (get_session('ss_social_provider') || social_is_login_check()) ){      //소셜 로그인을 사용한다면
            $tmp = (defined('G5_SOCIAL_CERTIFY_MAIL') && G5_SOCIAL_CERTIFY_MAIL) ? 1 : 0;
            return $tmp;
        }
    }

    return $config['cf_use_email_certify'];
}

function safe_replace_regex($str, $str_case=''){

    if($str_case === 'time'){
        return preg_replace('/[^0-9 _\-:]/i', '', $str);
    }

    return preg_replace('/[^0-9a-z_\-]/i', '', $str);
}

function get_real_client_ip() {
    
    return run_replace('get_real_client_ip', $_SERVER['REMOTE_ADDR']);
}

function check_mail_bot($ip=''){

    //아이피를 체크하여 메일 크롤링을 방지합니다.
    $check_ips = array('211.249.40.');
    $bot_message = 'bot 으로 판단되어 중지합니다.';
    
    if($ip){
        foreach( $check_ips as $c_ip ){
            if( preg_match('/^'.preg_quote($c_ip).'/', $ip) ) {
                die($bot_message);
            }
        }
    }

    // user agent를 체크하여 메일 크롤링을 방지합니다.
    $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    if ($user_agent === 'Carbon' || strpos($user_agent, 'BingPreview') !== false || strpos($user_agent, 'Slackbot') !== false) { 
        die($bot_message);
    } 
}

function get_call_func_cache($func, $args=array()){
    
    static $cache = array();

    $key = md5(serialize($args));

    if( isset($cache[$func]) && isset($cache[$func][$key]) ){
        return $cache[$func][$key];
    }

    $result = null;

    try{
        $cache[$func][$key] = $result = call_user_func_array($func, $args);
    } catch (Exception $e) {
        return null;
    }
    
    return $result;
}

function g5_check_data_htaccess($data_path='')
{
    if ($data_path === '') {
        if (!defined('G5_DATA_PATH')) {
            return false;
        }

        $data_path = G5_DATA_PATH;
    }

    $htaccess_file = $data_path.'/.htaccess';

    if (@is_file($htaccess_file) && @filesize($htaccess_file) > 0) {
        return true;
    }

    if (!@is_dir($data_path) || !@is_writable($data_path)) {
        return false;
    }

    $content = <<<EOD
<FilesMatch "\.(htaccess|htpasswd|[Pp][Hh][Pp]|[Pp][Hh][Tt]|[Ss]?[Pp]?[Hh][Tt][Mm][Ll]?|[Ii][Nn][Cc]|[Cc][Gg][Ii]|[Pp][Ll]|[Pp][Hh][Aa][Rr]|[Ss][Vv][Gg][Zz]?)">
Order allow,deny
Deny from all
</FilesMatch>
<IfModule mod_headers.c>
Header set X-Content-Type-Options "nosniff"
</IfModule>
RedirectMatch 403 /session/.*
EOD;

    $result = @file_put_contents($htaccess_file, $content);
    if ($result === false) {
        return false;
    }

    if (defined('G5_FILE_PERMISSION')) {
        @chmod($htaccess_file, G5_FILE_PERMISSION);
    }

    return true;
}

// include 하는 경로에 data file 경로나 안전하지 않은 경로가 있는지 체크합니다.
function is_include_path_check($path='', $is_input='')
{
    if( $path ){

        if( strlen($path) > 255 ){
            return false;
        }

        if ($is_input){
            // 장태진 @jtjisgod <jtjisgod@gmail.com> 추가
            // 보안 목적 : rar wrapper 차단

            if( stripos($path, 'rar:') !== false || stripos($path, 'php:') !== false || stripos($path, 'zlib:') !== false || stripos($path, 'bzip2:') !== false || stripos($path, 'zip:') !== false || stripos($path, 'data:') !== false || stripos($path, 'phar:') !== false || stripos($path, 'file:') !== false || stripos($path, '://') !== false ){
                return false;
            }

            $replace_path = str_replace('\\', '/', $path);
            $slash_count = substr_count(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), '/');
            $peer_count = substr_count($replace_path, '../');

            if ( $peer_count && $peer_count > $slash_count ){
                return false;
            }
            
            $dirname_doc_root = !empty($_SERVER['DOCUMENT_ROOT']) ? dirname($_SERVER['DOCUMENT_ROOT']) : dirname(dirname(dirname(dirname(__FILE__))));
            
            // 웹서버 폴더만 허용
            if ($dirname_doc_root && file_exists($path) && strpos(realpath($path), realpath($dirname_doc_root)) !== 0) {
                return false;
            }
            
            try {
                // whether $path is unix or not
                $unipath = strlen($path)==0 || substr($path, 0, 1) != '/';
                $unc = substr($path,0,2)=='\\\\'?true:false;
                // attempts to detect if path is relative in which case, add cwd
                if(strpos($path,':') === false && $unipath && !$unc){
                    $path=getcwd().DIRECTORY_SEPARATOR.$path;
                    if(substr($path, 0, 1) == '/'){
                        $unipath = false;
                    }
                }

                // resolve path parts (single dot, double dot and double delimiters)
                $path = str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $path);
                $parts = array_filter(explode(DIRECTORY_SEPARATOR, $path), 'strlen');
                $absolutes = array();
                foreach ($parts as $part) {
                    if ('.'  == $part){
                        continue;
                    }
                    if ('..' == $part) {
                        array_pop($absolutes);
                    } else {
                        $absolutes[] = $part;
                    }
                }
                $path = implode(DIRECTORY_SEPARATOR, $absolutes);
                // resolve any symlinks
                // put initial separator that could have been lost
                $path = !$unipath ? '/'.$path : $path;
                $path = $unc ? '\\\\'.$path : $path;
            } catch (Exception $e) {
                //echo 'Caught exception: ',  $e->getMessage(), "\n";
                return false;
            }
            
            if (preg_match('/\/data\/(file|editor|qa|cache|member|member_image|session|tmp)\/[A-Za-z0-9_]{1,20}\//i', $replace_path) || preg_match('/pe(?:ar|cl)(?:cmd)?\.php/i', $replace_path)){
                return false;
            }
            if( preg_match('/'.G5_PLUGIN_DIR.'\//i', $replace_path) && (preg_match('/'.G5_OKNAME_DIR.'\//i', $replace_path) || preg_match('/'.G5_KCPCERT_DIR.'\//i', $replace_path) || preg_match('/'.G5_LGXPAY_DIR.'\//i', $replace_path)) || (preg_match('/search\.skin\.php/i', $replace_path) ) ){
                return false;
            }
            if( substr_count($replace_path, './') > 5 ){
                return false;
            }
            if( defined('G5_SHOP_DIR') && preg_match('/'.G5_SHOP_DIR.'\//i', $replace_path) && preg_match('/kcp\//i', $replace_path) ){
                return false;
            }
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        
        if($extension && preg_match('/(jpg|jpeg|png|gif|bmp|conf|php\-x)$/i', $extension)) {
            return false;
        }
    }

    return true;
}

function is_inicis_url_return($url, $allowed_hosts=null){
    // KG 이니시스 url이 맞는지 체크하여 맞으면 url을 리턴하고 틀리면 '' 빈값을 리턴합니다.
    // https만 허용하고 포트·사용자 정보가 있는 주소는 거부합니다. $allowed_hosts를 주면 호스트가 그중 하나와 정확히 같아야 합니다.
    if (!is_string($url) || $url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
        return '';
    }
    $url_data = @parse_url($url);
    if (!is_array($url_data) || !isset($url_data['scheme'], $url_data['host']) || strtolower($url_data['scheme']) !== 'https') {
        return '';
    }
    if (isset($url_data['port']) || isset($url_data['user']) || isset($url_data['pass'])) {
        return '';
    }
    $host = strtolower($url_data['host']);
    if (is_array($allowed_hosts)) {
        if (!in_array($host, array_map('strtolower', $allowed_hosts), true)) {
            return '';
        }
    } else if (!preg_match('#^(?:[a-z0-9-]+\.)+inicis\.com$#', $host)) {
        return '';
    }
    // parse_url이 다르게 해석할 수 있는 주소를 막기 위해 원문이 https://호스트/ 로 시작하는지 다시 확인합니다.
    if (strcasecmp($url, 'https://'.$host) !== 0 && stripos($url, 'https://'.$host.'/') !== 0) {
        return '';
    }
    return $url;
}

// 서버 간 HTTPS 통신에 쓸 CA 묶음 파일. 서버 설정 상수(G5_TLS_CA_FILE)로만 지정하며 요청 값은 쓰지 않습니다.
function g5_tls_ca_file()
{
    if (defined('G5_TLS_CA_FILE') && is_string(G5_TLS_CA_FILE) && G5_TLS_CA_FILE !== '' && is_file(G5_TLS_CA_FILE) && is_readable(G5_TLS_CA_FILE)) {
        return G5_TLS_CA_FILE;
    }
    return '';
}

// cURL 요청에 서버 인증서·호스트명 검증을 켭니다. 검증 실패 시 검증을 끄고 다시 시도하지 않습니다.
function g5_curl_tls_verify($ch)
{
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    $ca_file = g5_tls_ca_file();
    if ($ca_file !== '') {
        curl_setopt($ch, CURLOPT_CAINFO, $ca_file);
    }
    return $ch;
}

// fsockopen/stream_socket_client('ssl://') 연결에 쓸 인증서·호스트명 검증 컨텍스트 옵션
function g5_stream_tls_context_options($host)
{
    $ssl = array(
        'verify_peer' => true,
        'verify_peer_name' => true,
        'allow_self_signed' => false,
        'peer_name' => (string) $host,
        'SNI_enabled' => true,
    );
    $ca_file = g5_tls_ca_file();
    if (version_compare(PHP_VERSION, '5.6.0', '<')) {
        // PHP 5.6 미만은 기본 CA와 호스트명 검사가 없으므로 CA 파일과 CN_match를 직접 지정합니다.
        if ($ca_file === '' && ini_get('curl.cainfo')) {
            $ca_file = (string) ini_get('curl.cainfo');
        }
        $ssl['CN_match'] = (string) $host;
        $ssl['SNI_server_name'] = (string) $host;
    }
    if ($ca_file !== '') {
        $ssl['cafile'] = $ca_file;
    }
    return array('ssl' => $ssl);
}

// 인증서를 검증하는 HTTPS POST. 전송 오류·HTTP 2xx가 아닌 응답이면 false를 반환합니다.
function g5_tls_http_post($url, $body, $headers=array(), $connect_timeout=10, $timeout=30)
{
    if (!function_exists('curl_init') || !is_string($url) || stripos($url, 'https://') !== 0) {
        return false;
    }
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, (int) $connect_timeout);
    curl_setopt($ch, CURLOPT_TIMEOUT, (int) $timeout);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
    }
    g5_curl_tls_verify($ch);
    $response = curl_exec($ch);
    $errno = curl_errno($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($response === false || $errno || $status < 200 || $status > 299) {
        return false;
    }
    return (string) $response;
}

function check_auth_session_token($str=''){
    if (get_session('ss_mb_token_key') === get_token_encryption_key($str)) {
        return true;
    }
    return false;
}

function update_auth_session_token($str=''){
    set_session('ss_mb_token_key', get_token_encryption_key($str));
}

function get_token_encryption_key($str=''){
    $token = G5_TABLE_PREFIX.(defined('G5_SHOP_TABLE_PREFIX') ? G5_SHOP_TABLE_PREFIX : '').(defined('G5_TOKEN_ENCRYPTION_KEY') ? G5_TOKEN_ENCRYPTION_KEY : '').$str;

    return md5($token);
}

function get_random_token_string($length=6)
{
    // 사용 가능한 가장 안전한 CSPRNG를 우선순위대로 시도하여 $length 바이트의 무작위 값을 얻는다.
    // PHP 5.2.17 ~ 8.x 호환. 모든 단계는 function_exists/defined로 가드되어 구버전에서도 안전.
    $bytes = false;

    // 1순위. PHP 7.0+ : random_bytes() — OS의 CSPRNG 직접 사용 (가장 안전)
    if (function_exists('random_bytes')) {
        $bytes = random_bytes($length);
    }
    // 2순위. PHP 5.3+ : openssl_random_pseudo_bytes() — OpenSSL 확장이 있으면 사용
    elseif (function_exists('openssl_random_pseudo_bytes')) {
        $strong = false;
        $tmp = openssl_random_pseudo_bytes($length, $strong);
        if ($tmp !== false && $strong === true) {
            $bytes = $tmp;
        }
    }

    // 3순위. Linux/Unix : /dev/urandom 직접 읽기 (PHP 5.2 호환, OS 차원의 CSPRNG)
    if ($bytes === false && DIRECTORY_SEPARATOR === '/' && @is_readable('/dev/urandom')) {
        $fp = @fopen('/dev/urandom', 'rb');
        if ($fp !== false) {
            $tmp = @fread($fp, $length);
            @fclose($fp);
            if ($tmp !== false && strlen($tmp) === $length) {
                $bytes = $tmp;
            }
        }
    }

    // 4순위. mcrypt 확장 (PHP 5.2 호환, PHP 7.2에서 제거됨) — Windows 등에서 fallback
    if ($bytes === false && function_exists('mcrypt_create_iv') && defined('MCRYPT_DEV_URANDOM')) {
        $tmp = @mcrypt_create_iv($length, MCRYPT_DEV_URANDOM);
        if ($tmp !== false && strlen($tmp) === $length) {
            $bytes = $tmp;
        }
    }

    if ($bytes !== false) {
        return bin2hex($bytes);
    }

    // 최후 수단: 약한 RNG (암호학적 안전성 없음, 기존 동작 호환을 위해 유지)
    // 이 경로에 도달하면 시스템에 안전한 난수 소스가 전혀 없는 비정상 환경이므로 점검 필요.
    $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $output = substr(str_shuffle($characters), 0, $length);

    return bin2hex($output);
}

function filter_input_include_path($path){
    return str_replace('//', '/', strip_tags($path));
}

// 콘텐츠 상단/하단 include 대상이 템플릿 파일인지 실행 직전 재확인한다.
// 승인 확장자만 허용하고, 업로드가 저장되는 data 디렉터리로 귀결되는 경로는 거부한다.
function is_content_include_allowed($path){
    if( !is_string($path) || $path === '' ){
        return false;
    }

    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if( !in_array($ext, array('php', 'htm', 'html')) ){
        return false;
    }

    $real = @realpath($path);
    if( $real !== false && defined('G5_DATA_PATH') ){
        $data_real = @realpath(G5_DATA_PATH);
        if( $data_real !== false ){
            $real_norm = str_replace('\\', '/', $real);
            $data_norm = rtrim(str_replace('\\', '/', $data_real), '/').'/';
            if( strpos($real_norm, $data_norm) === 0 ){
                return false;
            }
        }
    }

    return true;
}

function option_array_checked($option, $arr=array()){
    $checked = '';

    if( !is_array($arr) ){
        $arr = explode(',', $arr);
    }

    if ( !empty($arr) && in_array($option, (array) $arr) ){
        $checked = 'checked="checked"';
    }

    return $checked;
}
