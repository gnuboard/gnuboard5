<?php
// 실행: php tests/url_auto_link.php [비교할 lib/common.lib.php]
// 본문·댓글·쪽지의 주소 자동 링크(url_auto_link())가 앞 규칙이 만든 링크 안을 다시 바꿔
// 속성을 깨뜨리지 않는지, 일반 주소·www·이메일 변환 결과가 유지되는지 검사한다.
// 두 번째 인자로 이전 버전 파일을 주면 일반 입력의 변환 결과가 같은지도 비교한다.
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
$checks = 0;
function check($ok, $name) {
    if (!$ok) throw new Exception('FAIL '.$name);
    echo 'PASS '.$name."\n";
    $GLOBALS['checks']++;
}

$config = array('cf_link_target' => '_blank');
function run_replace($tag, $value) { return $tag === 'url_auto_link_before' ? '' : $value; }
function check_html_link_nofollow($type = '') { return false; }

// lib/common.lib.php에서 필요한 함수만 꺼내 접미사를 붙여 정의한다.
function load_functions($file, $suffix) {
    $src = file_get_contents($file);
    $out = '';
    foreach (array('url_auto_link', 'url_auto_link_escape', 'get_text', 'html_symbol') as $name) {
        if (!preg_match('/^function '.$name.'\(.*?^\}\n/ms', $src, $m)) continue;
        $code = $m[0];
        foreach (array('url_auto_link_escape', 'url_auto_link', 'get_text', 'html_symbol') as $call)
            $code = preg_replace('/\b'.$call.'\(/', $call.$suffix.'(', $code);
        $out .= $code;
    }
    eval($out);
}
load_functions($root.'/lib/common.lib.php', '_new');
$old_file = isset($argv[1]) ? $argv[1] : '';
if ($old_file !== '') load_functions($old_file, '_old');

// conv_content()의 텍스트 출력 경로와 같다.
function render($content, $suffix) {
    $content = call_user_func('html_symbol'.$suffix, $content);
    $content = str_replace("  ", "&nbsp; ", $content);
    $content = str_replace("\n ", "\n&nbsp;", $content);
    $content = call_user_func('get_text'.$suffix, $content, 1);
    return call_user_func('url_auto_link'.$suffix, $content);
}

// 결과 HTML의 a 태그 속성이 href·target·rel뿐이고 href가 허용 스킴인지 확인한다.
function links_safe($html, &$why) {
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>');
    libxml_clear_errors();
    foreach ($doc->getElementsByTagName('*') as $el) {
        $tag = strtolower($el->nodeName);
        if (!in_array($tag, array('html', 'body', 'div', 'a', 'br'), true)) { $why = 'tag '.$tag; return false; }
        foreach ($el->attributes as $attr) {
            $name = strtolower($attr->nodeName);
            if ($tag !== 'a' || !in_array($name, array('href', 'target', 'rel'), true)) { $why = $tag.' '.$name; return false; }
            if ($name === 'href' && !preg_match('~^(?:https?|ftp|telnet|news|mms)://|^mailto:~i', $attr->nodeValue)) { $why = 'href '.$attr->nodeValue; return false; }
        }
    }
    return true;
}

// 1. 제보 페이로드와 변형: 속성 탈출·이벤트 속성이 생기면 안 된다.
$attacks = array(
    'http://a.kr/(www.b.kr/autofocus/onfocus=alert&#x28;document.domain&#x29;//',
    'https://a.kr/(www.b.kr/x/onmouseover=alert&#x28;1&#x29;//',
    'http://a.kr/x@evil.example.com/onfocus=alert(1)',
    '(www.a.kr/onfocus=alert(1)// http://b.kr/(www.c.kr"onclick=x',
    "http://a.kr/'onfocus='alert(1)",
    'http://a.kr/&#x22;onfocus=alert(1)//',
    'mail a@b.kr/(www.c.kr/onfocus=alert(1)',
    'http://a.kr/(www.b.kr/(www.c.kr/autofocus/onfocus=alert(1)',
);
foreach ($attacks as $i => $payload) {
    $why = '';
    check(links_safe(render($payload, '_new'), $why), 'attack '.($i + 1).' '.$why);
}

// 2. 일반 입력: 링크가 만들어지고 글자가 유지되어야 한다.
$normal = array(
    'http://sir.kr/g5_skin',
    '주소 https://example.com/path?a=1&b=2 입니다',
    'www.example.com 방문',
    '(www.example.com)',
    '"www.example.com"',
    '문의 help@example.com',
    'https://ko.wikipedia.org/wiki/위키_(동음이의)',
    "줄1\nhttp://a.kr\n  http://b.kr/c",
    '링크 없음 & 문자 < > " \' 테스트',
    'ftp://files.example.com/a.zip',
    'http://example.com/?q=%EA%B0%80&x=1#frag',
    'http://user@example.com/',
    '프로필 http://example.com/~kim 참고',
);
foreach ($normal as $i => $text) {
    $html = render($text, '_new');
    $why = '';
    check(links_safe($html, $why), 'normal safe '.($i + 1).' '.$why);
}
check(strpos(render('www.example.com 방문', '_new'), '<A HREF="http://www.example.com"') !== false, 'www link');
check(strpos(render('문의 help@example.com', '_new'), '<a href="mailto:help@example.com"') !== false, 'email link');
check(strpos(render('주소 https://example.com/path?a=1&b=2 입니다', '_new'), 'HREF="https://example.com/path?a=1&amp;b=2"') !== false, 'url ampersand escaped');
check(strpos(render('http://example.com/u/a@b.co.kr', '_new'), 'mailto:') === false, 'url with @ not relinked as email');

// 3. 이전 버전과 비교(인자로 준 경우): 일반 입력의 링크 주소·글자가 같아야 한다.
if ($old_file !== '') {
    foreach ($normal as $i => $text) {
        $norm = function ($h) {
            $h = html_entity_decode($h, ENT_QUOTES, 'UTF-8');
            return preg_replace('/\s+/', ' ', $h);
        };
        $old = render($text, '_old');
        $new = render($text, '_new');
        check($norm($old) === $norm($new), 'same as previous '.($i + 1));
    }
    $why = '';
    check(!links_safe(render($attacks[0], '_old'), $why), 'previous version is vulnerable ('.$why.')');
}

echo "OK {$checks} checks\n";
