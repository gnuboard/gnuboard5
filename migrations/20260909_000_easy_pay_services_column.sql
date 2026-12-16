-- @description 간편결제 서비스 설정 컬럼 보강(업그레이드 경로 누락분, 20260909_001 선행)
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_easy_pay_services
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_easy_pay_services` varchar(255) NOT NULL DEFAULT '';
