# 문자 업체 추가(업체 등록 방식)

그누보드의 문자·알림톡 발송은 등록된 문자 업체로 보냅니다. 알리고·비즈뿌리오·솔라피·아이코드(문자 전용)가 기본으로 들어 있습니다. 다른 업체는 `extend/`에 업체 파일 하나를 두어 붙입니다. 공통 코드(발송 지점, 관리자 설정 화면, 설정 저장, 알림톡 설정)는 고치지 않습니다.

## 붙이는 방법

1. 관리자 > DB업그레이드에서 `20261217_004_sms_provider_config` 마이그레이션을 실행합니다. 업체 계정 값을 저장할 `cf_sms_provider_config` 컬럼이 생깁니다. 새로 설치한 사이트에는 처음부터 있습니다.
2. `extend/`에 업체 파일(예: `extend/sms_mycompany.extend.php`)을 만들고 `g5_sms_register_provider()`로 업체를 등록합니다.
3. 기본환경설정 > SMS 사용에서 등록한 업체를 고르고 계정 값을 저장합니다. SMS 기본설정과 쇼핑몰설정에도 같은 업체가 나옵니다.

```php
<?php
if (!defined('_GNUBOARD_')) exit;

g5_sms_register_provider('mycompany', array(
    'name' => '마이컴퍼니',
    'send' => 'mycompany_sms_send',
    'fields' => array(
        'api_id' => array('label' => 'API 아이디', 'type' => 'text', 'required' => true, 'maxlength' => 50,
            'help' => '마이컴퍼니 관리 화면에서 발급받은 API 아이디를 입력합니다.'),
        'api_key' => array('label' => 'API Key', 'type' => 'password', 'required' => true),
    ),
));

function mycompany_sms_send($recv, $send, $message, $options)
{
    $account = g5_sms_provider_config('mycompany'); // array('api_id' => ..., 'api_key' => ...)

    // 업체 API를 호출한다. $options['subject'](LMS 제목), $options['allow_lms'], $options['sendtime'](예약 unixtime)를 참고한다.

    return array(
        'success' => true,          // 업체가 발송 요청을 접수했는지
        'code' => '0',              // 업체 결과 코드
        'message' => '',            // 실패 사유(관리자용 문구)
        'description' => '',
        'messagekey' => '',         // 업체 메시지 키(전송내역에 남는다)
        'refkey' => '',
        'type' => 'sms',            // sms, lms, at
        'rejected' => false,        // 업체가 오류 코드로 접수를 거부한 것이 확실하면 true
    );
}
```

- 업체 키는 영소문자로 시작하고 영소문자·숫자·`_`로 30자까지 씁니다. 이 값이 `cf_sms_use`에 저장됩니다.
- `fields`의 `type`은 `text`와 `password`입니다. `password` 항목은 화면에 값을 다시 보여 주지 않으며, 비워 두고 저장하면 기존 값을 유지합니다. "저장된 값 삭제"를 체크하면 지웁니다.
- `required` 항목이 모두 있어야 발송을 시도합니다(`is_sms_send()`). 다르게 판단하려면 `is_configured` 함수를 지정합니다.
- 발송 함수가 배열을 돌려주지 않으면 발송 실패(`E_PROVIDER`)로 처리합니다.
- 알림톡 결과의 `rejected`가 `true`이면 `g5_sms_send()`가 같은 내용을 문자로 한 번 더 보냅니다. 시간 초과, 연결 끊김, 5xx, 해석할 수 없는 응답처럼 접수 여부를 알 수 없을 때는 넣지 않습니다. 넣으면 같은 알림이 두 번 갈 수 있습니다.
- 응답을 받지 못했으면 `code`를 `E_HTTP`, 응답을 해석하지 못했으면 `E_RESPONSE`로 돌려줍니다. 관리자 화면에 "실패" 대신 "결과 확인 필요"로 표시됩니다.

## 업체 정의 항목

| 키 | 필수 | 설명 |
|---|---|---|
| `name` | 필수 | 관리자 화면에 보일 업체 이름 |
| `send` | 필수 | 발송 함수 `function($recv, $send, $message, $options)` |
| `signup_url` | | 업체 가입·안내 페이지 주소(`http`, `https`). SMS 사용에서 업체를 고르면 옆에 [가입하기] 버튼이 나온다 |
| `file` | | 함수를 부르기 전에 불러올 파일 |
| `fields` | | 계정 설정 항목. 값은 `g5_sms_provider_config('업체 키')`로 읽는다 |
| `config_rows`, `config_sql` | | `fields` 대신 직접 만든 설정 화면 파일과 저장 SQL 조각 함수(알리고·비즈뿌리오·아이코드가 쓴다) |
| `is_configured` | | 계정 설정 여부 함수 |
| `success_code` | | 데모 사이트에서 접수로 기록할 성공 코드 |
| `alimtalk` | | 알림톡을 보낼 수 있으면 `true`. 이때 발송 함수는 `$options['alimtalk']`(senderkey, templatecode, title, message, button, vars, 대체 문자 정보)를 처리해야 한다 |
| `button_types` | | 보낼 수 있는 알림톡 버튼 유형 배열(기본: 카카오 전체 유형) |
| `booking_check` | | 예약 시각 검사 함수 `function($time)`. 오류 문구를 돌려주면 SMS 관리 예약 발송을 막는다 |
| `remain` | | 쇼핑몰 현황의 SMS 잔여 문구 함수 |
| `alimtalk_profiles` | | 카카오채널 목록 함수. 알림톡 설정 화면에 [이 채널 사용] 목록이 나온다 |
| `alimtalk_templates` | | 승인된 템플릿 목록 함수 `function($senderkey)`. 알림톡 설정 화면에 [업체에서 불러오기] 버튼이 나온다. 가져온 템플릿은 관리자 입력과 같은 규칙(코드·길이·버튼)으로 검사한다 |

`alimtalk`이 없는 업체를 고르면 알림톡 설정 화면이 "알림톡 발송을 지원하지 않습니다"로 바뀌고, 모든 알림을 문자로 보냅니다. 기본 업체 중에서는 아이코드가 여기에 해당합니다.

## 그 밖의 참고

- 같은 키로 다시 등록하면 정의를 바꿉니다. 기본 업체의 동작을 바꿀 때도 `g5_sms_provider('aligo')`로 기본 정의를 받아 고친 뒤 다시 등록하면 됩니다.
- `g5_sms_send()`는 접수하지 못한 자동 알림을 `sms_failure` 테이블에 남깁니다. 남기지 않으려면 `$options['log_failure']`를, 거부된 알림톡을 문자로 다시 보내지 않으려면 `$options['alimtalk_fallback']`을 `false`로 넘깁니다. 문자로 대신 보낸 결과에는 알림톡 실패 사유가 `alimtalk_code`, `alimtalk_message`로 들어 있습니다.
- 새 업체도 회원 이름·휴대폰번호를 처리하는 개인정보 처리위탁 수탁자입니다. 운영자는 개인정보처리방침의 처리위탁 항목에 업체를 적어야 합니다.
- 솔라피는 `fields` 정의로 붙인 업체입니다. 알림톡까지 지원하는 업체를 만들 때 `lib/solapi.lib.php`를 예로 볼 수 있습니다.
- 단위 검사 `tests/sms_provider_registry_test.php`가 가상 업체를 등록해 발송·설정 화면·설정 저장·예약·알림톡 동작을 확인합니다.
