-- @description 알리고 문자 발송 계정 설정 컬럼 추가
-- @if-column-missing {{config_table}} cf_aligo_user_id
ALTER TABLE `{{config_table}}` ADD `cf_aligo_user_id` varchar(50) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_aligo_api_key
ALTER TABLE `{{config_table}}` ADD `cf_aligo_api_key` varchar(255) NOT NULL DEFAULT '';
