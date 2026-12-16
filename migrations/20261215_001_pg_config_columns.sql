-- @description KG이니시스 INIpay PRO 사용·HashKey와 토스페이먼츠 API 키 설정 컬럼 보강(업그레이드 경로 누락분)
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_inicis_pro_use
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_inicis_pro_use` tinyint(4) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_inicis_hash_key
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_inicis_hash_key` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_toss_client_key
ALTER TABLE `{{config_table}}` ADD `cf_toss_client_key` varchar(100) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_toss_secret_key
ALTER TABLE `{{config_table}}` ADD `cf_toss_secret_key` varchar(100) NOT NULL DEFAULT '';
