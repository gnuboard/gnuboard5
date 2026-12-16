<?php
// 이니시스 INIpay PRO·토스페이먼츠 설정 컬럼 보강 마이그레이션 검사 (DB 연결 불필요)
// 실행: php tests/migration_pg_config_columns.php
// 업그레이드 설치에 이 컬럼이 없으면 쇼핑몰 설정 저장 UPDATE가 1054 오류로 아무것도 저장하지 못한다.
if (PHP_SAPI !== 'cli') exit(1);
define('_GNUBOARD_', true);
define('G5_TABLE_PREFIX', 'g5_');
define('G5_SHOP_TABLE_PREFIX', 'g5_shop_');
$g5 = array('config_table' => 'g5_config', 'g5_shop_default_table' => 'g5_shop_default');
$root = dirname(__DIR__);
require $root . '/lib/migration.lib.php';

$fail = 0;
function check($ok, $msg) { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $msg . "\n"; if (!$ok) $fail++; }

$file = $root . '/migrations/20261215_001_pg_config_columns.sql';
$parsed = g5_migration_parse_file($file);
check(!isset($parsed['error']) && $parsed['description'] !== '', '파일명·설명 형식');

// 설치 SQL의 컬럼 정의를 기준으로 삼는다.
function install_column($sql_file, $table, $column)
{
    $sql = file_get_contents($sql_file);
    if (!preg_match('/CREATE TABLE (?:IF NOT EXISTS )?`' . preg_quote($table, '/') . '` \((.*?)\n\)/s', $sql, $m)) return '';
    if (!preg_match('/^\s*`' . preg_quote($column, '/') . '`\s+(.+?),?\s*$/m', $m[1], $c)) return '';
    return strtolower(rtrim($c[1], ','));
}

$expected = array(
    array('g5_shop_default', 'de_inicis_pro_use', 'install/gnuboard5shop.sql', 'g5_shop_default', true),
    array('g5_shop_default', 'de_inicis_hash_key', 'install/gnuboard5shop.sql', 'g5_shop_default', true),
    array('g5_config', 'cf_toss_client_key', 'install/gnuboard5.sql', 'g5_config', false),
    array('g5_config', 'cf_toss_secret_key', 'install/gnuboard5.sql', 'g5_config', false),
);
$statements = isset($parsed['statements']) ? $parsed['statements'] : array();
check(count($statements) === count($expected), '문장 수 ' . count($expected));

foreach ($expected as $i => $e) {
    list($table, $column, $install, $install_table, $shop) = $e;
    $st = isset($statements[$i]) ? $statements[$i] : array('sql' => '', 'conditions' => array());
    $missing = false; $table_exists = false;
    foreach ($st['conditions'] as $c) {
        if ($c['object'] === 'column' && $c['state'] === 'missing' && $c['table'] === $table && $c['name'] === $column) $missing = true;
        if ($c['object'] === 'table' && $c['state'] === 'exists' && $c['table'] === $table) $table_exists = true;
    }
    check($missing, "$column: 컬럼이 없을 때만 실행");
    check($table_exists === $shop, "$column: " . ($shop ? '쇼핑몰 기본설정 테이블이 있을 때만 실행' : '기본 설정 테이블은 조건 없이 대상'));

    $def = install_column($root . '/' . $install, $install_table, $column);
    $ok = $def !== '' && preg_match('/^ALTER TABLE `' . $table . '` ADD `' . $column . '` (.+);?$/s', trim($st['sql']), $m)
        && strtolower(rtrim(trim($m[1]), ';')) === $def;
    check($ok, "$column: 설치 SQL과 같은 정의($def)");
}

// 이미 배포된 마이그레이션은 체크섬이 바뀌면 안 되므로 수정하지 않는다.
$old = file_get_contents($root . '/migrations/20260723_001_inicis_pro.sql');
check(strpos($old, 'de_inicis_pro_use') === false && strpos($old, 'de_inicis_hash_key') === false,
    '기존 20260723_001_inicis_pro.sql은 고치지 않고 새 파일로 보강');

// 쇼핑몰 설정 저장 UPDATE가 쓰는 네 컬럼이 이 마이그레이션으로 보강된다.
$update = file_get_contents($root . '/adm/shop_admin/configformupdate.php');
foreach ($expected as $e) check(strpos($update, $e[1] . ' ') !== false || strpos($update, $e[1] . "\t") !== false, "configformupdate.php가 {$e[1]}를 저장");

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
