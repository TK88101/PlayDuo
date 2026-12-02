<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

/**
 * テスト仕様書（管理画面）A08 会員管理・A09 会員詳細・A10 注文管理・A11 注文詳細。
 */
final class A08A11AdminMemberOrderTest extends AdminSpecTestCase
{
    private const LEAKS = ['SQL', 'PDO', 'Fatal', 'Warning', 'SQLSTATE'];

    /** @return list<list<string>> 一覧の行（各セルの文字） */
    private function rows(): array
    {
        return array_map(static fn ($r) => array_map('strval', (array) $r), (array) $this->web->script(
            'return Array.from(document.querySelectorAll(".admin-card tbody tr")).map(function (r) { return Array.from(r.cells).map(function (c) { return c.textContent.trim(); }); });',
        ));
    }

    /** @return list<string> 一覧の 1 列目 */
    private function firstColumn(): array
    {
        return array_map(static fn (array $r) => $r[0], $this->rows());
    }

    private function searchMembers(string $keyword): void
    {
        $this->open('admin/members.php');
        $this->fill('keyword', $keyword);
        $this->press('検索');
    }

    private function searchOrders(array $criteria): void
    {
        $this->open('admin/orders.php');
        foreach ($criteria as $name => $value) {
            $this->fill($name, $value);
        }
        $this->press('検索');
    }

    private function orderId(string $no): int
    {
        return (int) $this->scalar('SELECT order_id FROM orders WHERE order_no = ?', [$no]);
    }

    private function detailRows(): array
    {
        return (array) $this->web->script('var d = {}; document.querySelectorAll("dl dt").forEach(function (dt) { d[dt.textContent.trim()] = dt.nextElementSibling.textContent.trim(); }); return d;');
    }

    private function assertNoLeak(): void
    {
        foreach (self::LEAKS as $leak) {
            self::assertStringNotContainsString($leak, $this->body());
        }
    }

    /** 会員サイトで購入する（管理画面仕様書の会員番号） */
    private function purchaseAs(int $no, int ...$productIds): string
    {
        foreach ($productIds as $productId) {
            $this->pdo->prepare('INSERT INTO carts (member_id, product_id) VALUES (?, ?)')->execute([$no, $productId]);
        }
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember($no);
        $this->open('purchase_confirm.php');
        $this->press('購入を確定する');
        $orderNo = $this->web->find('.order-number')->text();
        $this->web->resetBrowserState($this->base);
        $this->loginAdmin();
        return $orderNo;
    }

    /** @return list<int> 商品 5 を複製して作った商品 ID（注文明細は実在の商品を指す必要がある） */
    private function cloneProducts(int $count): array
    {
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $this->pdo->exec("INSERT INTO products (name, title_en, price, description, genre, capacity, age_rating, developer, release_date, image, screenshot1, screenshot2, screenshot3,
                min_players, max_players, play_style, crossplay_flag, os_windows, os_mac, play_time, recommend_order, file_path, public_flag, created_at)
                SELECT CONCAT('複製商品', {$i}), title_en, price, description, genre, capacity, age_rating, developer, release_date, image, screenshot1, screenshot2, screenshot3,
                min_players, max_players, play_style, crossplay_flag, os_windows, os_mac, play_time, recommend_order, file_path, public_flag, created_at FROM products WHERE product_id = 5");
            $ids[] = (int) $this->pdo->lastInsertId();
        }
        return $ids;
    }

    // ---- A08 ----

    public function test_A08_001(): void
    {
        $this->loginAdmin();
        $this->open('admin/members.php');
        self::assertSame('氏名・メールアドレスで検索', $this->field('keyword')->attribute('placeholder'));
        self::assertStringContainsString('検索', $this->body());
        $head = (string) $this->web->script('return document.querySelector("thead").textContent;');
        foreach (['会員ID', '氏名', 'メールアドレス', '生年月日', '登録日', '購入数', '状態', '操作'] as $col) {
            self::assertStringContainsString($col, $head);
        }
        self::assertSame(['M0001', 'M0002', 'M0003', 'M0004', 'M0005'], $this->firstColumn());
    }

    public function test_A08_002(): void
    {
        $this->loginAdmin();
        $this->open('admin/members.php');
        foreach ($this->rows() as $i => $row) {
            [$name, $email, $birth, $withdrawn] = SpecFixtures::ADMIN_MEMBERS[$i];
            self::assertSame($name, $row[1]);
            self::assertSame($email, $row[2]);
            self::assertSame(str_replace('-', '/', $birth), $row[3], '生年月日 yyyy/MM/dd');
            self::assertMatchesRegularExpression('#\A\d{4}/\d{2}/\d{2}\z#', $row[4], '登録日 yyyy/MM/dd');
            self::assertSame($withdrawn ? '退会済み' : '利用中', $row[6]);
        }
    }

    public function test_A08_003(): void
    {
        $this->loginAdmin();
        $this->open('admin/members.php');
        self::assertSame(['3', '1', '0', '2', '1'], array_map(static fn (array $r) => preg_replace('/\D/', '', $r[5]), $this->rows()));
        $this->purchaseAs(3, SpecFixtures::THOUSAND);
        $this->open('admin/members.php');
        self::assertSame('1', preg_replace('/\D/', '', $this->rows()[2][5]), '購入直後に更新');
    }

    public function test_A08_004(): void
    {
        $this->loginAdmin();
        $this->searchMembers('山田');
        self::assertSame(['M0001'], $this->firstColumn());
    }

    public function test_A08_005(): void
    {
        $this->loginAdmin();
        foreach (['ken.sato' => ['M0002'], 'KEN.SATO' => ['M0002'], '@example.com' => ['M0001', 'M0002', 'M0003', 'M0004', 'M0005']] as $keyword => $expected) {
            $this->searchMembers($keyword);
            self::assertSame($expected, $this->firstColumn(), $keyword);
        }
    }

    public function test_A08_006(): void
    {
        $this->loginAdmin();
        $this->searchMembers('山田 花子');
        self::assertSame(['M0001'], $this->firstColumn(), '「山田 花子」は表示');
        foreach (['山田花子', 'ヤマダ'] as $keyword) {
            $this->searchMembers($keyword);
            self::assertSame([], $this->firstColumn(), "「{$keyword}」は表示されない");
        }
    }

    public function test_A08_007(): void
    {
        $this->loginAdmin();
        $this->searchMembers('高橋');
        self::assertSame(['M0004'], $this->firstColumn());
    }

    public function test_A08_008(): void
    {
        $this->loginAdmin();
        $this->searchMembers('zzzzzz');
        self::assertSame([], $this->firstColumn());
        self::assertStringContainsString('該当する会員はいません', $this->body(), '0件表示');
        $this->searchMembers('');
        self::assertCount(5, $this->firstColumn(), '空は全件');
    }

    public function test_A08_009(): void
    {
        $this->loginAdmin();
        foreach (['<script>alert(1)</script>', "' OR '1'='1", '%'] as $keyword) {
            $this->searchMembers($keyword);
            self::assertNull($this->web->alertText());
            $this->assertNoLeak();
            self::assertSame($keyword === '%' ? [] : [], $this->firstColumn(), "「{$keyword}」は文字列として扱われる");
        }
    }

    public function test_A08_010(): void
    {
        $this->loginAdmin();
        $this->open('admin/members.php');
        $this->clickAndWait('a[href="member.php?id=1"]');
        self::assertSame('admin/member.php?id=1', $this->path());
        self::assertSame('M0001', $this->detailRows()['会員ID'] ?? null);
        self::assertSame('山田 花子', $this->detailRows()['氏名'] ?? null);
    }

    public function test_A08_011(): void
    {
        // 会員サイトで新規登録
        $this->open('register.php');
        foreach (['name' => '新規 会員', 'email' => 'new.member@example.com', 'password' => 'Passw0rd1', 'password_confirm' => 'Passw0rd1'] as $n => $v) {
            $this->fill($n, $v);
        }
        foreach (['birth_year' => '2000', 'birth_month' => '1', 'birth_day' => '1'] as $n => $v) {
            $this->select($n, $v);
        }
        $this->press('登録する');
        $this->press('登録する');
        $this->fill('totp_code', SpecFixtures::codeFor(trim($this->web->find('#totp_secret')->text())));
        $this->press('確認する');
        $this->press('次へ');
        $this->web->resetBrowserState($this->base);
        $this->loginAdmin();
        $this->open('admin/members.php');
        $row = $this->rows()[5] ?? [];
        self::assertSame(['M0006', '新規 会員'], array_slice($row, 0, 2), '新しい行が追加');
        self::assertSame(date('Y/m/d'), $row[4] ?? '', '登録日＝登録した日');
        self::assertSame('0', preg_replace('/\D/', '', $row[5] ?? ''), '購入数 0');
        self::assertSame('利用中', $row[6] ?? '');
        // 退会
        $this->web->resetBrowserState($this->base);
        $this->open('login.php');
        $this->fill('email', 'new.member@example.com');
        $this->fill('password', 'Passw0rd1');
        $this->press('ログイン');
        $this->open('withdraw.php');
        $this->fill('current_password', 'Passw0rd1');
        $this->field('agree')->click();
        $this->press('退会する');
        $this->web->resetBrowserState($this->base);
        $this->loginAdmin();
        $this->open('admin/members.php');
        self::assertSame('退会済み', $this->rows()[5][6] ?? '', '退会後は退会済み');
    }

    public function test_A08_012(): void
    {
        $this->loginAdmin();
        $this->open('admin/members.php');
        $source = $this->web->source();
        self::assertStringNotContainsString('$2y$', $source, 'パスワード（ハッシュ）が無い');
        self::assertStringNotContainsString('totp', strtolower($source), '認証アプリの秘密鍵が無い');
        self::assertStringNotContainsString(SpecFixtures::MEMBERS['A'][3], $source);
    }

    public function test_A08_013(): void
    {
        $this->loginAdmin();
        $this->open('admin/members.php');
        self::assertFalse($this->web->exists('.admin-card form, .admin-card button, a[href*="edit"], a[href*="delete"]'), '編集・削除操作はない');
        $ids = $this->firstColumn();
        $sorted = $ids;
        sort($sorted);
        self::assertSame($sorted, $ids, '会員IDの昇順');
    }

    // ---- A09 ----

    public function test_A09_001(): void
    {
        $this->loginAdmin();
        $this->open('admin/member.php?id=1');
        $d = $this->detailRows();
        self::assertSame('M0001', $d['会員ID']);
        self::assertSame('山田 花子', $d['氏名']);
        self::assertSame('hanako.yamada@example.com', $d['メールアドレス']);
        self::assertSame('2005/04/12（21歳）', $d['生年月日']);
        self::assertArrayHasKey('登録日', $d);
        self::assertSame('利用中', $d['状態']);
        self::assertStringContainsString('※パスワードは表示しない', $this->body());
        $rows = $this->rows();
        self::assertCount(3, $rows, '購入履歴 3 行');
        $games = array_map(static fn (array $r) => $r[2] . ' ' . $r[3], $rows);
        foreach (['ブロックフィールド開拓記 ¥2,480', 'ネオンサイト ¥3,300', '双月決闘 ¥2,640'] as $g) {
            self::assertContains($g, $games);
        }
        self::assertStringContainsString('一覧へ戻る', $this->body());
    }

    public function test_A09_002(): void
    {
        $this->loginAdmin();
        $this->open('admin/member.php?id=1');
        $rows = $this->rows();
        self::assertSame(2, count(array_filter($rows, static fn (array $r) => $r[1] === 'R261002482917')), '同一注文は 2 行');
        self::assertSame(['R261002482917', 'R261002482917', 'R260928160742'], array_map(static fn (array $r) => $r[1], $rows), '購入日の新しい順');
        $this->open('admin/order.php?id=' . $this->orderId('R261002482917'));
        self::assertStringContainsString(str_replace('/', '/', $rows[0][0]), $this->body(), '購入日が A11 と一致');
        foreach (['¥2,480', '¥3,300'] as $price) {
            self::assertStringContainsString($price, $this->body(), '価格が A11 と一致');
        }
        $this->open('admin/orders.php');
        self::assertStringContainsString('R261002482917', $this->body(), 'A10 に同じ注文');
    }

    public function test_A09_003(): void
    {
        $today = new \DateTimeImmutable('now', new \DateTimeZone(APP_TIMEZONE));
        $this->pdo->prepare('UPDATE members SET birth_date = ? WHERE member_id = 2')->execute([$today->modify('-20 years +1 day')->format('Y-m-d')]);
        $this->pdo->prepare('UPDATE members SET birth_date = ? WHERE member_id = 3')->execute([$today->modify('-20 years')->format('Y-m-d')]);
        $this->pdo->exec("UPDATE members SET birth_date = '2004-02-29' WHERE member_id = 5");
        $this->loginAdmin();
        $this->open('admin/member.php?id=2');
        self::assertStringEndsWith('（19歳）', $this->detailRows()['生年月日'], '誕生日前日は満年齢-1');
        $this->open('admin/member.php?id=3');
        self::assertStringEndsWith('（20歳）', $this->detailRows()['生年月日'], '当日から満年齢');
        $this->open('admin/member.php?id=5');
        $expected = (int) $today->format('Y') - 2004 - ($today->format('md') < '0301' ? 1 : 0);
        self::assertStringEndsWith("（{$expected}歳）", $this->detailRows()['生年月日'], '2/29 生まれ');
    }

    public function test_A09_004(): void
    {
        $this->loginAdmin();
        $this->open('admin/member.php?id=3');
        self::assertStringContainsString('購入履歴はありません', $this->body());
        $this->assertNoLeak();
    }

    public function test_A09_005(): void
    {
        $this->loginAdmin();
        $this->open('admin/member.php?id=4');
        self::assertSame('退会済み', $this->detailRows()['状態']);
        self::assertCount(2, $this->rows(), '購入履歴が表示');
    }

    public function test_A09_006(): void
    {
        $this->pdo->exec("UPDATE products SET name = 'アリーナ・ゼロ改' WHERE product_id = 6");
        $this->loginAdmin();
        $this->open('admin/member.php?id=4');
        $games = array_map(static fn (array $r) => $r[2], $this->rows());
        self::assertContains('アリーナ・ゼロ', $games, '非公開商品も購入時点の名称で表示');
    }

    public function test_A09_007(): void
    {
        $this->loginAdmin();
        $this->open('admin/member.php?id=1');
        $source = $this->web->source();
        self::assertStringNotContainsString('$2y$', $source);
        $hash = (string) $this->scalar('SELECT password FROM members WHERE member_id = 1');
        self::assertStringNotContainsString($hash, $source);
        self::assertStringNotContainsString(SpecFixtures::PASSWORD, $source);
    }

    public function test_A09_008(): void
    {
        $this->loginAdmin();
        $orderNo = $this->purchaseAs(3, SpecFixtures::TWINMOON);
        $this->open('admin/member.php?id=3');
        self::assertSame($orderNo, $this->rows()[0][1] ?? null, '購入履歴に追加');
        $this->open('admin/members.php');
        self::assertSame('1', preg_replace('/\D/', '', $this->rows()[2][5]), 'A08 の購入数も更新');
    }

    public function test_A09_009(): void
    {
        $this->loginAdmin();
        $this->searchMembers('山田');
        $this->clickAndWait('a[href="member.php?id=1"]');
        $this->clickLink('一覧へ戻る');
        self::assertSame('admin/members.php', $this->path());
        self::assertCount(5, $this->firstColumn(), '全件（検索条件は保持しない）');
    }

    public function test_A09_010(): void
    {
        $this->loginAdmin();
        $this->open('admin/member.php?id=1');
        $this->clickLink('R261002482917');
        self::assertSame('admin/order.php?id=' . $this->orderId('R261002482917'), $this->path());
        self::assertSame('R261002482917', $this->detailRows()['注文番号'] ?? null);
    }

    public function test_A09_011(): void
    {
        $this->loginAdmin();
        $this->open('admin/member.php?id=9999');
        self::assertStringContainsString('この会員は見つかりません', $this->body());
        $this->assertNoLeak();
    }

    // ---- A10 ----

    public function test_A10_001(): void
    {
        $this->loginAdmin();
        $this->open('admin/orders.php');
        foreach (['date_from', 'date_to', 'member', 'product'] as $name) {
            self::assertTrue($this->field($name)->isDisplayed(), $name);
        }
        self::assertSame('氏名・会員ID', $this->field('member')->attribute('placeholder'));
        self::assertSame('ゲーム名', $this->field('product')->attribute('placeholder'));
        $head = (string) $this->web->script('return document.querySelector("thead").textContent;');
        foreach (['注文番号', '会員ID', '氏名', '購入日時', '商品数', '合計金額', '操作'] as $col) {
            self::assertStringContainsString($col, $head);
        }
        self::assertSame(['R261002482917', 'R261001039564', 'R260929715308', 'R260928160742', 'R260925893025'], $this->firstColumn(), '5件・新しい順');
    }

    public function test_A10_002(): void
    {
        $this->loginAdmin();
        $this->open('admin/orders.php');
        self::assertSame('', $this->field('date_from')->property('value'));
        self::assertSame('', $this->field('date_to')->property('value'));
        self::assertCount(5, $this->firstColumn());
    }

    public function test_A10_003(): void
    {
        $this->loginAdmin();
        $this->searchOrders(['date_from' => '2026-09-28', 'date_to' => '2026-09-29']);
        self::assertSame(['R260929715308', 'R260928160742'], $this->firstColumn());
    }

    public function test_A10_004(): void
    {
        $this->loginAdmin();
        foreach (['2026-09-25' => ['R260925893025'], '2026-10-02' => ['R261002482917'], '2026-09-24' => [], '2026-10-03' => []] as $day => $expected) {
            $this->searchOrders(['date_from' => $day, 'date_to' => $day]);
            self::assertSame($expected, $this->firstColumn(), $day);
        }
    }

    public function test_A10_005(): void
    {
        $this->loginAdmin();
        $this->searchOrders(['date_from' => '2026-10-31', 'date_to' => '2026-09-01']);
        self::assertTrue($this->web->exists('.form-alert'), '開始>終了はエラー');
        $this->searchOrders(['date_from' => '2026-10-01']);
        self::assertSame(['R261002482917', 'R261001039564'], $this->firstColumn(), '開始だけ');
        $this->searchOrders(['date_to' => '2026-09-28']);
        self::assertSame(['R260928160742', 'R260925893025'], $this->firstColumn(), '終了だけ');
        $this->open('admin/orders.php?date_from=2026-02-30');
        self::assertTrue($this->web->exists('.form-alert'), '不正日付はエラー');
    }

    public function test_A10_006(): void
    {
        $this->loginAdmin();
        foreach (['山田', 'M0001'] as $keyword) {
            $this->searchOrders(['member' => $keyword]);
            self::assertSame(['R261002482917', 'R260928160742'], $this->firstColumn(), $keyword);
        }
    }

    public function test_A10_007(): void
    {
        $this->loginAdmin();
        $this->searchOrders(['product' => 'ネオン']);
        self::assertSame(['R261002482917'], $this->firstColumn());
    }

    public function test_A10_008(): void
    {
        $this->loginAdmin();
        $this->searchOrders(['date_from' => '2026-09-01', 'date_to' => '2026-10-31', 'member' => '山田', 'product' => 'ブロック']);
        self::assertSame(['R261002482917'], $this->firstColumn());
    }

    public function test_A10_009(): void
    {
        $this->loginAdmin();
        $this->searchOrders(['member' => '存在しない会員']);
        self::assertSame([], $this->firstColumn());
        self::assertStringContainsString('該当する注文はありません', $this->body());
        $this->searchOrders([]);
        self::assertCount(5, $this->firstColumn());
    }

    public function test_A10_010(): void
    {
        $this->loginAdmin();
        $this->open('admin/orders.php');
        $row = array_values(array_filter($this->rows(), static fn (array $r) => $r[0] === 'R260929715308'))[0];
        self::assertSame('2', preg_replace('/\D/', '', $row[4]), '商品数 2');
        self::assertSame('¥7,260', $row[5], '合計');
        $this->open('admin/order.php?id=' . $this->orderId('R260929715308'));
        self::assertSame(['¥4,180', '¥3,080'], array_map(static fn (array $r) => $r[2], $this->rows()), '明細と一致');
    }

    public function test_A10_011(): void
    {
        $this->loginAdmin();
        $this->open('admin/orders.php');
        $dates = array_map(static fn (array $r) => $r[3], $this->rows());
        $sorted = $dates;
        rsort($sorted);
        self::assertSame($sorted, $dates, '購入日時の新しい順');
    }

    public function test_A10_012(): void
    {
        $this->loginAdmin();
        foreach (['<script>alert(1)</script>', "' OR '1'='1", '%'] as $value) {
            $this->searchOrders(['member' => $value, 'product' => $value]);
            self::assertNull($this->web->alertText());
            $this->assertNoLeak();
            self::assertSame([], $this->firstColumn(), "「{$value}」は文字列として扱われる");
        }
    }

    public function test_A10_013(): void
    {
        $this->loginAdmin();
        $this->open('admin/orders.php');
        $this->clickAndWait('a[href="order.php?id=' . $this->orderId('R261002482917') . '"]');
        self::assertSame('R261002482917', $this->detailRows()['注文番号'] ?? null);
    }

    public function test_A10_014(): void
    {
        $this->loginAdmin();
        $orderNo = $this->purchaseAs(3, SpecFixtures::BLOCKFIELD, SpecFixtures::THOUSAND);
        $this->open('admin/orders.php');
        $top = $this->rows()[0];
        self::assertSame($orderNo, $top[0], '最上位に追加');
        self::assertSame('2', preg_replace('/\D/', '', $top[4]));
        self::assertSame('¥4,680', $top[5]);
        self::assertStringStartsWith((new \DateTimeImmutable('now', new \DateTimeZone(APP_TIMEZONE)))->format('Y/m/d'), $top[3]);
    }

    public function test_A10_015(): void
    {
        $this->loginAdmin();
        $first = $this->purchaseAs(3, SpecFixtures::BLOCKFIELD);
        $second = $this->purchaseAs(3, SpecFixtures::THOUSAND);
        $this->open('admin/orders.php');
        $numbers = $this->firstColumn();
        foreach ($numbers as $no) {
            self::assertMatchesRegularExpression('/\AR\d{12}\z/', $no, '13文字');
        }
        self::assertSame(count($numbers), count(array_unique($numbers)), '重複しない');
        self::assertContains($first, $numbers, 'U10 の注文番号と一致');
        self::assertContains($second, $numbers);
        $today = (new \DateTimeImmutable('now', new \DateTimeZone(APP_TIMEZONE)))->format('ymd');
        self::assertStringStartsWith('R' . $today, $first, 'R＋注文日');
    }

    public function test_A10_016(): void
    {
        $this->pdo->exec("UPDATE products SET name = 'ブロックフィールド改' WHERE product_id = 5");
        $this->loginAdmin();
        $this->searchOrders(['product' => 'ブロックフィールド開拓記']);
        self::assertSame(['R261002482917'], $this->firstColumn(), '旧名（購入時の名称）で表示');
        $this->searchOrders(['product' => 'ブロックフィールド改']);
        self::assertSame([], $this->firstColumn(), '新名では表示されない');
    }

    public function test_A10_017(): void
    {
        $this->loginAdmin();
        $this->open('admin/orders.php');
        $row = array_values(array_filter($this->rows(), static fn (array $r) => $r[0] === 'R260929715308'))[0];
        self::assertSame('M0004', $row[1]);
        self::assertSame('高橋 蓮', $row[2]);
    }

    public function test_A10_018(): void
    {
        $productIds = $this->cloneProducts(100);
        for ($i = 1; $i <= 100; $i++) {
            $this->pdo->prepare('INSERT INTO orders (order_no, member_id, order_date) VALUES (?, 2, ?)')->execute([sprintf('R261103%06d', $i), sprintf('2026-11-03 %02d:%02d:00', intdiv($i, 60), $i % 60)]);
            $orderId = (int) $this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO order_details (order_id, product_id, member_id, product_name, price) VALUES (?, ?, 2, ?, ?)')->execute([$orderId, $productIds[$i - 1], '大量注文' . $i, 100]);
        }
        $this->loginAdmin();
        $this->open('admin/orders.php');
        self::assertCount(105, $this->firstColumn(), 'ページングなしで全件');
        self::assertFalse($this->web->exists('.pagination, a[href*="page="]'));
    }

    // ---- A11 ----

    public function test_A11_001(): void
    {
        $this->loginAdmin();
        $this->open('admin/order.php?id=' . $this->orderId('R261002482917'));
        $d = $this->detailRows();
        self::assertSame('R261002482917', $d['注文番号']);
        self::assertSame('2026/10/02 21:15', $d['購入日時']);
        self::assertSame('M0001', $d['会員ID']);
        self::assertSame('山田 花子', $d['氏名']);
        self::assertSame('2', preg_replace('/\D/', '', $d['商品数']));
        self::assertSame('¥5,780', $d['合計金額']);
        self::assertStringContainsString('購入したゲーム（ダウンロード権利あり）', $this->body());
        self::assertEqualsCanonicalizing([['g05', 'ブロックフィールド開拓記', '¥2,480'], ['g02', 'ネオンサイト', '¥3,300']], $this->rows());
        self::assertStringContainsString('一覧へ戻る', $this->body());
    }

    public function test_A11_002(): void
    {
        $this->loginAdmin();
        foreach (['R261002482917' => '¥5,780', 'R260929715308' => '¥7,260'] as $no => $total) {
            $this->open('admin/order.php?id=' . $this->orderId($no));
            $d = $this->detailRows();
            self::assertSame((string) count($this->rows()), preg_replace('/\D/', '', $d['商品数']), '商品数＝明細行数');
            $sum = array_sum(array_map(static fn (array $r) => (int) preg_replace('/\D/', '', $r[2]), $this->rows()));
            self::assertSame($total, '¥' . number_format($sum));
            self::assertSame($total, $d['合計金額']);
        }
    }

    public function test_A11_003(): void
    {
        $this->pdo->exec("UPDATE products SET name = 'ブロックフィールド改', price = 2980 WHERE product_id = 5");
        $this->loginAdmin();
        $this->open('admin/order.php?id=' . $this->orderId('R261002482917'));
        self::assertContains(['g05', 'ブロックフィールド開拓記', '¥2,480'], $this->rows(), '購入時点の名称・価格');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(1);
        $this->open('mypage.php?id=5');
        self::assertStringContainsString('¥2,480', $this->web->find('.library-detail')->text(), 'U11 の購入時の価格と一致');
    }

    public function test_A11_004(): void
    {
        $this->loginAdmin();
        $orderId = $this->orderId('R261002482917');
        $this->open('admin/order.php?id=' . $orderId);
        $d = $this->detailRows();
        $this->open('admin/orders.php');
        $row = array_values(array_filter($this->rows(), static fn (array $r) => $r[0] === 'R261002482917'))[0];
        self::assertSame($d['購入日時'], $row[3], 'A10 と購入日時が一致');
        $this->open('admin/member.php?id=1');
        self::assertStringStartsWith($this->rows()[0][0], $d['購入日時'], 'A09 と購入日が一致');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(1);
        $this->open('purchase_complete.php?no=R261002482917');
        self::assertStringContainsString($d['購入日時'], $this->body(), 'U10 と一致');
        $this->open('mypage.php?id=5');
        self::assertStringContainsString('R261002482917', $this->body(), 'U11 と一致');
        self::assertStringContainsString('¥2,480', $this->body());
    }

    public function test_A11_005(): void
    {
        $this->loginAdmin();
        $this->open('admin/order.php?id=' . $this->orderId('R260929715308'));
        self::assertSame('M0004', $this->detailRows()['会員ID'] ?? null, '退会済み会員の注文が表示');
        self::assertContains('アリーナ・ゼロ', array_map(static fn (array $r) => $r[1], $this->rows()), '非公開商品を含む注文が表示');
    }

    public function test_A11_006(): void
    {
        $this->loginAdmin();
        $this->searchOrders(['member' => 'M0001']);
        $this->clickAndWait('a[href^="order.php?id="]');
        $this->clickLink('一覧へ戻る');
        self::assertSame('admin/orders.php', $this->path());
        self::assertCount(5, $this->firstColumn(), '全件（検索条件は保持しない）');
    }

    public function test_A11_007(): void
    {
        $this->loginAdmin();
        $this->open('admin/order.php?id=999999');
        self::assertMatchesRegularExpression('/見つかりません/u', $this->body());
        $this->assertNoLeak();
        $this->open('admin/order.php?no=R999999999999');
        self::assertMatchesRegularExpression('/見つかりません/u', $this->body());
        $this->assertNoLeak();
    }

    public function test_A11_008(): void
    {
        // 10 点以上の注文（同じ会員に商品を 12 件追加して 1 注文にする）
        $this->pdo->prepare('INSERT INTO orders (order_no, member_id, order_date) VALUES (?, 3, ?)')->execute(['R261104000001', '2026-11-04 10:00:00']);
        $orderId = (int) $this->pdo->lastInsertId();
        $productIds = $this->cloneProducts(12);
        for ($i = 1; $i <= 12; $i++) {
            $this->pdo->prepare('INSERT INTO order_details (order_id, product_id, member_id, product_name, price) VALUES (?, ?, 3, ?, ?)')->execute([$orderId, $productIds[$i - 1], str_repeat('長い名前', 10) . $i, 1000 + $i]);
        }
        $this->loginAdmin();
        $this->open('admin/order.php?id=' . $orderId);
        self::assertCount(12, $this->rows());
        self::assertFalse($this->web->exists('main form, main button, a[href*="edit"], a[href*="cancel"], a[href*="delete"]'), '編集・取消の操作はない');
        self::assertFalse($this->web->script('return document.documentElement.scrollWidth > document.documentElement.clientWidth;'), 'レイアウトが崩れない');
    }
}
