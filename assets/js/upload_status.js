// アップロード中の表示：A06 商品登録・A06-a 商品編集（テスト仕様書 A06-020）
// ファイルを選んで送信したときだけ「アップロード中」を出し、送信ボタンを押せなくする（二重送信の防止も兼ねる）
// JS が動かないときは、表示が出ないだけで通常どおり送信できる
(() => {
    'use strict';

    const form = document.querySelector('form[data-upload-status]');
    if (!form) {
        return;
    }
    const status = form.querySelector('.upload-status');
    const submit = form.querySelector('button[type="submit"]');

    const hasSelectedFile = () => Array.from(form.querySelectorAll('input[type="file"]'))
        .some((input) => input.files && input.files.length > 0);

    const setUploading = (uploading) => {
        if (status) {
            status.hidden = !uploading;
        }
        if (submit) {
            submit.disabled = uploading;
        }
    };

    form.addEventListener('submit', () => {
        if (hasSelectedFile()) {
            setUploading(true);
        }
    });
    // ブラウザの「戻る」でこの画面に戻ったとき（bfcache）は押せる状態に戻す
    window.addEventListener('pageshow', () => setUploading(false));
})();
