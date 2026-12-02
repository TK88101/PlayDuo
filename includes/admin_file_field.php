<?php
// A06 のファイル 1 項目（product_edit.php から include）
// 使う変数：$file_field（無ければ game_file）、$kept_files、$is_new、$errors、$product
$file_field ??= PRODUCT_ZIP_FIELD;
$is_zip = $file_field === PRODUCT_ZIP_FIELD;
?>
<div class="file-field">
    <label><?= h(PRODUCT_FILE_LABELS[$file_field]) ?><?= $is_zip ? '（ZIP、25MBまで）' : '' ?>
        <input type="file" name="<?= h($file_field) ?>" accept="<?= $is_zip ? '.zip,application/zip' : 'image/png,image/jpeg' ?>">
    </label>
    <?php if (isset($kept_files[$file_field])): ?>
        <p class="file-kept">選択済み（選び直さなければこのファイルを使います）</p>
    <?php elseif (!$is_new): ?>
        <!-- 登録済みのファイル名はサーバー上の保存名（A06a-001。元のファイル名は保存しない：Plan 2026-11-26-php-admin） -->
        <p class="file-kept">登録済み：<?= h(basename((string) ($is_zip ? $product['file_path'] : $product[$file_field]))) ?>（変える場合だけ選択）</p>
    <?php endif; ?>
    <?= error_html($errors, $file_field) ?>
</div>
<?php
unset($file_field);
