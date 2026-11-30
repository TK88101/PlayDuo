<?php
// U10 購入完了（自分の注文だけ表示。GET は読むだけなので再読込しても再注文しない）
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/shop.php';
send_no_store_headers();   // 注文内容を共用 PC のブラウザ履歴に残さない

$order_number = parse_order_number($_GET['no'] ?? null);
$member = require_login($login_member, $order_number === null ? ['page' => 'cart'] : ['page' => 'purchase_complete', 'no' => $order_number]);
$found = $order_number === null ? null : find_member_order(db(), (int) $member['member_id'], $order_number);
if ($found === null) {
    $not_found_message = 'この注文は見つかりません';
    require __DIR__ . '/includes/not_found.php';
}
$order = $found['order'];
$order_items = $found['items'];
$page_title = '購入完了';
?>
<?php include __DIR__ . '/includes/header.php'; ?>
<div class="complete-card">
    <h1>購入が完了しました</h1>
    <p class="complete-meta">注文番号：<span class="order-number"><?= h($order_number) ?></span><span class="meta-separator">　／　</span><span class="complete-date">購入日時：<?= h(display_datetime($order['order_date'])) ?></span></p>
    <?php foreach ($order_items as $item): ?>
        <div class="order-item">
            <img src="assets/games/<?= h($item['image']) ?>" alt="">
            <div>
                <p class="order-item-name"><?= h($item['product_name']) ?></p>
                <p>対応OS：<?= h(os_detail_label($item)) ?></p>
            </div>
        </div>
    <?php endforeach; ?>
    <p class="complete-text">購入したゲームは、マイページの「購入履歴（ライブラリ）」からダウンロードできます。</p>
    <div class="complete-actions">
        <a class="button-primary" href="mypage.php">マイページでダウンロード</a>
        <a class="button-sub" href="index.php">トップへ戻る</a>
    </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
