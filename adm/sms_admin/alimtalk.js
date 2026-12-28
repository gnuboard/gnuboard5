/**
 * 알림톡 설정 화면의 템플릿 변수 확인과 미리보기.
 */
var g5_alimtalk = (function () {
    var VAR_RE = /#\{([^}]*)\}/g;

    function el(tag, cls, text) {
        var node = document.createElement(tag);
        if (cls) {
            node.className = cls;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function has(obj, key) {
        return Object.prototype.hasOwnProperty.call(obj, key);
    }

    // 변수를 예시 값으로 바꿔 넣고, 채울 수 없는 변수는 눈에 띄게 표시한다.
    function append(parent, text, vars) {
        var last = 0;
        var match;
        text = String(text || '');
        VAR_RE.lastIndex = 0;
        while ((match = VAR_RE.exec(text)) !== null) {
            parent.appendChild(document.createTextNode(text.slice(last, match.index)));
            if (has(vars, match[1])) {
                parent.appendChild(document.createTextNode(String(vars[match[1]])));
            } else {
                parent.appendChild(el('span', 'at_missing', match[0]));
            }
            last = match.index + match[0].length;
        }
        parent.appendChild(document.createTextNode(text.slice(last)));
    }

    function replaceText(text, vars) {
        return String(text || '').replace(VAR_RE, function (all, name) {
            return has(vars, name) ? String(vars[name]) : all;
        });
    }

    function varsOf(template) {
        var text = (template.message || '') + '\n' + (template.title || '') + '\n' + JSON.stringify(template.button || []);
        var names = [];
        var match;
        VAR_RE.lastIndex = 0;
        while ((match = VAR_RE.exec(text)) !== null) {
            if (names.indexOf(match[1]) < 0) {
                names.push(match[1]);
            }
        }
        return names;
    }

    function missing(template, available) {
        return varsOf(template).filter(function (name) {
            return !has(available, name);
        });
    }

    function render(box, template, vars) {
        var bubble = el('div', 'at_bubble');
        var body = el('div', 'at_bubble_body');
        var buttons = Array.isArray(template.button) ? template.button : [];

        box.textContent = '';
        bubble.appendChild(el('div', 'at_bubble_head', '알림톡 도착'));

        if (template.title) {
            var title = el('strong', 'at_bubble_title');
            append(title, template.title, vars);
            body.appendChild(title);
        }

        var message = el('div', 'at_bubble_msg');
        append(message, template.message, vars);
        body.appendChild(message);
        bubble.appendChild(body);

        if (buttons.length) {
            var wrap = el('div', 'at_bubble_btns');
            buttons.forEach(function (button) {
                var item = el('div', 'at_bubble_btn');
                append(item, button && button.name ? button.name : '(이름 없음)', vars);
                if (button && button.url_mobile) {
                    item.appendChild(el('span', 'at_bubble_url', replaceText(button.url_mobile, vars)));
                }
                wrap.appendChild(item);
            });
            bubble.appendChild(wrap);
        }

        box.appendChild(bubble);
    }

    return {
        render: render,
        varsOf: varsOf,
        missing: missing,
        el: el
    };
})();
