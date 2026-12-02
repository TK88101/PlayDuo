// パスワード欄の表示切替（目のアイコン）：U13 パスワードの変更・U16 退会
// data-password-toggle の付いた欄の直後にボタンを置き、押すたびにその欄だけ表示／非表示を切り替える
// JS が動かないときは、ボタンが出ないだけで通常のパスワード欄として使える
(() => {
    'use strict';

    const EYE_OPEN = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">'
        + '<path fill="none" stroke="currentColor" stroke-width="2" d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/>'
        + '<circle fill="none" stroke="currentColor" stroke-width="2" cx="12" cy="12" r="3"/></svg>';
    const EYE_CLOSED = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">'
        + '<path fill="none" stroke="currentColor" stroke-width="2" d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/>'
        + '<circle fill="none" stroke="currentColor" stroke-width="2" cx="12" cy="12" r="3"/>'
        + '<line x1="3" y1="21" x2="21" y2="3" stroke="currentColor" stroke-width="2"/></svg>';

    const render = (button, shown) => {
        button.setAttribute('aria-pressed', shown ? 'true' : 'false');
        button.setAttribute('aria-label', shown ? 'パスワードを非表示にする' : 'パスワードを表示する');
        button.innerHTML = shown ? EYE_CLOSED : EYE_OPEN;
    };

    const hideAll = () => {
        document.querySelectorAll('input[data-password-toggle]').forEach((input) => {
            input.type = 'password';
            const button = input.nextElementSibling;
            if (button && button.classList.contains('password-toggle')) {
                render(button, false);
            }
        });
    };

    document.querySelectorAll('input[data-password-toggle]').forEach((input) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'password-toggle';
        render(button, false);
        button.addEventListener('click', () => {
            const shown = input.type === 'password';
            input.type = shown ? 'text' : 'password';
            render(button, shown);
        });
        // 欄とボタンを 1 つの枠に入れ、ボタンを欄の右端に重ねる（CSS：.password-wrap）
        const wrap = document.createElement('span');
        wrap.className = 'password-wrap';
        input.insertAdjacentElement('beforebegin', wrap);
        wrap.append(input, button);
    });

    // 送信するとき・ページを離れるときは隠した状態に戻す（入力値を画面に残さない）
    document.addEventListener('submit', hideAll);
    window.addEventListener('pagehide', hideAll);
})();
