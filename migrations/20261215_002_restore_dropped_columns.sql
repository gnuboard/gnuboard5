-- @description 버전형 마이그레이션 전환 때 빠진 설정·회원·쇼핑몰 컬럼과 본인인증 변경내역 테이블 보강
-- @if-column-missing {{board_table}} bo_select_editor
ALTER TABLE `{{board_table}}` ADD `bo_select_editor` varchar(50) NOT NULL DEFAULT '';
-- @if-column-missing {{board_table}} bo_use_captcha
ALTER TABLE `{{board_table}}` ADD `bo_use_captcha` tinyint(4) NOT NULL DEFAULT '0';
-- @if-column-missing {{config_table}} cf_theme
ALTER TABLE `{{config_table}}` ADD `cf_theme` varchar(100) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_faq_skin
ALTER TABLE `{{config_table}}` ADD `cf_faq_skin` varchar(50) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_syndi_token
ALTER TABLE `{{config_table}}` ADD `cf_syndi_token` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_syndi_except
ALTER TABLE `{{config_table}}` ADD `cf_syndi_except` text NOT NULL;
-- @if-column-missing {{config_table}} cf_mobile_faq_skin
ALTER TABLE `{{config_table}}` ADD `cf_mobile_faq_skin` varchar(50) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_cert_find
ALTER TABLE `{{config_table}}` ADD `cf_cert_find` tinyint(4) NOT NULL DEFAULT '0';
-- @if-column-missing {{config_table}} cf_cert_simple
ALTER TABLE `{{config_table}}` ADD `cf_cert_simple` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_cert_kg_cd
ALTER TABLE `{{config_table}}` ADD `cf_cert_kg_cd` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_cert_kg_mid
ALTER TABLE `{{config_table}}` ADD `cf_cert_kg_mid` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_cert_use_seed
ALTER TABLE `{{config_table}}` ADD `cf_cert_use_seed` tinyint(4) NOT NULL DEFAULT '1';
-- @if-column-missing {{config_table}} cf_cert_kcp_enckey
ALTER TABLE `{{config_table}}` ADD `cf_cert_kcp_enckey` varchar(100) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_sms_type
ALTER TABLE `{{config_table}}` ADD `cf_sms_type` varchar(10) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_icode_token_key
ALTER TABLE `{{config_table}}` ADD `cf_icode_token_key` varchar(100) NOT NULL DEFAULT '';
-- @if-column-missing {{config_table}} cf_kakao_js_apikey
ALTER TABLE `{{config_table}}` ADD `cf_kakao_js_apikey` varchar(100) NOT NULL;
-- @if-column-missing {{member_table}} mb_email_certify2
ALTER TABLE `{{member_table}}` ADD `mb_email_certify2` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{poll_table}} po_use
ALTER TABLE `{{poll_table}}` ADD `po_use` tinyint(4) NOT NULL DEFAULT '0';
-- @if-column-missing {{visit_table}} vi_browser
ALTER TABLE `{{visit_table}}` ADD `vi_browser` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{visit_table}} vi_os
ALTER TABLE `{{visit_table}}` ADD `vi_os` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{visit_table}} vi_device
ALTER TABLE `{{visit_table}}` ADD `vi_device` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{content_table}} co_mobile_content
ALTER TABLE `{{content_table}}` ADD `co_mobile_content` longtext NOT NULL;
-- @if-column-missing {{content_table}} co_skin
ALTER TABLE `{{content_table}}` ADD `co_skin` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{content_table}} co_mobile_skin
ALTER TABLE `{{content_table}}` ADD `co_mobile_skin` varchar(255) NOT NULL DEFAULT '';
-- @if-column-missing {{new_win_table}} nw_division
ALTER TABLE `{{new_win_table}}` ADD `nw_division` varchar(10) NOT NULL DEFAULT 'both';
-- @if-table-exists {{g5_shop_banner_table}}
-- @if-column-missing {{g5_shop_banner_table}} bn_device
ALTER TABLE `{{g5_shop_banner_table}}` ADD `bn_device` varchar(10) NOT NULL DEFAULT 'pc';
-- @if-table-exists {{g5_shop_category_table}}
-- @if-column-missing {{g5_shop_category_table}} ca_mobile_list_row
ALTER TABLE `{{g5_shop_category_table}}` ADD `ca_mobile_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_type1_list_row
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_type1_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_type2_list_row
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_type2_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_type3_list_row
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_type3_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_type4_list_row
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_type4_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_type5_list_row
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_type5_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_rel_list_mod
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_rel_list_mod` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_search_list_row
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_search_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_listtype_list_skin
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_listtype_list_skin` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_listtype_list_mod
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_listtype_list_mod` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_listtype_list_row
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_listtype_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_listtype_img_width
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_listtype_img_width` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_listtype_img_height
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_listtype_img_height` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_listtype_list_skin
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_listtype_list_skin` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_listtype_list_mod
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_listtype_list_mod` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_listtype_list_row
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_listtype_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_listtype_img_width
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_listtype_img_width` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_mobile_listtype_img_height
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_mobile_listtype_img_height` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_inicis_mid
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_inicis_mid` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_inicis_iniapi_key
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_inicis_iniapi_key` varchar(30) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_inicis_iniapi_iv
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_inicis_iniapi_iv` varchar(30) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_inicis_sign_key
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_inicis_sign_key` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_easy_pay_use
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_easy_pay_use` tinyint(4) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_samsung_pay_use
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_samsung_pay_use` tinyint(4) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_inicis_lpay_use
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_inicis_lpay_use` tinyint(4) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_inicis_kakaopay_use
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_inicis_kakaopay_use` tinyint(4) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_inicis_cartpoint_use
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_inicis_cartpoint_use` tinyint(4) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_nicepay_mid
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_nicepay_mid` varchar(30) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_nicepay_key
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_nicepay_key` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_taxsave_types
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_taxsave_types` set('account','vbank','transfer') NOT NULL DEFAULT 'account';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_naverpay_mid
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_naverpay_mid` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_naverpay_cert_key
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_naverpay_cert_key` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_naverpay_button_key
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_naverpay_button_key` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_naverpay_test
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_naverpay_test` tinyint(4) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_naverpay_mb_id
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_naverpay_mb_id` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_default_table}}
-- @if-column-missing {{g5_shop_default_table}} de_naverpay_sendcost
ALTER TABLE `{{g5_shop_default_table}}` ADD `de_naverpay_sendcost` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_event_table}}
-- @if-column-missing {{g5_shop_event_table}} ev_mobile_list_row
ALTER TABLE `{{g5_shop_event_table}}` ADD `ev_mobile_list_row` int(11) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_item_table}}
-- @if-column-missing {{g5_shop_item_table}} it_seo_title
ALTER TABLE `{{g5_shop_item_table}}` ADD `it_seo_title` varchar(200) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_item_table}}
-- @if-column-missing {{g5_shop_item_table}} it_shop_memo
ALTER TABLE `{{g5_shop_item_table}}` ADD `it_shop_memo` text NOT NULL;
-- @if-table-exists {{g5_shop_item_table}}
-- @if-column-missing {{g5_shop_item_table}} ec_mall_pid
ALTER TABLE `{{g5_shop_item_table}}` ADD `ec_mall_pid` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_item_use_table}}
-- @if-column-missing {{g5_shop_item_use_table}} is_reply_subject
ALTER TABLE `{{g5_shop_item_use_table}}` ADD `is_reply_subject` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_item_use_table}}
-- @if-column-missing {{g5_shop_item_use_table}} is_reply_content
ALTER TABLE `{{g5_shop_item_use_table}}` ADD `is_reply_content` text NOT NULL;
-- @if-table-exists {{g5_shop_item_use_table}}
-- @if-column-missing {{g5_shop_item_use_table}} is_reply_name
ALTER TABLE `{{g5_shop_item_use_table}}` ADD `is_reply_name` varchar(25) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_order_table}}
-- @if-column-missing {{g5_shop_order_table}} od_other_pay_type
ALTER TABLE `{{g5_shop_order_table}}` ADD `od_other_pay_type` varchar(100) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_personalpay_table}}
-- @if-column-missing {{g5_shop_personalpay_table}} pp_email
ALTER TABLE `{{g5_shop_personalpay_table}}` ADD `pp_email` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_personalpay_table}}
-- @if-column-missing {{g5_shop_personalpay_table}} pp_hp
ALTER TABLE `{{g5_shop_personalpay_table}}` ADD `pp_hp` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_personalpay_table}}
-- @if-column-missing {{g5_shop_personalpay_table}} pp_casseqno
ALTER TABLE `{{g5_shop_personalpay_table}}` ADD `pp_casseqno` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_personalpay_table}}
-- @if-column-missing {{g5_shop_personalpay_table}} pp_cash
ALTER TABLE `{{g5_shop_personalpay_table}}` ADD `pp_cash` tinyint(4) NOT NULL DEFAULT '0';
-- @if-table-exists {{g5_shop_personalpay_table}}
-- @if-column-missing {{g5_shop_personalpay_table}} pp_cash_no
ALTER TABLE `{{g5_shop_personalpay_table}}` ADD `pp_cash_no` varchar(255) NOT NULL DEFAULT '';
-- @if-table-exists {{g5_shop_personalpay_table}}
-- @if-column-missing {{g5_shop_personalpay_table}} pp_cash_info
ALTER TABLE `{{g5_shop_personalpay_table}}` ADD `pp_cash_info` text NOT NULL;
-- @if-table-missing {{member_cert_history_table}}
CREATE TABLE `{{member_cert_history_table}}` (
  `ch_id` int(11) NOT NULL auto_increment,
  `mb_id` varchar(20) NOT NULL DEFAULT '',
  `ch_name` varchar(255) NOT NULL DEFAULT '',
  `ch_hp` varchar(255) NOT NULL DEFAULT '',
  `ch_birth` varchar(255) NOT NULL DEFAULT '',
  `ch_type` varchar(20) NOT NULL DEFAULT '',
  `ch_datetime` datetime NOT NULL default '0000-00-00 00:00:00',
  PRIMARY KEY (`ch_id`),
  KEY `mb_id` (`mb_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;
