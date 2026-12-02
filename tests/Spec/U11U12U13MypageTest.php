<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use PlayDuo\Tests\Support\HttpClient;

/**
 * テスト仕様書（利用者）U11 マイページ（購入履歴）・U12 会員情報の変更・U13 パスワードの変更。
 */
final class U11U12U13MypageTest extends SpecTestCase
{
    private const DOWNLOADS = '/Downloads/';

    /** @return list<string> 左の一覧のゲーム名（表示順） */
    private function libraryNames(): array
    {
        return array_map(static fn ($e) => $e->text(), $this->web->findAll('.library-list .library-name'));
    }

    private function detail(): string
    {
        return $this->web->find('.library-detail')->text();
    }

    private function member(string $key): array
    {
        return (array) $this->row('SELECT * FROM members WHERE email = ?', [SpecFixtures::email($key)]);
    }

    private function saveAccount(array $values): void
    {
        foreach ($values as $name => $value) {
            $this->fill($name, $value);
        }
        $this->press('変更を保存する');
    }

    private function changePassword(string $current, string $new, ?string $confirm = null): void
    {
        $this->fill('current_password', $current);
        $this->fill('new_password', $new);
        $this->fill('new_password_confirm', $confirm ?? $new);
        $this->press('パスワードを変更する');
    }

    private function canLogin(string $email, string $password): bool
    {
        $client = new HttpClient($this->base);
        $token = $client->get('login.php')->csrfToken();
        return $client->post('login.php', ['csrf_token' => $token, 'email' => $email, 'password' => $password])->status === 303;
    }

    /** パスワード欄の表示切替（目のアイコン）があるか */
    private function hasVisibilityToggle(string $name): bool
    {
        return $this->web->script(<<<'JS'
            var input = document.querySelector('[name="' + arguments[0] + '"]');
            var box = input.closest('.field') || input.parentElement;
            return !!box.querySelector('button[aria-label*="表示"], button[aria-pressed], .password-toggle, [class*="toggle"]');
            JS, [$name]) === true;
    }

    // ---- U11 ----

    public function test_U11_001(): void
    {
        $this->loginMember('B');
        $this->open('mypage.php');
        $menu = (string) $this->web->script('return document.querySelector(".mypage-layout").firstElementChild.innerText;');
        foreach (['購入履歴（ライブラリ）', '会員情報の変更', 'パスワードの変更', '退会'] as $item) {
            self::assertStringContainsString($item, $menu);
        }
        self::assertSame('購入履歴（ライブラリ）', $this->web->find('[aria-current="page"]')->text(), '購入履歴が選択中');
        self::assertStringContainsString('購入したゲーム（3件）', $this->body());
        self::assertCount(3, $this->web->findAll('.library-list .library-date'), '購入日付きの一覧');
        self::assertSame($this->libraryNames()[0], $this->web->find('.library-list a[aria-current="true"] .library-name')->text(), '先頭が選択状態');
        self::assertStringContainsString($this->libraryNames()[0], $this->detail(), '先頭のゲームの詳細');
    }

    public function test_U11_002(): void
    {
        $this->loginMember('B');
        $this->open('mypage.php?id=' . SpecFixtures::BLOCKFIELD);
        self::assertTrue($this->web->exists('.library-detail img'), '画像');
        $detail = $this->detail();
        foreach (['ブロックフィールド開拓記', '対応OS', 'Windows', 'Mac', '購入日', '2026/10/02', '注文番号', '購入時の価格', '¥2,480', 'ダウンロード',
            '※ログイン中・購入済みの場合のみダウンロードできます。'] as $text) {
            self::assertStringContainsString($text, $detail);
        }
        self::assertMatchesRegularExpression('/R261002\d{6}/', $detail);
    }

    public function test_U11_003(): void
    {
        $this->loginMember('B');
        $this->open('mypage.php');
        foreach ([SpecFixtures::NEONSIGHT => 'ネオンサイト', SpecFixtures::TWINMOON => '双月決闘', SpecFixtures::BLOCKFIELD => 'ブロックフィールド開拓記'] as $id => $name) {
            $this->clickAndWait('.library-list a[href="mypage.php?id=' . $id . '"]');
            self::assertStringContainsString($name, $this->detail(), "{$name} の詳細に切り替わる");
            self::assertSame($name, $this->web->find('.library-list a[aria-current="true"] .library-name')->text(), '選択中の表示が変わる');
        }
    }

    public function test_U11_004(): void
    {
        $this->loginMember('B');
        $this->open('mypage.php');
        self::assertSame(['ネオンサイト', 'ブロックフィールド開拓記', '双月決闘'], $this->libraryNames(),
            '購入日時の新しい順（10/02, 10/02, 09/28）。同じ注文の中は商品ID順（ネオンサイト=2, ブロックフィールド=5）');
    }

    public function test_U11_005(): void
    {
        $saved = (string) getenv('HOME') . self::DOWNLOADS . 'g05.zip';
        self::assertFileDoesNotExist($saved, '~/Downloads に同名のファイルがあると判定できない');
        $this->loginMember('B');
        $this->open('mypage.php?id=' . SpecFixtures::BLOCKFIELD);
        $this->web->find('a[href^="download.php"]')->click();
        self::assertTrue($this->web->waitUntil(static fn () => is_file($saved) && filesize($saved) > 0, 10), 'ZIP を受け取れる');
        $head = substr((string) file_get_contents($saved), 0, 2);
        unlink($saved);
        self::assertSame('PK', $head, 'ZIP ファイル');
    }

    public function test_U11_006(): void
    {
        $this->pdo->prepare('UPDATE products SET public_flag = 0 WHERE product_id = ?')->execute([SpecFixtures::TWINMOON]);
        $saved = (string) getenv('HOME') . self::DOWNLOADS . 'g08.zip';
        self::assertFileDoesNotExist($saved);
        $this->loginMember('B');
        $this->open('mypage.php');
        self::assertContains('双月決闘', $this->libraryNames(), '一覧に表示される');
        $this->open('mypage.php?id=' . SpecFixtures::TWINMOON);
        $this->web->find('a[href^="download.php"]')->click();
        self::assertTrue($this->web->waitUntil(static fn () => is_file($saved) && filesize($saved) > 0, 10), 'ダウンロードできる');
        unlink($saved);
    }

    public function test_U11_007(): void
    {
        $this->pdo->prepare('UPDATE products SET price = 1980 WHERE product_id = ?')->execute([SpecFixtures::BLOCKFIELD]);
        $this->loginMember('B');
        $this->open('mypage.php?id=' . SpecFixtures::BLOCKFIELD);
        self::assertStringContainsString('¥2,480', $this->detail(), '購入時の価格');
        self::assertStringNotContainsString('¥1,980', $this->detail());
    }

    public function test_U11_008(): void
    {
        $this->pdo->prepare('INSERT INTO carts (member_id, product_id) VALUES (?, ?)')->execute([SpecFixtures::memberId($this->pdo, 'A'), SpecFixtures::BLOCKFIELD]);
        $this->loginMember('A');
        $this->open('purchase_confirm.php');
        $this->press('購入を確定する');
        $this->open('mypage.php');
        self::assertContains('ブロックフィールド開拓記', $this->libraryNames(), '購入した商品が追加される');
        self::assertStringContainsString('購入したゲーム（' . count($this->libraryNames()) . '件）', $this->body(), '件数表示が一覧数と一致');
    }

    public function test_U11_009(): void
    {
        $this->loginMember('A');
        $this->open('mypage.php');
        self::assertStringContainsString('購入したゲームはまだありません', $this->body());
        self::assertTrue($this->web->exists('.library-empty a[href="search.php"]'), '「ゲームを探す」');
    }

    public function test_U11_010(): void
    {
        $this->loginMember('B');
        $this->open('mypage.php');
        self::assertFalse($this->web->exists('.message'), '通常時は表示されない');
        $this->open('account_edit.php');
        $this->saveAccount(['current_password' => SpecFixtures::PASSWORD]);
        self::assertSame('mypage.php', $this->path());
        self::assertStringContainsString('会員情報を変更しました', $this->web->find('.message')->text());
        $this->open('password_change.php');
        $this->changePassword(SpecFixtures::PASSWORD, 'NewPassw0rd2');
        self::assertSame('mypage.php', $this->path());
        self::assertStringContainsString('パスワードを変更しました', $this->web->find('.message')->text());
        $this->open('mypage.php');
        self::assertFalse($this->web->exists('.message'), '再表示では出ない');
    }

    public function test_U11_011(): void
    {
        // 会員A の注文を作る
        $memberA = SpecFixtures::memberId($this->pdo, 'A');
        $this->pdo->prepare('INSERT INTO orders (order_no, member_id, order_date) VALUES (?, ?, ?)')->execute(['R261101000001', $memberA, '2026-11-01 10:00:00']);
        $orderId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO order_details (order_id, product_id, member_id, product_name, price) VALUES (?, ?, ?, ?, ?)')
            ->execute([$orderId, SpecFixtures::BAYLINE, $memberA, '湾岸シグナル', 3960]);

        $this->loginMember('B');
        $this->open('purchase_complete.php?no=R261101000001');
        self::assertStringNotContainsString('R261101000001', $this->body(), '他会員の注文は表示されない');
        $this->open('mypage.php?id=' . SpecFixtures::BAYLINE);
        self::assertStringNotContainsString('湾岸シグナル', $this->detail(), '他会員の購入はマイページに出ない');
        $saved = (string) getenv('HOME') . self::DOWNLOADS . 'g11.zip';
        $this->open('download.php?id=' . SpecFixtures::BAYLINE);
        usleep(1_500_000);
        self::assertFileDoesNotExist($saved, 'ダウンロードできない');
        self::assertStringContainsString('この商品は見つかりません', $this->body());
    }

    public function test_U11_012(): void
    {
        $this->open('mypage.php');
        self::assertSame('login.php', $this->path(), 'ログインが要求される');
        $this->loginMember('B');
        $this->press('ログアウト');
        $saved = (string) getenv('HOME') . self::DOWNLOADS . 'g05.zip';
        $this->open('download.php?id=' . SpecFixtures::BLOCKFIELD);
        usleep(1_000_000);
        self::assertSame('login.php', $this->path(), 'ログアウト後のダウンロード URL はログイン要求');
        self::assertFileDoesNotExist($saved, 'ダウンロードもできない');
    }

    public function test_U11_013(): void
    {
        $this->loginMember('B');
        foreach (['会員情報の変更' => 'account_edit.php', 'パスワードの変更' => 'password_change.php', '退会' => 'withdraw.php'] as $label => $path) {
            $this->open('mypage.php');
            $this->clickLink($label);
            self::assertSame($path, $this->path(), "{$label}→{$path}");
        }
    }

    public function test_U11_014(): void
    {
        // 会員B に 50 件の購入履歴を作る（商品を 50 件追加。うち 1 件は 50 文字の名称）
        $memberB = SpecFixtures::memberId($this->pdo, 'B');
        $longName = str_repeat('長', 50);
        for ($i = 1; $i <= 50; $i++) {
            $this->pdo->exec("INSERT INTO products (name, title_en, price, description, genre, capacity, age_rating, developer, release_date, image, screenshot1, screenshot2, screenshot3,
                min_players, max_players, play_style, crossplay_flag, os_windows, os_mac, play_time, recommend_order, file_path, public_flag, created_at)
                SELECT " . $this->pdo->quote($i === 1 ? $longName : "追加ゲーム{$i}") . ", title_en, price, description, genre, capacity, age_rating, developer, release_date, image, screenshot1, screenshot2, screenshot3,
                min_players, max_players, play_style, crossplay_flag, os_windows, os_mac, play_time, recommend_order + 100, file_path, public_flag, created_at FROM products WHERE product_id = 5");
            $productId = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO orders (order_no, member_id, order_date) VALUES (?, ?, ?)')->execute([sprintf('R261102%06d', $i), $memberB, sprintf('2026-11-02 10:%02d:00', $i)]);
            $orderId = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO order_details (order_id, product_id, member_id, product_name, price) SELECT ?, product_id, ?, name, price FROM products WHERE product_id = ?')
                ->execute([$orderId, $memberB, $productId]);
        }
        $this->loginMember('B');
        $this->open('mypage.php');
        self::assertCount(53, $this->libraryNames(), 'ページングなしで全件');
        self::assertStringContainsString('購入したゲーム（53件）', $this->body());
        self::assertFalse($this->web->exists('.pagination, a[href*="page="]'), 'ページングはない');
        self::assertContains($longName, $this->libraryNames(), '50文字の名称');
        $overflow = (array) $this->web->script(<<<'JS'
            var w = document.documentElement.clientWidth;
            return Array.from(document.querySelectorAll('.mypage-layout, .library, .library-list, .library-detail')).map(function (e) { var r = e.getBoundingClientRect(); return r.right > w + 1 ? e.className : ''; }).filter(Boolean);
            JS);
        self::assertSame([], $overflow, 'レイアウトが崩れない（画面幅からはみ出さない）');
        self::assertFalse($this->web->script('return document.documentElement.scrollWidth > document.documentElement.clientWidth;'), '横スクロールが出ない');
    }

    // ---- U12 ----

    public function test_U12_001(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $form = $this->web->find('.mypage-form')->text();
        foreach (['ニックネーム', '任意', 'メールアドレス', '必須', '電話番号', '現在のパスワード'] as $label) {
            self::assertStringContainsString($label, $form);
        }
        self::assertFalse($this->web->exists('.mypage-form [name="name"], .mypage-form [name^="birth"]'), '氏名・生年月日の入力欄は無い');
        self::assertSame('プレイヤーA', $this->field('nickname')->property('value'), '現在の登録値');
        self::assertSame(SpecFixtures::email('A'), $this->field('email')->property('value'));
        self::assertSame('090-1234-5678', $this->field('phone')->property('value'));
        self::assertSame('', $this->field('current_password')->property('value'), '現在のパスワード欄は空');
    }

    public function test_U12_002(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->saveAccount(['nickname' => '新ニック', 'current_password' => SpecFixtures::PASSWORD]);
        self::assertSame('mypage.php', $this->path());
        self::assertStringContainsString('会員情報を変更しました', $this->web->find('.message')->text());
        self::assertSame('新ニック', $this->member('A')['nickname']);
    }

    public function test_U12_003(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->saveAccount(['email' => 'test.a2@example.com', 'current_password' => SpecFixtures::PASSWORD]);
        self::assertSame('mypage.php', $this->path());
        $this->press('ログアウト');
        self::assertTrue($this->canLogin('test.a2@example.com', SpecFixtures::PASSWORD), '新メールでログインできる');
        self::assertFalse($this->canLogin(SpecFixtures::email('A'), SpecFixtures::PASSWORD), '旧メールではできない');
    }

    public function test_U12_004(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->saveAccount(['phone' => '090-9999-0000', 'current_password' => SpecFixtures::PASSWORD]);
        self::assertSame('090-9999-0000', $this->member('A')['phone']);
        $this->open('account_edit.php');
        $this->saveAccount(['phone' => '', 'current_password' => SpecFixtures::PASSWORD]);
        self::assertNull($this->member('A')['phone'], '空欄で削除');
    }

    public function test_U12_005(): void
    {
        $this->loginMember('A');
        foreach (['あ' => false, 'あい' => true, str_repeat('あ', 20) => true, str_repeat('あ', 21) => false] as $nickname => $ok) {
            $this->open('account_edit.php');
            $this->saveAccount(['nickname' => (string) $nickname, 'current_password' => SpecFixtures::PASSWORD]);
            if ($ok) {
                self::assertSame('mypage.php', $this->path(), mb_strlen((string) $nickname) . '文字は保存できる');
                self::assertSame((string) $nickname, $this->member('A')['nickname']);
                continue;
            }
            self::assertSame('account_edit.php', $this->path());
            self::assertStringContainsString('2〜20文字で入力してください', implode(' ', $this->errors()), mb_strlen((string) $nickname) . '文字はエラー');
        }
    }

    public function test_U12_006(): void
    {
        $this->loginMember('A');
        foreach (['', 'abc@', SpecFixtures::email('B')] as $email) {
            $this->open('account_edit.php');
            $this->saveAccount(['email' => $email, 'current_password' => SpecFixtures::PASSWORD]);
            self::assertSame('account_edit.php', $this->path(), "「{$email}」は保存されない");
            self::assertTrue($this->errors() !== [] || $this->browserBlocks('email'), "「{$email}」はエラー");
            self::assertSame(SpecFixtures::email('A'), $this->member('A')['email']);
        }
    }

    public function test_U12_007(): void
    {
        $this->loginMember('A');
        foreach (['abc-defg-hijk', '０９０-１２３４-５６７８'] as $phone) {
            $this->open('account_edit.php');
            $this->saveAccount(['phone' => $phone, 'current_password' => SpecFixtures::PASSWORD]);
            self::assertSame('account_edit.php', $this->path());
            self::assertNotSame([], $this->errors(), "{$phone} はエラー");
            self::assertSame('090-1234-5678', $this->member('A')['phone'], '保存されない');
        }
    }

    public function test_U12_008(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->saveAccount(['nickname' => '新ニック', 'current_password' => '']);
        self::assertSame('account_edit.php', $this->path());
        self::assertNotSame([], $this->errors());
        self::assertSame('プレイヤーA', $this->member('A')['nickname']);
    }

    public function test_U12_009(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->saveAccount(['nickname' => '新ニック', 'current_password' => 'WrongPass1']);
        self::assertSame('account_edit.php', $this->path());
        self::assertNotSame([], $this->errors());
        self::assertSame('プレイヤーA', $this->member('A')['nickname'], '変更が保存されない');
    }

    public function test_U12_010(): void
    {
        $this->loginMember('A');
        for ($i = 0; $i < 5; $i++) {
            $this->open('account_edit.php');
            $this->saveAccount(['nickname' => '新ニック', 'current_password' => 'WrongPass1']);
        }
        self::assertStringContainsString('しばらくしてからもう一度お試しください', implode(' ', $this->errors()), '5回目でこの文言');
        $this->open('account_edit.php');
        $this->saveAccount(['nickname' => '新ニック', 'current_password' => SpecFixtures::PASSWORD]);
        self::assertSame('account_edit.php', $this->path(), '正しいパスワードでも変更できない');
        self::assertSame('プレイヤーA', $this->member('A')['nickname']);
        self::assertNull($this->member('A')['locked_at'], 'アカウントはロックされない');
        self::assertTrue($this->canLogin(SpecFixtures::email('A'), SpecFixtures::PASSWORD), '別のセッションではログインできる');
    }

    public function test_U12_011(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->saveAccount(['current_password' => SpecFixtures::PASSWORD]);
        self::assertSame('mypage.php', $this->path());
        self::assertStringContainsString('会員情報を変更しました', $this->body());
    }

    public function test_U12_012(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->fill('nickname', '新ニック');
        $this->clickLink('キャンセル');
        self::assertSame('mypage.php', $this->path());
        self::assertSame('プレイヤーA', $this->member('A')['nickname'], '保存されない');
    }

    public function test_U12_013(): void
    {
        $script = '<script>alert(1)</script>';
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->saveAccount(['nickname' => $script, 'current_password' => SpecFixtures::PASSWORD]);
        self::assertNull($this->web->alertText(), 'スクリプトは実行されない');
        // 25 文字で上限（20）を超えるため保存されず、入力欄に文字列のまま残る
        self::assertSame($script, $this->field('nickname')->property('value'), '文字列として扱われる');
        $short = '<b>x</b>';
        $this->saveAccount(['nickname' => $short, 'current_password' => SpecFixtures::PASSWORD]);
        $this->open('account_edit.php');
        self::assertNull($this->web->alertText());
        self::assertSame($short, $this->field('nickname')->property('value'), '保存後も文字列のまま');
    }

    public function test_U12_014(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->web->script(<<<'JS'
            var f = document.querySelector('.mypage-form');
            [['birthday', '2000-01-01'], ['birth_date', '2000-01-01'], ['birth_year', '2000'], ['birth_month', '1'], ['birth_day', '1']].forEach(function (p) {
                var i = document.createElement('input'); i.type = 'hidden'; i.name = p[0]; i.value = p[1]; f.appendChild(i);
            });
            return true;
            JS);
        $this->saveAccount(['current_password' => SpecFixtures::PASSWORD]);
        self::assertSame('2005-04-12', $this->member('A')['birth_date'], '生年月日は変更されない');
    }

    public function test_U12_015(): void
    {
        $this->loginMember('A');
        $this->open('account_edit.php');
        $this->saveAccount(['nickname' => '新ニック', 'phone' => '080-1111-2222', 'current_password' => SpecFixtures::PASSWORD]);
        $this->open('account_edit.php');
        self::assertSame('新ニック', $this->field('nickname')->property('value'));
        self::assertSame('080-1111-2222', $this->field('phone')->property('value'));
    }

    // ---- U13 ----

    public function test_U13_001(): void
    {
        $this->loginMember('A');
        $this->open('password_change.php');
        $body = $this->body();
        foreach (['現在のパスワード', '新しいパスワード', '新しいパスワード（確認）', '必須', 'ほかのサービスとは異なるパスワード',
            '半角英字・数字をそれぞれ含む8文字以上で入力してください。'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        foreach (['current_password', 'new_password', 'new_password_confirm'] as $name) {
            self::assertTrue($this->hasVisibilityToggle($name), "{$name} に表示切替アイコン");
        }
    }

    public function test_U13_002(): void
    {
        $this->loginMember('A');
        $this->open('password_change.php');
        $names = ['current_password', 'new_password', 'new_password_confirm'];
        foreach ($names as $name) {
            $this->fill($name, 'Passw0rd1');
        }
        $type = fn (string $name): ?string => $this->field($name)->attribute('type');
        foreach ($names as $name) {
            $button = $this->web->find('[name="' . $name . '"] + .password-toggle');
            $button->click();
            self::assertSame('text', $type($name), "{$name}：押すと表示");
            self::assertSame('true', $button->attribute('aria-pressed'));
            foreach (array_diff($names, [$name]) as $other) {
                self::assertSame('password', $type($other), "{$name} を押しても {$other} は隠れたまま（欄ごと）");
            }
            $button->click();
            self::assertSame('password', $type($name), "{$name}：もう一度押すと非表示");
            self::assertSame('false', $button->attribute('aria-pressed'));
        }
    }

    public function test_U13_003(): void
    {
        $this->loginMember('A');
        $this->open('password_change.php');
        $this->changePassword(SpecFixtures::PASSWORD, 'NewPassw0rd2');
        self::assertSame('mypage.php', $this->path());
        self::assertStringContainsString('パスワードを変更しました', $this->web->find('.message')->text());
        self::assertTrue($this->canLogin(SpecFixtures::email('A'), 'NewPassw0rd2'), '新PWでログインできる');
        self::assertFalse($this->canLogin(SpecFixtures::email('A'), SpecFixtures::PASSWORD), '旧PWではできない');
    }

    public function test_U13_004(): void
    {
        $this->loginMember('A');
        $before = $this->member('A')['password'];
        foreach ([['', 'NewPassw0rd2', 'NewPassw0rd2'], [SpecFixtures::PASSWORD, '', 'NewPassw0rd2'], [SpecFixtures::PASSWORD, 'NewPassw0rd2', '']] as [$cur, $new, $conf]) {
            $this->open('password_change.php');
            $this->changePassword($cur, $new, $conf);
            self::assertSame('password_change.php', $this->path());
            self::assertNotSame([], $this->errors());
        }
        self::assertSame($before, $this->member('A')['password'], '変更されない');
    }

    public function test_U13_005(): void
    {
        $this->loginMember('A');
        $before = $this->member('A')['password'];
        $this->open('password_change.php');
        $this->changePassword('WrongPass1', 'NewPassw0rd2');
        self::assertSame('password_change.php', $this->path());
        self::assertNotSame([], $this->errors());
        self::assertSame($before, $this->member('A')['password']);
    }

    public function test_U13_006(): void
    {
        $this->loginMember('A');
        $this->open('password_change.php');
        $this->changePassword(SpecFixtures::PASSWORD, 'Pass0rd');
        self::assertSame('password_change.php', $this->path(), '7文字はエラー');
        self::assertNotSame([], $this->errors());
        $this->changePassword(SpecFixtures::PASSWORD, 'Passw0rd');
        self::assertSame('mypage.php', $this->path(), '8文字は変更できる');
    }

    public function test_U13_007(): void
    {
        $this->loginMember('A');
        foreach (['Password', '12345678', 'Ｐａｓｓｗ０ｒｄ１'] as $new) {
            $this->open('password_change.php');
            $this->changePassword(SpecFixtures::PASSWORD, $new);
            self::assertSame('password_change.php', $this->path(), "{$new} はエラー");
            self::assertNotSame([], $this->errors());
        }
    }

    public function test_U13_008(): void
    {
        $this->loginMember('A');
        $before = $this->member('A')['password'];
        $this->open('password_change.php');
        $this->changePassword(SpecFixtures::PASSWORD, 'NewPassw0rd2', 'NewPassw0rd3');
        self::assertSame('password_change.php', $this->path());
        self::assertNotSame([], $this->errors());
        self::assertSame($before, $this->member('A')['password']);
    }

    public function test_U13_009(): void
    {
        $this->loginMember('A');
        $this->open('password_change.php');
        $this->changePassword(SpecFixtures::PASSWORD, SpecFixtures::PASSWORD);
        self::assertSame('mypage.php', $this->path(), '変更が許可される');
        self::assertStringContainsString('パスワードを変更しました', $this->body());
    }

    public function test_U13_010(): void
    {
        $this->loginMember('A');
        $before = $this->member('A')['password'];
        $this->open('password_change.php');
        $this->fill('current_password', SpecFixtures::PASSWORD);
        $this->fill('new_password', 'NewPassw0rd2');
        $this->fill('new_password_confirm', 'NewPassw0rd2');
        $this->clickLink('キャンセル');
        self::assertSame('mypage.php', $this->path());
        self::assertSame($before, $this->member('A')['password'], '保存されない');
    }
}
