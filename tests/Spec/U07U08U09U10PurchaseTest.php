<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use PlayDuo\Tests\Support\HttpClient;

/**
 * テスト仕様書（利用者）U07 カート・U07-a 空カート・U08 購入内容確認・U09 購入できない商品・U10 購入完了。
 * 前提の「カートに入っている状態」は DB に直接入れて作り、確かめる操作は Safari で行う。
 */
final class U07U08U09U10PurchaseTest extends SpecTestCase
{
    private function putInCart(string $key, int ...$productIds): void
    {
        $memberId = SpecFixtures::memberId($this->pdo, $key);
        foreach ($productIds as $productId) {
            $this->pdo->prepare('INSERT INTO carts (member_id, product_id) VALUES (?, ?)')->execute([$memberId, $productId]);
        }
    }

    private function endSale(int $productId): void
    {
        $this->pdo->prepare('UPDATE products SET public_flag = 0 WHERE product_id = ?')->execute([$productId]);
    }

    /** @return list<string> */
    private function cartItems(): array
    {
        return array_map(static fn ($e) => $e->text(), $this->web->findAll('.cart-item h2'));
    }

    private function sidePanel(): string
    {
        return (string) $this->web->script('return document.querySelector(".cart-layout").lastElementChild.innerText;');
    }

    private function orderCount(string $key): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM orders WHERE member_id = ?', [SpecFixtures::memberId($this->pdo, $key)]);
    }

    private function cartRows(string $key): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM carts WHERE member_id = ?', [SpecFixtures::memberId($this->pdo, $key)]);
    }

    private function deleteFromCart(string $name): void
    {
        $this->navigateBy(fn () => $this->web->script(<<<'JS'
            var name = arguments[0];
            var item = Array.from(document.querySelectorAll('.cart-item')).find(function (i) { return i.querySelector('h2').textContent === name; });
            item.querySelector('button.link-danger').click();
            return true;
            JS, [$name]));
    }

    private function toConfirm(string $key, int ...$productIds): void
    {
        $this->putInCart($key, ...$productIds);
        $this->loginMember($key);
        $this->open('cart.php');
        $this->clickAndWait('a[href="purchase_confirm.php"]');
    }

    private function confirmPurchase(): void
    {
        $this->press('購入を確定する');
    }

    // ---- U07 ----

    public function test_U07_001(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->loginMember('A');
        $this->open('cart.php');
        self::assertEqualsCanonicalizing(['ブロックフィールド開拓記', 'ネオンサイト'], $this->cartItems());
        foreach ($this->web->findAll('.cart-item') as $item) {
            $text = $item->text();
            self::assertMatchesRegularExpression('/\d+(〜\d+)?人/u', $text, '人数');
            self::assertMatchesRegularExpression('/協力|対戦/u', $text, '遊び方');
            self::assertMatchesRegularExpression('/Win|Mac/u', $text, '対応OS');
            self::assertMatchesRegularExpression('/クロスプレイ/u', $text, 'クロスプレイ');
            self::assertMatchesRegularExpression('/¥[\d,]+/u', $text, '価格');
            self::assertStringContainsString('削除', $text);
        }
        self::assertCount(2, $this->web->findAll('.cart-item img'), '画像');
        $body = $this->body();
        self::assertStringContainsString('ご注文内容', $body);
        self::assertMatchesRegularExpression('/商品数\s*2点/u', $body);
        self::assertMatchesRegularExpression('/合計\s*¥5,780/u', $body);
        self::assertStringContainsString('購入手続きへ', $body);
        self::assertStringContainsString('買い物を続ける', $body);
    }

    public function test_U07_002(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT, SpecFixtures::THOUSAND);
        $this->loginMember('A');
        $this->open('cart.php');
        self::assertMatchesRegularExpression('/商品数\s*3点/u', $this->body());
        self::assertMatchesRegularExpression('/合計\s*¥7,980/u', $this->body());
        $this->deleteFromCart('千年樹オンライン');
        self::assertMatchesRegularExpression('/商品数\s*2点/u', $this->body());
        self::assertMatchesRegularExpression('/合計\s*¥5,780/u', $this->body());
        $this->open('product.php?id=' . SpecFixtures::TWINMOON);
        $this->press('カートに追加');
        $this->open('cart.php');
        self::assertMatchesRegularExpression('/商品数\s*3点/u', $this->body());
        self::assertMatchesRegularExpression('/合計\s*¥8,420/u', $this->body(), '¥5,780 + ¥2,640');
    }

    public function test_U07_003(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->loginMember('A');
        $this->open('cart.php');
        $this->deleteFromCart('ネオンサイト');
        self::assertSame(['ブロックフィールド開拓記'], $this->cartItems());
        self::assertMatchesRegularExpression('/商品数\s*1点/u', $this->body());
        self::assertMatchesRegularExpression('/合計\s*¥2,480/u', $this->body());
        self::assertSame('1', $this->web->find('.cart-count')->text(), 'ヘッダーのカート数も減る');
    }

    public function test_U07_004(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->loginMember('A');
        $this->open('cart.php');
        $this->deleteFromCart('ブロックフィールド開拓記');
        $this->deleteFromCart('ネオンサイト');
        self::assertStringContainsString('カートは空です', $this->body(), 'U07-a の表示');
    }

    public function test_U07_005(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT, SpecFixtures::CLOUDPATH);
        $this->endSale(SpecFixtures::CLOUDPATH);
        $this->loginMember('A');
        $this->open('cart.php');
        $item = $this->web->find('.cart-item[data-unavailable]')->text();
        self::assertStringContainsString('雲路の旅団', $item);
        self::assertStringContainsString('現在購入できません', $item);
        self::assertStringContainsString('この商品は販売を終了しています。カートから削除してください。', $item);
        self::assertMatchesRegularExpression('/商品数\s*2点/u', $this->body());
        self::assertMatchesRegularExpression('/合計\s*¥5,780/u', $this->body());
    }

    public function test_U07_006(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD, SpecFixtures::CLOUDPATH);
        $this->endSale(SpecFixtures::CLOUDPATH);
        $this->loginMember('A');
        $this->open('cart.php');
        $this->clickAndWait('a[href="purchase_confirm.php"]');
        self::assertSame('purchase_error.php', $this->path(), 'U09 へ');
        self::assertSame(0, $this->orderCount('A'), '注文は登録されない');
        $this->open('purchase_confirm.php');
        self::assertNotSame('purchase_confirm.php', $this->path(), '販売終了の商品を削除するまで U08 に進めない');
    }

    public function test_U07_007(): void
    {
        $this->putInCart('A', SpecFixtures::CLOUDPATH);
        $this->endSale(SpecFixtures::CLOUDPATH);
        $this->loginMember('A');
        $this->open('cart.php');
        self::assertMatchesRegularExpression('/商品数\s*0点/u', $this->body());
        self::assertMatchesRegularExpression('/合計\s*¥0/u', $this->body());
        self::assertFalse($this->web->exists('a[href="purchase_confirm.php"]'), '「購入手続きへ」は押せる形で表示されない');
        self::assertStringContainsString('購入できる商品がないため、購入手続きには進めません', $this->body());
    }

    public function test_U07_008(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        self::assertSame('purchase_confirm.php', $this->path(), 'U08 へ');
        self::assertEqualsCanonicalizing(['ブロックフィールド開拓記', 'ネオンサイト'], $this->cartItems());

        // 購入できる商品（千年樹）と購入できない商品（購入済みのブロックフィールド）が混ざったカート
        $this->putInCart('C', SpecFixtures::BLOCKFIELD, SpecFixtures::THOUSAND);
        $this->web->resetBrowserState($this->base);
        $this->loginMember('C');
        $this->open('cart.php');
        $this->clickAndWait('a[href="purchase_confirm.php"]');
        self::assertSame('purchase_error.php', $this->path(), '購入できない商品がある場合は U09');
    }

    public function test_U07_009(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD);
        $this->loginMember('A');
        $this->open('cart.php');
        $this->clickAndWait('.summary-link[href="search.php"]');
        self::assertSame('search.php', $this->path());
    }

    public function test_U07_010(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD);
        $this->loginMember('A');
        $this->press('ログアウト');
        $this->loginMember('A');
        $this->open('cart.php');
        self::assertSame(['ブロックフィールド開拓記'], $this->cartItems(), '再ログインしてもカートが残る');
        $this->pdo->prepare('UPDATE products SET price = 1980 WHERE product_id = ?')->execute([SpecFixtures::BLOCKFIELD]);
        $this->open('cart.php');
        self::assertStringContainsString('¥1,980', $this->web->find('.cart-item')->text(), '変更後の価格が表示される');
    }

    public function test_U07_011(): void
    {
        $this->open('cart.php');
        self::assertSame('login.php', $this->path());
        $this->fill('email', SpecFixtures::email('A'));
        $this->fill('password', SpecFixtures::PASSWORD);
        $this->press('ログイン');
        self::assertSame('cart.php', $this->path(), 'ログイン後はカートに戻る');
    }

    public function test_U07a_001(): void
    {
        $this->loginMember('A');
        $this->open('cart.php');
        $body = $this->body();
        foreach (['カートは空です', '気になるゲームを探して、カートに追加してください。', 'ゲームを探す', 'カートが空のため、購入手続きには進めません'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        self::assertMatchesRegularExpression('/商品数\s*0点/u', $body);
        self::assertMatchesRegularExpression('/合計\s*¥0/u', $body);
        self::assertSame('true', $this->web->find('.is-disabled')->attribute('aria-disabled'), '「購入手続きへ」は押せない状態');
    }

    public function test_U07a_002(): void
    {
        $this->loginMember('A');
        $this->open('cart.php');
        $this->web->find('.is-disabled')->click();
        usleep(500_000);
        self::assertSame('cart.php', $this->path(), 'U08 へ遷移しない');
    }

    public function test_U07a_003(): void
    {
        $this->loginMember('A');
        foreach (['.cart-empty a[href="search.php"]', '.summary-link[href="search.php"]'] as $css) {
            $this->open('cart.php');
            $this->clickAndWait($css);
            self::assertSame('search.php', $this->path(), $css);
        }
    }

    public function test_U07a_004(): void
    {
        $this->loginMember('A');
        $this->open('purchase_confirm.php');
        self::assertSame('cart.php', $this->path(), 'カートへ誘導される');
    }

    // ---- U08 ----

    public function test_U08_001(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        self::assertEqualsCanonicalizing(['ブロックフィールド開拓記', 'ネオンサイト'], $this->cartItems());
        self::assertCount(2, $this->web->findAll('.cart-item img'));
        foreach ($this->web->findAll('.cart-item') as $item) {
            $text = $item->text();
            foreach (['/\d+(〜\d+)?人/u', '/協力|対戦/u', '/Win|Mac/u', '/クロスプレイ/u', '/¥[\d,]+/u'] as $re) {
                self::assertMatchesRegularExpression($re, $text);
            }
        }
        $body = $this->body();
        self::assertMatchesRegularExpression('/商品数\s*2点/u', $body);
        self::assertMatchesRegularExpression('/合計\s*¥5,780/u', $body);
        self::assertStringContainsString('「購入を確定する」を押すと注文が登録され、ダウンロードできるようになります。', $body);
    }

    public function test_U08_002(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT, SpecFixtures::CLOUDPATH);
        $this->endSale(SpecFixtures::CLOUDPATH);
        $this->loginMember('A');
        $this->open('cart.php');
        $this->deleteFromCart('雲路の旅団');
        $cartItems = $this->cartItems();
        preg_match('/合計\s*(¥[\d,]+)/u', $this->body(), $cartTotal);
        $this->clickAndWait('a[href="purchase_confirm.php"]');
        self::assertSame($cartItems, $this->cartItems(), '商品がカートの有効商品と一致');
        self::assertStringContainsString($cartTotal[1], $this->body(), '金額が一致');
    }

    public function test_U08_003(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $before = time();
        $this->confirmPurchase();
        self::assertStringStartsWith('purchase_complete.php', $this->path(), 'U10 へ');
        $order = $this->row('SELECT order_id, order_no, order_date FROM orders WHERE member_id = ?', [SpecFixtures::memberId($this->pdo, 'A')]);
        self::assertNotNull($order, '注文が登録される');
        self::assertMatchesRegularExpression('/\AR\d{12}\z/', (string) $order['order_no']);
        self::assertGreaterThanOrEqual($before - 1, db_timestamp((string) $order['order_date']), '日時');
        $details = $this->pdo->query('SELECT product_id, product_name, price FROM order_details WHERE order_id = ' . (int) $order['order_id'] . ' ORDER BY product_id')->fetchAll();
        self::assertSame([[2, 'ネオンサイト', 3300], [5, 'ブロックフィールド開拓記', 2480]],
            array_map(static fn ($d) => [(int) $d['product_id'], (string) $d['product_name'], (int) $d['price']], $details), '商品・購入時価格');
    }

    public function test_U08_004(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        $this->confirmPurchase();
        self::assertSame(0, $this->cartRows('A'), 'カートから削除');
        self::assertSame('0', $this->web->find('.cart-count')->text(), 'カート数が 0');
    }

    public function test_U08_005(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->clickAndWait('a.button-sub[href="cart.php"]');
        self::assertSame('cart.php', $this->path());
        self::assertSame(0, $this->orderCount('A'), '注文は登録されない');
        self::assertSame(2, $this->cartRows('A'), 'カート内容が維持');
    }

    public function test_U08_006(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        // 別ブラウザで同じ商品を購入する
        $other = new HttpClient($this->base);
        $token = $other->get('login.php')->csrfToken();
        $other->post('login.php', ['csrf_token' => $token, 'email' => SpecFixtures::email('A'), 'password' => SpecFixtures::PASSWORD]);
        $page = $other->get('purchase_confirm.php');
        preg_match('/name="confirm_token" value="([^"]+)"/', $page->body, $m);
        $other->post('purchase_confirm.php', ['csrf_token' => $page->csrfToken(), 'confirm_token' => $m[1] ?? '']);
        self::assertSame(1, $this->orderCount('A'), '別ブラウザで購入済み');

        $this->confirmPurchase();
        self::assertSame(1, $this->orderCount('A'), '注文は登録されない');
        self::assertSame('purchase_error.php', $this->path(), 'U09 に遷移する（実際の画面：' . $this->path() . '／' . implode(' ', array_map(static fn ($e) => $e->text(), $this->web->findAll('.message'))) . '）');
        self::assertStringContainsString('ブロックフィールド開拓記', $this->body(), 'U09 に対象商品が出る');
        self::assertStringContainsString('購入済み', $this->body(), '理由は購入済み');
        // カートは空なので、削除しても 0 件で安全にカートへ戻る
        $this->press('対象商品を削除してカートへ');
        self::assertSame('cart.php', $this->path());
        self::assertSame(1, $this->orderCount('A'), '注文は 1 件のまま');
        $this->open('purchase_error.php');
        self::assertSame('cart.php', $this->path(), '削除後は U09 を再表示しない');
    }

    public function test_U08_007(): void
    {
        // 会員C は年齢制限でネオンサイトをカートに入れられないので、DB に入れて購入を進める
        $this->putInCart('C', SpecFixtures::NEONSIGHT);
        $this->loginMember('C');
        $this->open('purchase_confirm.php');
        self::assertSame('purchase_error.php', $this->path(), 'U09 に遷移する');
        self::assertSame(1, $this->orderCount('C'), '注文は増えない（既存の 1 件のまま）');
    }

    public function test_U08_008(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        $this->navigateBy(fn () => $this->web->script('var b = document.querySelector("button.button-primary"); b.click(); b.click(); return true;'));
        self::assertSame(1, $this->orderCount('A'), '注文は 1 件のみ');
    }

    public function test_U08_009(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        $this->confirmPurchase();
        $this->navigateBy(fn () => $this->web->back());
        if (str_contains($this->body(), '購入を確定する')) {
            $this->confirmPurchase();
        }
        self::assertSame(1, $this->orderCount('A'), '戻って確定しても二重注文されない');
        $this->navigateBy(fn () => $this->web->refresh());
        self::assertSame(1, $this->orderCount('A'), '再読込でも二重注文されない');
    }

    public function test_U08_010(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->endSale(SpecFixtures::NEONSIGHT);
        $this->confirmPurchase();
        self::assertSame(0, $this->orderCount('A'), '注文は登録されない');
        self::assertSame('purchase_error.php', $this->path(), 'U09 に遷移する');
        self::assertStringContainsString('ネオンサイト', $this->body());
        self::assertStringContainsString('販売', $this->body(), '販売終了の商品として表示');
    }

    public function test_U08_011(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        // 注文詳細の登録の途中で DB エラーを起こす（テスト DB にだけ一時的なトリガーを作る）
        $this->pdo->exec(
            "CREATE TRIGGER spec_fail_order_details BEFORE INSERT ON order_details FOR EACH ROW
             BEGIN IF NEW.product_id = 5 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'spec failure'; END IF; END",
        );
        try {
            $this->confirmPurchase();
        } finally {
            $this->pdo->exec('DROP TRIGGER IF EXISTS spec_fail_order_details');
        }
        self::assertSame(0, $this->orderCount('A'), '注文は全件未登録');
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM order_details WHERE member_id = ?', [SpecFixtures::memberId($this->pdo, 'A')]), '注文詳細も未登録');
        self::assertSame(2, $this->cartRows('A'), 'カートはそのまま');
        foreach (['spec failure', 'SQLSTATE', 'PDO', 'Fatal'] as $leak) {
            self::assertStringNotContainsString($leak, $this->body(), 'システム情報は出ない');
        }
    }

    public function test_U08_012(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        // 別タブでログアウトした状態にしてから確定を押す
        $this->web->script('var x = new XMLHttpRequest(); var f = new FormData(); f.append("csrf_token", document.querySelector("[name=csrf_token]").value); x.open("POST", "logout.php", false); x.send(f); return x.status;');
        $this->confirmPurchase();
        self::assertSame(0, $this->orderCount('A'), '注文は登録されない');
        self::assertTrue($this->path() === 'login.php' || str_contains($this->body(), '不正なリクエスト'), 'ログインが要求される（または送信が拒否される）: ' . $this->path());
    }

    public function test_U08_013(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        self::assertCount(0, $this->web->findAll('main input:not([type=hidden]), main select, main textarea'), '決済の入力項目がない');
        $this->confirmPurchase();
        self::assertSame(1, $this->orderCount('A'), '「購入を確定する」で注文が登録される');
    }

    // ---- U09 ----

    private function toErrorAsC(int ...$productIds): void
    {
        $this->putInCart('C', ...$productIds);
        $this->loginMember('C');
        $this->open('purchase_confirm.php');
        self::assertSame('purchase_error.php', $this->path());
    }

    public function test_U09_001(): void
    {
        $this->toErrorAsC(SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $body = $this->body();
        self::assertStringContainsString('カート内に購入できない商品が2点あります', $body);
        self::assertStringContainsString('注文は登録されていません。', $body);
        self::assertCount(2, $this->web->findAll('.cart-item .cannot-buy'), '各商品に「購入できません」');
        self::assertStringContainsString('購入済み', $body);
        self::assertStringContainsString('年齢制限', $body);
        $side = $this->sidePanel();
        self::assertMatchesRegularExpression('/購入できない商品\s*2点/u', $side);
        self::assertMatchesRegularExpression('/購入済み\s*1点/u', $side);
        self::assertMatchesRegularExpression('/年齢制限\s*1点/u', $side);
    }

    public function test_U09_002(): void
    {
        $this->toErrorAsC(SpecFixtures::BLOCKFIELD);
        $side = $this->sidePanel();
        self::assertMatchesRegularExpression('/購入済み\s*1点/u', $side);
        self::assertStringNotContainsString('年齢制限', $side, '0点の区分は表示しない');

        $this->pdo->exec('DELETE FROM carts');
        $this->putInCart('C', SpecFixtures::NEONSIGHT);
        $this->open('purchase_confirm.php');
        $side = $this->sidePanel();
        self::assertMatchesRegularExpression('/年齢制限\s*1点/u', $side);
        self::assertStringNotContainsString('購入済み', $side, '0点の区分は表示しない');
    }

    public function test_U09_003(): void
    {
        $this->toErrorAsC(SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        self::assertSame(1, $this->orderCount('C'), '注文は登録されていない（既存の 1 件のまま）');
        $this->open('mypage.php');
        self::assertStringNotContainsString('ネオンサイト', $this->body(), '購入履歴も増えていない');
    }

    public function test_U09_004(): void
    {
        $this->toErrorAsC(SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT, SpecFixtures::THOUSAND);
        $this->press('対象商品を削除してカートへ');
        self::assertSame('cart.php', $this->path(), 'U07 へ');
        self::assertSame(['千年樹オンライン'], $this->cartItems(), '購入可能な商品だけ残る');
        self::assertMatchesRegularExpression('/合計\s*¥2,200/u', $this->body(), '合計が再計算される');
    }

    public function test_U09_005(): void
    {
        $this->toErrorAsC(SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->clickLink('削除せずにカートに戻る');
        self::assertSame('cart.php', $this->path());
        self::assertSame(2, $this->cartRows('C'), '対象商品がカートに残る');
    }

    public function test_U09_006(): void
    {
        $this->toErrorAsC(SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->clickLink('削除せずにカートに戻る');
        $this->open('purchase_confirm.php');
        self::assertSame('purchase_error.php', $this->path(), 'U08 に進めず再度 U09');
    }

    public function test_U09_007(): void
    {
        $this->toErrorAsC(SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT, SpecFixtures::THOUSAND);
        $this->press('対象商品を削除してカートへ');
        $this->clickAndWait('a[href="purchase_confirm.php"]');
        self::assertSame('purchase_confirm.php', $this->path(), 'U08');
        $this->confirmPurchase();
        self::assertStringStartsWith('purchase_complete.php', $this->path(), 'U10');
        $latest = (int) $this->scalar('SELECT MAX(order_id) FROM orders WHERE member_id = ?', [SpecFixtures::memberId($this->pdo, 'C')]);
        self::assertSame([SpecFixtures::THOUSAND], array_map('intval', $this->pdo->query('SELECT product_id FROM order_details WHERE order_id = ' . $latest)->fetchAll(\PDO::FETCH_COLUMN)), '購入可能な商品の注文のみ');
    }

    public function test_U09_008(): void
    {
        $this->toErrorAsC(SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->press('対象商品を削除してカートへ');
        self::assertStringContainsString('カートは空です', $this->body(), 'U07-a');
    }

    public function test_U09_009(): void
    {
        $memberId = SpecFixtures::memberId($this->pdo, 'C');
        $today = new \DateTimeImmutable('now', new \DateTimeZone(APP_TIMEZONE));
        // 誕生日の前日：明日 15 歳になる（ネオンサイトは CERO C＝15 歳以上）
        $this->pdo->prepare('UPDATE members SET birth_date = ? WHERE member_id = ?')->execute([$today->modify('-15 years +1 day')->format('Y-m-d'), $memberId]);
        $this->toErrorAsC(SpecFixtures::NEONSIGHT);
        self::assertStringContainsString('年齢制限', $this->body(), '誕生日の前日は購入できない');

        // 誕生日当日：今日 15 歳になる
        $this->pdo->prepare('UPDATE members SET birth_date = ? WHERE member_id = ?')->execute([$today->modify('-15 years')->format('Y-m-d'), $memberId]);
        $this->open('purchase_confirm.php');
        self::assertSame('purchase_confirm.php', $this->path(), '誕生日当日は U08 へ進める');
        $this->confirmPurchase();
        self::assertStringStartsWith('purchase_complete.php', $this->path(), '購入できる');
    }

    public function test_U09_010(): void
    {
        $this->toErrorAsC(SpecFixtures::BLOCKFIELD);
        $this->clickLink('マイページで購入済み商品を確認');
        self::assertSame('mypage.php', $this->path(), 'U11 へ');
    }

    public function test_U09_011(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD);
        $this->loginMember('A');
        $this->open('purchase_error.php');
        self::assertSame('cart.php', $this->path(), 'カートへ誘導');
    }

    // ---- U10 ----

    public function test_U10_001(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->confirmPurchase();
        $body = $this->body();
        self::assertStringContainsString('購入が完了しました', $body);
        self::assertMatchesRegularExpression('/注文番号：R\d{12}/u', $body);
        self::assertMatchesRegularExpression('/購入日時：\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}/u', $body);
        self::assertCount(2, $this->web->findAll('.order-item img'), '購入商品の画像');
        foreach (['ブロックフィールド開拓記', 'ネオンサイト', '対応OS：', '購入したゲームは、マイページの「購入履歴（ライブラリ）」からダウンロードできます。', 'マイページでダウンロード', 'トップへ戻る'] as $text) {
            self::assertStringContainsString($text, $body);
        }
    }

    public function test_U10_002(): void
    {
        $numbers = [];
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        $this->confirmPurchase();
        $numbers[] = $this->web->find('.order-number')->text();
        $this->putInCart('A', SpecFixtures::NEONSIGHT);
        $this->open('purchase_confirm.php');
        $this->confirmPurchase();
        $numbers[] = $this->web->find('.order-number')->text();
        $today = (new \DateTimeImmutable('now', new \DateTimeZone(APP_TIMEZONE)))->format('ymd');
        foreach ($numbers as $no) {
            self::assertMatchesRegularExpression('/\AR' . $today . '\d{6}\z/', $no, 'R＋注文日＋6桁（13文字）');
        }
        self::assertNotSame($numbers[0], $numbers[1], '重複しない');
        foreach ([SpecFixtures::BLOCKFIELD => $numbers[0], SpecFixtures::NEONSIGHT => $numbers[1]] as $productId => $no) {
            $this->open('mypage.php?id=' . $productId);
            self::assertStringContainsString($no, $this->body(), 'U11 の注文番号と一致');
        }
    }

    public function test_U10_003(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        $before = new \DateTimeImmutable('now', new \DateTimeZone(APP_TIMEZONE));
        $this->confirmPurchase();
        preg_match('/購入日時：(\d{4}\/\d{2}\/\d{2} \d{2}:\d{2})/u', $this->body(), $m);
        self::assertSame($before->format('Y/m/d H:i'), $m[1] ?? '', '実際の購入時刻');
        $this->open('mypage.php?id=' . SpecFixtures::BLOCKFIELD);
        self::assertStringContainsString(substr($m[1], 0, 10), $this->body(), 'U11 の購入日と一致');
    }

    public function test_U10_004(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        $this->confirmPurchase();
        $this->clickLink('マイページでダウンロード');
        self::assertSame('mypage.php', $this->path());
        self::assertStringContainsString('ブロックフィールド開拓記', $this->body(), '購入した商品が履歴にある');
    }

    public function test_U10_005(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        $this->confirmPurchase();
        $this->clickLink('トップへ戻る');
        self::assertSame('index.php', $this->path());
    }

    public function test_U10_006(): void
    {
        $this->toConfirm('A', SpecFixtures::BLOCKFIELD);
        $this->confirmPurchase();
        $this->navigateBy(fn () => $this->web->refresh());
        self::assertSame(1, $this->orderCount('A'), '再読込で再注文されない');
        $otherNo = (string) $this->scalar('SELECT order_no FROM orders WHERE member_id = ? LIMIT 1', [SpecFixtures::memberId($this->pdo, 'B')]);
        $this->open('purchase_complete.php?no=' . $otherNo);
        self::assertStringNotContainsString($otherNo, $this->body(), '他会員の注文は表示されない');
        self::assertStringNotContainsString('購入が完了しました', $this->body());
    }
}
