<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

/**
 * テスト仕様書（利用者）COM 共通・SC シナリオ。
 */
final class UserCommonScenarioTest extends SpecTestCase
{
    private const NO_SYSTEM_INFO = ['Fatal', 'Warning', 'Notice', 'PDO', 'SQLSTATE', 'Stack trace', '/Applications/', 'PHP/', 'Apache/'];

    private function putInCart(string $key, int ...$productIds): void
    {
        $memberId = SpecFixtures::memberId($this->pdo, $key);
        foreach ($productIds as $productId) {
            $this->pdo->prepare('INSERT INTO carts (member_id, product_id) VALUES (?, ?)')->execute([$memberId, $productId]);
        }
    }

    private function orderCount(string $key): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM orders WHERE member_id = ?', [SpecFixtures::memberId($this->pdo, $key)]);
    }

    private function sessionCookie(): ?array
    {
        foreach ($this->web->cookies() as $cookie) {
            if (($cookie['name'] ?? '') === 'PLAYDUO_SID') {
                return $cookie;
            }
        }
        return null;
    }

    private function loginForm(string $email, string $password): void
    {
        $this->fill('email', $email);
        $this->fill('password', $password);
        $this->press('ログイン');
    }

    /** @return list<string> 一覧に出ている商品名 */
    private function resultNames(): array
    {
        return array_values(array_map('strval', (array) $this->web->script(
            'return Array.from(document.querySelectorAll(".product-row .game-cell span")).map(function (e) { return e.textContent.trim(); });',
        )));
    }

    private function assertNoSystemInfo(string $where): void
    {
        $body = $this->body();
        foreach (self::NO_SYSTEM_INFO as $leak) {
            self::assertStringNotContainsString($leak, $body, "{$where}：システム情報（{$leak}）が出ない");
        }
    }

    // ---- COM ----

    public function test_COM_001(): void
    {
        foreach (['index.php', 'search.php', 'product.php?id=5', 'login.php', 'password_reset.php'] as $page) {
            $this->open($page);
            $header = $this->web->find('header')->text();
            self::assertTrue($this->web->exists('header a[href="index.php"]'), "{$page}：ロゴ");
            self::assertTrue($this->web->exists('header input[name="keyword"]'), "{$page}：検索");
            foreach (['ゲームを探す', 'カート', '会員登録', 'ログイン', 'マイページ'] as $label) {
                self::assertStringContainsString($label, $header, "{$page}：ヘッダーに「{$label}」");
            }
        }
    }

    public function test_COM_002(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD);
        $this->loginMember('A');
        foreach (['index.php', 'search.php', 'product.php?id=3', 'cart.php', 'mypage.php'] as $page) {
            $this->open($page);
            $header = $this->web->find('header')->text();
            self::assertStringContainsString('ログアウト', $header, "{$page}：ログアウト");
            self::assertFalse($this->web->exists('header a[href="register.php"], header a[href="login.php"]'), "{$page}：会員登録・ログインは出ない");
            self::assertSame('1', $this->web->find('header .cart-count')->text(), "{$page}：カート数");
        }
    }

    public function test_COM_003(): void
    {
        $this->loginMember('A');
        $this->open('mypage.php');
        $this->press('ログアウト');
        self::assertSame('login.php', $this->path(), 'U06 へ');
        self::assertStringNotContainsString('ログアウト', $this->web->find('header')->text(), '未ログイン状態');
        $this->navigateBy(fn () => $this->web->back());
        $this->web->refresh();
        $this->waitForReady();
        self::assertStringNotContainsString('購入履歴（ライブラリ）', $this->body(), '戻るで保護画面が表示されない');
    }

    public function test_COM_004(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD);
        foreach (['cart.php', 'purchase_confirm.php', 'mypage.php', 'account_edit.php', 'password_change.php', 'withdraw.php'] as $page) {
            $this->web->resetBrowserState($this->base);
            $this->open($page);
            self::assertSame('login.php', $this->path(), "{$page}：U06 へ");
            self::assertFalse($this->web->exists('.mypage-layout, .cart-layout'), "{$page}：画面内容は表示されない");
            $this->loginForm(SpecFixtures::email('A'), SpecFixtures::PASSWORD);
            self::assertSame($page, $this->path(), "{$page}：ログイン後は元の画面に戻る");
        }
    }

    public function test_COM_005(): void
    {
        $this->loginMember('A');
        foreach (['index.php', 'search.php', 'product.php?id=2', 'cart.php', 'mypage.php', 'account_edit.php'] as $page) {
            $this->open($page);
            $this->web->find('header input[name="keyword"]')->fill('ブロック');
            $this->clickAndWait('header button[type="submit"]');
            self::assertStringStartsWith('search.php', $this->path(), "{$page}：U02 へ");
            self::assertContains('ブロックフィールド開拓記', $this->resultNames(), "{$page}：結果が表示される");
        }
    }

    public function test_COM_006(): void
    {
        // 購入：確認画面を開いたあとに Cookie を消して確定する
        $this->putInCart('A', SpecFixtures::BLOCKFIELD);
        $this->loginMember('A');
        $this->open('purchase_confirm.php');
        $this->web->deleteAllCookies();
        $this->press('購入を確定する');
        self::assertSame(0, $this->orderCount('A'), '購入は実行されない');
        self::assertTrue($this->path() === 'login.php' || str_contains($this->body(), '不正なリクエスト'), '購入：ログイン画面へ誘導（または拒否）: ' . $this->path());

        // 変更：会員情報の変更画面を開いたあとに Cookie を消して保存する
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->web->deleteAllCookies();
        $this->fill('nickname', '変更されない');
        $this->fill('current_password', SpecFixtures::PASSWORD);
        $this->press('変更を保存する');
        self::assertSame('プレイヤーA', $this->scalar('SELECT nickname FROM members WHERE email = ?', [SpecFixtures::email('A')]), '変更は実行されない');
        self::assertTrue($this->path() === 'login.php' || str_contains($this->body(), '不正なリクエスト'), '変更：ログイン画面へ誘導（または拒否）: ' . $this->path());
    }

    public function test_COM_007(): void
    {
        // Safari（この Mac）で主要フロー SC-001 を通す。Chrome・Edge・iPhone の Safari は別途（結果の備考参照）
        $this->test_SC_001();
    }

    public function test_COM_007_iphone_width(): void
    {
        // iPhone の Safari の代替：同じ WebKit の Safari を iPhone の幅（390px）にして SC-001 を通す
        // （アプリは UA を見ず、画面幅 768px 以下でスマホ表示に切り替わる：assets/css/mobile.css）
        $this->web->setViewportWidth(390);
        $this->test_SC_001();
        self::assertSame(390, (int) $this->web->script('return window.innerWidth;'), 'iPhone の幅のまま');
        self::assertFalse((bool) $this->web->script('return document.documentElement.scrollWidth > window.innerWidth;'), '横スクロールが出ない');
    }

    public function test_COM_008(): void
    {
        $values = ['<script>alert(1)</script>', "' OR '1'='1' --", '"; DROP TABLE members; --', '%_\\'];
        foreach ($values as $value) {
            $this->open('search.php');
            $this->web->find('#search-filters [name="keyword"]')->fill($value);
            $this->press('この条件で絞り込む');
            self::assertNull($this->web->alertText(), '検索：スクリプトは実行されない');
            $this->assertNoSystemInfo('検索');

            $this->open('login.php');
            $this->loginForm($value . '@example.com', $value);
            self::assertNull($this->web->alertText(), 'ログイン：スクリプトは実行されない');
            $this->assertNoSystemInfo('ログイン');

            $this->open('password_reset.php');
            $this->fill('email', SpecFixtures::email('A'));
            $this->fill('code', $value);
            $this->press('次へ');
            $this->assertNoSystemInfo('パスワード再設定');
        }
        self::assertSame(5, (int) $this->scalar('SELECT COUNT(*) FROM members'), 'テーブルは壊れていない');
    }

    public function test_COM_009(): void
    {
        $this->putInCart('A', SpecFixtures::BLOCKFIELD);
        $this->loginMember('A');
        $statusOf = function (string $page, array $fields): array {
            $this->open($page);
            return array_map('intval', (array) $this->web->script(<<<'JS'
                var fields = arguments[0], result = [];
                ['tampered', null].forEach(function (token) {
                    var data = new URLSearchParams();
                    Object.keys(fields).forEach(function (k) { data.append(k, fields[k]); });
                    var hidden = document.querySelector('[name=confirm_token]');
                    if (hidden) { data.append('confirm_token', hidden.value); }
                    if (token !== null) { data.append('csrf_token', token); }
                    var x = new XMLHttpRequest(); x.open('POST', location.href, false); x.send(data); result.push(x.status);
                });
                return result;
                JS, [$fields === [] ? (object) [] : $fields]));
        };
        self::assertSame([400, 400], $statusOf('password_change.php', ['current_password' => SpecFixtures::PASSWORD, 'new_password' => 'NewPassw0rd2', 'new_password_confirm' => 'NewPassw0rd2']), 'パスワード変更');
        self::assertSame([400, 400], $statusOf('purchase_confirm.php', []), '購入確定');
        self::assertSame([400, 400], $statusOf('withdraw.php', ['current_password' => SpecFixtures::PASSWORD, 'agree' => '1']), '退会');
        $member = $this->row('SELECT password, withdrawal_flag FROM members WHERE email = ?', [SpecFixtures::email('A')]);
        self::assertTrue(password_verify(SpecFixtures::PASSWORD, (string) $member['password']), 'パスワードは変わらない');
        self::assertSame(0, (int) $member['withdrawal_flag'], '退会されない');
        self::assertSame(0, $this->orderCount('A'), '注文されない');
    }

    public function test_COM_010(): void
    {
        foreach (['no-such-page.php', 'no/such/path', 'product.php?id=abc'] as $page) {
            $this->open($page);
            self::assertNotSame('', trim($this->body()), "{$page}：エラー画面が表示される");
            $this->assertNoSystemInfo($page);
        }
    }

    public function test_COM_011(): void
    {
        $this->putInCart('B', SpecFixtures::THOUSAND);
        $this->loginMember('B');
        $pages = ['index.php', 'search.php', 'product.php?id=5', 'cart.php', 'mypage.php', 'account_edit.php', 'password_change.php', 'withdraw.php'];
        foreach ([375, 768, 1280] as $width) {
            $this->web->setViewportWidth($width);
            foreach ($pages as $page) {
                $this->open($page);
                self::assertSame($width, $this->web->viewportWidth());
                self::assertFalse(
                    $this->web->script('return document.documentElement.scrollWidth > document.documentElement.clientWidth;'),
                    "{$width}px {$page}：横スクロールが出ない",
                );
                $mobile = $this->web->script('return window.matchMedia("(max-width: 768px)").matches;') === true;
                self::assertSame($width <= 768, $mobile, "{$width}px {$page}：スマホ表示の切り替え");
            }
        }
        $this->web->setViewportWidth(1280);
    }

    public function test_COM_012(): void
    {
        $this->loginMember('A');
        $cookie = $this->sessionCookie();
        self::assertNotNull($cookie);
        self::assertTrue((bool) ($cookie['httpOnly'] ?? false), 'HttpOnly');
        self::assertSame('Lax', $cookie['sameSite'] ?? null, 'SameSite=Lax');
        self::assertFalse((bool) ($cookie['secure'] ?? false), 'HTTP のローカル環境では Secure は付かない');
    }

    public function test_COM_013(): void
    {
        $this->open('login.php');
        $before = $this->sessionCookie()['value'] ?? null;
        self::assertNotNull($before, 'ログイン前の session Cookie');
        $this->loginForm(SpecFixtures::email('A'), SpecFixtures::PASSWORD);
        self::assertNotSame($before, $this->sessionCookie()['value'] ?? null, 'ログイン成功時に値が変わる');
    }

    // ---- SC ----

    public function test_SC_001(): void
    {
        $email = 'sc.member@example.com';
        // 1. 会員登録（U04→U05）
        $this->open('register.php');
        foreach (['name' => '新規 会員', 'email' => $email, 'password' => 'Passw0rd1', 'password_confirm' => 'Passw0rd1'] as $n => $v) {
            $this->fill($n, $v);
        }
        foreach (['birth_year' => '2000', 'birth_month' => '1', 'birth_day' => '1'] as $n => $v) {
            $this->select($n, $v);
        }
        $this->press('登録する');
        $this->press('登録する');
        // 2. 認証アプリ（U17）→ 復旧コード（U18）
        $secret = trim($this->web->find('#totp_secret')->text());
        $this->fill('totp_code', SpecFixtures::codeFor($secret));
        $this->navigateBy(fn () => $this->press('確認する'));
        self::assertCount(10, $this->web->findAll('.recovery-code'));
        $this->navigateBy(fn () => $this->press('次へ'));
        // 3. ログイン（U06）
        $this->loginForm($email, 'Passw0rd1');
        self::assertStringContainsString('ログアウト', $this->body());
        // 4. トップの条件検索（U01→U02）
        $this->open('index.php');
        $this->web->find('#search-filters input[name="play_style[]"][value="協力"]')->click();
        $this->press('この条件で探す');
        self::assertContains('ブロックフィールド開拓記', $this->resultNames());
        // 5. 商品詳細→カート追加（U03→U03-a）
        $this->clickAndWait('.product-row a[href="product.php?id=5"]:not(.game-cell)');
        $this->press('カートに追加');
        self::assertTrue($this->web->exists('#cart-added'));
        // 6. カート→購入（U07→U08→U10）
        $this->clickAndWait('#cart-added a[href="cart.php"]');
        $this->clickAndWait('a[href="purchase_confirm.php"]');
        $this->press('購入を確定する');
        self::assertStringContainsString('購入が完了しました', $this->body());
        // 7. マイページでダウンロードできる状態（U11）
        $this->clickLink('マイページでダウンロード');
        self::assertStringContainsString('ブロックフィールド開拓記', $this->body());
        self::assertTrue($this->web->exists('a[href="download.php?id=5"]'), 'ダウンロードできる状態で反映');
    }

    public function test_SC_002(): void
    {
        // 会員C：購入済み（ブロックフィールド）・年齢制限（ネオンサイト）・購入可能（千年樹）
        $this->putInCart('C', SpecFixtures::BLOCKFIELD, SpecFixtures::NEONSIGHT);
        $this->loginMember('C');
        $this->open('product.php?id=' . SpecFixtures::THOUSAND);
        $this->press('カートに追加');
        $this->open('cart.php');
        $this->clickAndWait('a[href="purchase_confirm.php"]');
        self::assertSame('purchase_error.php', $this->path(), 'U09 で止められる');
        $this->press('対象商品を削除してカートへ');
        $this->clickAndWait('a[href="purchase_confirm.php"]');
        $this->press('購入を確定する');
        self::assertStringContainsString('購入が完了しました', $this->body());
        self::assertStringContainsString('千年樹オンライン', $this->body(), '購入可能な商品のみ購入');
        self::assertStringNotContainsString('ネオンサイト', $this->body());
    }

    public function test_SC_003(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->open('login.php');
            $this->loginForm(SpecFixtures::email('D'), 'WrongPass1');
        }
        self::assertStringContainsString('10分後にもう一度お試しください', $this->body(), 'U06-b');
        $this->open('password_reset.php');
        $this->fill('email', SpecFixtures::email('D'));
        $this->fill('code', SpecFixtures::currentCode('D'));
        $this->press('次へ');
        self::assertSame('password_reset.php', $this->path(), 'ロック中は U14 を通過できない');

        $this->pdo->prepare('UPDATE members SET locked_at = ? WHERE email = ?')->execute([db_datetime(time() - 600), SpecFixtures::email('D')]);
        $this->open('password_reset.php');
        $this->fill('email', SpecFixtures::email('D'));
        $this->fill('code', SpecFixtures::RECOVERY_CODES[0]);
        $this->press('次へ');
        $this->fill('new_password', 'NewPassw0rd2');
        $this->fill('new_password_confirm', 'NewPassw0rd2');
        $this->press('パスワードを再設定する');
        $this->loginForm(SpecFixtures::email('D'), 'NewPassw0rd2');
        self::assertStringContainsString('ログアウト', $this->body(), '10分経過後は再設定でき、新PWでログインできる');
    }

    public function test_SC_004(): void
    {
        $this->open('login.php');
        $this->clickLink('パスワードを忘れた場合');
        $this->fill('email', SpecFixtures::email('A'));
        $this->fill('code', SpecFixtures::currentCode('A'));
        $this->press('次へ');
        $this->fill('new_password', 'NewPassw0rd2');
        $this->fill('new_password_confirm', 'NewPassw0rd2');
        $this->press('パスワードを再設定する');
        self::assertStringContainsString('パスワードを再設定しました', $this->body(), '完了メッセージ');
        $this->loginForm(SpecFixtures::email('A'), 'NewPassw0rd2');
        self::assertStringContainsString('ログアウト', $this->body(), '新PWでログインできる');
    }

    public function test_SC_005(): void
    {
        $this->loginMember('B');
        $this->open('account_edit.php');
        $this->fill('nickname', '新ニックB');
        $this->fill('email', 'test.b2@example.com');
        $this->fill('current_password', SpecFixtures::PASSWORD);
        $this->press('変更を保存する');
        $this->open('password_change.php');
        $this->fill('current_password', SpecFixtures::PASSWORD);
        $this->fill('new_password', 'NewPassw0rd2');
        $this->fill('new_password_confirm', 'NewPassw0rd2');
        $this->press('パスワードを変更する');
        $this->press('ログアウト');
        $this->loginForm('test.b2@example.com', 'NewPassw0rd2');
        self::assertStringContainsString('ログアウト', $this->body(), '新しい資格情報でログイン');
        $this->open('mypage.php');
        self::assertStringContainsString('購入したゲーム（3件）', $this->body(), '購入履歴が引き続き表示される');
        self::assertSame('新ニックB', $this->scalar('SELECT nickname FROM members WHERE email = ?', ['test.b2@example.com']));
    }

    public function test_SC_006(): void
    {
        $this->loginMember('E');
        $this->open('withdraw.php');
        $this->fill('current_password', SpecFixtures::PASSWORD);
        $this->field('agree')->click();
        $this->press('退会する');
        self::assertStringContainsString('退会が完了しました', $this->body());
        $this->open('login.php');
        $this->loginForm(SpecFixtures::email('E'), SpecFixtures::PASSWORD);
        self::assertStringNotContainsString('ログアウト', $this->body(), 'ログインできない');
        $this->open('password_reset.php');
        $this->fill('email', SpecFixtures::email('E'));
        $this->fill('code', SpecFixtures::currentCode('E'));
        $this->press('次へ');
        self::assertSame('password_reset.php', $this->path(), '再設定もできない');
    }

    public function test_SC_007(): void
    {
        $this->loginMember('A');
        foreach ([SpecFixtures::BLOCKFIELD, SpecFixtures::CLOUDPATH] as $id) {
            $this->open('product.php?id=' . $id);
            $this->press('カートに追加');
        }
        $this->pdo->prepare('UPDATE products SET public_flag = 0 WHERE product_id = ?')->execute([SpecFixtures::CLOUDPATH]);
        $this->open('cart.php');
        self::assertStringContainsString('この商品は販売を終了しています', $this->body(), '販売終了表示');
        self::assertMatchesRegularExpression('/合計\s*¥2,480/u', $this->body(), '販売終了商品は合計に含まれない');
        $this->navigateBy(fn () => $this->web->find('.cart-item[data-unavailable] button.link-danger')->click());
        $this->clickAndWait('a[href="purchase_confirm.php"]');
        $this->press('購入を確定する');
        self::assertStringContainsString('購入が完了しました', $this->body(), '削除後に購入を完了できる');
    }

    public function test_SC_008(): void
    {
        $this->open('index.php');
        $this->web->find('#search-filters input[name="players[]"][value="3-4"]')->click();
        $this->press('この条件で探す');
        $this->web->find('#search-filters input[name="os[]"][value="windows"]')->click();
        $this->press('この条件で絞り込む');
        $this->navigateBy(fn () => $this->web->script('var s = document.querySelector("[name=sort]"); s.value = "price_asc"; s.dispatchEvent(new Event("change")); return true;'));
        $names = $this->resultNames();
        self::assertNotSame([], $names, '条件に合う商品が比較できる');
        $row = (string) $this->web->script('return document.querySelector(".product-row").innerText;');
        preg_match('/¥[\d,]+/u', $row, $price);
        preg_match('/\d+〜\d+人/u', $row, $players);
        $this->clickAndWait('.product-row a:not(.game-cell)');
        self::assertSame($names[0], $this->web->find('.product-info h1')->text(), '詳細が一覧と一致（名称）');
        self::assertSame($price[0], $this->web->find('.buy-row .price')->text(), '詳細が一覧と一致（価格）');
        self::assertStringContainsString($players[0], $this->web->find('.product-info dl')->text(), '「みんなで遊べるか確認」の人数が一覧と一致');
    }

    public function test_SC_009(): void
    {
        $this->open('login.php');
        $this->clickLink('パスワードを忘れた場合');
        $this->fill('email', SpecFixtures::email('A'));
        $this->fill('code', SpecFixtures::RECOVERY_CODES[3]);
        $this->press('次へ');
        $this->fill('new_password', 'NewPassw0rd2');
        $this->fill('new_password_confirm', 'NewPassw0rd2');
        $this->press('パスワードを再設定する');
        $this->loginForm(SpecFixtures::email('A'), 'NewPassw0rd2');
        self::assertStringContainsString('ログアウト', $this->body(), '再設定でき、新PWでログインできる');
        $this->web->resetBrowserState($this->base);
        $this->open('password_reset.php');
        $this->fill('email', SpecFixtures::email('A'));
        $this->fill('code', SpecFixtures::RECOVERY_CODES[3]);
        $this->press('次へ');
        self::assertSame('password_reset.php', $this->path(), '使った復旧コードは2回目は通らない');
    }
}
