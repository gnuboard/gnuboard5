-- @description 등록 방식 문자 업체의 계정 설정(JSON) 컬럼 추가
-- @if-column-missing {{config_table}} cf_sms_provider_config
ALTER TABLE `{{config_table}}` ADD `cf_sms_provider_config` text NOT NULL;
