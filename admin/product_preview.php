<?php
// A07 確認画面の画像プレビュー（A07-001）。
// 返すのは「ログイン中の管理者の、今のドラフトにある画像の欄（カバー・SS）」の一時ファイルだけ。
// 欄の名前以外（パス・ファイル名）は受け取らず、一時ファイルの名前の形式と画像の種類も読み直して確かめる。
declare(strict_types=1);
require __DIR__ . '/../includes/admin_bootstrap.php';
require_once __DIR__ . '/../includes/admin_product.php';
require_once __DIR__ . '/../includes/admin_product_draft.php';
require_admin($admin_id);
send_no_store_headers();

$field = $_GET['field'] ?? null;
$draft = $_SESSION[PRODUCT_DRAFT_KEY] ?? null;
$file = null;
if (is_string($field) && $field !== PRODUCT_ZIP_FIELD && isset(PRODUCT_FILE_LABELS[$field]) && is_array($draft)) {
    $file = $draft['files'][$field] ?? null;
}
$tmp_dir = admin_upload_tmp_dir();
if ($file === null || !stashed_file_is_valid($tmp_dir, (string) $field, $file)) {
    http_response_code(404);
    exit;
}

$path = "{$tmp_dir}/{$file['name']}";
$size = @filesize($path);   // 検査のあとに掃除で消えた場合も 404 にする（警告を画像に混ぜない）
if ($size === false) {
    http_response_code(404);
    exit;
}
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: ' . ($file['ext'] === 'png' ? 'image/png' : 'image/jpeg'));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . $size);
readfile($path);
exit;
