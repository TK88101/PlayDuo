<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use ZipArchive;

/**
 * テスト仕様書（管理画面）COM 共通・SC シナリオ。
 * COM-007（HTTPS）は仕様書で実施不能、COM-010（操作ログ）は対象外のためメソッドを作らない。
 */
final class AdminCommonScenarioTest extends AdminSpecTestCase
{
    private const ADMIN_PAGES = ['admin/index.php', 'admin/products.php', 'admin/product_edit.php', 'admin/product_edit.php?id=5', 'admin/product_visibility.php?id=1',
        'admin/members.php', 'admin/member.php?id=1', 'admin/orders.php', 'admin/order.php?id=1'];

    private function isAdminScreen(): bool
    {
        return str_starts_with($this->path(), 'admin/') && $this->path() !== 'admin/login.php' && $this->web->exists('.admin-nav');
    }

    private function files(): array
    {
        $dir = sys_get_temp_dir() . '/playduo-spec-files';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $png = $dir . '/sc.png';
        imagepng(imagecreatetruecolor(8, 6), $png);
        $zip = $dir . '/sc.zip';
        $archive = new ZipArchive();
        $archive->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $archive->addFromString('game.bin', 'game');
        $archive->close();
        return ['image' => $png, 'screenshot1' => $png, 'screenshot2' => $png, 'screenshot3' => $png, 'game_file' => $zip];
    }

    private function registerProduct(): int
    {
        $this->open('admin/product_edit.php');
        foreach (['name' => 'シナリオ用ゲーム', 'price' => '1500', 'capacity' => '1.0', 'release_date' => '2026-11-15', 'developer' => 'ScenarioWorks',
            'description' => 'シナリオ用', 'min_players' => '2', 'max_players' => '6', 'play_time' => '20分'] as $n => $v) {
            $this->fill($n, $v);
        }
        foreach (['genre' => 'レース', 'age_rating' => 'A', 'play_style' => '対戦'] as $n => $v) {
            $this->select($n, $v);
        }
        $this->field('os_windows')->click();
        foreach ($this->files() as $field => $path) {
            $this->field($field)->type($path);
        }
        $this->press('確認画面へ');
        $this->press('登録する');
        return (int) $this->scalar('SELECT MAX(product_id) FROM products');
    }

    private function editProduct(int $id, array $values): void
    {
        $this->open('admin/product_edit.php?id=' . $id);
        foreach ($values as $name => $value) {
            if (is_bool($value)) {
                if ($this->field($name)->isSelected() !== $value) {
                    $this->field($name)->click();
                }
                continue;
            }
            $tag = (string) $this->web->script('return document.querySelector(\'[name="\' + arguments[0] + \'"]\').tagName;', [$name]);
            $tag === 'SELECT' ? $this->select($name, (string) $value) : $this->fill($name, (string) $value);
        }
        $this->press('更新する');
        $this->press('更新する');
    }

    private function buyAs(int $no, int $productId): string
    {
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember($no);
        $this->open('product.php?id=' . $productId);
        $this->press('カートに追加');
        $this->open('purchase_confirm.php');
        $this->press('購入を確定する');
        return $this->web->exists('.order-number') ? $this->web->find('.order-number')->text() : '';
    }

    // ---- COM ----

    public function test_COM_001(): void
    {
        $this->loginAdmin();
        foreach (['admin/products.php', 'admin/product_edit.php', 'admin/members.php', 'admin/member.php?id=1', 'admin/orders.php', 'admin/order.php?id=1'] as $page) {
            $this->open($page);
            $nav = $this->web->find('header')->text();
            foreach (['Play Duo', '管理画面', '商品管理', '会員管理', '注文管理', 'ログアウト'] as $label) {
                self::assertStringContainsString($label, $nav, "{$page}：{$label}");
            }
        }
        foreach (['商品管理' => 'admin/products.php', '会員管理' => 'admin/members.php', '注文管理' => 'admin/orders.php'] as $label => $path) {
            $this->open('admin/orders.php');
            $this->clickAndWait('.admin-nav a[href="' . basename($path) . '"]');
            self::assertSame($path, $this->path(), $label);
        }
        $this->press('ログアウト');
        self::assertSame('admin/login.php', $this->path(), 'ログアウト→A01');
    }

    public function test_COM_002(): void
    {
        foreach (['admin/products.php', 'admin/members.php', 'admin/orders.php', 'admin/member.php?id=1', 'admin/order.php?id=1'] as $page) {
            $this->web->resetBrowserState($this->base);
            $this->loginAdmin();
            $this->open($page);
            $this->press('ログアウト');
            self::assertSame('admin/login.php', $this->path(), "{$page}：A01 へ");
            $this->navigateBy(fn () => $this->web->back());
            $this->web->refresh();
            $this->waitForReady();
            self::assertFalse($this->isAdminScreen(), "{$page}：戻るでも管理画面が表示されない");
        }
    }

    public function test_COM_003(): void
    {
        foreach (self::ADMIN_PAGES as $page) {
            $this->open($page);
            self::assertSame('admin/login.php', $this->path(), "{$page}：A01 へ誘導");
            self::assertFalse($this->isAdminScreen());
        }
    }

    public function test_COM_004(): void
    {
        $this->loginAdminMember(1);
        foreach (self::ADMIN_PAGES as $page) {
            $this->open($page);
            self::assertSame('admin/login.php', $this->path(), "{$page}：会員ログイン中でも A01 へ");
        }
    }

    public function test_COM_005(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_visibility.php?id=1');
        $this->web->deleteAllCookies();
        $this->press('非公開にする');
        self::assertSame(1, $this->publicFlag(SpecFixtures::IRONLINE), '非公開は実行されない');
        self::assertTrue($this->path() === 'admin/login.php' || str_contains($this->body(), '不正なリクエスト'), 'A01 へ誘導（または拒否）: ' . $this->path());

        $this->loginAdmin();
        $before = (int) $this->scalar('SELECT COUNT(*) FROM products');
        $this->open('admin/product_edit.php');
        $this->fill('name', 'セッション切れ');
        $this->web->deleteAllCookies();
        $this->press('確認画面へ');
        self::assertSame($before, (int) $this->scalar('SELECT COUNT(*) FROM products'), '登録は実行されない');
        self::assertFalse($this->path() === 'admin/product_confirm.php');
    }

    public function test_COM_006(): void
    {
        $this->loginAdmin();
        // 外部ページ（別オリジン扱い）からのリクエスト：csrf_token を付けずに送る
        $status = (array) $this->web->script(<<<'JS'
            var send = function (url, data) {
                var x = new XMLHttpRequest(); x.open('POST', url, false);
                x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded'); x.send(data); return x.status;
            };
            return [
                send('product_visibility.php?id=1', ''),
                send('product_visibility.php?id=6', 'csrf_token=forged'),
                send('product_edit.php', 'name=forged&csrf_token=forged'),
            ];
            JS);
        self::assertSame([400, 400, 400], array_map('intval', $status), '非公開/公開・登録・更新は拒否');
        self::assertSame(1, $this->publicFlag(SpecFixtures::IRONLINE));
        self::assertSame(0, $this->publicFlag(SpecFixtures::ARENA));
    }

    public function test_COM_008(): void
    {
        // Safari（この Mac）で主要フロー SC-001 を通す。Chrome・Edge は別途（結果の備考参照）
        $this->test_SC_001();
    }

    public function test_COM_009(): void
    {
        $this->loginAdmin();
        foreach (['admin/no-such-page.php', 'admin/member.php?id=abc', 'admin/order.php?id=-1', 'admin/product_edit.php?id=99999'] as $page) {
            $this->open($page);
            self::assertNotSame('', trim($this->body()), "{$page}：エラー画面");
            foreach (['Fatal', 'Warning', 'PDO', 'SQLSTATE', '/Applications/', 'PHP/', 'Apache/'] as $leak) {
                self::assertStringNotContainsString($leak, $this->body(), "{$page}：{$leak}");
            }
        }
    }

    public function test_COM_011(): void
    {
        $this->pdo->prepare('INSERT INTO admins (login_id, password) VALUES (?, ?)')->execute(['admin2', password_hash('admin5678', PASSWORD_DEFAULT)]);
        $this->open('admin/login.php');
        $this->fill('login_id', 'admin2');
        $this->fill('password', 'admin5678');
        $this->press('ログイン');
        foreach (['admin/products.php', 'admin/product_edit.php', 'admin/members.php', 'admin/orders.php', 'admin/member.php?id=1', 'admin/order.php?id=1'] as $page) {
            $this->open($page);
            self::assertTrue($this->isAdminScreen(), "admin2 でも {$page} を利用できる");
        }
        $this->open('admin/product_visibility.php?id=1');
        $this->press('非公開にする');
        self::assertSame(0, $this->publicFlag(SpecFixtures::IRONLINE), 'admin2 でも公開状態を変更できる');
    }

    // ---- SC ----

    public function test_SC_001(): void
    {
        $this->loginAdmin();
        $id = $this->registerProduct();
        self::assertStringContainsString('シナリオ用ゲーム', $this->productRow('p' . $id), 'A03 に追加');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('search.php?genre[]=' . rawurlencode('レース') . '&players[]=5plus');
        self::assertStringContainsString('シナリオ用ゲーム', $this->body(), '検索できる');
        $orderNo = $this->buyAs(3, $id);
        self::assertNotSame('', $orderNo, '購入できる');
        $this->web->resetBrowserState($this->base);
        $this->loginAdmin();
        $this->open('admin/orders.php');
        self::assertStringContainsString($orderNo, $this->body(), 'A10 に反映');
        $orderId = (int) $this->scalar('SELECT order_id FROM orders WHERE order_no = ?', [$orderNo]);
        $this->open('admin/order.php?id=' . $orderId);
        self::assertStringContainsString('シナリオ用ゲーム', $this->body(), 'A11 に反映');
        self::assertStringContainsString('¥1,500', $this->body());
        $this->open('admin/member.php?id=3');
        self::assertStringContainsString($orderNo, $this->body(), 'A09 に反映');
        $this->open('admin/members.php');
        self::assertStringContainsString('1', (string) $this->web->script('return document.querySelectorAll("tbody tr")[2].cells[5].textContent;'), 'A08 の購入数');
    }

    public function test_SC_002(): void
    {
        // 購入済み会員：M0002 に g01 の購入を追加（仕様書の購入者 M0004 は退会済み）
        $this->pdo->prepare('INSERT INTO orders (order_no, member_id, order_date) VALUES (?, 2, ?)')->execute(['R261101000201', '2026-11-01 10:00:00']);
        $orderId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO order_details (order_id, product_id, member_id, product_name, price) SELECT ?, product_id, 2, name, price FROM products WHERE product_id = 1')->execute([$orderId]);
        $this->pdo->exec('INSERT INTO carts (member_id, product_id) VALUES (3, 1)');

        $this->loginAdmin();
        $this->open('admin/product_visibility.php?id=1');
        $this->press('非公開にする');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('search.php');
        self::assertStringNotContainsString('鉄骨前線', $this->body(), '非公開中は検索不可');
        $this->open('cart.php');
        self::assertStringContainsString('現在購入できません', $this->body(), 'カートは販売終了表示');
        $this->open('purchase_confirm.php');
        self::assertNotSame('purchase_complete.php', $this->path(), '購入不可');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(2);
        $this->open('mypage.php?id=1');
        self::assertTrue($this->web->exists('a[href="download.php?id=1"]'), '購入済み会員はダウンロード可');

        $this->web->resetBrowserState($this->base);
        $this->loginAdmin();
        $this->open('admin/product_visibility.php?id=1');
        $this->press('公開する');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('search.php');
        self::assertStringContainsString('鉄骨前線', $this->body(), '再公開後は検索できる');
        $this->open('purchase_confirm.php');
        $this->press('購入を確定する');
        self::assertStringContainsString('購入が完了しました', $this->body(), '再公開後は購入できる');
    }

    public function test_SC_003(): void
    {
        $old = $this->buyAs(3, SpecFixtures::BLOCKFIELD);
        $this->web->resetBrowserState($this->base);
        $this->loginAdmin();
        $this->editProduct(SpecFixtures::BLOCKFIELD, ['price' => '2980']);
        $new = $this->buyAs(2, SpecFixtures::BLOCKFIELD);
        $this->web->resetBrowserState($this->base);
        $this->loginAdmin();
        foreach ([$old => '¥2,480', $new => '¥2,980'] as $no => $price) {
            $this->open('admin/order.php?id=' . (int) $this->scalar('SELECT order_id FROM orders WHERE order_no = ?', [$no]));
            self::assertStringContainsString($price, $this->body(), "A11 {$no}");
        }
        foreach ([3 => '¥2,480', 2 => '¥2,980'] as $no => $price) {
            $this->web->resetBrowserState($this->base);
            $this->loginAdminMember($no);
            $this->open('mypage.php?id=5');
            self::assertStringContainsString($price, $this->web->find('.library-detail')->text(), "U11 M000{$no}");
        }
    }

    public function test_SC_004(): void
    {
        $this->loginAdmin();
        $this->editProduct(SpecFixtures::NEONSIGHT, ['age_rating' => 'B']);
        $this->editProduct(SpecFixtures::NEONSIGHT, ['age_rating' => 'C']);
        $this->pdo->exec("UPDATE members SET birth_date = '2013-05-01' WHERE member_id = 3");   // 13 歳
        $this->pdo->exec('INSERT INTO carts (member_id, product_id) VALUES (3, 2)');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('purchase_confirm.php');
        self::assertSame('purchase_error.php', $this->path(), 'U09');
        self::assertStringContainsString('年齢制限', $this->body(), '変更後の区分で購入できない商品として案内');
    }

    public function test_SC_005(): void
    {
        $orderNo = $this->buyAs(5, SpecFixtures::BLOCKFIELD);
        $this->open('withdraw.php');
        $this->fill('current_password', SpecFixtures::PASSWORD);
        $this->field('agree')->click();
        $this->press('退会する');
        $this->web->resetBrowserState($this->base);
        $this->loginAdmin();
        $this->open('admin/members.php');
        self::assertSame('退会済み', (string) $this->web->script('return document.querySelectorAll("tbody tr")[4].cells[6].textContent.trim();'), 'A08 退会済み');
        $this->open('admin/member.php?id=5');
        self::assertStringContainsString($orderNo, $this->body(), 'A09 で登録情報・購入履歴を参照できる');
        $this->open('admin/orders.php');
        self::assertStringContainsString($orderNo, $this->body(), 'A10');
        $this->open('admin/order.php?id=' . (int) $this->scalar('SELECT order_id FROM orders WHERE order_no = ?', [$orderNo]));
        self::assertStringContainsString('ブロックフィールド開拓記', $this->body(), 'A11');
    }

    public function test_SC_006(): void
    {
        $this->loginAdmin();
        $this->open('admin/members.php');
        self::assertSame('3', preg_replace('/\D/', '', (string) $this->web->script('return document.querySelectorAll("tbody tr")[0].cells[5].textContent;')), 'A08 購入数 3');
        $this->open('admin/member.php?id=1');
        $history = (string) $this->web->script('return document.querySelector("tbody").innerText;');
        $this->open('admin/orders.php?member=M0001');
        $list = (string) $this->web->script('return document.querySelector("tbody").innerText;');
        foreach (['R261002482917' => ['¥5,780', '2026/10/02 21:15'], 'R260928160742' => ['¥2,640', '2026/09/28 15:30']] as $no => [$total, $date]) {
            self::assertStringContainsString($no, $history, "A09 {$no}");
            self::assertStringContainsString($no, $list, "A10 {$no}");
            self::assertStringContainsString($total, $list, "A10 合計 {$no}");
            self::assertStringContainsString($date, $list, "A10 日時 {$no}");
            self::assertStringContainsString(substr($date, 0, 10), $history, "A09 購入日 {$no}");
            $this->open('admin/order.php?id=' . (int) $this->scalar('SELECT order_id FROM orders WHERE order_no = ?', [$no]));
            self::assertStringContainsString($total, $this->body(), "A11 合計 {$no}");
            self::assertStringContainsString($date, $this->body(), "A11 日時 {$no}");
        }
    }

    public function test_SC_007(): void
    {
        $this->loginAdmin();
        $this->editProduct(SpecFixtures::BLOCKFIELD, ['max_players' => '4', 'os_mac' => false, 'crossplay_flag' => false]);
        $this->web->resetBrowserState($this->base);
        $this->open('search.php?players[]=5plus');
        self::assertStringNotContainsString('ブロックフィールド開拓記', $this->body(), '5人以上から外れる');
        $this->open('search.php?os[]=mac');
        self::assertStringNotContainsString('ブロックフィールド開拓記', $this->body(), 'Mac から外れる');
        $this->open('search.php?crossplay=1');
        self::assertStringNotContainsString('ブロックフィールド開拓記', $this->body(), 'クロスプレイから外れる');
        $this->open('search.php?players[]=3-4&os[]=windows');
        self::assertStringContainsString('ブロックフィールド開拓記', $this->body(), '変更後の条件では表示');
        $this->open('product.php?id=5');
        self::assertStringContainsString('1〜4人', $this->body(), '詳細表示も更新');
        self::assertStringContainsString('Windowsのみ', $this->body());
    }
}
