-- @description 제거한 코리아크레딧뷰로(KCB) 휴대폰·아이핀 본인확인 설정 해제
-- @if-column-exists {{config_table}} cf_cert_hp
UPDATE `{{config_table}}` SET cf_cert_hp = '' WHERE cf_cert_hp = 'kcb';
-- @if-column-exists {{config_table}} cf_cert_ipin
UPDATE `{{config_table}}` SET cf_cert_ipin = '' WHERE cf_cert_ipin <> '';
