-- @description 자동 알림(문자·알림톡) 발송 실패 기록 테이블 추가
-- @if-table-missing {{sms_failure_table}}
CREATE TABLE `{{sms_failure_table}}` (
  `sf_id` int(11) NOT NULL AUTO_INCREMENT,
  `sf_datetime` datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  `sf_status` varchar(10) NOT NULL DEFAULT '',
  `sf_provider` varchar(30) NOT NULL DEFAULT '',
  `sf_event` varchar(50) NOT NULL DEFAULT '',
  `sf_ref` varchar(50) NOT NULL DEFAULT '',
  `sf_type` varchar(10) NOT NULL DEFAULT '',
  `sf_hp` varchar(20) NOT NULL DEFAULT '',
  `sf_code` varchar(50) NOT NULL DEFAULT '',
  `sf_message` varchar(255) NOT NULL DEFAULT '',
  `sf_mail` tinyint(4) NOT NULL DEFAULT '0',
  PRIMARY KEY (`sf_id`),
  KEY `sf_datetime` (`sf_datetime`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;
