<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

/**
 * テスト仕様書（利用者）U01 トップ・U02 検索結果・U03 商品詳細・U03-a カート追加完了。
 * 商品は sql/seed.sql の 8 件（SpecFixtures の定数）。
 */
final class U01U02U03ShopTest extends SpecTestCase
{
    private const ALL_PUBLIC = 8;
    private const RECOMMENDED = ['ブロックフィールド開拓記', 'ネオンサイト', '千年樹オンライン', '双月決闘'];

    /** U02 の一覧に出ている商品名（表示順） */
    private function resultNames(): array
    {
        return array_values(array_map('strval', (array) $this->web->script(
            'return Array.from(document.querySelectorAll(".product-row .game-cell span")).map(function (e) { return e.textContent.trim(); });',
        )));
    }

    private function resultCount(): int
    {
        preg_match('/検索結果 (\d+)件/u', $this->body(), $m);
        return (int) ($m[1] ?? -1);
    }

    private function check(string $name, string $value): void
    {
        $box = $this->web->find('#search-filters input[name="' . $name . '"][value="' . $value . '"]');
        if ($box->isSelected() === false) {
            $box->click();
        }
    }

    private function search(array $checks, string $button = 'この条件で絞り込む'): void
    {
        foreach ($checks as [$name, $value]) {
            $this->check($name, $value);
        }
        $this->press($button);
    }

    private function cartCount(): int
    {
        return (int) $this->web->find('.cart-count')->text();
    }

    private function addToCart(int $productId): void
    {
        $this->open('product.php?id=' . $productId);
        $this->press('カートに追加');
    }

    /** 一覧で商品名を含む行の、指定列の表示 */
    private function rowCell(string $name, string $label): string
    {
        return (string) $this->web->script(<<<'JS'
            var name = arguments[0], label = arguments[1];
            var row = Array.from(document.querySelectorAll('.product-row')).find(function (r) { return r.innerText.indexOf(name) >= 0; });
            var cell = row ? row.querySelector('[data-label="' + label + '"]') : null;
            return cell ? cell.textContent.trim() : '';
            JS, [$name, $label]);
    }

    private static function squash(string $s): string
    {
        return (string) preg_replace('/\s+/u', '', $s);
    }

    // ---- U01 ----

    public function test_U01_001(): void
    {
        $this->open('index.php');
        self::assertTrue($this->web->exists('header a[href="index.php"]'), 'ロゴ');
        self::assertTrue($this->web->exists('header input[name="keyword"]'), '検索ボックス');
        $header = $this->web->find('header')->text();
        foreach (['検索', 'ゲームを探す', 'カート', '会員登録', 'ログイン', 'マイページ'] as $label) {
            self::assertStringContainsString($label, $header, "ヘッダーに「{$label}」");
        }
        $body = $this->body();
        foreach (['友達全員で遊べるゲームが、買う前に分かる', '人数・対応OS・クロスプレイを並べて比べられる', '条件から探す', 'おすすめのゲーム'] as $text) {
            self::assertStringContainsString($text, $body);
        }
    }

    public function test_U01_002(): void
    {
        $this->open('index.php');
        $cards = (array) $this->web->script(<<<'JS'
            return Array.from(document.querySelectorAll('.card-grid > *')).map(function (c) {
                var a = c.querySelector('a[href^="product.php"]');
                return { text: c.innerText, img: !!c.querySelector('img'), href: a ? a.getAttribute('href') : '' };
            });
            JS);
        self::assertCount(4, $cards, '4件');
        foreach (self::RECOMMENDED as $i => $name) {
            $text = (string) $cards[$i]['text'];
            self::assertStringContainsString($name, $text);
            self::assertTrue((bool) $cards[$i]['img'], "{$name} の画像");
            foreach (['人', '詳細を見る', '¥'] as $part) {
                self::assertStringContainsString($part, $text, "{$name} のカードに {$part}");
            }
            self::assertMatchesRegularExpression('/協力|対戦/u', $text, "{$name} の協力/対戦");
            self::assertMatchesRegularExpression('/Win|Mac/u', $text, "{$name} の対応OS");
            self::assertMatchesRegularExpression('/クロスプレイ/u', $text, "{$name} のクロスプレイ");
        }
        // 価格・人数が U02・U03 と一致する
        $top = [];
        foreach ($cards as $card) {
            preg_match('/¥[\d,]+/u', (string) $card['text'], $price);
            preg_match('/\d+(〜\d+)?人/u', (string) $card['text'], $players);
            $top[(string) $card['href']] = [$price[0] ?? '', $players[0] ?? ''];
        }
        $this->open('search.php');
        foreach ($top as $href => [$price, $players]) {
            $row = (string) $this->web->script('var a = document.querySelector(\'.product-row a[href="\' + arguments[0] + \'"]\'); return a ? a.closest("tr").innerText : "";', [$href]);
            self::assertStringContainsString($price, $row, "{$href} の価格が U02 と一致");
            self::assertStringContainsString($players, $row, "{$href} の人数が U02 と一致");
        }
        foreach ($top as $href => [$price, $players]) {
            $this->open($href);
            self::assertSame($price, $this->web->find('.buy-row .price')->text(), "{$href} の価格が U03 と一致");
            self::assertStringContainsString($players, $this->body(), "{$href} の人数が U03 と一致");
        }
    }

    public function test_U01_003(): void
    {
        $this->loginMember('A');
        $this->open('index.php');
        self::assertFalse($this->web->exists('header a[href="login.php"]'), '「ログイン」は非表示');
        self::assertFalse($this->web->exists('header a[href="register.php"]'), '「会員登録」は非表示');
        self::assertStringContainsString('ログアウト', $this->web->find('header')->text());
    }

    public function test_U01_004(): void
    {
        $this->open('index.php');
        $this->search([['players[]', '2']], 'この条件で探す');
        self::assertStringStartsWith('search.php', $this->path());
        self::assertTrue($this->web->find('#search-filters input[name="players[]"][value="2"]')->isSelected(), '絞り込みパネルに反映');
        // 2人：最小≦2≦最大 → 全 8 件が 2 人で遊べる
        self::assertSame(self::ALL_PUBLIC, $this->resultCount());
    }

    public function test_U01_005(): void
    {
        $this->open('index.php');
        $this->search([['players[]', '3-4'], ['os[]', 'windows'], ['os[]', 'mac'], ['play_style[]', '協力'], ['crossplay', '1']], 'この条件で探す');
        self::assertSame(['ブロックフィールド開拓記', '千年樹オンライン'], $this->resultNames(), '種類どうしは AND、OS は両方対応のみ');
    }

    public function test_U01_006(): void
    {
        $this->open('index.php');
        $this->press('この条件で探す');
        self::assertSame(self::ALL_PUBLIC, $this->resultCount(), '公開中の全商品');
        self::assertSame([], $this->errors());
    }

    public function test_U01_007(): void
    {
        $this->open('index.php');
        $this->web->find('header input[name="keyword"]')->fill('ブロック');
        $this->clickAndWait('header button[type="submit"]');
        self::assertStringStartsWith('search.php', $this->path());
        self::assertContains('ブロックフィールド開拓記', $this->resultNames());
    }

    public function test_U01_008(): void
    {
        $this->open('index.php');
        $this->clickAndWait('header button[type="submit"]');
        self::assertSame(self::ALL_PUBLIC, $this->resultCount());
    }

    public function test_U01_009(): void
    {
        foreach ([SpecFixtures::BLOCKFIELD => ['ブロックフィールド開拓記', '¥2,480'], SpecFixtures::NEONSIGHT => ['ネオンサイト', '¥3,300'],
            SpecFixtures::THOUSAND => ['千年樹オンライン', '¥2,200'], SpecFixtures::TWINMOON => ['双月決闘', '¥2,640']] as $id => [$name, $price]) {
            $this->open('index.php');
            $this->clickAndWait('.card-grid a[href="product.php?id=' . $id . '"]');
            self::assertSame("product.php?id={$id}", $this->path());
            self::assertSame($name, $this->web->find('.product-info h1')->text());
            self::assertSame($price, $this->web->find('.buy-row .price')->text());
        }
    }

    public function test_U01_010(): void
    {
        foreach (['ゲームを探す' => 'search.php', '会員登録' => 'register.php', 'ログイン' => 'login.php'] as $label => $path) {
            $this->open('index.php');
            $this->clickLink($label);
            self::assertSame($path, $this->path(), "{$label}→{$path}");
        }
        $this->open('search.php');
        $this->clickAndWait('header a[href="index.php"]');
        self::assertSame('index.php', $this->path(), 'ロゴ→トップ');

        $this->open('index.php');
        $this->clickAndWait('header a[href="cart.php"]');
        self::assertSame('login.php', $this->path(), '未ログインでカート→U06');
        $this->fill('email', SpecFixtures::email('A'));
        $this->fill('password', SpecFixtures::PASSWORD);
        $this->press('ログイン');
        self::assertSame('cart.php', $this->path(), 'ログイン後はカートに戻る');

        $this->web->resetBrowserState($this->base);
        $this->open('index.php');
        self::assertTrue($this->web->exists('header a[href="mypage.php"]'), '未ログインのヘッダーにマイページがある');
        $this->clickAndWait('header a[href="mypage.php"]');
        self::assertSame('login.php', $this->path(), '未ログインでマイページ→U06');
    }

    // ---- U02 ----

    public function test_U02_001(): void
    {
        $this->open('search.php');
        $panel = $this->web->find('#search-filters')->text();
        foreach (['2人', '3〜4人', '5人以上', 'Windows', 'Mac', '協力', '対戦', 'できる', 'FPS', 'クラフト', 'レース', 'MMO', '対戦(PVP)', 'この条件で絞り込む'] as $label) {
            self::assertStringContainsString($label, $panel);
        }
        self::assertSame('¥0', $this->field('price_min')->attribute('placeholder'));
        self::assertSame('¥5,000', $this->field('price_max')->attribute('placeholder'));
        $head = (string) $this->web->script('return document.querySelector("thead").textContent;');
        foreach (['ゲーム', 'ジャンル', 'プレイ人数', '協力／対戦', '対応OS', 'クロスプレイ', '容量', '価格', '詳細'] as $col) {
            self::assertStringContainsString($col, $head);
        }
    }

    public function test_U02_002(): void
    {
        $this->open('search.php');
        $this->search([['players[]', '3-4'], ['os[]', 'windows'], ['os[]', 'mac'], ['play_style[]', '協力']]);
        self::assertSame($this->resultCount(), count($this->resultNames()), '件数と行数が一致');
        self::assertSame(['ブロックフィールド開拓記', '千年樹オンライン'], $this->resultNames(), '条件に合わない商品は出ない');
    }

    public function test_U02_003(): void
    {
        $this->open('search.php');
        foreach (['ブロックフィールド開拓記' => '○ できる', '雲路の旅団' => '対象外', '鉄骨前線' => '対象外'] as $name => $label) {
            self::assertSame($label, $this->rowCell($name, 'クロスプレイ'), $name);
        }
    }

    public function test_U02_004(): void
    {
        $fiveOrMore = ['ネオンサイト', '千年樹オンライン', 'ブロックフィールド開拓記', '鉄骨前線', '雲路の旅団', '湾岸シグナル'];
        $this->open('search.php');
        $this->search([['players[]', '2']]);
        self::assertSame(self::ALL_PUBLIC, $this->resultCount(), '2人');
        $this->open('search.php');
        $this->search([['players[]', '3-4']]);
        self::assertEqualsCanonicalizing($fiveOrMore, $this->resultNames(), '3〜4人');
        $this->open('search.php');
        $this->search([['players[]', '5plus']]);
        self::assertEqualsCanonicalizing($fiveOrMore, $this->resultNames(), '5人以上');
        self::assertNotContains('双月決闘', $this->resultNames(), '5人以上に双月決闘（2人）は出ない');
        self::assertContains('鉄骨前線', $this->resultNames(), '5人以上に鉄骨前線（2〜10人）は出る');
    }

    public function test_U02_005(): void
    {
        $this->open('search.php');
        $this->search([['os[]', 'windows']]);
        self::assertEqualsCanonicalizing(['ブロックフィールド開拓記', 'ネオンサイト', '千年樹オンライン', '双月決闘', '鉄骨前線', 'アリーナ・ゼロ', '湾岸シグナル'], $this->resultNames(), 'Windows');
        $this->open('search.php');
        $this->search([['os[]', 'mac']]);
        self::assertEqualsCanonicalizing(['ブロックフィールド開拓記', 'ネオンサイト', '千年樹オンライン', '双月決闘', '雲路の旅団'], $this->resultNames(), 'Mac');
        $this->open('search.php');
        $this->search([['os[]', 'windows'], ['os[]', 'mac']]);
        self::assertEqualsCanonicalizing(['ブロックフィールド開拓記', 'ネオンサイト', '千年樹オンライン', '双月決闘'], $this->resultNames(), '両方＝両対応のみ');
    }

    public function test_U02_006(): void
    {
        $this->open('search.php');
        $this->search([['play_style[]', '協力']]);
        self::assertEqualsCanonicalizing(['ブロックフィールド開拓記', '千年樹オンライン', '雲路の旅団'], $this->resultNames());
        $this->open('search.php');
        $this->search([['play_style[]', '対戦']]);
        self::assertEqualsCanonicalizing(['ネオンサイト', '双月決闘', '鉄骨前線', 'アリーナ・ゼロ', '湾岸シグナル'], $this->resultNames());
    }

    public function test_U02_007(): void
    {
        $this->open('search.php');
        $this->search([['crossplay', '1']]);
        self::assertEqualsCanonicalizing(['ブロックフィールド開拓記', 'ネオンサイト', '千年樹オンライン', '双月決闘'], $this->resultNames());
        self::assertStringNotContainsString('対象外', (string) $this->web->script('return document.querySelector("tbody").innerText;'));
    }

    public function test_U02_008(): void
    {
        $this->open('search.php');
        $this->search([['genre[]', 'FPS']]);
        self::assertEqualsCanonicalizing(['ネオンサイト', '鉄骨前線'], $this->resultNames(), 'FPS');
        $this->open('search.php');
        $this->search([['genre[]', 'FPS'], ['genre[]', 'MMO']]);
        self::assertEqualsCanonicalizing(['ネオンサイト', '鉄骨前線', '千年樹オンライン', '雲路の旅団'], $this->resultNames(), 'FPS または MMO');
    }

    public function test_U02_009(): void
    {
        // 境界の価格を持つ商品を用意する（上限ちょうど 5,000・直前 4,999・直後 5,001・下限ちょうど 0）
        $prices = [SpecFixtures::IRONLINE => 5000, SpecFixtures::ARENA => 4999, SpecFixtures::BAYLINE => 5001, SpecFixtures::CLOUDPATH => 0];
        foreach ($prices as $id => $price) {
            $this->pdo->prepare('UPDATE products SET price = ? WHERE product_id = ?')->execute([$price, $id]);
        }
        $this->open('search.php');
        $this->fill('price_min', '0');
        $this->fill('price_max', '5000');
        $this->press('この条件で絞り込む');
        $names = $this->resultNames();
        foreach (['鉄骨前線', 'アリーナ・ゼロ', '雲路の旅団'] as $in) {
            self::assertContains($in, $names, "{$in} は表示（以上・以下）");
        }
        self::assertNotContains('湾岸シグナル', $names, '¥5,001 は範囲外');
    }

    public function test_U02_010(): void
    {
        $this->open('search.php');
        $this->check('players[]', '3-4');
        $this->check('os[]', 'windows');
        $this->check('play_style[]', '対戦');
        $this->check('genre[]', 'FPS');
        $this->fill('price_max', '5000');
        $this->press('この条件で絞り込む');
        self::assertEqualsCanonicalizing(['ネオンサイト', '鉄骨前線'], $this->resultNames(), '全条件を満たす商品のみ');
    }

    public function test_U02_011(): void
    {
        $this->open('search.php');
        $this->search([['players[]', '5plus'], ['genre[]', '対戦(PVP)']]);
        self::assertSame(0, $this->resultCount());
        self::assertStringContainsString('条件に合うゲームが見つかりませんでした。条件を変えてもう一度お試しください。', $this->body());
    }

    public function test_U02_012(): void
    {
        $this->open('search.php');
        self::assertSame('recommend', $this->field('sort')->property('value'), '初期値はおすすめ順');
        $this->search([['play_style[]', '対戦']]);
        $expected = [
            'recommend' => ['ネオンサイト', '双月決闘', '鉄骨前線', 'アリーナ・ゼロ', '湾岸シグナル'],
            'new' => ['双月決闘', '鉄骨前線', '湾岸シグナル', 'ネオンサイト', 'アリーナ・ゼロ'],
            'price_asc' => ['双月決闘', 'アリーナ・ゼロ', 'ネオンサイト', '湾岸シグナル', '鉄骨前線'],
            'price_desc' => ['鉄骨前線', '湾岸シグナル', 'ネオンサイト', 'アリーナ・ゼロ', '双月決闘'],
        ];
        foreach ($expected as $sort => $names) {
            $this->navigateBy(fn () => $this->web->script('var s = document.querySelector("[name=sort]"); s.value = arguments[0]; s.dispatchEvent(new Event("change")); return true;', [$sort]));
            self::assertSame($names, $this->resultNames(), $sort);
            self::assertTrue($this->web->find('#search-filters input[name="play_style[]"][value="対戦"]')->isSelected(), '絞り込み条件は維持');
        }
    }

    public function test_U02_013(): void
    {
        foreach (['ブロック' => ['ブロックフィールド開拓記'], 'BLOCKFIELD' => ['ブロックフィールド開拓記'], 'ネオン サイト' => ['ネオンサイト'], 'ｎｅｏｎ' => ['ネオンサイト']] as $keyword => $names) {
            $this->open('search.php');
            $this->web->find('#search-filters [name="keyword"]')->fill($keyword);
            $this->press('この条件で絞り込む');
            self::assertSame($names, $this->resultNames(), "「{$keyword}」");
        }
    }

    public function test_U02_014(): void
    {
        $this->open('search.php');
        $this->web->find('#search-filters [name="keyword"]')->fill('zzzzzzzz');
        $this->press('この条件で絞り込む');
        self::assertSame(0, $this->resultCount());
        self::assertStringContainsString('条件に合うゲームが見つかりませんでした', $this->body());
    }

    public function test_U02_015(): void
    {
        foreach (['<script>alert(1)</script>', "' OR '1'='1", '%'] as $keyword) {
            $this->open('search.php');
            $this->web->find('#search-filters [name="keyword"]')->fill($keyword);
            $this->press('この条件で絞り込む');
            self::assertNull($this->web->alertText(), 'スクリプトは実行されない');
            self::assertSame(0, $this->resultCount(), "「{$keyword}」は文字列として扱われる（該当なし）");
            self::assertSame($keyword, $this->web->find('#search-filters [name="keyword"]')->property('value'));
            foreach (['SQL', 'PDO', 'Fatal', 'Warning'] as $leak) {
                self::assertStringNotContainsString($leak, $this->body());
            }
        }
    }

    public function test_U02_016(): void
    {
        $this->open('search.php');
        $this->clickAndWait('.product-row a[href="product.php?id=' . SpecFixtures::NEONSIGHT . '"]:not(.game-cell)');
        self::assertSame('ネオンサイト', $this->web->find('.product-info h1')->text());
        self::assertSame('¥3,300', $this->web->find('.buy-row .price')->text());
    }

    public function test_U02_017(): void
    {
        $this->open('search.php');
        $this->search([['play_style[]', '協力']]);
        $before = $this->resultNames();
        $this->clickAndWait('.product-row a[href="product.php?id=' . SpecFixtures::BLOCKFIELD . '"]:not(.game-cell)');
        $this->navigateBy(fn () => $this->web->back());
        self::assertTrue($this->web->find('#search-filters input[name="play_style[]"][value="協力"]')->isSelected(), '条件が維持');
        self::assertSame($before, $this->resultNames(), '一覧が維持');
    }

    // ---- U03 ----

    public function test_U03_001(): void
    {
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        self::assertStringContainsString('トップ', $this->web->find('.breadcrumb')->text(), 'パンくず');
        self::assertTrue($this->web->find('#main-image')->isDisplayed(), 'メイン画像');
        self::assertCount(3, $this->web->findAll('.screenshot-link img'), 'スクリーンショット3枚');
        $body = $this->body();
        foreach (['説明', 'ブロックフィールド開拓記', 'BLOCKFIELD FRONTIER', 'クラフト', 'Cubeworks', '¥2,480', '※ログインが必要です'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        $tags = self::squash((string) $this->web->script('return document.querySelector(".product-info ul").innerText;'));
        foreach (['1〜8人', '協力', 'Win/Mac', 'クロスプレイ', 'CEROA'] as $tag) {
            self::assertStringContainsString($tag, $tags, "タグ {$tag}");
        }
        $spec = self::squash((string) $this->web->script('return document.querySelector(".product-info dl").innerText;'));
        foreach (['1〜8人（パーティー：最大8人）', '協力プレイ', 'Windows', 'Mac', '○', '3.2GB', '30分〜', 'CEROA', '2025/05/16'] as $item) {
            self::assertStringContainsString(self::squash($item), $spec, "みんなで遊べるか確認：{$item}");
        }
    }

    public function test_U03_002(): void
    {
        // 期待結果（12/1 決定・12/2 仕様書を更新）：押したスクリーンショットが拡大表示され、×・背景・画像のクリックで閉じる
        // （Esc は <dialog> の標準の動き。safaridriver の最小クライアントではキー操作を送らないため確認していない）
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        $links = $this->web->findAll('.screenshot-link');
        self::assertCount(3, $links);
        $isOpen = fn (): bool => $this->web->script('return document.getElementById("image-viewer").open;') === true;
        $closers = [
            '×' => fn () => $this->web->find('.image-viewer-close')->click(),
            '画像' => fn () => $this->web->find('#image-viewer-img')->click(),
            '背景' => fn () => $this->web->script('document.getElementById("image-viewer").dispatchEvent(new MouseEvent("click", {bubbles: true})); return true;'),
        ];
        foreach (array_keys($closers) as $i => $how) {
            $href = (string) $links[$i]->attribute('href');
            $links[$i]->click();
            self::assertTrue($this->web->waitUntil($isOpen, 2), 'スクリーンショット' . ($i + 1) . ' を押すと拡大表示');
            self::assertStringEndsWith(basename($href), (string) $this->web->find('#image-viewer-img')->attribute('src'), '押した画像が拡大される');
            $closers[$how]();
            self::assertTrue($this->web->waitUntil(fn () => !$isOpen(), 2), "{$how} で閉じる");
        }
        self::assertSame('product.php?id=' . SpecFixtures::BLOCKFIELD, $this->path(), '画面は移動しない');
    }

    public function test_U03_003(): void
    {
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        $this->press('カートに追加');
        self::assertSame('login.php', $this->path(), 'U06 へ');
        $this->fill('email', SpecFixtures::email('A'));
        $this->fill('password', SpecFixtures::PASSWORD);
        $this->press('ログイン');
        self::assertSame('product.php?id=' . SpecFixtures::BLOCKFIELD, $this->path(), '元の商品詳細に戻る');
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM carts'), '自動ではカートに入らない');
    }

    public function test_U03_004(): void
    {
        $this->loginMember('A');
        $this->addToCart(SpecFixtures::BLOCKFIELD);
        self::assertTrue($this->web->exists('#cart-added'), 'U03-a のポップアップ');
        self::assertSame(1, $this->cartCount(), 'カート数が 1');
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM carts'));
    }

    public function test_U03_005(): void
    {
        $this->loginMember('C');
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        self::assertStringContainsString('購入済みです', $this->body());
        self::assertFalse($this->web->find('.buy-row button')->isEnabled(), 'カートに追加は押せない');
    }

    public function test_U03_006(): void
    {
        $this->loginMember('C');
        $this->open('product.php?id=' . SpecFixtures::NEONSIGHT);
        self::assertStringContainsString('年齢区分（CERO C）の対象年齢に達していないため購入できません', $this->body());
        self::assertFalse($this->web->find('.buy-row button')->isEnabled());
    }

    public function test_U03_007(): void
    {
        $this->loginMember('A');
        $this->addToCart(SpecFixtures::BLOCKFIELD);
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        $button = $this->web->find('.buy-row button');
        self::assertSame('カートに追加済み', $button->text());
        self::assertFalse($button->isEnabled());
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM carts'));
    }

    public function test_U03_008(): void
    {
        $this->loginMember('A');
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        $this->web->script('var b = document.querySelector(".buy-row button"); b.click(); b.click(); b.click(); return true;');
        $this->web->waitUntil(fn () => $this->web->exists('#cart-added'));
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM carts'), 'カートに 1 点のみ');
        self::assertCount(1, $this->web->findAll('#cart-added'), 'ポップアップは 1 つ');
    }

    public function test_U03_009(): void
    {
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        $this->clickAndWait('.breadcrumb a[href="index.php"]');
        self::assertSame('index.php', $this->path());
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        $this->clickAndWait('.breadcrumb a[href="search.php"]');
        self::assertSame('search.php', $this->path());
    }

    public function test_U03_010(): void
    {
        $this->pdo->prepare('UPDATE products SET public_flag = 0 WHERE product_id = ?')->execute([SpecFixtures::CLOUDPATH]);
        foreach ([SpecFixtures::CLOUDPATH, 99999] as $id) {
            $this->open('product.php?id=' . $id);
            self::assertStringContainsString('この商品は見つかりません', $this->body(), "id={$id}");
            foreach (['Fatal', 'Warning', 'PDO'] as $leak) {
                self::assertStringNotContainsString($leak, $this->body());
            }
        }
    }

    public function test_U03_011(): void
    {
        $this->loginMember('A');
        $this->open('search.php?keyword=' . rawurlencode('ブロック'));
        self::assertStringContainsString('¥2,480', $this->web->find('.product-row .price-cell')->text(), 'U02');
        $this->addToCart(SpecFixtures::BLOCKFIELD);
        self::assertSame('¥2,480', $this->web->find('.buy-row .price')->text(), 'U03');
        $this->open('cart.php');
        self::assertStringContainsString('¥2,480', $this->body(), 'U07');
    }

    public function test_U03a_001(): void
    {
        $this->loginMember('A');
        $this->addToCart(SpecFixtures::BLOCKFIELD);
        $modal = $this->web->find('#cart-added')->text();
        foreach (['カートに追加しました', '以下の商品をカートに追加しました', 'ブロックフィールド開拓記', 'BLOCKFIELD FRONTIER', 'クラフト', 'Cubeworks',
            'Win / Mac', '¥2,480', 'カート内の商品：1点', '小計 ¥2,480', '買い物を続ける', 'カートを確認する', 'まだ購入は完了していません。'] as $text) {
            self::assertStringContainsString($text, $modal);
        }
        self::assertTrue($this->web->exists('#cart-added .modal-check'), 'チェックアイコン');
        self::assertTrue($this->web->exists('#cart-added .modal-item img'), '商品画像');
        self::assertNotSame('rgba(0, 0, 0, 0)', $this->web->find('#cart-added')->cssValue('background-color'), '背面が暗転');
        self::assertSame('カートに追加済み', $this->web->find('.buy-row button')->text());
    }

    public function test_U03a_002(): void
    {
        $this->loginMember('A');
        $this->addToCart(SpecFixtures::BLOCKFIELD);
        $this->addToCart(SpecFixtures::NEONSIGHT);
        $modal = $this->web->find('#cart-added')->text();
        self::assertStringContainsString('カート内の商品：2点', $modal);
        self::assertStringContainsString('小計 ¥5,780', $modal);
    }

    public function test_U03a_003(): void
    {
        $this->loginMember('A');
        $this->addToCart(SpecFixtures::BLOCKFIELD);
        $this->clickAndWait('#cart-added a[href="cart.php"]');
        self::assertSame('cart.php', $this->path());
        self::assertStringContainsString('ブロックフィールド開拓記', $this->body());
    }

    public function test_U03a_004(): void
    {
        $this->loginMember('A');
        $this->addToCart(SpecFixtures::BLOCKFIELD);
        $this->clickAndWait('#cart-added a[href="search.php"]');
        self::assertSame('search.php', $this->path());
    }

    public function test_U03a_005(): void
    {
        $this->loginMember('A');
        $this->addToCart(SpecFixtures::BLOCKFIELD);
        // 背景クリック・Esc では閉じない
        $this->web->script('var o = document.getElementById("cart-added"); o.dispatchEvent(new MouseEvent("click", {bubbles: true})); return true;');
        $this->web->script('document.dispatchEvent(new KeyboardEvent("keydown", {key: "Escape", bubbles: true})); return true;');
        usleep(300_000);
        self::assertTrue($this->web->find('#cart-added')->isDisplayed(), '背景クリック・Esc では閉じない');
        // ×で閉じて同じ商品詳細に戻る
        $this->clickAndWait('#cart-added .modal-close');
        self::assertFalse($this->web->exists('#cart-added'), '×で閉じる');
        self::assertSame('product.php?id=' . SpecFixtures::BLOCKFIELD, $this->path());
    }

    public function test_U03a_006(): void
    {
        $this->loginMember('A');
        $this->open('product.php?id=' . SpecFixtures::BLOCKFIELD);
        self::assertSame(0, $this->cartCount());
        $this->press('カートに追加');
        self::assertSame(1, $this->cartCount());
        $this->addToCart(SpecFixtures::NEONSIGHT);
        self::assertSame(2, $this->cartCount(), '点数と一致して増える');
    }
}
