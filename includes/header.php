<?php
// 共通ヘッダー（骨架。見た目は吉松さんの HTML/CSS で置き換える）
// 使う変数：$page_title, $login_member, $message, $csrf_token, $cart_count
// 任意：$minimal_header（true でロゴだけ。Figma U04・U05 の会員登録の流れ）、$message_in_page（true でメッセージは画面側が出す）
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($page_title ?? '') ?> | Play Duo</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/mobile.css">
</head>
<body>
<header>
    <a href="index.php">Play Duo</a>
<?php if (empty($minimal_header)): ?>
    <form method="get" action="search.php" class="header-search">
        <input type="search" name="keyword" placeholder="キーワードで検索">
        <button type="submit">検索</button>
    </form>
    <nav>
        <a href="search.php">ゲームを探す</a>
        <a href="cart.php">カート<?php if (!empty($login_member)): ?><span class="cart-count"><?= h($cart_count ?? 0) ?></span><?php endif; ?></a>
        <?php if (empty($login_member)): ?>
            <a href="login.php">ログイン</a>
            <a href="register.php">会員登録</a>
            <!-- 未ログインでも表示し、押すとログイン画面へ（ログイン後はマイページに戻る：U01-010） -->
            <a href="mypage.php">マイページ</a>
        <?php else: ?>
            <a href="mypage.php">マイページ</a>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= h($csrf_token ?? '') ?>">
                <button type="submit">ログアウト</button>
            </form>
        <?php endif; ?>
    </nav>
<?php endif; ?>
</header>
<main>
<?php if (!empty($message) && empty($message_in_page)): ?>
    <p class="message"><?= h($message) ?></p>
<?php endif; ?>
