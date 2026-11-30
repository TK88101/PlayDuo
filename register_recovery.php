<?php
// U18 復旧コード表示（この画面で 1 回だけ表示する）
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
send_no_store_headers();

$page_title = '復旧コード';
$minimal_header = true;   // 会員登録の流れ（Figma U04・U05 に合わせてロゴだけ）

if (is_post()) {
    verify_csrf_or_fail();
    flash_set($_SESSION, '会員登録が完了しました。ログインしてください');
    redirect('login.php');
}

$recovery_codes = $_SESSION['register_done']['recovery_codes'] ?? null;
unset($_SESSION['register_done']);
if (!is_array($recovery_codes)) {
    redirect('login.php');
}
?>
<?php include __DIR__ . '/includes/header.php'; ?>
<div class="auth-card auth-card-wide">
<h1>復旧コード</h1>
<p>認証アプリが使えなくなったときのパスワード再設定に使います。<strong>この画面でしか表示されません。</strong>コピーまたはテキストで保存して保管してください（各コードは 1 回だけ使えます）。</p>
<ol id="recovery-codes">
    <?php foreach ($recovery_codes as $code): ?>
        <li class="recovery-code"><?= h($code) ?></li>
    <?php endforeach; ?>
</ol>
<p>
    <button type="button" id="copy-codes">コピー</button>
    <button type="button" id="download-codes">テキストで保存</button>
    <span id="codes-status" role="status"></span>
</p>
<form method="post" action="" class="auth-form">
    <input type="hidden" name="csrf_token" value="<?= h($csrf_token) ?>">
    <button type="submit">次へ</button>
</form>
</div>
<script>
    (function () {
        // コピー・保存はブラウザの中だけで行う（サーバーにもう一度取りに行く道は作らない）
        function codesText() {
            var codes = Array.prototype.map.call(document.querySelectorAll('.recovery-code'), function (li) {
                return li.textContent;
            });
            return 'Play Duo 復旧コード（各コードは 1 回だけ使えます）\n\n' + codes.join('\n') + '\n';
        }
        function showStatus(text) { document.getElementById('codes-status').textContent = text; }

        // navigator.clipboard は HTTPS と localhost でしか使えない。http:// ではこちらの方法でコピーする
        function copyWithSelection(text) {
            var area = document.createElement('textarea');
            area.value = text;
            area.readOnly = true;   // スマホでキーボードを出さない
            area.style.cssText = 'position:fixed;top:0;left:0;opacity:0;font-size:16px;';
            document.body.appendChild(area);
            area.focus({ preventScroll: true });
            area.setSelectionRange(0, text.length);
            var copied = false;
            try { copied = document.execCommand('copy'); } catch (e) { copied = false; }
            area.remove();
            return copied;
        }
        function showCopyResult(copied) {
            showStatus(copied ? 'コピーしました' : 'コピーできませんでした。書き写してください');
        }

        document.getElementById('copy-codes').addEventListener('click', function () {
            var text = codesText();
            if (!navigator.clipboard) { showCopyResult(copyWithSelection(text)); return; }
            navigator.clipboard.writeText(text).then(
                function () { showCopyResult(true); },
                function () { showCopyResult(copyWithSelection(text)); }
            );
        });

        document.getElementById('download-codes').addEventListener('click', function () {
            var url = URL.createObjectURL(new Blob([codesText()], { type: 'text/plain;charset=utf-8' }));
            var a = document.createElement('a');
            a.href = url;
            a.download = 'PlayDuo_復旧コード.txt';
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
            showStatus('保存しました');
        });

        // 戻るボタン（bfcache）で古い画面が出ないようにする
        window.addEventListener('pageshow', function (e) { if (e.persisted) { location.reload(); } });
        window.addEventListener('pagehide', function () {
            var list = document.getElementById('recovery-codes');
            if (list) { list.remove(); }
        });
    })();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
