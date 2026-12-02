<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use ZipArchive;

/**
 * テスト仕様書（管理画面）A06 商品登録・A06-a 商品編集・A07 登録内容の確認。
 * アップロードするファイルは一時フォルダに作り、input[type=file] に絶対パスを渡して選ぶ（Finder は使わない）。
 */
final class A06A07AdminProductEditTest extends AdminSpecTestCase
{
    private const FILES_DIR = '/playduo-spec-files';
    private const NEW_PRODUCT = [
        'name' => 'テスト協力ゲーム', 'title_en' => 'TEST COOP GAME', 'genre' => 'クラフト', 'price' => '1980', 'capacity' => '2.5',
        'release_date' => '2026-11-01', 'developer' => 'TestWorks', 'age_rating' => 'A', 'description' => 'テスト用の説明文です。',
        'min_players' => '1', 'max_players' => '4', 'play_style' => '協力', 'play_time' => '30分〜',
        'os_windows' => true, 'os_mac' => true, 'crossplay_flag' => true,
    ];
    private const IMAGE_FIELDS = ['image' => 'cover.png', 'screenshot1' => 'ss1.png', 'screenshot2' => 'ss2.jpg', 'screenshot3' => 'ss3.png'];

    private static function dir(): string
    {
        return sys_get_temp_dir() . self::FILES_DIR;
    }

    private static function file(string $name): string
    {
        $path = self::dir() . '/' . $name;
        if (is_file($path)) {
            return $path;
        }
        if (!is_dir(self::dir())) {
            mkdir(self::dir(), 0777, true);
        }
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $image = imagecreatetruecolor(8, 6);
        match (true) {
            $name === 'fake.png' => file_put_contents($path, 'this is text'),
            $name === 'big.png' => file_put_contents($path, self::pngBytes($image) . str_repeat("\0", 21 * 1024 * 1024)),
            $ext === 'png' => imagepng($image, $path),
            $ext === 'jpg' => imagejpeg($image, $path),
            $ext === 'gif' => imagegif($image, $path),
            $ext === 'bmp' => imagebmp($image, $path),
            $name === 'game.zip', $name === 'game_new.zip' => self::zip($path, 1024),
            $name === 'large.zip' => self::zip($path, 26 * 1024 * 1024),
            $name === 'big-ok.zip' => self::zip($path, 24 * 1024 * 1024),
            $name === 'fake.zip' => file_put_contents($path, 'not a zip'),
            default => file_put_contents($path, 'dummy ' . $name),
        };
        return $path;
    }

    private static function pngBytes(\GdImage $image): string
    {
        ob_start();
        imagepng($image);
        return (string) ob_get_clean();
    }

    private static function zip(string $path, int $bytes): void
    {
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('game.bin', random_bytes($bytes));
        $zip->setCompressionName('game.bin', ZipArchive::CM_STORE);
        $zip->close();
    }

    /** A06 に入力する（$values の true/false はチェックボックス、null は空のまま） */
    private function fillProduct(array $values = [], array $files = []): void
    {
        foreach ([...self::NEW_PRODUCT, ...$values] as $name => $value) {
            if (is_bool($value)) {
                $box = $this->field($name);
                if ($box->isSelected() !== $value) {
                    $box->click();
                }
                continue;
            }
            $tag = (string) $this->web->script('return document.querySelector(\'[name="\' + arguments[0] + \'"]\').tagName;', [$name]);
            $tag === 'SELECT' ? $this->select($name, (string) $value) : $this->fill($name, (string) $value);
        }
        $defaults = [...self::IMAGE_FIELDS, 'game_file' => 'game.zip'];
        foreach ([...$defaults, ...$files] as $field => $file) {
            if ($file !== null) {
                $this->chooseFile($field, $file);
            }
        }
    }

    /** @var list<string> Safari のファイル選択（accept 属性）で選べなかったファイル */
    private array $refusedByPicker = [];

    /**
     * ファイルを選ぶ。accept 属性に合わないファイルは Safari が選ばせない（ファイル選択の段階で防がれる）。
     * その場合は記録したうえで accept を外して選び直し、サーバー側のチェックも確かめる。
     */
    private function chooseFile(string $field, string $file): void
    {
        try {
            $this->field($field)->type(self::file($file));
        } catch (\PlayDuo\Tests\Support\WebDriverError $e) {
            if ($e->errorCode !== 'invalid argument') {
                throw $e;
            }
            $this->refusedByPicker[] = $file;
            $this->web->script('document.querySelector(\'[name="\' + arguments[0] + \'"]\').removeAttribute("accept"); return true;', [$field]);
            $this->field($field)->type(self::file($file));
        }
    }

    private function submitNew(array $values = [], array $files = []): void
    {
        $this->open('admin/product_edit.php');
        $this->fillProduct($values, $files);
        $this->press('確認画面へ');
    }

    private function assertRejected(string $what): void
    {
        self::assertSame('admin/product_edit.php', strtok($this->path(), '?'), "{$what}：A07 へ進まない");
        self::assertTrue($this->errors() !== [] || $this->web->exists('.form-alert')
            || (bool) $this->web->script('return !document.querySelector("form.admin-form").checkValidity();'), "{$what}：エラー表示");
    }

    private function assertAccepted(string $what): void
    {
        self::assertSame('admin/product_confirm.php', $this->path(), "{$what}：A07 へ進む: " . implode(' / ', $this->errors()));
    }

    private function productCount(): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM products');
    }

    private function registerNew(array $values = []): int
    {
        $this->submitNew($values);
        $this->assertAccepted('登録');
        $this->press('登録する');
        return (int) $this->scalar('SELECT MAX(product_id) FROM products');
    }

    // ---- A06 ----

    public function test_A06_001(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_edit.php');
        foreach (['name', 'title_en', 'genre', 'price', 'capacity', 'release_date', 'developer', 'age_rating', 'description', 'game_file',
            'min_players', 'max_players', 'play_style', 'play_time', 'os_windows', 'os_mac', 'crossplay_flag', 'image', 'screenshot1', 'screenshot2', 'screenshot3'] as $name) {
            self::assertTrue($this->web->exists('[name="' . $name . '"]'), "{$name} がある");
        }
        foreach (['name', 'title_en', 'price', 'capacity', 'release_date', 'developer', 'description', 'min_players', 'max_players', 'play_time'] as $name) {
            self::assertSame('', $this->field($name)->property('value'), "{$name} は空");
        }
        $body = $this->body();
        foreach (['英語名（任意）', '価格（円）', '容量（GB）', '年齢区分', '配布ファイル', 'マルチプレイ情報', 'カバー画像', 'スクリーンショット', '状態',
            'ZIP', 'PNG', '非公開', 'キャンセル', '確認画面へ'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        self::assertMatchesRegularExpression('/購入.*ダウンロード|ダウンロード.*購入/su', $body, 'ZIP は購入会員のみダウンロードの注意書き');
    }

    public function test_A06_002(): void
    {
        $this->loginAdmin();
        $this->submitNew();
        $this->assertAccepted('全項目入力');
    }

    public function test_A06_003(): void
    {
        $this->loginAdmin();
        $this->submitNew(['title_en' => '']);
        $this->assertAccepted('英語名なし');
    }

    public function test_A06_004(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_edit.php');
        $this->press('確認画面へ');
        $this->assertRejected('全て空');
        self::assertTrue($this->web->exists('.form-alert'), 'メッセージ表示欄にエラー');
    }

    public function test_A06_005(): void
    {
        $this->loginAdmin();
        $cases = [
            'name' => [['name' => ''], []], 'genre' => [['genre' => ''], []], 'price' => [['price' => ''], []],
            'capacity' => [['capacity' => ''], []], 'release_date' => [['release_date' => ''], []], 'developer' => [['developer' => ''], []],
            'age_rating' => [['age_rating' => ''], []], 'min_players' => [['min_players' => '', 'max_players' => ''], []],
            'play_style' => [['play_style' => ''], []], 'os' => [['os_windows' => false, 'os_mac' => false, 'crossplay_flag' => false], []],
            'image' => [[], ['image' => null]], 'game_file' => [[], ['game_file' => null]],
        ];
        foreach ($cases as $field => [$values, $files]) {
            $this->submitNew($values, $files);
            $this->assertRejected("{$field} を空");
            $anchor = $field === 'os' ? 'os_windows' : $field;
            self::assertTrue(
                $this->fieldError($anchor) !== null || str_contains($this->web->find('.form-alert')->text(), '') && $this->errors() !== [],
                "{$field} に対応するエラー",
            );
        }
    }

    public function test_A06_006(): void
    {
        $this->loginAdmin();
        $this->submitNew(['name' => '   ']);
        $this->assertRejected('空白のみ');
        $this->submitNew(['name' => str_repeat('あ', 101)]);
        $this->assertRejected('101文字');
        $this->submitNew(['name' => '鉄骨前線']);
        $this->assertAccepted('既存と同名');
    }

    public function test_A06_007(): void
    {
        $this->loginAdmin();
        foreach (['0', '1'] as $ok) {
            $this->submitNew(['price' => $ok]);
            $this->assertAccepted("価格 {$ok}");
        }
        foreach (['-1', '1980.5', '１９８０', 'abc', '10000000'] as $bad) {
            $this->submitNew(['price' => $bad]);
            $this->assertRejected("価格 {$bad}");
        }
    }

    public function test_A06_008(): void
    {
        $this->loginAdmin();
        foreach (['0.1', '3.2'] as $ok) {
            $this->submitNew(['capacity' => $ok]);
            $this->assertAccepted("容量 {$ok}");
        }
        foreach (['0', '-1', 'abc', '３．２'] as $bad) {
            $this->submitNew(['capacity' => $bad]);
            $this->assertRejected("容量 {$bad}");
        }
    }

    public function test_A06_009(): void
    {
        $this->loginAdmin();
        foreach (['2026-11-01', date('Y-m-d', strtotime('+1 year'))] as $ok) {
            $this->submitNew(['release_date' => $ok]);
            $this->assertAccepted("発売日 {$ok}");
        }
        foreach (['2026-02-30', '2026-13-01', 'abc'] as $bad) {
            $this->submitNew(['release_date' => $bad]);
            $this->assertRejected("発売日 {$bad}");
        }
    }

    public function test_A06_010(): void
    {
        $this->loginAdmin();
        foreach ([['1', '8'], ['2', '2'], ['1', '41']] as [$min, $max]) {
            $this->submitNew(['min_players' => $min, 'max_players' => $max]);
            $this->assertAccepted("人数 {$min}/{$max}");
            if ($min === $max) {
                self::assertStringContainsString('2人', $this->body(), '最小=最大は「2人」');
                self::assertStringNotContainsString('2〜2人', $this->body());
            }
        }
        foreach ([['5', '2'], ['0', '8'], ['-1', '8'], ['1.5', '8'], ['abc', '8']] as [$min, $max]) {
            $this->submitNew(['min_players' => $min, 'max_players' => $max]);
            $this->assertRejected("人数 {$min}/{$max}");
        }
    }

    public function test_A06_011(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_edit.php');
        $options = array_values(array_filter((array) $this->web->script('return Array.from(document.querySelectorAll("[name=play_style] option")).map(function (o) { return o.value; });')));
        self::assertSame(['協力', '対戦'], $options, '選択肢は協力・対戦');
        $this->submitNew(['play_style' => '']);
        $this->assertRejected('遊び方 未選択');
    }

    public function test_A06_012(): void
    {
        $this->loginAdmin();
        foreach ([[true, false], [false, true], [true, true]] as [$win, $mac]) {
            $this->submitNew(['os_windows' => $win, 'os_mac' => $mac, 'crossplay_flag' => false]);
            $this->assertAccepted('OS ' . ($win ? 'W' : '') . ($mac ? 'M' : ''));
        }
        $this->submitNew(['os_windows' => false, 'os_mac' => false, 'crossplay_flag' => false]);
        $this->assertRejected('OS 未選択');
    }

    public function test_A06_013(): void
    {
        $this->loginAdmin();
        $before = $this->productCount();
        $this->submitNew(['os_windows' => true, 'os_mac' => false, 'crossplay_flag' => true]);
        $this->assertRejected('Windows のみ＋クロスプレイ有');
        self::assertSame($before, $this->productCount(), '登録されない');
    }

    public function test_A06_014(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_edit.php');
        $values = fn (string $name): array => array_values(array_filter((array) $this->web->script(
            'return Array.from(document.querySelectorAll("[name=" + arguments[0] + "] option")).map(function (o) { return o.value; });', [$name])));
        self::assertSame(['A', 'B', 'C', 'D', 'Z'], $values('age_rating'));
        $genres = $values('genre');
        self::assertEqualsCanonicalizing(['FPS', 'MMO', 'クラフト', '対戦(PVP)', 'レース'], $genres);
        $this->open('search.php');
        $u02 = (array) $this->web->script('return Array.from(document.querySelectorAll("[name=\'genre[]\']")).map(function (i) { return i.value; });');
        self::assertEqualsCanonicalizing($genres, $u02, 'U02 の絞り込みと一致');
    }

    public function test_A06_015(): void
    {
        $this->loginAdmin();
        foreach (['30分〜', 'abc', str_repeat('分', 20)] as $ok) {
            $this->submitNew(['play_time' => $ok]);
            $this->assertAccepted("プレイ時間 {$ok}");
        }
        foreach (['', str_repeat('分', 21)] as $bad) {
            $this->submitNew(['play_time' => $bad]);
            $this->assertRejected('プレイ時間 ' . mb_strlen($bad) . '文字');
        }
        $this->submitNew(['description' => str_repeat('説', 2000)]);
        $this->assertAccepted('説明文 2000文字');
        foreach (['', str_repeat('説', 2001)] as $bad) {
            $this->submitNew(['description' => $bad]);
            $this->assertRejected('説明文 ' . mb_strlen($bad) . '文字');
        }
    }

    public function test_A06_016(): void
    {
        $this->loginAdmin();
        foreach (['x.gif', 'x.bmp', 'x.pdf', 'fake.png'] as $bad) {
            $this->submitNew([], ['image' => $bad]);
            $this->assertRejected("画像 {$bad}");
            self::assertNotNull($this->fieldError('image'), "{$bad} はカバー画像のエラー（サーバー側）");
        }
        self::assertSame(['x.gif', 'x.bmp', 'x.pdf'], $this->refusedByPicker, 'gif・bmp・pdf はファイル選択の段階でも選べない（拡張子偽装は選べてサーバーで拒否）');
    }

    public function test_A06_017(): void
    {
        $this->loginAdmin();
        $this->submitNew([], ['image' => null]);
        $this->assertRejected('カバー無し');
        $this->submitNew([], ['screenshot3' => null]);
        $this->assertRejected('SS 2 枚');
    }

    public function test_A06_018(): void
    {
        $this->loginAdmin();
        $this->submitNew([], ['image' => 'big.png']);
        $this->assertRejected('20MB 超の画像');
    }

    public function test_A06_019(): void
    {
        $this->loginAdmin();
        $this->submitNew([], ['game_file' => 'game.zip']);
        $this->assertAccepted('ZIP');
        foreach (['x.exe', 'x.rar', 'x.7z', 'fake.zip'] as $bad) {
            $this->submitNew([], ['game_file' => $bad]);
            $this->assertRejected("配布ファイル {$bad}");
            self::assertNotNull($this->fieldError('game_file'), "{$bad} は配布ファイルのエラー（サーバー側）");
        }
    }

    public function test_A06_020(): void
    {
        $this->loginAdmin();
        $this->submitNew([], ['game_file' => null]);
        $this->assertRejected('配布ファイル未選択');
        $this->submitNew([], ['game_file' => 'large.zip']);
        $this->assertRejected('25MB を超える ZIP');
        $this->submitNew([], ['game_file' => 'big-ok.zip']);
        $this->assertAccepted('25MB 以下の大きい ZIP');
        // アップロード中の表示：送信の瞬間を見るため、表示の処理の後ろで画面遷移だけ止める
        $this->open('admin/product_edit.php');
        self::assertFalse($this->web->find('.upload-status')->isDisplayed(), '送信前は出ていない');
        $this->fillProduct();
        $this->web->script('document.querySelector("form.admin-form").addEventListener("submit", (e) => e.preventDefault()); return true;');
        $this->press('確認画面へ');
        $status = $this->web->find('.upload-status');
        self::assertTrue($status->isDisplayed(), 'ファイル送信中は表示される');
        self::assertStringContainsString('アップロード中', $status->text(), 'アップロード中と分かる文言');
        self::assertFalse($this->web->find('.form-actions button[type="submit"]')->isEnabled(), '送信中は二重に押せない');
    }

    public function test_A06_021(): void
    {
        $this->loginAdmin();
        $this->submitNew(['price' => 'abc', 'min_players' => '5', 'max_players' => '2', 'os_windows' => false, 'os_mac' => false, 'crossplay_flag' => false]);
        $this->assertRejected('複数エラー');
        self::assertGreaterThanOrEqual(3, count($this->errors()), 'メッセージ表示欄に該当エラー（価格・人数・OS）');
    }

    public function test_A06_022(): void
    {
        $this->loginAdmin();
        $this->submitNew(['price' => '-5']);
        $this->web->script('document.querySelector("form.admin-form").noValidate = true; return true;');
        $this->press('確認画面へ');
        $this->assertRejected('価格エラー');
        foreach (['name' => 'テスト協力ゲーム', 'developer' => 'TestWorks', 'play_time' => '30分〜'] as $name => $value) {
            self::assertSame($value, $this->field($name)->property('value'), "{$name} は保持");
        }
        self::assertGreaterThanOrEqual(5, count($this->web->findAll('.file-kept')), '問題のなかったファイルは選択済みとして保持');
    }

    public function test_A06_023(): void
    {
        $script = '<script>alert(1)</script>';
        $this->loginAdmin();
        $id = $this->registerNew(['name' => $script, 'description' => $script]);
        self::assertNull($this->web->alertText(), 'A03 で実行されない');
        self::assertStringContainsString($script, $this->body(), 'A03 で文字列表示');
        $this->open('search.php');
        self::assertNull($this->web->alertText());
        self::assertStringContainsString($script, $this->body(), 'U02 で文字列表示');
        $this->open('product.php?id=' . $id);
        self::assertNull($this->web->alertText());
        self::assertGreaterThanOrEqual(2, substr_count($this->body(), $script), 'U03 で文字列表示（タイトル・説明文）');
    }

    public function test_A06_024(): void
    {
        $this->loginAdmin();
        $id = $this->registerNew(['name' => "' OR '1'='1 🎮", 'description' => "1行目\n2行目 🎮\n' OR '1'='1"]);
        self::assertSame("' OR '1'='1 🎮", $this->scalar('SELECT name FROM products WHERE product_id = ?', [$id]), '登録できる');
        $this->open('product.php?id=' . $id);
        self::assertSame(2, (int) $this->web->script('return document.querySelector(".description").querySelectorAll("br").length;'), 'U03 で改行して表示');
        foreach (['SQL', 'PDO', 'Fatal'] as $leak) {
            self::assertStringNotContainsString($leak, $this->body());
        }
    }

    public function test_A06_025(): void
    {
        $this->loginAdmin();
        $before = $this->productCount();
        $this->open('admin/product_edit.php');
        $this->fillProduct();
        $this->clickLink('キャンセル');
        self::assertSame('admin/products.php', $this->path());
        self::assertSame($before, $this->productCount());
        $this->open('admin/product_edit.php');
        self::assertSame('', $this->field('name')->property('value'), '入力は破棄');
    }

    public function test_A06_026(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_edit.php');
        self::assertTrue($this->web->exists('.admin-status .status-badge'), '状態');
        self::assertStringContainsString('削除せず、「非公開」に切り替えて', $this->body());
    }

    // ---- A06-a ----

    private function openEdit(int $id): void
    {
        $this->open('admin/product_edit.php?id=' . $id);
    }

    private function update(array $values = [], array $files = []): void
    {
        foreach ($values as $name => $value) {
            if (is_bool($value)) {
                $box = $this->field($name);
                if ($box->isSelected() !== $value) {
                    $box->click();
                }
                continue;
            }
            $tag = (string) $this->web->script('return document.querySelector(\'[name="\' + arguments[0] + \'"]\').tagName;', [$name]);
            $tag === 'SELECT' ? $this->select($name, (string) $value) : $this->fill($name, (string) $value);
        }
        foreach ($files as $field => $file) {
            $this->chooseFile($field, $file);
        }
        $this->press('更新する');
    }

    public function test_A06a_001(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        self::assertSame('商品編集', $this->web->find('h1')->text());
        self::assertStringContainsString('キャンセル', $this->body());
        self::assertStringContainsString('更新する', $this->body());
        foreach (['name' => 'ブロックフィールド開拓記', 'title_en' => 'BLOCKFIELD FRONTIER', 'genre' => 'クラフト', 'price' => '2480', 'capacity' => '3.2',
            'release_date' => '2025-05-16', 'developer' => 'Cubeworks', 'age_rating' => 'A', 'min_players' => '1', 'max_players' => '8',
            'play_style' => '協力', 'play_time' => '30分〜'] as $name => $value) {
            self::assertSame($value, $this->field($name)->property('value'), "{$name}");
        }
        foreach (['os_windows', 'os_mac', 'crossplay_flag'] as $name) {
            self::assertTrue($this->field($name)->isSelected(), $name);
        }
        self::assertStringContainsString('公開中', $this->web->find('.admin-status')->text());
        self::assertStringContainsString('登録済み：g05.zip', $this->body(), '登録済みの配布ファイル名（保存名）。仕様書の表現を合わせる（N3）');
    }

    public function test_A06a_002(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::ARENA);
        self::assertStringContainsString('非公開', $this->web->find('.admin-status')->text());
    }

    public function test_A06a_003(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        $this->update(['price' => '2980']);
        $this->press('更新する');
        self::assertSame('admin/products.php', $this->path());
        self::assertStringContainsString('¥2,980', $this->productRow('g05'));
        self::assertTrue($this->web->exists('.message'));
        $this->open('product.php?id=5');
        self::assertSame('¥2,980', $this->web->find('.buy-row .price')->text(), 'U03');
        $this->open('search.php');
        self::assertStringContainsString('¥2,980', $this->body(), 'U02');
        $orderId = (int) $this->scalar("SELECT order_id FROM orders WHERE order_no = 'R261002482917'");
        $this->open('admin/order.php?id=' . $orderId);
        self::assertStringContainsString('¥2,480', $this->body(), 'A11 は購入時点の価格');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(1);
        $this->open('mypage.php?id=5');
        self::assertStringContainsString('¥2,480', $this->web->find('.library-detail')->text(), 'U11 は購入時点の価格');
        $this->pdo->prepare('INSERT INTO carts (member_id, product_id) VALUES (3, 5)')->execute();
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('cart.php');
        self::assertStringContainsString('¥2,980', $this->body(), 'U07 は新価格');
    }

    public function test_A06a_004(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        $this->update(['name' => 'ブロックフィールド改', 'genre' => 'MMO', 'description' => '変更後の説明', 'max_players' => '4', 'os_mac' => false, 'crossplay_flag' => false]);
        $this->press('更新する');
        self::assertStringContainsString('ブロックフィールド改', $this->productRow('g05'));
        $this->open('product.php?id=5');
        foreach (['ブロックフィールド改', 'MMO', '変更後の説明', '1〜4人', 'Windows'] as $text) {
            self::assertStringContainsString($text, $this->body(), "U03：{$text}");
        }
        $this->open('search.php?players[]=5plus');
        self::assertStringNotContainsString('ブロックフィールド改', $this->body(), '5人以上の絞り込みから外れる');
        $this->open('search.php?os[]=mac');
        self::assertStringNotContainsString('ブロックフィールド改', $this->body(), 'Mac の絞り込みから外れる');
    }

    public function test_A06a_005(): void
    {
        $before = $this->row('SELECT image, screenshot1, screenshot2, screenshot3, file_path FROM products WHERE product_id = 5');
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        $this->update();
        $this->press('更新する');
        self::assertSame($before, $this->row('SELECT image, screenshot1, screenshot2, screenshot3, file_path FROM products WHERE product_id = 5'), '既存の画像・配布ファイルが維持');
    }

    public function test_A06a_006(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        $this->update([], ['game_file' => 'game_new.zip']);
        $this->press('更新する');
        $path = (string) $this->scalar('SELECT file_path FROM products WHERE product_id = 5');
        self::assertNotSame('downloads/g05.zip', $path, '新しいファイルに置き換わる');
        self::assertSame(md5_file(self::file('game_new.zip')), md5_file(self::ROOT . '/' . $path));
        $saved = (string) getenv('HOME') . '/Downloads/' . basename($path);
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(1);
        $this->open('mypage.php?id=5');
        $this->web->find('a[href="download.php?id=5"]')->click();
        self::assertTrue($this->web->waitUntil(static fn () => is_file($saved) && filesize($saved) > 0, 10), '購入済み会員は新しいファイルをダウンロードできる');
        self::assertSame(md5_file(self::file('game_new.zip')), md5_file($saved));
        unlink($saved);
        $this->pdo->prepare("UPDATE products SET file_path = 'downloads/g05.zip' WHERE product_id = 5")->execute();
        @unlink(self::ROOT . '/' . $path);
    }

    public function test_A06a_007(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        $this->update([], ['image' => 'cover.png', 'screenshot1' => 'ss2.jpg']);
        $this->press('更新する');
        $row = $this->row('SELECT image, screenshot1 FROM products WHERE product_id = 5');
        self::assertStringNotContainsString('g05_cover', (string) $row['image'], 'カバーが差し替わる');
        $this->open('product.php?id=5');
        self::assertStringContainsString((string) $row['image'], (string) $this->web->find('#main-image')->attribute('src'), 'U03 の画像が更新');
        $this->open('search.php');
        self::assertTrue($this->web->exists('.product-row img[src$="' . $row['image'] . '"]'), 'U02 の画像が更新');
    }

    public function test_A06a_008(): void
    {
        $this->loginAdmin();
        $before = $this->row('SELECT * FROM products WHERE product_id = 5');
        foreach ([['name' => ''], ['price' => 'abc'], ['min_players' => '5', 'max_players' => '2'], ['os_windows' => false, 'os_mac' => false, 'crossplay_flag' => false]] as $values) {
            $this->openEdit(SpecFixtures::BLOCKFIELD);
            $this->update($values);
            $this->assertRejected(json_encode($values, JSON_UNESCAPED_UNICODE));
        }
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        $this->update([], ['image' => 'fake.png']);
        $this->assertRejected('不正画像');
        self::assertSame($before, $this->row('SELECT * FROM products WHERE product_id = 5'), '更新されない');
    }

    public function test_A06a_009(): void
    {
        $before = $this->row('SELECT * FROM products WHERE product_id = 5');
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        $this->update();
        self::assertSame('admin/product_confirm.php', $this->path(), 'A07 に進む');
        $this->press('更新する');
        self::assertTrue($this->web->exists('.message'), '更新メッセージ');
        self::assertSame($before, $this->row('SELECT * FROM products WHERE product_id = 5'), '内容は変わらない');
    }

    public function test_A06a_010(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        $this->fill('price', '9999');
        $this->clickLink('キャンセル');
        self::assertSame('admin/products.php', $this->path());
        self::assertSame(2480, (int) $this->scalar('SELECT price FROM products WHERE product_id = 5'));
    }

    public function test_A06a_011(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        self::assertFalse($this->web->exists('.admin-status input, .admin-status select, .admin-status button'), '状態は表示だけ');
    }

    public function test_A06a_012(): void
    {
        $this->loginAdmin();
        foreach ([SpecFixtures::BLOCKFIELD => 1, SpecFixtures::ARENA => 0] as $id => $flag) {
            $this->openEdit($id);
            $this->update(['developer' => '更新テスト']);
            $this->press('更新する');
            self::assertSame($flag, $this->publicFlag($id), "id={$id} の公開状態は維持");
        }
    }

    public function test_A06a_013(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::NEONSIGHT);
        $this->update(['age_rating' => 'B']);
        $this->press('更新する');
        // 12〜14 歳の会員（M0003 は 2010/02/20 生まれ＝16 歳のため、13 歳に変える）
        $this->pdo->exec("UPDATE members SET birth_date = '2013-05-01' WHERE member_id = 3");
        $this->pdo->exec('INSERT INTO carts (member_id, product_id) VALUES (3, 2)');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('purchase_confirm.php');
        self::assertSame('purchase_confirm.php', $this->path(), 'B（12歳以上）なら購入へ進める');
        $this->web->resetBrowserState($this->base);
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::NEONSIGHT);
        $this->update(['age_rating' => 'C']);
        $this->press('更新する');
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('purchase_confirm.php');
        self::assertSame('purchase_error.php', $this->path(), 'C（15歳以上）に変えると U09 の年齢制限');
        self::assertStringContainsString('年齢制限', $this->body());
    }

    public function test_A06a_014(): void
    {
        $this->loginAdmin();
        $this->openEdit(SpecFixtures::BLOCKFIELD);
        $this->update(['price' => '2600']);
        $this->navigateBy(fn () => $this->web->script('var b = Array.from(document.querySelectorAll("button")).find(function (x) { return x.value === "save"; }); b.click(); b.click(); return true;'));
        self::assertSame(2600, (int) $this->scalar('SELECT price FROM products WHERE product_id = 5'), '更新は 1 回');
        self::assertSame(8, $this->productCount(), '件数は変わらない');
        $this->open('admin/product_edit.php?id=99999');
        self::assertFalse($this->web->exists('form.admin-form'), '存在しない商品はエラー表示');
        self::assertMatchesRegularExpression('/見つかりません|存在しません/u', $this->body());
    }

    // ---- A07 ----

    public function test_A07_001(): void
    {
        $this->loginAdmin();
        $this->submitNew(['genre' => 'クラフト', 'price' => '2480', 'min_players' => '1', 'max_players' => '8']);
        $body = $this->body();
        foreach (['この内容で登録しますか？', 'テスト協力ゲーム', 'クラフト', '¥2,480', '2.5', '2026年11月1日', 'TestWorks', 'CERO A', '1〜8人', '協力', '30分〜',
            'Windows・Mac', 'できる', 'カバー画像', 'スクリーンショット', 'game.zip', '状態', '公開'] as $text) {
            self::assertStringContainsString($text, $body, "A07：{$text}");
        }
        self::assertStringContainsString('公開中（登録すると公開されます）', $body, '状態');
        foreach (['image', 'screenshot1', 'screenshot2', 'screenshot3'] as $field) {
            self::assertTrue((bool) $this->web->script(
                'var i = document.querySelector(\'img[src="product_preview.php?field=\' + arguments[0] + \'"]\'); return !!i && i.complete && i.naturalWidth > 0;',
                [$field],
            ), "{$field} の画像プレビューが表示される");
        }
    }

    public function test_A07_002(): void
    {
        $this->loginAdmin();
        $this->submitNew(['min_players' => '2', 'max_players' => '2', 'os_windows' => true, 'os_mac' => false, 'crossplay_flag' => false]);
        $body = $this->body();
        self::assertStringContainsString('2人', $body);
        self::assertStringNotContainsString('2〜2人', $body);
        self::assertMatchesRegularExpression('/対応OS\s*Windows(?!・Mac)/u', $body, '単一OSは Windows のみ');
        self::assertMatchesRegularExpression('/クロスプレイ\s*(なし|無|対象外|×|できない)/u', $body, 'クロスプレイ無の表示');
    }

    public function test_A07_003(): void
    {
        $this->loginAdmin();
        $id = $this->registerNew();
        self::assertSame('admin/products.php', $this->path());
        $code = 'p' . $id;
        $row = $this->productRow($code);
        self::assertStringContainsString('テスト協力ゲーム', $row, '一覧に新しい行（商品IDは p＋番号）');
        self::assertStringContainsString('公開中', $row);
        self::assertTrue($this->web->exists('.message'), '登録完了メッセージ');
    }

    public function test_A07_004(): void
    {
        $this->loginAdmin();
        $id = $this->registerNew(['max_players' => '4', 'os_windows' => true, 'os_mac' => true]);
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(3);
        $this->open('search.php?players[]=3-4&os[]=windows&os[]=mac');
        self::assertStringContainsString('テスト協力ゲーム', $this->body(), '絞り込みに反映');
        $this->open('product.php?id=' . $id);
        self::assertSame('¥1,980', $this->web->find('.buy-row .price')->text());
        self::assertStringContainsString('テスト用の説明文です。', $this->body());
        self::assertTrue((bool) $this->web->script('var i = document.getElementById("main-image"); return i.complete && i.naturalWidth > 0;'), '画像が表示される');
        $this->press('カートに追加');
        $this->open('purchase_confirm.php');
        $this->press('購入を確定する');
        self::assertStringContainsString('購入が完了しました', $this->body(), '購入できる');
    }

    public function test_A07_005(): void
    {
        $this->loginAdmin();
        $id = $this->registerNew();
        $row = $this->row('SELECT * FROM products WHERE product_id = ?', [$id]);
        foreach (['name' => 'テスト協力ゲーム', 'price' => 1980, 'capacity' => '2.5', 'release_date' => '2026-11-01', 'min_players' => 1, 'max_players' => 4,
            'crossplay_flag' => 1, 'public_flag' => 1] as $col => $value) {
            self::assertEquals($value, $row[$col], "DB：{$col}");
        }
        self::assertFileExists(self::ROOT . '/' . $row['file_path'], '配布ファイルが保存される');
        self::assertFileExists(self::ROOT . '/assets/games/' . $row['image'], 'カバー画像が保存される');
        // 非購入会員はダウンロードできない
        $this->web->resetBrowserState($this->base);
        $this->loginAdminMember(2);
        $this->open('download.php?id=' . $id);
        self::assertStringContainsString('この商品は見つかりません', $this->body(), '非購入会員はダウンロードできない');
        // 購入会員はダウンロードできる
        $this->open('product.php?id=' . $id);
        $this->press('カートに追加');
        $this->open('purchase_confirm.php');
        $this->press('購入を確定する');
        $saved = (string) getenv('HOME') . '/Downloads/' . basename((string) $row['file_path']);
        $this->open('mypage.php?id=' . $id);
        $this->web->find('a[href="download.php?id=' . $id . '"]')->click();
        self::assertTrue($this->web->waitUntil(static fn () => is_file($saved) && filesize($saved) > 0, 10), '購入会員はダウンロードできる');
        unlink($saved);
    }

    public function test_A07_006(): void
    {
        $this->loginAdmin();
        $this->submitNew();
        $this->press('修正する');
        self::assertSame('admin/product_edit.php', strtok($this->path(), '?'));
        self::assertSame('テスト協力ゲーム', $this->field('name')->property('value'), '入力内容が保持');
        self::assertCount(5, $this->web->findAll('.file-kept'), '選択済みのファイルが保持');
    }

    public function test_A07_007(): void
    {
        $this->loginAdmin();
        $before = $this->productCount();
        $this->submitNew();
        $this->navigateBy(fn () => $this->web->script('var b = Array.from(document.querySelectorAll("button")).find(function (x) { return x.value === "save"; }); b.click(); b.click(); return true;'));
        self::assertSame($before + 1, $this->productCount(), '1 件のみ');
    }

    public function test_A07_008(): void
    {
        $this->loginAdmin();
        $before = $this->productCount();
        $this->submitNew();
        $this->press('登録する');
        $this->navigateBy(fn () => $this->web->back());
        if ($this->web->exists('button[value="save"]')) {
            $this->press('登録する');
        }
        self::assertSame($before + 1, $this->productCount(), '二重登録されない');
    }

    public function test_A07_009(): void
    {
        $this->loginAdmin();
        $this->open('admin/product_confirm.php');
        self::assertSame('admin/products.php', $this->path(), 'A03 へ誘導');
    }

    public function test_A07_010(): void
    {
        $this->loginAdmin();
        $before = $this->productCount();
        $this->submitNew();
        // 商品の INSERT で DB エラーを起こす（テスト DB にだけ一時的なトリガー）
        $this->pdo->exec("CREATE TRIGGER spec_fail_products BEFORE INSERT ON products FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'spec failure'; END");
        try {
            $this->press('登録する');
        } finally {
            $this->pdo->exec('DROP TRIGGER IF EXISTS spec_fail_products');
        }
        self::assertSame($before, $this->productCount(), '商品は登録されない');
        self::assertSame([], glob(self::ROOT . '/downloads/p*.zip') ?: [], '配布ファイルも残らない');
        self::assertSame([], glob(self::ROOT . '/assets/games/uploads/p*') ?: [], '画像も残らない');
        self::assertStringNotContainsString('spec failure', $this->body());
        self::assertTrue($this->web->exists('.message, .form-alert'), 'エラーが表示される');
    }

    public function test_A07_011(): void
    {
        $this->loginAdmin();
        $before = $this->productCount();
        $this->submitNew();
        // 確認画面で値を書き換えて登録する（hidden に値を足して送る）
        $status = $this->web->script(<<<'JS'
            var f = document.querySelector('form.dialog-actions');
            [['price', '-100'], ['min_players', '0'], ['action', 'save']].forEach(function (p) {
                var i = document.createElement('input'); i.type = 'hidden'; i.name = p[0]; i.value = p[1]; f.appendChild(i);
            });
            var x = new XMLHttpRequest(); x.open('POST', location.href, false); x.send(new URLSearchParams(new FormData(f))); return x.status;
            JS);
        $price = $this->scalar('SELECT price FROM products ORDER BY product_id DESC LIMIT 1');
        self::assertNotEquals(-100, (int) $price, '不正な値は登録されない');
        self::assertTrue($this->productCount() === $before || (int) $price === 1980, '登録された場合も入力画面の値（1980）: ' . $status);
    }
}
