# 알리고 문자 발송 연동

그누보드의 SMS 발송 업체로 알리고, 비즈뿌리오, 솔라피, 아이코드 중에서 선택할 수 있습니다. 알리고 문자 API로 SMS·LMS를 보내고, 설정하면 자동 알림을 알리고 카카오 알림톡 API로 보냅니다.

> 아이코드도 계속 선택할 수 있지만 문자 전용이라 알림톡은 보낼 수 없습니다. 기존에 아이코드를 쓰던 사이트는 설정이 그대로 유지됩니다(`docs/icode-sms.md`).

## 개인정보 처리위탁

알리고·비즈뿌리오·솔라피는 문자·알림톡 발송을 위해 회원 이름과 휴대폰번호를 처리하는 개인정보 처리위탁 수탁자입니다. 제3자 제공이 아니므로 회원가입 화면에서 제3자 제공 동의를 받지 않고, 회원 엑셀 내보내기의 광고성 정보 대상 조건에도 넣지 않습니다. 대신 사이트 운영자가 개인정보처리방침(기본환경설정 > 회원가입 설정 > 개인정보처리방침)의 처리위탁 항목에 선택한 업체와 위탁 업무(문자·알림톡 발송)를 적어야 합니다.

광고성 문자 발송을 맡기는 경우에는 위탁 업무와 수탁자를 회원에게도 알려야 합니다. 회원가입 화면의 광고성 정보 수신 동의 안내(기본환경설정 > 회원가입 설정 > 광고성 정보 수신 동의 표시)에 "광고성 문자 발송 업무는 <선택한 업체>에 위탁합니다(위탁 항목: 이름, 휴대폰 번호)."가 함께 표시됩니다. 스킨을 직접 만든 사이트는 `tpl_promotion` 안내에 같은 문구를 넣어야 합니다.

## 설정

1. 관리자 > 환경설정 > DB업그레이드를 실행해 `20261217_001_aligo_config` 마이그레이션을 적용합니다. `g5_config`에 `cf_aligo_user_id`, `cf_aligo_api_key` 컬럼이 추가됩니다.
2. 알리고 사이트에서 다음을 준비합니다. 아직 가입하지 않았다면 SMS 사용에서 알리고를 고른 뒤 옆에 나오는 [알리고 가입하기] 버튼으로 알리고 홈페이지를 열 수 있습니다.
   - [문자 API] > [신청/인증]에서 API를 신청하고 API Key를 발급받습니다. 같은 화면에서 이 서버의 IP를 발송 서버 IP로 등록합니다.
     - 고정 IP만 등록할 수 있습니다.
     - 해외·클라우드·VPN IP는 알리고 운영자 검수(영업일 2~3일)를 거쳐야 쓸 수 있습니다. 국내 IP라도 클라우드·VPN 환경이면 별도 등록 신청이 필요할 수 있습니다.
   - 발신번호 사전 등록(쇼핑몰 대표전화, 1:1문의 발신번호, SMS 관리 회신번호로 쓸 번호). [발신번호] > [발신번호 관리]에서 서류를 제출해 승인받습니다. 승인 전 번호로 보내면 `등록/인증되지 않은 발신번호입니다.(코드 -103)`로 실패합니다.
     - [발신번호] > [API발신번호 사후인증]은 등록된 번호를 API로 보낼 때 받는 추가 인증입니다. 인증 전에도 발송되지만, 번호별 인증 기한을 넘기면 인증할 때까지 API 발송이 제한될 수 있으므로 기한 안에 인증합니다. 발신번호 등록과 사후인증은 API로 할 수 없고 알리고 사이트에서만 합니다.
   - 충전금. 알리고는 선불 충전 방식입니다.
3. 관리자 > 환경설정 > 기본환경설정 > SMS(또는 쇼핑몰설정 > SMS 설정, SMS 관리 > SMS 기본설정)에서 SMS 사용을 **알리고**로 바꾸고 알리고 아이디와 API Key를 입력합니다.
   - API Key는 저장 후 화면에 표시하지 않습니다. 비워 두고 저장하면 기존 키를 유지하고, "저장된 API Key 삭제"를 체크하면 지웁니다.
   - 저장하면 같은 화면에 알리고 발송 가능 건수(SMS·LMS)가 표시됩니다. 조회에 실패하면 알리고가 돌려준 사유가 나옵니다.
4. SMS 전송유형을 정합니다.
   - SMS: EUC-KR 기준 90바이트까지 보내고, 넘는 내용은 잘라서 SMS로 보냅니다.
   - LMS: 90바이트 이하는 SMS, 넘으면 2000바이트까지 LMS로 보냅니다. 2000바이트를 넘는 내용은 잘립니다.

실제로 보내지 않고 연동을 시험하려면 `G5_ALIGO_TESTMODE` 상수를 `true`로 정의합니다. 자세한 내용은 `docs/server-settings.md`를 참고합니다.

## 발송 지점

SMS 사용이 알리고이면 아래 알림을 알리고로 보냅니다. 발송 문구와 사용 여부는 쇼핑몰설정 등 기존 SMS 설정을 따릅니다.

| 지점 | 파일 |
|---|---|
| 회원가입 축하 | `skin/member/basic`, `mobile/skin/member/basic`, `theme/basic` 회원 스킨의 `register_form_update.tail.skin.php` |
| 주문 접수·무통장 입금계좌 안내 | `shop/orderformupdate.php`, `mobile/shop/orderformupdate.php` |
| 토스 가상계좌 재입금 안내 | `shop/settle_toss_common.php` |
| 입금 확인·배송 안내 | `adm/shop_admin/orderlistupdate.php`, `orderdeliveryupdate.php`, `ordersms.inc.php` |
| 쿠폰 발행, 재고 입고, 상품문의 답변 | `adm/shop_admin/couponformupdate.php`, `itemstocksmsupdate.php`, `itemqaformupdate.php` |
| 1:1문의 등록·답변 | `bbs/qawrite_update.php` |
| SMS 관리 문자보내기·재전송 | `adm/sms_admin/sms_write_send.php`, `history_send.php` |

직접 만든 회원 스킨에서 `register_form_update.tail.skin.php`를 고쳐 쓰고 있다면, 기본 스킨처럼 `g5_sms_is_api_provider()` 분기를 추가해야 회원가입 문자가 알리고로 나갑니다.

## 알림톡

설정 화면과 알림별 변수, 동작은 `docs/alimtalk.md`(업체 공통)를 참고합니다. 알리고에서 준비할 것은 다음과 같습니다.

1. 카카오 비즈니스에서 카카오톡 채널(비즈니스 채널)을 만들고, 채널 관리자 알림을 받을 휴대폰 번호를 등록합니다.
2. 알리고 사이트의 알림톡 메뉴에서 카카오채널을 인증·등록합니다(API로도 할 수 있습니다). 등록하면 발신 프로필 키(senderkey)가 발급됩니다. 문자 API와 같은 API Key·발송 서버 IP를 씁니다.
3. 알리고 사이트에서 알림마다 보낼 문구를 템플릿으로 등록하고 검수를 요청합니다(카카오 검수 4~5일). 변수는 그누보드가 채우는 이름 그대로(`#{이름}`, `#{주문번호}` 등) 등록합니다.
4. 관리자 > SMS 관리 > 알림톡 설정에서 채널 목록의 [이 채널 사용]으로 발신 프로필 키를 넣고 저장한 뒤, [알리고에서 불러오기]로 승인된 템플릿을 가져와 알림에 연결합니다.

- 알림톡은 `https://kakaoapi.aligo.in/akv10/alimtalk/send/`로 보내며, 응답 `code 0`이 접수입니다. 실패하면 알리고가 `failover=Y`로 대체 문자를 보냅니다.
- 템플릿 불러오기는 승인(APR)되고 중단되지 않은 템플릿만 가져옵니다. 강조표기형(TEXT)의 제목은 강조표기 제목으로 가져오고, 지원하지 않는 버튼이 있는 템플릿은 건너뜁니다.
- `G5_ALIGO_TESTMODE`를 `true`로 정의하면 알림톡도 `testMode=Y`로 보냅니다.

## 발송 결과

알리고 API는 발송 요청을 받으면 바로 `result_code 1`(접수)과 `msg_id`를 돌려주고, 실제 단말 도달 결과는 알리고 사이트의 전송결과에서 확인합니다. 이 연동은 접수 결과만 기록합니다.

- SMS 관리 전송내역의 "성공"은 알리고가 접수했다는 뜻입니다. 실패로 기록되면 메모에 알리고가 돌려준 사유와 코드(인증오류 등)가 남습니다.
- 전송내역의 로그에는 알리고 `msg_id`를 `messagekey`로 남깁니다. 알리고 사이트의 전송결과에서 이 값으로 도달 여부를 확인합니다.
- SMS 관리 문자보내기의 예약 발송은 현재 시각보다 10분 이후만 가능합니다. 재전송은 즉시 발송합니다.
- 자동 알림(회원가입·주문 등)은 그누보드에 기록하지 않습니다. 알리고 사이트의 전송결과에서 확인합니다.

## 개발 참고

- 공통 발송 함수: `lib/sms.lib.php`의 `g5_sms_send($recv, $send, $message, $options)`. 모든 문자·알림톡 발송 지점이 이 함수로 보냅니다.
- 업체 등록 방식: 업체 목록과 업체별 기능은 `lib/common.lib.php`의 업체 등록부(`g5_sms_builtin_providers()`, `g5_sms_register_provider()`)에 있습니다. 다른 업체를 붙이는 방법은 `docs/sms-provider.md`를 봅니다.
  - `$options`: `subject`(LMS 제목, 44바이트까지), `allow_lms`(기본값: 전송유형이 LMS인지), `sendtime`(예약 unixtime), `alimtalk_event`·`alimtalk_vars`(알림톡, `docs/alimtalk.md` 참고)
  - 반환값: `success`, `code`(알리고 `result_code` 또는 `E_*`), `message`(관리자용 문구), `messagekey`(알리고 `msg_id`), `type`
- API 처리: `lib/aligo.lib.php`. 요청은 `application/x-www-form-urlencoded` POST이며, `msg_type`을 그누보드가 바이트 수로 직접 정해 보냅니다. 발송 가능 건수(`/remain/`)는 관리자 화면 표시용으로 10분간 캐시합니다.
- 훅: `aligo_send_request`(문자 요청 배열 변경), `aligo_alimtalk_send_request`(알림톡 요청 배열 변경), `g5_sms_send_after`(발송 결과 수신)
- 단위 검사: `php tests/aligo_lib_test.php`(PHP curl 확장 필요, 대역 API 서버를 127.0.0.1에 띄움)
- 사양 출처: https://smartsms.aligo.in/admin/api/spec.html , https://smartsms.aligo.in/alimapi.html
