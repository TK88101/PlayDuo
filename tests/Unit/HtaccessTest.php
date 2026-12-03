<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * .htaccess の遮断ルールが、開発用フォルダだけを塞いで画面用の資産（assets/js/vendor など）を塞がないこと。
 * php -S は .htaccess を読まないので HTTP シナリオテストでは確かめられない（11/9 に QR が出ない事故があった）。
 */
final class HtaccessTest extends TestCase
{
    private static function blockPattern(): string
    {
        $htaccess = (string) file_get_contents(__DIR__ . '/../../.htaccess');
        self::assertSame(1, preg_match('/^RewriteRule\s+(\S+)\s+-\s+\[([^\]]*R=404[^\]]*)\]/m', $htaccess, $m), 'RewriteRule が見つからない');
        // macOS・Windows のファイルシステムは大文字小文字を区別しないので、NC（区別しない）が無いと DOWNLOADS/ で抜けられる
        return '#' . $m[1] . '#' . (preg_match('/(^|,)NC(,|$)/', $m[2]) === 1 ? 'i' : '');
    }

    /** @return array<string, array{string, bool}> */
    public static function paths(): array
    {
        return [
            'composer vendor'   => ['vendor/autoload.php', true],
            'tests'             => ['tests/bootstrap.php', true],
            'sql seed'          => ['sql/seed.sql', true],
            'docs'              => ['docs/plans/x.md', true],
            'git'               => ['.git/config', true],
            'downloads'         => ['downloads/g01.zip', true],
            'downloads 大文字'  => ['DOWNLOADS/g01.zip', true],   // セキュリティ評審 HIGH-1（大文字で .htaccess を抜けられた）
            'sql 大文字'        => ['SQL/schema.sql', true],
            'git 大文字'        => ['.GIT/HEAD', true],   // 配布ファイルは download.php だけが送る（Plan 2026-11-26 §2.3）
            'qrcode library'    => ['assets/js/vendor/qrcode.min.js', false],
            'game image'        => ['assets/games/both/fps/g02_cover.png', false],
            'page'              => ['register.php', false],
            'similar file name' => ['vendors.php', false],
        ];
    }

    #[DataProvider('paths')]
    public function testOnlyDevelopmentFoldersAreBlocked(string $path, bool $blocked): void
    {
        self::assertSame($blocked, preg_match(self::blockPattern(), $path) === 1, $path);
    }

    public function testDirectoryListingIsDisabled(): void
    {
        $htaccess = (string) file_get_contents(__DIR__ . '/../../.htaccess');
        self::assertMatchesRegularExpression('/^Options -Indexes$/m', $htaccess);
    }

    /**
     * 本番（lolipop）の http を https へ送る。対象は本番ホストだけ（localhost・LAN IP の開発は http のまま）。
     * 送り先は固定の本番ホスト（Host ヘッダを信用しない）。302 にするのは、誤りがあっても戻せるようにするため。
     * php -S は .htaccess を読まないので、Apache での動作は XAMPP と本番で curl 確認する。
     */
    public function testProductionHttpIsRedirectedToHttps(): void
    {
        $htaccess = (string) file_get_contents(__DIR__ . '/../../.htaccess');
        $rule = "RewriteCond %{HTTP_HOST} ^aso-2501268\\.main\\.jp(?::80)?$ [NC]\n"
            . "RewriteCond %{HTTPS} !=on\n"
            . "RewriteRule ^ https://aso-2501268.main.jp%{REQUEST_URI} [R=302,L]\n";
        $ruleAt = strpos($htaccess, $rule);
        self::assertNotFalse($ruleAt, 'https へのリダイレクト規則が見つからない');

        // 開発用フォルダの 404 より先に https へ送る（http のまま 404 を返さない）
        $blockAt = strpos($htaccess, 'R=404');
        self::assertNotFalse($blockAt);
        self::assertLessThan($blockAt, $ruleAt);
    }

    /** lolipop のモジュール版 PHP は php.ini（expose_php）を変えられないので、Apache 側でヘッダを消す */
    public function testPhpVersionHeaderIsRemoved(): void
    {
        $htaccess = (string) file_get_contents(__DIR__ . '/../../.htaccess');
        self::assertStringContainsString(
            "<IfModule mod_headers.c>\n    Header unset X-Powered-By\n    Header always unset X-Powered-By\n</IfModule>\n",
            $htaccess,
        );
    }
}
