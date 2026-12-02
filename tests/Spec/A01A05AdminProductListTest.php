<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use PlayDuo\Tests\Support\HttpClient;

/**
 * テスト仕様書（管理画面）A01 ログイン・A02 管理メニュー・A03 商品管理一覧・A04 非公開・A05 公開。
 */
final class A01A05AdminProductListTest extends AdminSpecTestCase
{
    private const INVALID = '管理者IDまたはパスワードが違います';

    private function adminLogin(string $id, string $password): void
    {
        $this->open('admin/login.php');
        $this->fill('login_id', $id);
        $this->fill('password', $password);
        $this->press('ログイン');
    }

    private function isAdminMenu(): bool
    {
        return str_contains($this->body(), '管理メニュー') && $this->path() === 'admin/index.php';
    }

    /** 会員の注文を DB に追加する（購入済み会員を用意する） */
    private function addPurchase(int $memberId, int $productId): void
    {
        $this->pdo->prepare('INSERT INTO orders (order_no, member_id, order_date) VALUES (?, ?, ?)')
            ->execute(['R2611010' . sprintf('%05d', $memberId * 100 + $productId), $memberId, '2026-11-01 10:00:00']);
        $orderId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO order_details (order_id, product_id, member_id, product_name, price) SELECT ?, product_id, ?, name, price FROM products WHERE product_id = ?')
            ->execute([$orderId, $memberId, $productId]);
    }

    private function toggle(int $productId, string $button): void
    {
        $this->open('admin/product_visibility.php?id=' . $productId);
        $this->press($button);
    }

    // ---- A01 ----

    public function test_A01_001(): void
    {
        $this->open('admin/login.php');
        $body = $this->body();
        foreach (['Play Duo', '管理画面', '管理者ログイン', '管理者ID', 'パスワード', 'ログイン'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        self::assertTrue($this->field('login_id')->isDisplayed());
        self::assertTrue($this->field('password')->isDisplayed());
        self::assertFalse($this->web->exists('.form-alert'), 'メッセージ表示欄はエラー時のみ');
    }

    public function test_A01_002(): void
    {
        $this->adminLogin(SpecFixtures::ADMIN_ID, SpecFixtures::ADMIN_PASSWORD);
        self::assertTrue($this->isAdminMenu(), 'A02 へ');
    }

    public function test_A01_003(): void
    {
        foreach ([['', SpecFixtures::ADMIN_PASSWORD], [SpecFixtures::ADMIN_ID, ''], ['', '']] as [$id, $pw]) {
            $this->adminLogin($id, $pw);
            self::assertFalse($this->isAdminMenu());
            self::assertTrue($this->web->exists('.form-alert'), 'メッセージ表示欄にエラー');
        }
    }

    public function test_A01_004(): void
    {
        $this->adminLogin(SpecFixtures::ADMIN_ID, 'WrongPass1');
        self::assertFalse($this->isAdminMenu());
        self::assertSame(self::INVALID, $this->web->find('.form-alert')->text());
    }

    public function test_A01_005(): void
    {
        $this->adminLogin('nobody', 'Passw0rd1');
        self::assertSame(self::INVALID, $this->web->find('.form-alert')->text(), 'パスワード誤りと同一');
    }

    public function test_A01_006(): void
    {
        $this->adminLogin(SpecFixtures::ADMIN_MEMBERS[0][1], SpecFixtures::PASSWORD);
        self::assertFalse($this->isAdminMenu(), '会員の資格情報ではログインできない');
    }

    public function test_A01_007(): void
    {
        $this->open('login.php');
        $this->fill('email', SpecFixtures::ADMIN_ID);
        $this->fill('password', SpecFixtures::ADMIN_PASSWORD);
        $this->press('ログイン');
        self::assertStringNotContainsString('ログアウト', $this->body(), '会員サイトにログインできない');
    }

    public function test_A01_008(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->adminLogin(SpecFixtures::ADMIN_ID, 'WrongPass1');
        }
        $this->adminLogin(SpecFixtures::ADMIN_ID, SpecFixtures::ADMIN_PASSWORD);
        self::assertTrue($this->isAdminMenu(), '10回失敗した直後でもログインできる');
    }

    public function test_A01_009(): void
    {
        $this->adminLogin("' OR '1'='1' --", 'anything');
        self::assertFalse($this->isAdminMenu());
        foreach (['SQL', 'PDO', 'Fatal', 'Warning'] as $leak) {
            self::assertStringNotContainsString($leak, $this->body());
        }
    }

    public function test_A01_010(): void
    {
        $this->open('admin/login.php');
        self::assertSame('post', strtolower((string) $this->web->find('form')->attribute('method')));
        self::assertSame('password', $this->field('password')->attribute('type'), 'パスワードはマスク');
        $this->fill('login_id', SpecFixtures::ADMIN_ID);
        $this->fill('password', SpecFixtures::ADMIN_PASSWORD);
        $this->press('ログイン');
        self::assertStringNotContainsString(SpecFixtures::ADMIN_PASSWORD, $this->web->currentUrl());
        self::assertStringNotContainsString('login_id', $this->web->currentUrl());
    }

    public function test_A01_011(): void
    {
        $this->adminLogin(' admin ', SpecFixtures::ADMIN_PASSWORD);
        self::assertTrue($this->isAdminMenu(), '前後の空白はログインできる');
        $this->web->resetBrowserState($this->base);
        $this->adminLogin('ADMIN', SpecFixtures::ADMIN_PASSWORD);
        self::assertFalse($this->isAdminMenu(), '大文字化した ID ではログインできない');
    }

    public function test_A01_012(): void
    {
        $this->loginAdmin();
        $this->open('admin/login.php');
        self::assertSame('admin/index.php', $this->path());
    }

    // ---- A02 ----

    public function test_A02_001(): void
    {
        $this->loginAdmin();
        $body = $this->body();
        foreach (['管理メニュー', 'ご利用になる管理項目を選択してください。', '商品管理', '商品の一覧・登録・編集', '公開／非公開の切り替え',
            '会員管理', '登録情報', '購入履歴', '注文管理', '期間・会員・商品で検索', '注文ごとの詳細', '商品管理へ', '会員管理へ', '注文管理へ',
            'ログアウト', '作業を終了するときは、ログアウトしてください。'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        self::assertCount(3, $this->web->findAll('.admin-menu-button'), '3 カード');
    }

    public function test_A02_002(): void
    {
        $this->loginAdmin();
        foreach (['商品管理へ' => 'admin/products.php', '会員管理へ' => 'admin/members.php', '注文管理へ' => 'admin/orders.php'] as $label => $path) {
            $this->open('admin/index.php');
            $this->clickLink($label);
            self::assertSame($path, $this->path(), $label);
        }
    }

    public function test_A02_003(): void
    {
        $this->loginAdmin();
        $this->press('ログアウト');
        self::assertSame('admin/login.php', $this->path());
        $this->navigateBy(fn () => $this->web->back());
        $this->web->refresh();
        $this->waitForReady();
        self::assertFalse($this->isAdminMenu(), '戻るでも管理メニューは表示されない');
    }

    public function test_A02_004(): void
    {
        $this->open('admin/index.php');
        self::assertSame('admin/login.php', $this->path());
        self::assertStringNotContainsString('ご利用になる管理項目', $this->body());
    }

    // ---- A03 ----

    public function test_A03_001(): void
    {
        $this->loginAdmin();
        $this->open('admin/products.php');
        $head = (string) $this->web->script('return document.querySelector("thead").textContent;');
        foreach (['ID', 'タイトル', 'ジャンル', 'プレイ人数', '協力・対戦', '対応OS', 'クロスプレイ', '価格', '年齢区分', '状態', '操作'] as $col) {
            self::assertStringContainsString($col, $head);
        }
        $codes = array_map('strval', (array) $this->web->script('return Array.from(document.querySelectorAll("tbody tr")).map(function (r) { return r.cells[0].textContent.trim(); });'));
        self::assertEqualsCanonicalizing(['g01', 'g02', 'g03', 'g04', 'g05', 'g07', 'g08', 'g11'], $codes, '8件');
        self::assertStringContainsString('＋商品を登録', $this->body());
    }

    public function test_A03_002(): void
    {
        $this->loginAdmin();
        $this->open('admin/products.php');
        $row = (string) preg_replace('/\s+/u', ' ', $this->productRow('g05'));
        foreach (['ブロックフィールド開拓記', '1〜8人', '協力', 'Win・Mac', '○', '¥2,480', 'A'] as $value) {
            self::assertStringContainsString($value, $row, "g05：{$value}");
        }
        // 会員サイト（U02・U03）と一致
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        self::assertSame('¥2,480', $this->web->find('.buy-row .price')->text());
        self::assertStringContainsString('1〜8人', $this->body());
    }

    public function test_A03_003(): void
    {
        $this->loginAdmin();
        $this->open('admin/products.php');
        self::assertStringContainsString('編集', $this->productRow('g01'));
        self::assertMatchesRegularExpression('/公開中.*編集.*非公開/su', $this->productRow('g01'));
        self::assertMatchesRegularExpression('/非公開.*編集.*公開/su', $this->productRow('g07'));
    }

    public function test_A03_004(): void
    {
        $this->loginAdmin();
        $this->open('admin/products.php');
        $cell = fn (string $code): string => (string) $this->web->script(
            'var code = arguments[0]; var r = Array.from(document.querySelectorAll("tbody tr")).find(function (x) { return x.cells[0].textContent.trim() === code; }); return r.cells[6].textContent.trim();',
            [$code],
        );
        self::assertSame('○', $cell('g02'), 'Win/Mac・クロスプレイ有は○');
        self::assertSame('', $cell('g04'), '単一OSは空欄');
    }

    public function test_A03_005(): void
    {
        $this->loginAdmin();
        $this->open('admin/products.php');
        self::assertFalse($this->web->exists('.message'), '通常表示ではメッセージなし');
        $this->toggle(SpecFixtures::IRONLINE, '非公開にする');
        self::assertTrue($this->web->exists('.message'), '操作直後はメッセージ');
        $this->web->refresh();
        $this->waitForReady();
        self::assertFalse($this->web->exists('.message'), '再読込後は表示されない');
    }

    public function test_A03_006(): void
    {
        for ($i = 0; $i < 45; $i++) {
            $this->pdo->exec("INSERT INTO products (name, title_en, price, description, genre, capacity, age_rating, developer, release_date, image, screenshot1, screenshot2, screenshot3,
                min_players, max_players, play_style, crossplay_flag, os_windows, os_mac, play_time, recommend_order, file_path, public_flag, created_at)
                SELECT CONCAT('追加商品', {$i}), title_en, price, description, genre, capacity, age_rating, developer, release_date, image, screenshot1, screenshot2, screenshot3,
                min_players, max_players, play_style, crossplay_flag, os_windows, os_mac, play_time, recommend_order, file_path, public_flag, created_at FROM products WHERE product_id = 5");
        }
        $this->loginAdmin();
        $this->open('admin/products.php');
        $ids = array_map('intval', (array) $this->web->script(
            'return Array.from(document.querySelectorAll("tbody tr a[href^=\'product_edit.php?id=\']")).map(function (a) { return a.getAttribute("href").split("=")[1]; });',
        ));
        self::assertCount(53, $ids, 'ページングなしで全件');
        $sorted = $ids;
        sort($sorted);
        self::assertSame($sorted, $ids, '商品IDの昇順');
        self::assertFalse($this->web->exists('.pagination, a[href*="page="]'));
    }

    public function test_A03_007(): void
    {
        $this->loginAdmin();
        $this->open('admin/products.php');
        $this->clickLink('＋商品を登録');
        self::assertSame('admin/product_edit.php', $this->path());
        self::assertSame('商品登録', $this->web->find('h1')->text());
        self::assertSame('', $this->field('name')->property('value'), '空の状態');
    }

    public function test_A03_008(): void
    {
        $this->loginAdmin();
        $this->open('admin/products.php');
        $this->clickAndWait('a[href="product_edit.php?id=5"]');
        self::assertSame('ブロックフィールド開拓記', $this->field('name')->property('value'), '登録値が入力済み');
        self::assertSame('2480', $this->field('price')->property('value'));
    }

    public function test_A03_009(): void
    {
        $this->loginAdmin();
        $this->open('admin/products.php');
        $this->clickAndWait('a[href="product_visibility.php?id=1"]');
        self::assertSame('g01 鉄骨前線', $this->web->find('.dialog-target')->text());
        $this->open('admin/products.php');
        $this->clickAndWait('a[href="product_visibility.php?id=6"]');
        self::assertSame('g07 アリーナ・ゼロ', $this->web->find('.dialog-target')->text());
    }

    public function test_A03_010(): void
    {
        $this->open('search.php');
        $names = (array) $this->web->script('return Array.from(document.querySelectorAll(".product-row .game-cell span")).map(function (e) { return e.textContent.trim(); });');
        self::assertCount(7, $names, '公開中の 7 件のみ');
        self::assertNotContains('アリーナ・ゼロ', $names, '非公開の g07 は表示されない');
    }

    // ---- A04 ----

    public function test_A04_001(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_visibility.php?id=1');
        $body = $this->body();
        foreach (['この商品を非公開にしますか？', 'g01', '鉄骨前線', 'キャンセル', '非公開にする'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        self::assertMatchesRegularExpression('/検索.*購入/su', $body, '検索・購入できなくなる');
        self::assertStringContainsString('ダウンロード', $body, '購入済みの会員は引き続きダウンロード可');
        self::assertMatchesRegularExpression('/削除.*公開/su', $body, '削除されず公開に戻せる');
    }

    public function test_A04_002(): void
    {
        $this->loginAdmin();
        $this->open('admin/products.php');
        $this->clickAndWait('a[href="product_visibility.php?id=2"]');
        self::assertSame('g02 ネオンサイト', $this->web->find('.dialog-target')->text());
    }

    public function test_A04_003(): void
    {
        $this->loginAdmin();
        $this->toggle(SpecFixtures::IRONLINE, '非公開にする');
        self::assertSame('admin/products.php', $this->path(), 'ダイアログが閉じる');
        self::assertMatchesRegularExpression('/非公開.*編集.*公開/su', $this->productRow('g01'));
        self::assertTrue($this->web->exists('.message'), 'メッセージ');
        self::assertSame(0, $this->publicFlag(SpecFixtures::IRONLINE));
    }

    public function test_A04_004(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_visibility.php?id=1');
        $this->clickLink('キャンセル');
        self::assertSame('admin/products.php', $this->path());
        self::assertStringContainsString('公開中', $this->productRow('g01'));
        self::assertSame(1, $this->publicFlag(SpecFixtures::IRONLINE));
    }

    public function test_A04_005(): void
    {
        // 会員側（会員A 相当として M0003）のカートに g01 を入れておく
        $this->pdo->prepare('INSERT INTO carts (member_id, product_id) VALUES (3, ?)')->execute([SpecFixtures::IRONLINE]);
        $this->loginAdmin();
        $this->toggle(SpecFixtures::IRONLINE, '非公開にする');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('search.php');
        self::assertStringNotContainsString('鉄骨前線', $this->web->find('table, .no-result')->text(), 'U02 に表示されない');
        $this->open('product.php?id=' . SpecFixtures::IRONLINE);
        self::assertStringContainsString('この商品は見つかりません', $this->body(), '詳細・カート追加できない');
        $this->open('cart.php');
        self::assertStringContainsString('現在購入できません', $this->body(), 'カートでは「現在購入できません」');
        $this->open('purchase_confirm.php');
        self::assertNotSame('purchase_complete.php', $this->path(), '購入できない');
    }

    public function test_A04_006(): void
    {
        // 仕様書の購入者 M0004 は退会済みでログインできないため、g01 を購入済みの有効会員（M0002）を用意する
        $this->addPurchase(2, SpecFixtures::IRONLINE);
        $this->loginAdmin();
        $this->toggle(SpecFixtures::IRONLINE, '非公開にする');
        $this->web->resetBrowserState($this->base);
        $saved = (string) getenv('HOME') . '/Downloads/g01.zip';
        self::assertFileDoesNotExist($saved);
        $this->loginAdminMember(2);
        $this->open('mypage.php?id=' . SpecFixtures::IRONLINE);
        self::assertStringContainsString('鉄骨前線', $this->body(), '購入履歴に表示');
        $this->web->find('a[href="download.php?id=1"]')->click();
        self::assertTrue($this->web->waitUntil(static fn () => is_file($saved) && filesize($saved) > 0, 10), 'ダウンロードできる');
        unlink($saved);
    }

    public function test_A04_007(): void
    {
        $this->loginAdmin();
        $this->toggle(SpecFixtures::IRONLINE, '非公開にする');
        $orderId = (int) $this->scalar("SELECT order_id FROM orders WHERE order_no = 'R260929715308'");
        $this->open('admin/order.php?id=' . $orderId);
        foreach (['R260929715308', '鉄骨前線', 'アリーナ・ゼロ', '¥4,180', '¥3,080'] as $text) {
            self::assertStringContainsString($text, $this->body(), "A11：{$text}");
        }
        $this->open('admin/member.php?id=4');
        self::assertStringContainsString('鉄骨前線', $this->body(), 'A09 の購入履歴');
        $this->open('admin/orders.php');
        self::assertStringContainsString('R260929715308', $this->body(), 'A10');
    }

    public function test_A04_008(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_visibility.php?id=1');
        $this->navigateBy(fn () => $this->web->script('var b = document.querySelector(".dialog-actions button"); b.click(); b.click(); return true;'));
        self::assertSame(0, $this->publicFlag(SpecFixtures::IRONLINE));
        self::assertStringNotContainsString('不正なリクエスト', $this->body(), '連打してもエラーにならない');

        // 別の管理者が先に非公開にした状態で操作する
        $this->open('admin/product_visibility.php?id=2');
        $this->pdo->prepare('UPDATE products SET public_flag = 0 WHERE product_id = ?')->execute([SpecFixtures::NEONSIGHT]);
        $this->press('非公開にする');
        self::assertSame(0, $this->publicFlag(SpecFixtures::NEONSIGHT), '状態が正しく非公開');
        foreach (['Fatal', 'Warning', 'PDO'] as $leak) {
            self::assertStringNotContainsString($leak, $this->body());
        }
    }

    // ---- A05 ----

    public function test_A05_001(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_visibility.php?id=6');
        $body = $this->body();
        foreach (['この商品を公開しますか？', 'g07', 'アリーナ・ゼロ', 'キャンセル', '公開する'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        self::assertMatchesRegularExpression('/検索.*購入/su', $body);
        self::assertStringContainsString('非公開', $body, 'あとで非公開に切り替えられる');
    }

    public function test_A05_002(): void
    {
        $this->loginAdmin();
        $this->toggle(SpecFixtures::ARENA, '公開する');
        self::assertSame('admin/products.php', $this->path());
        self::assertMatchesRegularExpression('/公開中.*編集.*非公開/su', $this->productRow('g07'));
        self::assertTrue($this->web->exists('.message'));
    }

    public function test_A05_003(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_visibility.php?id=6');
        $this->clickLink('キャンセル');
        self::assertStringContainsString('非公開', $this->productRow('g07'));
        self::assertSame(0, $this->publicFlag(SpecFixtures::ARENA));
    }

    public function test_A05_004(): void
    {
        $this->loginAdmin();
        $this->toggle(SpecFixtures::ARENA, '公開する');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('search.php');
        self::assertStringContainsString('アリーナ・ゼロ', $this->body(), 'U02 に表示');
        $this->open('product.php?id=' . SpecFixtures::ARENA);
        $this->press('カートに追加');
        $this->open('purchase_confirm.php');
        $this->press('購入を確定する');
        self::assertStringContainsString('購入が完了しました', $this->body(), '購入できる');
    }

    public function test_A05_005(): void
    {
        // 購入済み会員（仕様書の M0004 は退会済みのため、有効会員 M0002 の購入を追加）
        $this->addPurchase(2, SpecFixtures::ARENA);
        $before = $this->row('SELECT * FROM products WHERE product_id = ?', [SpecFixtures::ARENA]);
        $this->loginAdmin();
        $this->toggle(SpecFixtures::ARENA, '公開する');
        $this->toggle(SpecFixtures::ARENA, '非公開にする');
        $this->toggle(SpecFixtures::ARENA, '公開する');
        $after = $this->row('SELECT * FROM products WHERE product_id = ?', [SpecFixtures::ARENA]);
        unset($before['public_flag'], $after['public_flag']);
        self::assertSame($before, $after, '商品情報（価格・画像・ファイル等）が変わらない');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(2);
        $this->open('mypage.php?id=' . SpecFixtures::ARENA);
        self::assertStringContainsString('アリーナ・ゼロ', $this->body(), '購入履歴が維持');
        self::assertTrue($this->web->exists('a[href="download.php?id=6"]'), 'ダウンロードも維持');
    }

    public function test_A05_006(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_visibility.php?id=6');
        $this->navigateBy(fn () => $this->web->script('var b = document.querySelector(".dialog-actions button"); b.click(); b.click(); return true;'));
        self::assertSame(1, $this->publicFlag(SpecFixtures::ARENA));
        $this->toggle(SpecFixtures::ARENA, '非公開にする');
        $this->open('admin/product_visibility.php?id=6');
        $this->pdo->prepare('UPDATE products SET public_flag = 1 WHERE product_id = ?')->execute([SpecFixtures::ARENA]);
        $this->press('公開する');
        self::assertSame(1, $this->publicFlag(SpecFixtures::ARENA), '状態が正しく公開中');
        foreach (['Fatal', 'Warning', 'PDO'] as $leak) {
            self::assertStringNotContainsString($leak, $this->body());
        }
    }
}
