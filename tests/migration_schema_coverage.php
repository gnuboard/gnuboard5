<?php
// 마이그레이션 스키마 커버리지 검사 (DB 연결 불필요)
// 실행: php tests/migration_schema_coverage.php
//
// 신규 설치 SQL(install/gnuboard5.sql, install/gnuboard5shop.sql, adm/sql_write.sql, adm/sms_admin/sms5.sql)의
// 모든 테이블·컬럼은 기준선(tests/migration_schema_baseline.php, 그누보드 5.0.1 시기)에 있거나
// migrations/의 CREATE TABLE·ALTER TABLE ADD/CHANGE로 기존 설치에 추가되어야 한다.
// 빠지면 업그레이드한 설치에만 컬럼이 없어 저장 UPDATE가 1054 오류로 실패한다.
// 설치 SQL에 컬럼을 추가할 때 마이그레이션을 함께 추가하지 않으면 이 검사가 실패한다.
if (PHP_SAPI !== 'cli') exit(1);
error_reporting(E_ALL);
set_error_handler(function ($n, $s, $f, $l) { throw new ErrorException($s, 0, $n, $f, $l); });
define('_GNUBOARD_', true);
define('G5_TABLE_PREFIX', 'g5_');
define('G5_SHOP_TABLE_PREFIX', 'g5_shop_');
$root = dirname(__DIR__);
$baseline = require __DIR__ . '/migration_schema_baseline.php';

// 실행기가 만드는 이력 테이블은 마이그레이션 대상이 아니다.
$ignore_tables = array('g5_migrations');
// 설치 SQL과 정의가 의도적으로 다른 마이그레이션 컬럼과 사유.
$definition_exceptions = array(
    'g5_shop_banner.bn_device' => '과거 실행 중 추가 때처럼 기존 배너를 PC 노출로 채우려고 기본값을 pc로 둔다. 관리자 저장은 값을 항상 지정한다.',
    'g5_shop_default.de_easy_pay_services' => '원래 추가 정의(varchar(255))로 넣고 바로 뒤 20260909_001이 varchar(1024)로 확장한다.',
);
// 정의 일치를 검사할 마이그레이션(과거 파일은 이후 변경 이력이 섞여 있어 제외).
$definition_files = array('20260909_000_easy_pay_services_column', '20261215_001_pg_config_columns', '20261215_002_restore_dropped_columns');

$fail = 0; $count = 0;
function check($ok, $msg) { global $fail, $count; $count++; if (!$ok) { $fail++; echo "FAIL $msg\n"; } }

function split_top($s)
{
    $out = array(); $buf = ''; $depth = 0; $q = '';
    for ($i = 0, $n = strlen($s); $i < $n; $i++) {
        $ch = $s[$i];
        if ($q !== '') { $buf .= $ch; if ($ch === $q && $s[$i - 1] !== '\\') $q = ''; continue; }
        if ($ch === "'" || $ch === '"') { $q = $ch; $buf .= $ch; continue; }
        if ($ch === '(') $depth++;
        if ($ch === ')') $depth--;
        if ($ch === ',' && $depth === 0) { $out[] = $buf; $buf = ''; continue; }
        $buf .= $ch;
    }
    if (trim($buf) !== '') $out[] = $buf;
    return $out;
}

function norm_def($d)
{
    $d = strtolower(preg_replace('/\s+/', ' ', trim(rtrim(trim($d), ';,'))));
    return preg_replace('/\s+(after|first)\b.*$/', '', $d);
}

function schema_tables($sql)
{
    $sql = preg_replace_callback("/\{\\\$g5\['sms5_([a-z_]+)_table'\]\}/", function ($m) { return 'g5_sms5_' . $m[1]; }, $sql);
    $sql = str_replace(array('__TABLE_NAME__', '{{write_table}}'), '{{write}}', $sql);
    $out = array();
    preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?([^`\s(]+)`?\s*\((.*?)\n?\)\s*(?:ENGINE|TYPE|DEFAULT|;|$)/si', $sql, $mm, PREG_SET_ORDER);
    foreach ($mm as $m) {
        $cols = array();
        foreach (split_top($m[2]) as $item) {
            if (preg_match('/^`?([A-Za-z0-9_]+)`?\s+(.+)$/s', trim($item), $c)
                && !preg_match('/^(PRIMARY|KEY|UNIQUE|INDEX|FULLTEXT|CONSTRAINT|FOREIGN)$/i', $c[1])) $cols[$c[1]] = norm_def($c[2]);
        }
        $out[$m[1]] = $cols;
    }
    return $out;
}

$latest = array();
foreach (array('install/gnuboard5.sql', 'install/gnuboard5shop.sql', 'adm/sql_write.sql', 'adm/sms_admin/sms5.sql') as $f) {
    $latest = array_merge($latest, schema_tables(file_get_contents($root . '/' . $f)));
}
check(count($latest) > 60 && isset($latest['g5_config']['cf_title'], $latest['g5_shop_default']['de_pg_service'], $latest['{{write}}']['wr_id']),
    '설치 SQL 테이블 읽기(' . count($latest) . '개)');

// 기준선 시기의 dbconfig.php에 있던 테이블 키와 매 요청 읽는 extend/의 키만으로 자리표시자가 모두 치환되어야 한다
// (나머지는 실행기 기본값). 신규 설치에서만 dbconfig.php에 쓰는 키에 기대면 구버전 업그레이드에서 실패한다.
$g5 = $baseline['keys'];
foreach (glob($root . '/extend/*.php') as $f) {
    preg_match_all("/\\\$g5\\['([a-z0-9_]+_table)'\\]\\s*=\\s*(G5_TABLE_PREFIX|\\\$g5\\['sms5_prefix'\\])\\s*\\.\\s*'([a-z0-9_]+)'/", file_get_contents($f), $mm, PREG_SET_ORDER);
    foreach ($mm as $m) if (!isset($g5[$m[1]])) $g5[$m[1]] = ($m[2] === 'G5_TABLE_PREFIX' ? 'g5_' : 'g5_sms5_') . $m[3];
}
require $root . '/lib/migration.lib.php';

// 쇼핑몰을 설치하지 않은 사이트의 dbconfig.php에는 g5_shop_* 키가 없다. 이때도 모든 마이그레이션이 파싱되어야
// DB업그레이드 전체가 막히지 않는다(조건 자리표시자 하나라도 치환되지 않으면 목록 읽기가 실패한다).
$g5_with_shop = $g5;
foreach (array_keys($g5) as $k) if (strpos($k, 'g5_shop_') === 0) unset($g5[$k]);
foreach (glob($root . '/migrations/*.sql') as $file) {
    $p = g5_migration_parse_file($file);
    check(!isset($p['error']), basename($file, '.sql') . ': 쇼핑몰 미설치(g5_shop_* 키 없음)에서도 파싱' . (isset($p['error']) ? ' - ' . $p['error'] : ''));
}
$g5 = $g5_with_shop;

$migrated = array(); $created = array(); $defs = array();
foreach (glob($root . '/migrations/*.sql') as $file) {
    $id = basename($file, '.sql');
    $p = g5_migration_parse_file($file);
    check(!isset($p['error']), $id . ': 구버전 dbconfig 키와 실행기 기본값으로 파싱' . (isset($p['error']) ? ' - ' . $p['error'] : ''));
    if (isset($p['error'])) continue;
    foreach ($p['statements'] as $st) {
        $sql = str_replace('{{write_table}}', '{{write}}', $st['sql']);
        if (!empty($st['foreach_write_table']) || $st['foreach_write_column'] !== '') {
            $sql = preg_replace('/^(\s*ALTER TABLE )`[^`]*`/i', '$1`{{write}}`', $sql);
        }
        if (preg_match('/^\s*CREATE TABLE/i', $sql)) {
            foreach (schema_tables($sql) as $name => $cols) {
                $created[$name] = $id;
                foreach ($cols as $c => $d) { $migrated[$name][$c] = $id; $defs[$id][$name][$c] = $d; }
            }
        } elseif (preg_match('/^\s*ALTER TABLE `?([^`\s]+)`?\s*(.*)$/is', $sql, $m)) {
            foreach (split_top($m[2]) as $clause) {
                $clause = trim($clause);
                if (preg_match('/^ADD\s+(?:COLUMN\s+)?`([A-Za-z0-9_]+)`\s+([a-z].*)$/is', $clause, $a)
                    || preg_match('/^CHANGE\s+(?:COLUMN\s+)?`[A-Za-z0-9_]+`\s+`([A-Za-z0-9_]+)`\s+(.*)$/is', $clause, $a)) {
                    $migrated[$m[1]][$a[1]] = $id;
                    $defs[$id][$m[1]][$a[1]] = norm_def($a[2]);
                }
            }
        }
    }
}

// 1. 설치 SQL의 모든 테이블·컬럼이 기준선 또는 마이그레이션으로 생긴다.
$uncovered = array();
foreach ($latest as $table => $cols) {
    if (in_array($table, $ignore_tables, true)) continue;
    if (!isset($baseline['tables'][$table]) && !isset($created[$table])) { $uncovered[] = "$table (테이블)"; continue; }
    $base_cols = isset($baseline['tables'][$table]) ? array_flip($baseline['tables'][$table]) : array();
    foreach ($cols as $c => $d) {
        if (!isset($base_cols[$c]) && !isset($migrated[$table][$c])) $uncovered[] = "$table.$c";
    }
}
check(!$uncovered, '설치 SQL 컬럼의 업그레이드 경로' . ($uncovered ? " 누락 " . count($uncovered) . "건:\n  " . implode("\n  ", $uncovered) : ''));

// 2. 이번에 보강한 마이그레이션의 정의가 설치 SQL과 같다(사유가 있는 예외 제외).
foreach ($definition_files as $id) {
    check(isset($defs[$id]), "$id: 마이그레이션 파일 존재");
    if (!isset($defs[$id])) continue;
    foreach ($defs[$id] as $table => $cols) {
        foreach ($cols as $c => $d) {
            if (isset($definition_exceptions["$table.$c"])) continue;
            $want = isset($latest[$table][$c]) ? $latest[$table][$c] : '(설치 SQL에 없음)';
            check($d === $want, "$id: $table.$c 정의 [$d] = 설치 SQL [$want]");
        }
    }
}

// 3. 간편결제 서비스 컬럼 보강은 이 컬럼을 확장하는 20260909_001보다 먼저 실행된다.
$names = array_map(function ($f) { return basename($f, '.sql'); }, glob($root . '/migrations/*.sql'));
sort($names, SORT_STRING);
check(array_search('20260909_000_easy_pay_services_column', $names) < array_search('20260909_001_pg_easypay_services', $names),
    'de_easy_pay_services 추가가 확장 마이그레이션보다 먼저 실행');

echo $fail ? "\n{$fail}/{$count} failed\n" : "all passed ({$count})\n";
exit($fail ? 1 : 0);
