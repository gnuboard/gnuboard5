# 솔라피 문자 발송 연동

SMS 발송 업체로 솔라피(SOLAPI)를 선택하면 솔라피 메시지 API로 SMS·LMS를 보내고, 설정하면 자동 알림을 카카오 알림톡으로 보냅니다. 솔라피도 회원 이름·휴대폰번호를 처리하는 개인정보 처리위탁 수탁자이므로, 개인정보처리방침의 처리위탁 항목에 적어야 합니다. 자세한 내용은 `docs/aligo-sms.md`의 개인정보 처리위탁 절과 같습니다.

## 설정

1. 관리자 > DB업그레이드를 실행해 `20261217_004_sms_provider_config` 마이그레이션을 적용합니다. 계정 값을 저장할 `cf_sms_provider_config` 컬럼이 생깁니다. 솔라피 전용 컬럼은 없습니다.
2. 솔라피 콘솔(https://console.solapi.com)에서 다음을 준비합니다. 아직 가입하지 않았다면 SMS 사용에서 솔라피를 고른 뒤 옆에 나오는 [솔라피 가입하기] 버튼으로 솔라피 홈페이지를 열 수 있습니다.
   - [개발] > [API Key]에서 API Key와 API Secret을 만듭니다. 키마다 권한이 따로 있으므로 쓰는 기능의 권한을 켭니다. 권한이 없으면 `이 API Key 에는 … 권한이 없습니다.(코드 Forbidden)`로 실패합니다.
     - 문자 발송: `message:write`, `message:send-sms`, `message:send-lms`
     - 알림톡 발송: `message:send-ata`(대체 문자를 쓰면 위 문자 권한도 필요)
     - 채널·템플릿 불러오기: `kakao:read`
     - 쇼핑몰 현황의 잔액 표시: `cash:read`
   - [발신번호]에 쇼핑몰 대표전화, 1:1문의 발신번호, SMS 관리 회신번호로 쓸 번호를 등록합니다. 등록하지 않은 번호로는 보낼 수 없습니다.
   - 잔액을 충전합니다.
3. 기본환경설정 > SMS(또는 쇼핑몰설정 > SMS 설정, SMS 관리 > SMS 기본설정)에서 SMS 사용을 **솔라피**로 바꾸고 API Key와 API Secret을 입력합니다. API Secret은 저장 후 화면에 표시하지 않으며, 비워 두고 저장하면 기존 값을 유지합니다.
4. SMS 전송유형을 정합니다. SMS는 90바이트에서 자르고, LMS는 90바이트를 넘으면 2000바이트까지 LMS로 보냅니다.

솔라피는 요청 시각을 검사합니다. 서버 시각이 실제 시각과 15분 넘게 다르면 모든 요청이 거부되므로 서버의 시각 동기화를 확인합니다.

## 알림톡

설정 화면과 알림별 변수는 `docs/alimtalk.md`를 참고합니다. 솔라피에서는 값의 이름이 다릅니다.

| 알림톡 설정 화면 | 솔라피에서 쓰는 이름 |
|---|---|
| 발신 프로필 키 | 채널 ID(`pfId`, `channelId`) |
| 템플릿 코드 | 템플릿 ID(`templateId`) |

1. 솔라피 콘솔의 카카오 메뉴에서 카카오톡 채널을 연동합니다.
2. 알림마다 보낼 문구를 템플릿으로 등록하고 검수를 요청합니다. 변수는 그누보드가 채우는 이름 그대로(`#{이름}`, `#{주문번호}` 등) 등록합니다.
3. 관리자 > SMS 관리 > 알림톡 설정에서 채널 목록의 [이 채널 사용]을 누르고 저장한 뒤, [솔라피에서 불러오기]로 템플릿을 가져와 알림에 연결합니다.

- 그누보드는 템플릿 ID와 변수 값만 보냅니다. 실제 본문과 버튼은 솔라피에 등록된 템플릿이 쓰이므로, 알림톡 설정 화면에서 본문이나 버튼만 고쳐도 발송 내용은 바뀌지 않습니다. 솔라피에서 템플릿이 바뀌면 다시 불러옵니다.
- 변수를 채운 본문과 강조표기 제목을 더해 1000자까지 보냅니다. 넘으면 알림톡 대신 기존 문자 문구를 문자로 보냅니다.
- 알림톡이 실패하면 솔라피가 기존 문자 문구로 대체 발송합니다(`replacements`).
- 버튼은 WL, AL, DS, BK, MD, BC, BT, AC를 쓸 수 있습니다. BK, MD, BC, BT는 상담톡을 쓰는 채널에서만 됩니다.
- 불러오기는 지금 발송할 수 있는 템플릿만 가져옵니다. 이미지형, 아이템 리스트형, 바로연결 템플릿은 건너뜁니다.

## 발송 결과

`statusCode 2000`은 솔라피가 요청을 접수했다는 뜻이며, SMS 관리 전송내역의 "성공"도 같은 뜻입니다. 단말 도달 여부는 솔라피 콘솔의 발송 내역에서 확인합니다. 전송내역의 로그에는 솔라피 `messageId`가 `messagekey`로, `groupId`가 `refkey`로 남습니다. 자동 알림은 그누보드에 기록하지 않습니다.

예약 발송은 솔라피의 예약 기능(`scheduledDate`)을 씁니다. 솔라피 문서에 예약 가능 기간이 나와 있지 않아 그누보드에서는 기간을 제한하지 않습니다.

## 개발 참고

- API 처리: `lib/solapi.lib.php`. PHP curl 확장이 필요하고 솔라피 SDK는 쓰지 않습니다. 요청마다 HMAC-SHA256 서명을 새로 만듭니다.
- 발송: `POST /messages/v4/send-many/detail`. 조회: `/kakao/v2/channels`, `/kakao/v2/templates/sendable`, `/cash/v1/balance`. 채널 목록과 잔액은 관리자 화면 표시용으로 10분간 캐시합니다.
- 계정 값: `g5_sms_provider_config('solapi')`의 `api_key`, `api_secret`
- 훅: `solapi_send_request`(요청 배열 변경), `g5_sms_send_after`(발송 결과 수신)
- 상수: `G5_SOLAPI_TIMEOUT`(요청 대기 시간), `G5_SOLAPI_API_URL`(대역 서버 시험용)
- 단위 검사: `php tests/solapi_lib_test.php`(대역 API 서버를 127.0.0.1에 띄움)
- 사양 출처: https://solapi.com/developers/api/messages , https://solapi.com/developers/api/messages-ata , https://solapi.com/developers/api/authentication-api-key
