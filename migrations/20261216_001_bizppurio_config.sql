-- @description 비즈뿌리오 문자 발송 계정 설정 컬럼 추가
-- @if-column-missing {{config_table}} cf_bizppurio_account
ALTER TABLE `{{config_table}}` ADD `cf_bizppurio_account` varchar(20) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_bizppurio_password
ALTER TABLE `{{config_table}}` ADD `cf_bizppurio_password` varchar(255) NOT NULL DEFAULT '';
