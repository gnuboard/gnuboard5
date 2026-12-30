# 그누보드 5.6.37 이후 추가된 서버 설정

5.6.36 이후 업데이트에는 관리자 화면에 나오지 않는 설정이 여러 개 추가되었습니다. 이런 설정은 서버의 PHP 파일이나 웹 서버 설정 파일에 직접 적어야 합니다. 각 버전 안내(`docs/release-<버전>.md`)에 나누어 소개한 내용을 이 문서 하나에 모았으며, 새 버전에서 이런 설정이 추가되면 이 문서에 함께 추가합니다.

대부분은 아무것도 적지 않아도 기본값으로 동작합니다. 반드시 확인할 항목은 아래 세 가지입니다.

- **`G5_DOMAIN`(5.6.37부터 필수):** 이 값이 비어 있으면 비밀번호 찾기·메일 인증·수신 거부 메일이 발송되지 않습니다.
- **비회원 에디터 이미지 업로드(5.6.55부터 기본 차단):** 손님 글쓰기에서 에디터로 이미지를 올려야 한다면 `G5_EDITOR_UPLOAD_GUEST`를 `true`로 바꿉니다.
- **`data/.htaccess`의 `nosniff` 헤더(5.6.61):** 기존 사이트는 업데이트해도 `data/.htaccess`가 바뀌지 않으므로 직접 추가합니다.

나머지 설정은 기본값이 맞지 않을 때만 바꾸면 됩니다.

## 한눈에 보기

| 설정 | 버전 | 기본값 | 꼭 확인할 사이트 |
|---|---|---|---|
| `G5_DOMAIN` | 5.6.37 | 비어 있음 | 모든 사이트 |
| `G5_ORDER_DATA_ACCESS_TTL` | 5.6.39 | 7200초 | 결제창을 오래 띄워 두는 쇼핑몰 |
| `password_lost_rate_policy` 훅 | 5.6.42 | IP 10회/6초 등 | 관리자 설정으로 부족한 경우 |
| `shop_order_sms_rate_limits` 훅 | 5.6.67 | IP 연속 10회·6분에 1회, 수신번호 연속 3회·20분에 1회 | 한 IP에서 주문이 많이 들어오는 쇼핑몰 |
| `shop_stocksms_rate_limits` 훅 | 5.6.69 | IP 연속 10회·6분에 1회, 휴대폰 번호 연속 5회·20분에 1회 | 한 IP에서 재입고SMS 알림 신청이 많이 들어오는 쇼핑몰 |
| `G5_KCP_REST_*` | 5.6.44 / 5.6.59 | 없음 | KCP REST API를 사용하는 쇼핑몰 |
| `G5_CERT_FIND_TTL` | 5.6.51 | 600초 | 본인인증 비밀번호 찾기 사용 사이트 |
| `G5_SESSION_COOKIE_SAMESITE` | 5.6.64 | `Lax` | 결제·본인인증 후 로그인이 풀리거나 주문이 거부되는 사이트 |
| `G5_EDITOR_UPLOAD_*` | 5.6.55 | 비회원 차단 등 | 비회원 글쓰기에서 에디터 이미지를 쓰는 사이트 |
| `G5_SPREADSHEET_UPLOAD_*` | 5.6.55 | 10MiB·1만 행 등 | 대량 엑셀 업로드를 하는 쇼핑몰 |
| `G5_TLS_CA_FILE` | 5.6.55 | 없음 | 외부 HTTPS 통신이 실패하는 서버 |
| `G5_BROWSCAP_*` | 5.6.55 | 없음 | 사설 미러를 쓰는 사이트 |
| `get_sql_search_allowed_fields` 훅 | 5.6.58 | 기본 항목 | 여분필드·이메일로 검색하는 스킨 |
| `data/.htaccess` `nosniff` 헤더 | 5.6.61 | 새 설치에만 들어감 | 5.6.60 이하에서 업데이트한 Apache 사이트 |
| `G5_ALIGO_TESTMODE`, `G5_ALIGO_TIMEOUT` | 5.6.70 | 실제 발송·10초 | 알리고로 발송하는 사이트에서 연동을 시험할 때 |
| `G5_BIZPPURIO_API_URL`, `G5_BIZPPURIO_TIMEOUT` | 5.6.70 | 운영 서버·10초 | 비즈뿌리오 검수 서버로 시험하는 사이트 |
| `G5_SOLAPI_TIMEOUT` | 5.6.70.1 | 10초 | 솔라피로 발송하는 사이트에서 대기 시간을 바꿀 때 |
| `G5_ICODE_TIMEOUT` | 5.6.70 | 10초 | 아이코드로 발송하는 사이트에서 대기 시간을 바꿀 때 |
| `g5_sms_failure_mail_to` 훅 | 5.6.71 | 관리자 메일 주소 | 문자·알림톡 발송 실패 메일을 다른 주소로 받거나 받지 않으려는 사이트 |

설정을 바꾼 뒤에는 PHP 코드 캐시(OPcache 등)를 사용하는 서버라면 캐시를 비우거나 PHP를 다시 시작해야 반영됩니다.

## 설정을 적는 위치

설정마다 PHP가 그 값을 읽는 시점이 다르므로, 항목별 표의 선언 위치를 따라 주세요.

| 위치 | 설명 |
|---|---|
| `config.php` | 그누보드 기본 설정 파일입니다. 배포본에도 들어 있으므로 업데이트할 때 수정한 내용을 직접 병합해야 합니다. |
| `data/dbconfig.php` | 설치할 때 만들어지는 DB 접속 설정 파일입니다. 업데이트로 덮어쓰이지 않습니다. 맨 위의 `if (!defined('_GNUBOARD_')) exit;` 바로 아래에 적고, 파일 끝의 `?>` 뒤에는 절대 적지 않습니다. |
| `extend/` 폴더의 새 PHP 파일 | 이 폴더의 `.php` 파일은 파일명 순서대로 자동으로 읽힙니다. 직접 만든 파일(예: `extend/00_site.extend.php`)은 업데이트로 덮어쓰이지 않습니다. |
| `data/.htaccess` | 설치할 때 만들어지는 Apache 설정 파일입니다. 업데이트로 덮어쓰이지 않으므로 새 버전에서 내용이 바뀌면 직접 고쳐야 합니다. |

상수는 한 번만 선언할 수 있습니다. 같은 이름을 두 곳에 적으면 PHP 경고가 납니다. 기본값을 정해 두는 쪽은 `if (!defined(...))`로 감싸 두었으므로, 먼저 읽히는 파일에 적으면 그 값이 사용됩니다.

## 1. 사이트 주소·메일

### `G5_DOMAIN`: 보안 메일에 사용할 고정 주소 (5.6.37, 필수)

| 항목 | 내용 |
|---|---|
| 선언 위치 | `config.php` (기존 상수, 값만 채움) |
| 기본값 | `''` (비어 있음) |
| 미설정 시 | 비밀번호 재설정·회원가입 메일 인증·이메일 재인증·수신 거부 링크가 들어간 메일을 보내지 않으며, PHP 오류 로그에 기록만 남습니다. |

```php
define('G5_DOMAIN', 'https://www.example.com');
// 하위 폴더에 설치했다면 경로까지 적습니다.
// define('G5_DOMAIN', 'https://www.example.com/community');
```

- 보안 메일의 링크는 접속한 주소(Host 헤더)가 아니라 이 값으로 만듭니다(KVE-2026-2269, KVE-2026-2331).
- HTTPS로 운영하면 `https://`로 적습니다. 쿼리·공백은 넣을 수 없습니다.
- `G5_HTTPS_DOMAIN`만 설정해서는 대신할 수 없습니다.
- 여러 도메인으로 접속하는 사이트도 메일에는 이 대표 주소 하나만 사용합니다.

## 2. 회원·인증

### `G5_CERT_FIND_TTL`: 본인인증 후 비밀번호 재설정 허용 시간 (5.6.51)

| 항목 | 내용 |
|---|---|
| 선언 위치 | `config.php` 또는 `data/dbconfig.php` (`extend/`에 적으면 적용되지 않습니다) |
| 기본값 | `600` (초, 10분) |

```php
define('G5_CERT_FIND_TTL', 900); // 15분
```

본인인증으로 비밀번호를 찾은 뒤 이 시간 안에 새 비밀번호를 저장해야 합니다(KVE-2026-3199).

> 참고: 기존 상수 `G5_DISABLE_ORIGIN_CHECK`로 출처 검사를 끈 환경에서는 비밀번호 재설정에 1회용 토큰 검사만 적용됩니다. 프록시 때문에 헤더가 사라지는 특수한 경우가 아니라면 이 상수는 켜지 않는 것이 안전합니다.

### `G5_SESSION_COOKIE_SAMESITE`: 로그인 세션 쿠키의 SameSite (5.6.64)

| 항목 | 내용 |
|---|---|
| 선언 위치 | `config.php` 또는 `data/dbconfig.php` (`extend/`에 적으면 적용되지 않습니다) |
| 기본값 | `'Lax'` |
| 사용할 수 있는 값 | `'Lax'`, `'None'` (그 밖의 값은 `'Lax'`로 처리합니다) |

```php
// 결제·본인인증에서 문제가 생겼을 때만 이전 동작으로 되돌립니다.
define('G5_SESSION_COOKIE_SAMESITE', 'None');
```

- 기본값 `Lax`는 다른 사이트에서 보낸 폼(POST)·이미지·iframe 요청에 로그인 세션 쿠키를 싣지 않아, 회원이 모르게 보내는 요청 위조를 막습니다. 다른 사이트의 링크를 눌러 들어오는 경우에는 로그인이 그대로 유지됩니다.
- 결제·본인인증 업체가 POST로 돌아오는 페이지는 그누보드가 같은 주소로 한 번 더 보내 세션을 이어 줍니다. 그누보드·영카트에 기본으로 들어 있는 결제·본인인증 모듈의 복귀 페이지가 대상이며, 직접 추가한 모듈은 포함되지 않습니다.
- 5.6.63까지는 HTTPS 사이트에서 `SameSite=None`을 붙였습니다(iOS Safari·IE·구 Edge 제외). 직접 추가한 결제·인증 모듈이나 외부 서비스가 다른 사이트에서 POST로 돌아와 세션을 읽는데 로그인이 풀리거나 주문·인증이 거부되면, 이 값을 `'None'`으로 두어 이전 동작으로 되돌릴 수 있습니다. `None`은 HTTPS 사이트에서만 적용됩니다.

## 3. 에디터 이미지 업로드 제한 (5.6.55)

SmartEditor2·CHEditor5의 이미지 업로드 제한입니다(KVE-2026-3251). 기본값은 `extend/editor_upload.extend.php`에 들어 있습니다.

| 상수 | 기본값 | 설명 |
|---|---|---|
| `G5_EDITOR_UPLOAD_GUEST` | `false` | 비회원의 에디터 이미지 업로드 허용 여부 |
| `G5_EDITOR_UPLOAD_FILE_MAX_SIZE` | `20 * 1024 * 1024` (20MiB) | 파일 하나의 최대 크기. 0이면 제한하지 않음(PHP·웹 서버 업로드 상한은 그대로 적용) |
| `G5_EDITOR_UPLOAD_WINDOW` | `3600` (초) | 누적 제한을 세는 기간 |
| `G5_EDITOR_UPLOAD_MAX_FILES` | `100` | 기간 안에 세션·회원(비회원은 세션·IP)마다 올릴 수 있는 파일 수. 0이면 제한하지 않음 |
| `G5_EDITOR_UPLOAD_MAX_BYTES` | `200 * 1024 * 1024` (200MiB) | 기간 안의 누적 업로드 용량. 0이면 제한하지 않음 |
| `G5_EDITOR_UPLOAD_ADMIN_EXEMPT` | `true` | 최고관리자는 파일 수·누적 제한에서 제외(파일당 크기 제한은 적용) |

선언 위치: `config.php`, `data/dbconfig.php`, 또는 `editor_upload.extend.php`보다 이름순으로 먼저 읽히는 `extend/` 파일(예: `extend/00_site.extend.php`). `extend/editor_upload.extend.php`를 직접 고쳐도 되지만, 업데이트할 때 덮어쓰일 수 있습니다.

```php
// 손님 글쓰기 게시판에서 비회원도 에디터로 이미지를 올리도록 허용
define('G5_EDITOR_UPLOAD_GUEST', true);
```

## 4. 쇼핑몰

### `G5_ORDER_DATA_ACCESS_TTL`: 주문 임시 저장 데이터의 유효 시간 (5.6.39)

| 항목 | 내용 |
|---|---|
| 선언 위치 | `config.php`, `data/dbconfig.php`, `extend/` 어디든 가능 |
| 기본값 | `7200` (초, 2시간) |

주문서에서 결제창을 열 때 저장한 주문 데이터에 접근할 수 있는 시간입니다. 이 시간이 지나면 주문서를 다시 작성해야 합니다. 결제창을 오래 띄워 두는 결제수단을 쓰는 경우에만 늘려 주세요.

```php
define('G5_ORDER_DATA_ACCESS_TTL', 10800); // 3시간
```

### KCP REST API 인증서·개인키 (5.6.44, 내용 선언 방식은 5.6.59)

쇼핑몰설정에서 KCP 결제 연동 방식을 KCP REST API로 고른 상점만 필요합니다. 기존 KCP 결제 모듈(기본)을 쓰는 상점은 설정하지 않아도 됩니다.

| 상수 | 설명 |
|---|---|
| `G5_KCP_REST_CERT_PATH` | 서비스 인증서(.pem) 파일 경로. 웹 루트 밖이어야 합니다. |
| `G5_KCP_REST_PRIVATE_KEY_PATH` | PKCS8 개인키 파일 경로. 웹 루트 밖이어야 합니다. |
| `G5_KCP_REST_PRIVATE_KEY_PASSWORD` | 개인키 비밀번호 |
| `G5_KCP_REST_SITE_CODE` | (선택) 5자리 사이트코드. 생략하면 쇼핑몰설정의 SITE CODE를 사용하고, 테스트 결제일 때는 `T0000`(에스크로 `T0007`)을 사용합니다. |
| `G5_KCP_REST_CERT` | (5.6.59) 인증서 파일의 내용 |
| `G5_KCP_REST_PRIVATE_KEY` | (5.6.59) 개인키 파일의 내용 |

**방법 1 — 파일 경로 지정 (권장)**

```php
define('G5_KCP_REST_CERT_PATH', '/home/shop-secrets/kcp/splCert.pem');
define('G5_KCP_REST_PRIVATE_KEY_PATH', '/home/shop-secrets/kcp/splPrikeyPKCS8.pem');
define('G5_KCP_REST_PRIVATE_KEY_PASSWORD', getenv('KCP_PRIVATE_KEY_PASSWORD'));
```

**방법 2 — 웹 루트 밖에 파일을 둘 수 없는 호스팅 (5.6.59부터)**

`data/dbconfig.php`의 `if (!defined('_GNUBOARD_')) exit;` 바로 아래에 파일 내용을 그대로 붙여 넣습니다. 이 두 상수를 선언하면 방법 1의 경로 상수보다 우선합니다.

```php
define('G5_KCP_REST_CERT', '-----BEGIN CERTIFICATE-----
(splCert.pem 내용)
-----END CERTIFICATE-----');
define('G5_KCP_REST_PRIVATE_KEY', '-----BEGIN ENCRYPTED PRIVATE KEY-----
(splPrikeyPKCS8.pem 내용)
-----END ENCRYPTED PRIVATE KEY-----');
define('G5_KCP_REST_PRIVATE_KEY_PASSWORD', '개인키 비밀번호');
```

- `.pem` 파일을 웹 루트 안에 올리지 마세요. 웹 루트 안의 인증서 파일은 경로로 지정해도 사용하지 않습니다.
- `?>` 뒤에 붙여 넣으면 개인키가 모든 페이지에 그대로 출력됩니다.
- 자세한 내용은 [KCP REST API 안내](kcp-rest-api.md)를 확인해 주세요.

### 상품·배송 엑셀 업로드 제한 (5.6.55)

관리자의 상품 일괄등록, 배송 일괄처리 등에서 엑셀(xls·xlsx)을 업로드할 때 적용되는 상한입니다(KVE-2026-3262~3267). 아주 큰 파일을 올려야 할 때만 늘려 주세요.

| 상수 | 기본값 | 설명 |
|---|---|---|
| `G5_SPREADSHEET_UPLOAD_MAX_SIZE` | `10485760` (10MiB) | 업로드 파일 크기 |
| `G5_SPREADSHEET_UPLOAD_MAX_ROWS` | `10000` | 읽을 최대 행 번호(제목 행 포함) |
| `G5_SPREADSHEET_UPLOAD_MAX_UNZIP_SIZE` | `52428800` (50MiB) | xlsx 압축을 푼 합계 크기 |
| `G5_SPREADSHEET_UPLOAD_MAX_ZIP_ENTRIES` | `1000` | xlsx 안의 파일 수 |
| `G5_SPREADSHEET_UPLOAD_TIME_LIMIT` | `300` (초) | 상품 일괄등록 처리 시간 |
| `G5_SPREADSHEET_UPLOAD_MEMORY_LIMIT` | `'256M'` | PHP `memory_limit`이 무제한(-1)일 때만 적용하는 메모리 한도 |

선언 위치: `config.php`, `data/dbconfig.php`, `extend/` 어디든 가능

```php
define('G5_SPREADSHEET_UPLOAD_MAX_ROWS', 30000);
```

## 5. 서버 간 HTTPS 통신

### `G5_TLS_CA_FILE`: 외부 HTTPS 인증서 확인용 CA 파일 (5.6.55)

| 항목 | 내용 |
|---|---|
| 선언 위치 | `config.php`, `data/dbconfig.php`, `extend/` 어디든 가능 |
| 기본값 | 없음 (PHP의 `curl.cainfo`·`openssl.cafile` 설정 사용) |

5.6.55부터 현금영수증·간편인증·소셜 로그인·네이버페이·이니시스 승인 통신에서 상대 서버의 HTTPS 인증서를 확인합니다. 서버에 CA 인증서 묶음이 없거나 오래되어 이 통신들이 실패한다면 먼저 PHP 설정을 확인하고, 바꿀 수 없을 때 파일 경로를 지정합니다.

```php
define('G5_TLS_CA_FILE', '/etc/ssl/certs/cacert.pem');
```

파일이 없거나 읽을 수 없으면 이 설정은 무시됩니다.

### 알리고 문자 API 시험 모드·대기 시간 (5.6.70)

기본환경설정 > SMS에서 SMS 사용을 알리고로 선택한 사이트에서만 쓰입니다. 평소에는 설정할 필요가 없습니다.

| 상수 | 기본값 | 설명 |
|---|---|---|
| `G5_ALIGO_TESTMODE` | `false` | `true`로 정의하면 알리고에 `testmode_yn=Y`(알림톡은 `testMode=Y`)로 요청합니다. 알리고가 요청을 검사·접수하지만 실제 발송과 과금은 하지 않습니다. 시험이 끝나면 반드시 지웁니다. |
| `G5_ALIGO_TIMEOUT` | `10` | 발송·잔여 건수 조회 요청 한 번의 최대 대기 시간(초) |

### 비즈뿌리오 문자 API 주소·대기 시간 (5.6.70)

기본환경설정 > SMS에서 SMS 사용을 비즈뿌리오로 선택한 사이트에서만 쓰입니다. 운영 서버로 발송하는 사이트는 설정할 필요가 없습니다.

| 상수 | 기본값 | 설명 |
|---|---|---|
| `G5_BIZPPURIO_API_URL` | `https://api.bizppurio.com` | 비즈뿌리오 API 주소. 검수(테스트) 계정으로 시험할 때만 `https://dev-api.bizppurio.com`으로 바꿉니다. |
| `G5_BIZPPURIO_TIMEOUT` | `10` | 토큰 발급·발송 요청 한 번의 최대 대기 시간(초) |

### 솔라피 문자 API 대기 시간 (5.6.70.1)

기본환경설정 > SMS에서 SMS 사용을 솔라피로 선택한 사이트에서만 쓰입니다. 일반 사이트는 설정할 필요가 없습니다.

| 상수 | 기본값 | 설명 |
|---|---|---|
| `G5_SOLAPI_TIMEOUT` | `10` | 발송·잔액·채널·템플릿 조회 요청 한 번의 최대 대기 시간(초) |

### 아이코드 문자 발송 대기 시간 (5.6.70)

기본환경설정 > SMS에서 SMS 사용을 아이코드로 선택한 사이트에서만 쓰입니다. 일반 사이트는 설정할 필요가 없습니다.

| 상수 | 기본값 | 설명 |
|---|---|---|
| `G5_ICODE_TIMEOUT` | `10` | 문자 1건의 접속과 응답을 각각 기다리는 최대 시간(초) |

위 문자 API 상수의 선언 위치는 `config.php`, `data/dbconfig.php`, `extend/` 어디든 가능합니다.

```php
define('G5_ALIGO_TESTMODE', true);
define('G5_BIZPPURIO_API_URL', 'https://dev-api.bizppurio.com');
```

알리고 [문자 API] > [신청/인증]에 이 서버의 IP를 발송 서버 IP로 등록해야 발송할 수 있습니다. 고정 IP만 등록되며, 해외·클라우드·VPN IP는 알리고 운영자 검수(영업일 2~3일)를 거칩니다. 인증서 확인에는 위 `G5_TLS_CA_FILE` 설정이 함께 적용됩니다.

비즈뿌리오 사이트 [비즈라운지] > [모듈연동 환경설정]의 IP주소에 이 서버의 IP를 등록해야 발송할 수 있습니다. 검수 서버와 운영 서버의 접속 IP는 따로 등록합니다. 2027년 1월 27일부터 해외 IP와 VPN·프록시 같은 우회 접속은 차단되므로, 해외에 있는 서버는 비즈뿌리오에 「국외 IP 등록 신청서」를 미리 제출해야 합니다. 인증서 확인에는 위 `G5_TLS_CA_FILE` 설정이 함께 적용됩니다.

### 브라우저 정보(Browscap) 업데이트 주소 (5.6.55)

관리자의 접속자 브라우저 정보 업데이트를 사설 미러에서 받을 때만 사용합니다. 일반 사이트는 설정할 필요가 없습니다.

| 상수 | 설명 |
|---|---|
| `G5_BROWSCAP_REMOTE_INI_URL` | browscap.ini를 받을 https 주소 |
| `G5_BROWSCAP_REMOTE_VER_URL` | 버전 정보를 받을 https 주소 |
| `G5_BROWSCAP_CA_FILE` | 위 주소의 인증서를 확인할 CA 파일 경로 |

주소를 바꿔도 https 사용과 인증서·호스트 이름 검증은 그대로 적용됩니다.

## 6. 확장용 훅

`extend/` 폴더에 직접 만든 파일에서 사용합니다.

### `get_sql_search_allowed_fields`: 게시판 검색 항목 추가 (5.6.58)

5.6.58부터 게시판 검색은 제목·내용·작성자 등 정해진 항목만 허용합니다. 여분필드(`wr_1`~`wr_10`)나 이메일로 검색하는 스킨을 쓰고 있다면 업데이트 후 그 항목의 검색 결과가 나오지 않습니다. 공개해도 되는 항목만 아래처럼 추가해 주세요. `wr_ip`, `wr_password`는 추가해도 항상 제외됩니다.

```php
<?php
if (!defined('_GNUBOARD_')) exit;

function site_search_allowed_fields($fields)
{
    $fields[] = 'wr_1';
    return $fields;
}
add_replace('get_sql_search_allowed_fields', 'site_search_allowed_fields', 10, 1);
```

### `password_lost_rate_policy`: 비밀번호 찾기 요청 제한 정책 (5.6.42)

비밀번호 찾기 요청 제한은 관리자 → 환경설정 → 기본환경설정 → 기본 메일 환경 설정에서 조정할 수 있으므로 대부분 훅이 필요 없습니다. 조건에 따라 값을 바꿔야 할 때만 사용합니다.

기본 정책은 다음과 같습니다(`burst`: 연속 허용 횟수, `interval`: 1회가 회복되는 간격(초)).

```php
array(
    'ip' => array('interval' => 6, 'burst' => 10),
    'recipient' => array('interval' => 300, 'burst' => 1),
    'global' => array('interval' => 1, 'burst' => 30),
);
```

반환한 값이 올바른 형식이 아니면 비밀번호 찾기가 처리되지 않으므로 세 항목을 모두 유지해 주세요.

### `shop_order_sms_rate_limits`: 주문 완료 문자 발송 빈도 제한 (5.6.67)

SMS를 사용하는 쇼핑몰은 주문 완료 문자(주문 안내·무통장 입금계좌 안내)를 짧은 시간에 반복해서 보내지 않도록 제한합니다. 제한에 걸려도 주문은 정상 접수되고 문자만 보내지 않습니다. 기본값으로 충분하면 훅이 필요 없습니다.

기본 정책은 다음과 같습니다(`burst`: 연속 허용 횟수, `interval`: 1회가 회복되는 간격(초)). `ip`는 같은 접속(IP), `hp`는 주문서에 적은 같은 휴대폰 번호에 적용합니다.

```php
array(
    'ip' => array('scope' => 'shop_order_sms_ip', 'identity' => '<접속 IP>', 'interval' => 360, 'burst' => 10),
    'hp' => array('scope' => 'shop_order_sms_hp', 'identity' => '<휴대폰 번호>', 'interval' => 1200, 'burst' => 3),
);
```

사내에서 대량으로 주문하거나 프록시 뒤에 있어 한 IP로 주문이 많이 들어오는 쇼핑몰은 `extend/`의 직접 만든 파일에서 값을 바꿀 수 있습니다. `scope`와 `identity`는 그대로 두고 `interval`·`burst`만 바꿉니다. 항목을 `false`로 바꾸면 그 제한을 쓰지 않습니다.

```php
<?php
if (!defined('_GNUBOARD_')) exit;

function site_order_sms_rate_limits($limits)
{
    $limits['ip']['burst'] = 50;      // 같은 IP 연속 50회
    $limits['ip']['interval'] = 60;   // 이후 1분에 1회
    return $limits;
}
add_replace('shop_order_sms_rate_limits', 'site_order_sms_rate_limits', 10, 1);
```

### `shop_stocksms_rate_limits`: 재입고SMS 알림 신청 빈도 제한 (5.6.69)

재입고SMS 알림을 사용하는 쇼핑몰은 짧은 시간에 알림 신청을 반복하지 못하도록 제한합니다. 제한에 걸린 신청은 저장하지 않고 잠시 후 다시 시도하도록 안내합니다. 기본값으로 충분하면 훅이 필요 없습니다.

기본 정책은 다음과 같습니다(`burst`: 연속 허용 횟수, `interval`: 1회가 회복되는 간격(초)). `ip`는 같은 접속(IP), `hp`는 신청한 같은 휴대폰 번호에 적용합니다.

```php
array(
    'ip' => array('scope' => 'shop_stocksms_ip', 'identity' => '<접속 IP>', 'interval' => 360, 'burst' => 10),
    'hp' => array('scope' => 'shop_stocksms_hp', 'identity' => '<휴대폰 번호>', 'interval' => 1200, 'burst' => 5),
);
```

프록시 뒤에 있어 한 IP로 신청이 많이 들어오는 쇼핑몰은 `extend/`의 직접 만든 파일에서 값을 바꿀 수 있습니다. `scope`와 `identity`는 그대로 두고 `interval`·`burst`만 바꿉니다. 항목을 `false`로 바꾸면 그 제한을 쓰지 않습니다.

```php
<?php
if (!defined('_GNUBOARD_')) exit;

function site_stocksms_rate_limits($limits)
{
    $limits['ip']['burst'] = 50;      // 같은 IP 연속 50회
    $limits['ip']['interval'] = 60;   // 이후 1분에 1회
    return $limits;
}
add_replace('shop_stocksms_rate_limits', 'site_stocksms_rate_limits', 10, 1);
```

### `g5_sms_failure_mail_to`: 문자·알림톡 발송 실패 메일 받는 주소 (5.6.71)

자동으로 보내는 문자나 알림톡이 업체에 접수되지 않으면 기본환경설정의 관리자 메일 주소로 건수와 사유를 알립니다. 한 통을 보낸 뒤 1시간 동안은 보내지 않습니다. 메일발송 사용이 꺼져 있으면 보내지 않습니다. 관리자 메일 주소로 받으면 훅이 필요 없습니다.

다른 주소로 받으려면 `extend/`의 직접 만든 파일에서 주소를 돌려줍니다. 빈 값(`''`)을 돌려주면 메일을 보내지 않으며, 실패내역에는 그대로 기록됩니다.

```php
<?php
if (!defined('_GNUBOARD_')) exit;

function site_sms_failure_mail_to($email)
{
    return 'sms-alert@example.com';   // 받지 않으려면 return '';
}
add_replace('g5_sms_failure_mail_to', 'site_sms_failure_mail_to', 10, 1);
```

## 7. 웹 서버 설정

### `data/.htaccess`: 업로드 파일 형식 추측 차단 헤더 (5.6.61)

| 항목 | 내용 |
|---|---|
| 적용 위치 | `data/.htaccess` (Apache) 또는 웹 서버 설정 |
| 새 설치 | 설치 프로그램이 아래 블록을 넣은 `data/.htaccess`를 만듭니다. |
| 기존 사이트 | `data/.htaccess`는 이미 있으면 다시 만들지 않으므로, 업데이트해도 바뀌지 않습니다. 직접 추가합니다. |

`data/` 아래에는 확장자 없이 저장되는 업로드 파일(FAQ·내용·이벤트·배너 이미지 등)이 있습니다. 서버가 이 파일에 형식(Content-Type)을 붙이지 않으면 브라우저가 내용을 보고 HTML로 해석할 수 있습니다. 5.6.61부터는 관리자 이미지 업로드에서 실제 이미지가 아닌 파일을 거부하고(KVE-2026-3495), 아래 헤더로 브라우저의 형식 추측도 막습니다.

Apache 사이트는 `data/.htaccess`의 `RedirectMatch 403 /session/.*` 줄 바로 위에 아래 블록을 추가합니다. `mod_headers`가 꺼진 서버에서는 무시되므로 오류가 나지 않습니다.

```apache
<IfModule mod_headers.c>
Header set X-Content-Type-Options "nosniff"
</IfModule>
```

- `AllowOverride None`으로 `.htaccess`를 읽지 않는 Apache 서버나 Nginx 서버에는 `.htaccess`가 적용되지 않습니다. 이런 서버는 웹 서버 설정에서 `data` 경로(또는 사이트 전체)에 같은 응답 헤더를 지정합니다. Nginx라면 `data` 경로를 처리하는 기존 `location` 블록에 아래 한 줄을 추가합니다. 새 `location` 블록을 따로 만들면 기존의 PHP 실행 차단 규칙이 적용되지 않을 수 있습니다.

```nginx
add_header X-Content-Type-Options "nosniff" always;
```

- 사이트 전체에 이미 `X-Content-Type-Options: nosniff`를 보내고 있다면 추가하지 않아도 됩니다.
