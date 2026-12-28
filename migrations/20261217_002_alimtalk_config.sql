-- @description 알림톡 발신 프로필 키와 템플릿 목록·알림 연결 설정 컬럼 추가(알리고·비즈뿌리오 공통)
-- @if-column-missing {{config_table}} cf_alimtalk_senderkey
ALTER TABLE `{{config_table}}` ADD `cf_alimtalk_senderkey` varchar(100) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_alimtalk
ALTER TABLE `{{config_table}}` ADD `cf_alimtalk` mediumtext NOT NULL;
