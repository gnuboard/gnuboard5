<?php
// 아이코드 대역 서버: php tests/icode_socket_stub.php <상태 디렉터리> <주소> <포트,포트,...>
// 받은 전문을 requests.jsonl에 남긴다. mode 파일로 응답을 바꾼다: 빈 값(접수), 두 자리 숫자(오류 코드), hang, close, split, garbage
if (PHP_SAPI !== 'cli') exit;
list(, $dir, $host, $ports) = $argv;
$servers = array();
foreach (explode(',', $ports) as $port) {
    $s = stream_socket_server("tcp://{$host}:{$port}", $errno, $errstr);
    if (!$s) { fwrite(STDERR, "bind {$port}: {$errstr}\n"); exit(1); }
    $servers[(int) $port] = $s;
}
file_put_contents($dir.'/ready', '1');

function read_bytes($c, $n)
{
    $d = '';
    while (strlen($d) < $n) {
        $x = fread($c, $n - strlen($d));
        if ($x === false || $x === '') break;
        $d .= $x;
    }
    return $d;
}

while (true) {
    $read = array_values($servers);
    $w = $e = null;
    if (!stream_select($read, $w, $e, null)) continue;
    foreach ($read as $s) {
        $c = stream_socket_accept($s);
        if (!$c) continue;
        stream_set_timeout($c, 2);
        $port = array_search($s, $servers, true);
        $mode = trim((string) @file_get_contents($dir.'/mode'));
        $head = read_bytes($c, 6);
        if (strpos($head, 'GET ') === 0) {
            $line = $head.fgets($c);
            while (($l = fgets($c)) !== false && trim($l) !== '') {}
            $body = trim((string) @file_get_contents($dir.'/userinfo'));
            file_put_contents($dir.'/requests.jsonl', json_encode(array('http' => trim($line)))."\n", FILE_APPEND);
            fwrite($c, "HTTP/1.1 200 OK\r\nConnection: close\r\nContent-Length: ".strlen($body)."\r\n\r\n".$body);
            fclose($c);
            continue;
        }
        if ($head === '') { fclose($c); continue; }
        if (substr($head, 0, 2) === '06') {
            $body = read_bytes($c, (int) substr($head, 2));
            $json = json_decode($body, true);
            $dest = str_pad($json['tel'], 12);
            $row = array('port' => $port, 'json' => $json, 'raw' => strlen($body));
            $id = '12345678901';
        } else {
            $size = array(7295 => 144, 7296 => 144, 6295 => 154, 6291 => 154, 8200 => 1584, 8300 => 1584);
            $body = read_bytes($c, $size[$port]);
            stream_set_timeout($c, 0, 50000);
            $extra = fread($c, 10);
            $row = array('port' => $port, 'head' => $head, 'old' => base64_encode($body), 'len' => strlen($body), 'extra' => strlen((string) $extra));
            $dest = substr($body, 20, 11);
            $id = '1234567890';
        }
        file_put_contents($dir.'/requests.jsonl', json_encode($row)."\n", FILE_APPEND);
        if ($mode === 'hang') { sleep(2); fclose($c); continue; }
        if ($mode === 'close') { fclose($c); continue; }
        if ($mode === 'garbage') { fwrite($c, "HELLO WORLD GARBAGE"); fclose($c); continue; }
        $code = preg_match('/^\d\d$/', $mode) ? $mode : '00';
        $reply = $code.$dest.($code === '00' ? $id : str_repeat(' ', strlen($id)));
        $reply = '02'.str_pad((string) strlen($reply), 4).$reply;
        if ($mode === 'split') {
            foreach (str_split($reply, 5) as $part) { fwrite($c, $part); fflush($c); usleep(20000); }
        } else {
            fwrite($c, $reply);
        }
        fclose($c);
    }
}
