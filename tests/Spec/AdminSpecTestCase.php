<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use PlayDuo\Tests\Support\TestDb;

/**
 * テスト仕様書（管理画面）のケースの基底。データは管理画面仕様書「5. テストデータ」（SpecFixtures::loadAdmin）。
 */
abstract class AdminSpecTestCase extends SpecTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TestDb::truncateAll($this->pdo);
        SpecFixtures::loadAdmin($this->pdo);
    }

    /** 管理画面仕様書の会員（1〜5＝M0001〜M0005）で会員サイトにログインする */
    protected function loginAdminMember(int $no): void
    {
        $this->open('login.php');
        $this->fill('email', SpecFixtures::ADMIN_MEMBERS[$no - 1][1]);
        $this->fill('password', SpecFixtures::PASSWORD);
        $this->press('ログイン');
        self::assertTrue($this->waitForText('ログアウト'), "M000{$no} でログインできない");
    }

    /** 商品管理一覧の行（ID 列が $code の行）の表示 */
    protected function productRow(string $code): string
    {
        return (string) $this->web->script(<<<'JS'
            var code = arguments[0];
            var row = Array.from(document.querySelectorAll('tbody tr')).find(function (r) { return r.cells[0].textContent.trim() === code; });
            return row ? row.innerText : '';
            JS, [$code]);
    }

    protected function publicFlag(int $productId): int
    {
        return (int) $this->scalar('SELECT public_flag FROM products WHERE product_id = ?', [$productId]);
    }
}
