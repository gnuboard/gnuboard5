<?php
$sub_menu = "900150";
include_once("./_common.php");
include_once(G5_LIB_PATH.'/sms.lib.php');

auth_check_menu($auth, $sub_menu, "r");

$g5['title'] = "알림톡 설정";

add_stylesheet('<link rel="stylesheet" href="'.get_versioned_asset_url(G5_SMS5_ADMIN_URL.'/css/alimtalk.css').'">', 0);

include_once(G5_ADMIN_PATH.'/admin.head.php');

$has_columns = array_key_exists('cf_alimtalk_senderkey', $config) && array_key_exists('cf_alimtalk', $config);
$settings = $has_columns ? g5_alimtalk_settings() : array('templates' => array(), 'events' => array());
$events = g5_alimtalk_events();
$provider_name = get_text(g5_sms_provider_name());
// 승인된 템플릿 불러오기·카카오채널 목록은 업체 정의에 기능이 있을 때만 쓴다.
$can_import_templates = g5_sms_provider_has(null, 'alimtalk_templates');
$can_list_profiles = g5_sms_provider_has(null, 'alimtalk_profiles');

function alimtalk_admin_value($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function alimtalk_admin_var_list($names)
{
    $html = '';
    foreach ($names as $name) {
        $html .= '<code>#{'.alimtalk_admin_value($name).'}</code>';
    }
    return $html;
}
?>

<?php if (!g5_sms_is_api_provider()) { ?>
<section>
    <h2 class="h2_frm">알림톡을 사용할 수 없습니다.</h2>
    <div class="local_desc01 local_desc">
        <p>
            알림톡은 선택한 문자 업체로 발송합니다.<br>
            <a href="../config_form.php#anc_cf_sms" class="btn_frmline">환경설정 &gt; 기본환경설정 &gt; SMS설정</a>에서 SMS 사용을 문자 업체로 바꾸고 계정을 저장해 주세요.
        </p>
    </div>
</section>
<?php } else if (!g5_sms_provider_has(null, 'alimtalk')) { ?>
<section>
    <h2 class="h2_frm">알림톡을 사용할 수 없습니다.</h2>
    <div class="local_desc01 local_desc">
        <p><?php echo $provider_name; ?> 연동은 알림톡 발송을 지원하지 않습니다. 모든 알림을 문자(SMS/LMS)로 보냅니다.<br>
            알림톡을 보내려면 <a href="../config_form.php#anc_cf_sms" class="btn_frmline">환경설정 &gt; 기본환경설정 &gt; SMS설정</a>에서 알림톡을 지원하는 문자 업체를 선택해 주세요. 저장해 둔 알림톡 설정은 그대로 남아 있습니다.</p>
    </div>
</section>
<?php } else if (!$has_columns) { ?>
<section>
    <h2 class="h2_frm">알림톡 설정 컬럼이 없습니다.</h2>
    <div class="local_desc01 local_desc">
        <p><a href="../dbupgrade.php" class="btn_frmline">관리자 &gt; DB업그레이드</a>를 먼저 실행해 주세요.</p>
    </div>
</section>
<?php } else {
    // 템플릿마다 연결된 알림
    $linked_events = array();
    foreach ($settings['events'] as $event => $code) {
        if (isset($events[$event])) {
            $linked_events[$code][] = $events[$event]['label'];
        }
    }

    $js_templates = array_values($settings['templates']);
    $js_events = array();
    foreach ($events as $event => $info) {
        $js_events[$event] = array('label' => $info['label'], 'vars' => (object) $info['vars']);
    }
?>

<div class="local_desc01 local_desc">
    <p>
        카카오 알림톡은 지금 선택한 문자 업체(<strong><?php echo $provider_name; ?></strong>)에 등록한 <strong>발신 프로필</strong>과 카카오 검수를 통과한 <strong>템플릿</strong>으로만 보낼 수 있습니다.<br>
        ① <?php echo $provider_name; ?>에서 승인된 템플릿을 아래 <strong>템플릿 목록</strong>에 똑같이 등록하고<?php echo $can_import_templates ? '([' . $provider_name . '에서 불러오기]로 한 번에 가져올 수 있습니다)' : ''; ?>, ② <strong>알림 연결</strong>에서 알림마다 보낼 템플릿을 고릅니다.
        템플릿 하나를 여러 알림에 연결할 수 있습니다.<br>
        본문의 <code>#{이름}</code> 같은 변수는 그누보드가 채워 보냅니다. 변수를 채운 본문이 승인된 템플릿과 한 글자라도 다르면 발송되지 않습니다.<br>
        템플릿을 연결하지 않은 알림은 지금처럼 문자(SMS/LMS)로 보냅니다.
        알림톡이 실패하면(카카오톡 미사용, 수신 차단 등) <?php echo $provider_name; ?>가 기존 문자 문구로 대체 발송하며, 대체 발송 요금이 따로 듭니다.<br>
        발신 프로필 키와 템플릿 코드는 문자 업체마다 따로 받습니다. 문자 업체를 바꾸면 이 화면의 값을 새 업체 값으로 다시 등록해야 합니다.
    </p>
</div>

<section id="anc_alimtalk_templates">
    <h2 class="h2_frm">템플릿 목록</h2>

    <form name="ftemplatelist" method="post" action="./alimtalk_template_update.php" onsubmit="return ftemplatelist_submit(this);">
    <input type="hidden" name="w" value="d">

    <div class="tbl_head01 tbl_wrap">
        <table>
        <caption>알림톡 템플릿 목록</caption>
        <thead>
        <tr>
            <th scope="col">
                <label for="chkall" class="sound_only">템플릿 전체</label>
                <input type="checkbox" name="chkall" value="1" id="chkall" onclick="check_all(this.form)">
            </th>
            <th scope="col">템플릿 코드</th>
            <th scope="col">이름</th>
            <th scope="col">변수</th>
            <th scope="col">연결된 알림</th>
            <th scope="col">관리</th>
        </tr>
        </thead>
        <tbody>
        <?php
        $i = 0;
        foreach ($settings['templates'] as $code => $template) {
            $code = (string) $code;
            $vars = g5_alimtalk_template_vars($template);
        ?>
        <tr class="<?php echo 'bg'.($i % 2); ?>">
            <td class="td_chk">
                <label for="chk_<?php echo $i; ?>" class="sound_only"><?php echo alimtalk_admin_value($code); ?></label>
                <input type="checkbox" name="chk[]" value="<?php echo alimtalk_admin_value($code); ?>" id="chk_<?php echo $i; ?>">
            </td>
            <td class="td_left"><?php echo alimtalk_admin_value($code); ?></td>
            <td class="td_left"><?php echo alimtalk_admin_value($template['name']); ?></td>
            <td class="td_left alimtalk_vars"><?php echo $vars ? alimtalk_admin_var_list($vars) : '<span class="alimtalk_none">없음</span>'; ?></td>
            <td class="td_left"><?php echo isset($linked_events[$code]) ? alimtalk_admin_value(implode(', ', $linked_events[$code])) : '<span class="alimtalk_none">없음</span>'; ?></td>
            <td class="td_mng td_mng_s">
                <a href="./alimtalk_template_form.php?w=u&amp;code=<?php echo urlencode($code); ?>" class="btn btn_03">수정</a>
            </td>
        </tr>
        <?php
            $i++;
        }
        if ($i === 0) {
            echo '<tr><td colspan="6" class="empty_table">등록한 템플릿이 없습니다. [템플릿 추가]로 '.$provider_name.'에서 승인된 템플릿을 등록하세요.</td></tr>';
        }
        ?>
        </tbody>
        </table>
    </div>

    <div class="btn_list01 btn_list">
        <?php if ($i > 0) { ?>
        <input type="submit" value="선택삭제" class="btn btn_02">
        <?php } ?>
        <a href="./alimtalk_template_form.php" class="btn btn_01">템플릿 추가</a>
    </div>
    </form>

    <?php if ($can_import_templates) { ?>
    <form name="ftemplateimport" method="post" action="./alimtalk_template_update.php" onsubmit="return ftemplateimport_submit(this);" class="alimtalk_import">
    <input type="hidden" name="w" value="import">
    <div class="btn_list01 btn_list">
        <input type="submit" value="<?php echo $provider_name; ?>에서 불러오기" class="btn btn_03">
        <?php echo help('저장한 발신 프로필 키로 '.$provider_name.'에서 승인된 템플릿을 가져옵니다. 같은 코드는 새 내용으로 바꾸고, '.$provider_name.'에 없는 템플릿은 지우지 않습니다.'); ?>
    </div>
    </form>
    <?php } ?>
</section>

<form name="falimtalk" method="post" action="./alimtalk_update.php" onsubmit="return falimtalk_submit(this);">

<section id="anc_alimtalk_profile">
    <h2 class="h2_frm">발신 프로필</h2>
    <div class="tbl_frm01 tbl_wrap">
        <table>
        <caption>발신 프로필</caption>
        <colgroup>
            <col class="grid_4">
            <col>
        </colgroup>
        <tbody>
        <tr>
            <th scope="row"><label for="cf_alimtalk_senderkey">발신 프로필 키</label></th>
            <td>
                <?php echo help($provider_name."에 카카오톡 채널을 발신 프로필로 등록하면 받는 발신 프로필 키(senderkey, 솔라피는 채널 ID)를 입력합니다. 비우면 알림톡을 쓰지 않고 모두 문자로 보냅니다."); ?>
                <input type="text" name="cf_alimtalk_senderkey" value="<?php echo alimtalk_admin_value($config['cf_alimtalk_senderkey']); ?>" id="cf_alimtalk_senderkey" class="frm_input" size="50" maxlength="100" autocomplete="off">
                <?php
                if ($can_list_profiles) {
                    $provider_profiles = g5_sms_provider_call(null, 'alimtalk_profiles', array(), array('success' => false, 'message' => '', 'list' => array()));
                    if (empty($provider_profiles['success'])) {
                        echo '<p class="alimtalk_warn">'.$provider_name.' 카카오채널 목록을 가져오지 못했습니다: '.alimtalk_admin_value(isset($provider_profiles['message']) ? $provider_profiles['message'] : '').'</p>';
                    } else if (empty($provider_profiles['list'])) {
                        echo '<p class="alimtalk_none">'.$provider_name.'에 등록한 카카오채널이 없습니다. '.$provider_name.' 사이트의 알림톡 메뉴에서 카카오채널을 먼저 등록하세요.</p>';
                    } else {
                ?>
                <ul class="alimtalk_profiles">
                    <?php foreach ($provider_profiles['list'] as $profile) { ?>
                    <li>
                        <button type="button" class="btn btn_02 alimtalk_profile_use" data-key="<?php echo alimtalk_admin_value($profile['senderKey']); ?>">이 채널 사용</button>
                        <?php echo alimtalk_admin_value($profile['name'].($profile['uuid'] !== '' ? ' ('.$profile['uuid'].')' : '')); ?>
                        <?php if ($profile['status'] !== 'A') { ?><span class="alimtalk_warn">사용 불가 상태(<?php echo alimtalk_admin_value($profile['status']); ?>)</span><?php } ?>
                        <?php if ($profile['senderKey'] === $config['cf_alimtalk_senderkey']) { ?><span class="alimtalk_ok">사용 중</span><?php } ?>
                    </li>
                    <?php } ?>
                </ul>
                <?php
                    }
                }
                ?>
            </td>
        </tr>
        <tr>
            <th scope="row"><label for="test_hp">테스트 수신번호</label></th>
            <td>
                <?php echo help("알림마다 있는 [테스트 발송] 버튼을 누르면 설정을 저장한 뒤 이 번호로 예시 값을 채운 알림톡을 1건 보냅니다. 실제 요금이 듭니다.<br>발신번호(대체 문자용)는 SMS 기본설정의 회신번호를 씁니다."); ?>
                <input type="text" name="test_hp" value="<?php echo alimtalk_admin_value(get_session('ss_alimtalk_test_hp')); ?>" id="test_hp" class="frm_input" size="15" maxlength="20" placeholder="010-0000-0000">
            </td>
        </tr>
        </tbody>
        </table>
    </div>
</section>

<section id="anc_alimtalk_events">
    <h2 class="h2_frm">알림 연결</h2>
    <div class="local_desc02 local_desc">
        <p>알림마다 보낼 템플릿을 고르세요. 템플릿에 그 알림에서 채울 수 없는 변수가 있으면 연결할 수 없습니다. [미리보기]는 예시 값을 채운 모습입니다.</p>
    </div>
    <div class="tbl_head01 tbl_wrap">
        <table>
        <caption>알림별 템플릿 연결</caption>
        <thead>
        <tr>
            <th scope="col">알림</th>
            <th scope="col">받는 사람</th>
            <th scope="col">쓸 수 있는 변수</th>
            <th scope="col">템플릿</th>
            <th scope="col">상태</th>
            <th scope="col">관리</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($events as $event => $info) {
            $selected = isset($settings['events'][$event]) ? $settings['events'][$event] : '';
            $id = 'alimtalk_'.$event;
            if ($selected === '') {
                $status = '<span class="alimtalk_none">문자로 발송</span>';
            } else {
                $missing = g5_alimtalk_missing_vars($event, $settings['templates'][$selected]);
                $status = $missing
                    ? '<span class="alimtalk_warn">채울 수 없는 변수: #{'.alimtalk_admin_value(implode('}, #{', $missing)).'}</span>'
                    : '<span class="alimtalk_ok">알림톡으로 발송</span>';
            }
        ?>
        <tr id="anc_<?php echo alimtalk_admin_value($id); ?>" class="alimtalk_event_row" data-event="<?php echo alimtalk_admin_value($event); ?>">
            <td class="td_left"><label for="<?php echo alimtalk_admin_value($id); ?>"><?php echo alimtalk_admin_value($info['label']); ?></label></td>
            <td class="td_left"><?php echo alimtalk_admin_value($info['recipient']); ?></td>
            <td class="td_left alimtalk_vars"><?php echo alimtalk_admin_var_list(array_map('strval', array_keys($info['vars']))); ?></td>
            <td>
                <select name="alimtalk_event[<?php echo alimtalk_admin_value($event); ?>]" id="<?php echo alimtalk_admin_value($id); ?>" class="alimtalk_select">
                    <option value="">(문자로 발송)</option>
                    <?php foreach ($settings['templates'] as $code => $template) {
                        $code = (string) $code;
                        $label = $code.($template['name'] !== '' ? ' '.$template['name'] : '');
                    ?>
                    <option value="<?php echo alimtalk_admin_value($code); ?>"<?php echo $code === $selected ? ' selected' : ''; ?>><?php echo alimtalk_admin_value($label); ?></option>
                    <?php } ?>
                </select>
            </td>
            <td class="td_left alimtalk_status"><?php echo $status; ?></td>
            <td class="td_mng">
                <button type="button" class="btn btn_02 alimtalk_preview_btn">미리보기</button>
                <button type="submit" name="test_event" value="<?php echo alimtalk_admin_value($event); ?>" class="btn btn_03">테스트 발송</button>
            </td>
        </tr>
        <tr class="alimtalk_preview_row" hidden>
            <td colspan="6"><div class="at_preview"></div></td>
        </tr>
        <?php } ?>
        </tbody>
        </table>
    </div>
</section>

<div class="btn_fixed_top">
    <input type="submit" value="확인" class="btn_submit btn" accesskey="s">
</div>
</form>

<script src="<?php echo get_versioned_asset_url(G5_SMS5_ADMIN_URL.'/alimtalk.js'); ?>"></script>
<script>
var alimtalk_templates = {};
(<?php echo json_encode($js_templates, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>).forEach(function (t) {
    alimtalk_templates[t.templatecode] = t;
});
var alimtalk_events = <?php echo json_encode($js_events, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

function alimtalk_row_update(row)
{
    var event = row.getAttribute('data-event');
    var code = row.querySelector('.alimtalk_select').value;
    var status = row.querySelector('.alimtalk_status');
    var preview = row.nextElementSibling;
    var template = alimtalk_templates[code];
    var missing;

    status.textContent = '';
    if (!template) {
        status.appendChild(g5_alimtalk.el('span', 'alimtalk_none', '문자로 발송'));
        preview.hidden = true;
        return;
    }

    missing = g5_alimtalk.missing(template, alimtalk_events[event].vars);
    if (missing.length) {
        status.appendChild(g5_alimtalk.el('span', 'alimtalk_warn', '채울 수 없는 변수: #{' + missing.join('}, #{') + '}'));
    } else {
        status.appendChild(g5_alimtalk.el('span', 'alimtalk_ok', '알림톡으로 발송'));
    }

    if (!preview.hidden) {
        g5_alimtalk.render(preview.querySelector('.at_preview'), template, alimtalk_events[event].vars);
    }
}

Array.prototype.forEach.call(document.querySelectorAll('.alimtalk_event_row'), function (row) {
    row.querySelector('.alimtalk_select').addEventListener('change', function () {
        alimtalk_row_update(row);
    });
    row.querySelector('.alimtalk_preview_btn').addEventListener('click', function () {
        var preview = row.nextElementSibling;
        if (!alimtalk_templates[row.querySelector('.alimtalk_select').value]) {
            alert('미리 볼 템플릿을 먼저 고르세요.');
            return;
        }
        preview.hidden = !preview.hidden;
        alimtalk_row_update(row);
    });
});

function falimtalk_submit(f)
{
    var active = document.activeElement;
    var rows = document.querySelectorAll('.alimtalk_event_row');
    var i, row, event, template, missing;

    for (i = 0; i < rows.length; i++) {
        row = rows[i];
        event = row.getAttribute('data-event');
        template = alimtalk_templates[row.querySelector('.alimtalk_select').value];
        if (!template) {
            continue;
        }
        missing = g5_alimtalk.missing(template, alimtalk_events[event].vars);
        if (missing.length) {
            alert('[' + alimtalk_events[event].label + '] 템플릿의 #{' + missing.join('}, #{') + '} 변수는 이 알림에서 채울 수 없습니다.');
            row.querySelector('.alimtalk_select').focus();
            return false;
        }
    }

    if (active && active.name === 'test_event') {
        if (!f.test_hp.value) {
            alert('테스트 수신번호를 입력해 주세요.');
            f.test_hp.focus();
            return false;
        }
        if (!f.elements['alimtalk_event[' + active.value + ']'].value) {
            alert('테스트할 알림에 템플릿을 먼저 연결해 주세요.');
            return false;
        }
    }

    return true;
}

Array.prototype.forEach.call(document.querySelectorAll('.alimtalk_profile_use'), function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('cf_alimtalk_senderkey').value = btn.getAttribute('data-key');
    });
});

function ftemplateimport_submit(f)
{
    return confirm(<?php echo json_encode(g5_sms_provider_name().'에서 승인된 템플릿을 가져옵니다.'."\n".'같은 코드의 템플릿은 '.g5_sms_provider_name().' 내용으로 바뀝니다. 계속하시겠습니까?', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>);
}

function ftemplatelist_submit(f)
{
    if (!is_checked('chk[]')) {
        alert('삭제할 템플릿을 하나 이상 선택하세요.');
        return false;
    }

    return confirm('선택한 템플릿을 삭제하시겠습니까?\n이 템플릿에 연결된 알림은 문자로 발송됩니다.');
}
</script>

<?php } ?>

<?php
include_once(G5_ADMIN_PATH.'/admin.tail.php');
