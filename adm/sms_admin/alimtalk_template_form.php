<?php
$sub_menu = "900150";
include_once("./_common.php");
include_once(G5_LIB_PATH.'/sms.lib.php');

auth_check_menu($auth, $sub_menu, "w");

if (!g5_sms_provider_has(null, 'alimtalk')) {
    alert('SMS 사용을 알림톡을 지원하는 문자 업체로 선택한 뒤 알림톡을 설정할 수 있습니다.', './alimtalk.php');
}

if (!array_key_exists('cf_alimtalk_senderkey', $config) || !array_key_exists('cf_alimtalk', $config)) {
    alert('알림톡 설정 컬럼이 없습니다. 관리자 > DB업그레이드를 먼저 실행해 주세요.', './alimtalk.php');
}

$w = isset($_GET['w']) && $_GET['w'] === 'u' ? 'u' : '';
$code = isset($_GET['code']) && is_string($_GET['code']) ? trim($_GET['code']) : '';

$settings = g5_alimtalk_settings();
$events = g5_alimtalk_events();

$template = array('templatecode' => '', 'name' => '', 'title' => '', 'message' => '', 'button' => array());
if ($w === 'u') {
    if ($code === '' || !isset($settings['templates'][$code])) {
        alert('템플릿이 없습니다. 목록에서 다시 선택해 주세요.', './alimtalk.php');
    }
    $template = $settings['templates'][$code];
}

$linked = array();
foreach ($settings['events'] as $event => $linked_code) {
    if ($w === 'u' && $linked_code === $code && isset($events[$event])) {
        $linked[] = $events[$event]['label'];
    }
}

// 미리보기 예시 값: 모든 알림의 변수 예시를 모은다.
$sample_vars = array();
$all_vars = array();
foreach ($events as $event => $info) {
    foreach ($info['vars'] as $name => $value) {
        $name = (string) $name;
        if (!isset($sample_vars[$name])) {
            $sample_vars[$name] = $value;
            $all_vars[] = $name;
        }
    }
}
$js_events = array();
foreach ($events as $event => $info) {
    $js_events[$event] = array('label' => $info['label'], 'vars' => (object) $info['vars']);
}

$button_json = $template['button'] ? json_encode($template['button'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) : '';

$g5['title'] = '알림톡 템플릿 '.($w === 'u' ? '수정' : '추가');

add_stylesheet('<link rel="stylesheet" href="'.get_versioned_asset_url(G5_SMS5_ADMIN_URL.'/css/alimtalk.css').'">', 0);

include_once(G5_ADMIN_PATH.'/admin.head.php');

function alimtalk_admin_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>

<div class="local_desc01 local_desc">
    <p>
        <?php echo get_text(g5_sms_provider_name()); ?>에서 카카오 검수를 통과한 템플릿을 <strong>그대로</strong> 옮겨 적으세요. 띄어쓰기·줄바꿈 하나라도 다르면 발송되지 않습니다.<br>
        변수는 승인된 템플릿과 같은 이름으로 씁니다. 아래 변수 이름을 누르면 본문의 커서 위치에 넣습니다.
        <?php if ($linked) { ?><br>이 템플릿에 연결된 알림: <strong><?php echo alimtalk_admin_value(implode(', ', $linked)); ?></strong><?php } ?>
    </p>
</div>

<form name="ftemplate" method="post" action="./alimtalk_template_update.php" onsubmit="return ftemplate_submit(this);">
<input type="hidden" name="w" value="<?php echo $w; ?>">
<input type="hidden" name="old_code" value="<?php echo alimtalk_admin_value($w === 'u' ? $code : ''); ?>">

<div class="alimtalk_layout">
    <div class="tbl_frm01 tbl_wrap">
        <table>
        <caption><?php echo alimtalk_admin_value($g5['title']); ?></caption>
        <colgroup>
            <col class="grid_4">
            <col>
        </colgroup>
        <tbody>
        <tr>
            <th scope="row"><label for="templatecode">템플릿 코드<strong class="sound_only">필수</strong></label></th>
            <td>
                <?php echo help(get_text(g5_sms_provider_name())."에서 템플릿을 등록하면 받는 템플릿 코드(영문, 숫자, -, _ 32자까지)입니다."); ?>
                <input type="text" name="templatecode" value="<?php echo alimtalk_admin_value($template['templatecode']); ?>" id="templatecode" required class="required frm_input" size="35" maxlength="32">
            </td>
        </tr>
        <tr>
            <th scope="row"><label for="name">이름</label></th>
            <td>
                <?php echo help("관리자 화면에서 알아보기 위한 이름입니다. 발송 내용에는 들어가지 않습니다."); ?>
                <input type="text" name="name" value="<?php echo alimtalk_admin_value($template['name']); ?>" id="name" class="frm_input" size="40" maxlength="50">
            </td>
        </tr>
        <tr>
            <th scope="row"><label for="message">템플릿 본문<strong class="sound_only">필수</strong></label></th>
            <td>
                <div class="alimtalk_var_buttons">
                    <?php foreach ($all_vars as $name) { ?><button type="button" class="alimtalk_var" data-var="<?php echo alimtalk_admin_value($name); ?>">#{<?php echo alimtalk_admin_value($name); ?>}</button><?php } ?>
                </div>
                <textarea name="message" id="message" rows="10" required class="required"><?php echo alimtalk_admin_value($template['message']); ?></textarea>
                <div id="message_count" class="frm_info"></div>
            </td>
        </tr>
        <tr>
            <th scope="row"><label for="title">강조표기 제목</label></th>
            <td>
                <?php echo help("템플릿에 강조표기 제목을 등록했을 때만 입력합니다(최대 ".G5_ALIMTALK_TITLE_MAX_CHARS."자, 변수 사용 가능)."); ?>
                <input type="text" name="title" value="<?php echo alimtalk_admin_value($template['title']); ?>" id="title" class="frm_input" size="60" maxlength="<?php echo G5_ALIMTALK_TITLE_MAX_CHARS; ?>">
            </td>
        </tr>
        <tr>
            <th scope="row"><label for="button">버튼</label></th>
            <td>
                <?php echo help("템플릿에 버튼을 등록했다면 같은 내용으로 JSON 배열을 입력합니다(최대 ".G5_ALIMTALK_BUTTON_MAX."개). URL에도 변수를 쓸 수 있습니다.<br>".get_text(g5_sms_provider_name())."에서 쓸 수 있는 type: ".implode(', ', g5_alimtalk_button_types())."<br>예) [{\"name\":\"주문 조회\",\"type\":\"WL\",\"url_mobile\":\"https://example.com/shop/orderinquiryview.php?od_id=#{주문번호}\"}]"); ?>
                <textarea name="button" id="button" rows="6"><?php echo alimtalk_admin_value($button_json); ?></textarea>
            </td>
        </tr>
        <tr>
            <th scope="row">연결할 수 있는 알림</th>
            <td id="usable_events"></td>
        </tr>
        </tbody>
        </table>
    </div>

    <div class="alimtalk_side">
        <h3>미리보기 <small>(예시 값)</small></h3>
        <div class="at_preview" id="template_preview"></div>
        <p id="button_error" class="at_error"></p>
    </div>
</div>

<div class="btn_fixed_top">
    <a href="./alimtalk.php" class="btn btn_02">목록</a>
    <input type="submit" value="확인" class="btn_submit btn" accesskey="s">
</div>
</form>

<script src="<?php echo get_versioned_asset_url(G5_SMS5_ADMIN_URL.'/alimtalk.js'); ?>"></script>
<script>
var alimtalk_sample_vars = <?php echo json_encode((object) $sample_vars, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
var alimtalk_events = <?php echo json_encode($js_events, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
var alimtalk_max_chars = <?php echo (int) G5_ALIMTALK_MAX_CHARS; ?>;

function alimtalk_form_template(f)
{
    var buttons = [];
    var error = '';
    var raw = f.button.value.trim();

    if (raw !== '') {
        try {
            buttons = JSON.parse(raw);
            if (!Array.isArray(buttons)) {
                buttons = [];
                error = '버튼은 JSON 배열([{...}, ...])로 입력해 주세요.';
            }
        } catch (e) {
            error = '버튼 JSON 형식이 올바르지 않습니다.';
        }
    }

    return {
        template: {message: f.message.value, title: f.title.value, button: buttons},
        error: error
    };
}

function alimtalk_form_update()
{
    var f = document.ftemplate;
    var data = alimtalk_form_template(f);
    var usable = document.getElementById('usable_events');
    var names = [];
    var key;

    g5_alimtalk.render(document.getElementById('template_preview'), data.template, alimtalk_sample_vars);
    document.getElementById('button_error').textContent = data.error;
    document.getElementById('message_count').textContent = f.message.value.length + ' / ' + alimtalk_max_chars + '자 (변수를 채우기 전 기준)';

    for (key in alimtalk_events) {
        if (Object.prototype.hasOwnProperty.call(alimtalk_events, key) && g5_alimtalk.missing(data.template, alimtalk_events[key].vars).length === 0) {
            names.push(alimtalk_events[key].label);
        }
    }

    usable.textContent = '';
    if (names.length) {
        usable.appendChild(g5_alimtalk.el('span', 'alimtalk_ok', names.join(', ')));
    } else {
        usable.appendChild(g5_alimtalk.el('span', 'alimtalk_warn', '이 템플릿의 변수를 모두 채울 수 있는 알림이 없습니다. 변수 이름을 확인해 주세요.'));
    }
}

Array.prototype.forEach.call(document.querySelectorAll('.alimtalk_var'), function (btn) {
    btn.addEventListener('click', function () {
        var ta = document.ftemplate.message;
        var text = '#{' + btn.getAttribute('data-var') + '}';
        var start = ta.selectionStart || 0;
        var end = ta.selectionEnd || 0;
        ta.value = ta.value.slice(0, start) + text + ta.value.slice(end);
        ta.focus();
        ta.selectionStart = ta.selectionEnd = start + text.length;
        alimtalk_form_update();
    });
});

['message', 'title', 'button'].forEach(function (name) {
    document.ftemplate[name].addEventListener('input', alimtalk_form_update);
});
alimtalk_form_update();

function ftemplate_submit(f)
{
    if (!/^[A-Za-z0-9_\-]{1,32}$/.test(f.templatecode.value.trim())) {
        alert('템플릿 코드는 영문, 숫자, -, _ 32자까지 입력해야 합니다.');
        f.templatecode.focus();
        return false;
    }
    if (f.message.value.trim() === '') {
        alert('승인된 템플릿 본문을 입력해 주세요.');
        f.message.focus();
        return false;
    }
    if (alimtalk_form_template(f).error) {
        alert(alimtalk_form_template(f).error);
        f.button.focus();
        return false;
    }
    return true;
}
</script>

<?php
include_once(G5_ADMIN_PATH.'/admin.tail.php');
