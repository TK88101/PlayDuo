<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use PDO;
use PHPUnit\Framework\TestCase;
use PlayDuo\Tests\Support\AppServer;
use PlayDuo\Tests\Support\ShopFixtures;
use PlayDuo\Tests\Support\TestDb;
use PlayDuo\Tests\Support\WebDriver;

/**
 * 仕様書のケースに入る前の関門：Safari の自動操作で使う機能がこの Mac で動くかを確かめる。
 * ここが落ちたら環境不備（ケースの NG ではない）。
 */
final class SmokeGateTest extends TestCase
{
    private const MEMBER_EMAIL = 'smoke@example.com';
    private const MEMBER_PASSWORD = 'abc12345';

    private PDO $pdo;
    private WebDriver $web;
    private string $base;

    protected function setUp(): void
    {
        $this->pdo = TestDb::pdo();
        TestDb::truncateAll($this->pdo);
        $this->base = AppServer::baseUrl();
        $this->web = WebDriver::shared();
        $this->web->setViewportWidth(1280);
        $this->web->resetBrowserState($this->base);
    }

    public function testFormInputClickAndScript(): void
    {
        $this->web->open($this->base . '/login.php');
        $email = $this->web->find('input[name="email"]');
        $email->fill('someone@example.com');
        self::assertSame('someone@example.com', $email->property('value'));
        self::assertSame(2, (int) $this->web->script('return arguments[0] + 1;', [1]));
    }

    public function testViewportWidthCanBeSet(): void
    {
        $this->web->open($this->base . '/index.php');
        foreach ([375, 768, 1280] as $width) {
            $this->web->setViewportWidth($width);
            self::assertSame($width, $this->web->viewportWidth(), "ビューポート {$width}px");
        }
    }

    public function testMemberLoginThroughBrowser(): void
    {
        ShopFixtures::insertMember($this->pdo, self::MEMBER_EMAIL);
        $this->loginAsMember();
    }

    public function testClipboardCopyReachesSystemClipboard(): void
    {
        $this->web->open($this->base . '/index.php');
        $marker = 'playduo-smoke-' . bin2hex(random_bytes(4));
        // register_recovery.php と同じ execCommand('copy') の方法を、クリック（ユーザー操作）から呼ぶ
        $this->web->script(<<<'JS'
            window.__smokeText = arguments[0];
            var b = document.createElement('button');
            b.id = 'smoke-copy'; b.textContent = 'copy';
            b.addEventListener('click', function () {
                var a = document.createElement('textarea');
                a.value = window.__smokeText; document.body.appendChild(a);
                a.select(); document.execCommand('copy'); a.remove();
            });
            document.body.prepend(b);
            return true;
            JS, [$marker]);
        $this->web->find('#smoke-copy')->click();
        $clip = '';
        $deadline = microtime(true) + 3;
        while (microtime(true) < $deadline && $clip !== $marker) {
            $clip = trim((string) shell_exec('pbpaste'));
            usleep(100_000);
        }
        self::assertSame($marker, $clip, 'Safari のコピーが macOS のクリップボードに届く');
    }

    public function testBlobDownloadIsSavedToDownloads(): void
    {
        $this->web->open($this->base . '/index.php');
        $name = 'playduo-smoke-' . bin2hex(random_bytes(4)) . '.txt';
        $this->web->script(<<<'JS'
            window.__smokeName = arguments[0];
            var b = document.createElement('button');
            b.id = 'smoke-save'; b.textContent = 'save';
            b.addEventListener('click', function () {
                var url = URL.createObjectURL(new Blob(['smoke'], { type: 'text/plain' }));
                var a = document.createElement('a'); a.href = url; a.download = window.__smokeName;
                document.body.appendChild(a); a.click(); a.remove();
            });
            document.body.prepend(b);
            return true;
            JS, [$name]);
        $this->web->find('#smoke-save')->click();
        $path = (string) getenv('HOME') . '/Downloads/' . $name;
        $saved = $this->waitForFile($path);
        if ($saved) {
            unlink($path);
        }
        self::assertTrue($saved, "Blob の保存が ~/Downloads に届く（{$path}）");
    }

    public function testServerZipDownloadIsSaved(): void
    {
        ShopFixtures::insertAllProducts($this->pdo);
        // フィクスチャの file_path（downloads/g5.zip）は実在しないので、リポジトリにある配布物を指す
        $this->pdo->prepare('UPDATE products SET file_path = ? WHERE product_id = ?')
            ->execute(['downloads/g05.zip', ShopFixtures::BLOCKFIELD]);
        $memberId = ShopFixtures::insertMember($this->pdo, self::MEMBER_EMAIL);
        ShopFixtures::purchase($this->pdo, $memberId, ShopFixtures::BLOCKFIELD);
        $this->loginAsMember();

        $path = (string) getenv('HOME') . '/Downloads/g05.zip';
        self::assertFileDoesNotExist($path, '既存の g05.zip があると判定できない');
        $this->web->open($this->base . '/mypage.php?id=' . ShopFixtures::BLOCKFIELD);
        $this->web->find('a[href^="download.php"]')->click();
        $saved = $this->waitForFile($path);
        if ($saved) {
            self::assertSame('PK', substr((string) file_get_contents($path), 0, 2));
            unlink($path);
        }
        self::assertTrue($saved, 'ZIP のダウンロードが ~/Downloads に届く');
    }

    public function testFileInputAcceptsAbsolutePath(): void
    {
        ShopFixtures::insertAdmin($this->pdo);
        $this->web->open($this->base . '/admin/login.php');
        $this->web->find('input[name="login_id"]')->fill('admin');
        $this->web->find('input[name="password"]')->fill('admin1234');
        $this->web->find('form button[type="submit"], form input[type="submit"]')->click();
        self::assertTrue($this->web->waitUntil(fn (WebDriver $w) => str_contains($w->bodyText(), '管理メニュー')));

        $png = sys_get_temp_dir() . '/playduo-smoke.png';
        imagepng(imagecreatetruecolor(8, 6), $png);
        $this->web->open($this->base . '/admin/product_edit.php');
        $input = $this->web->find('input[type="file"][accept^="image"]');
        $input->type($png);
        self::assertSame(1, (int) $this->web->script('return arguments[0].files.length;', [$input->reference()]));
        unlink($png);
    }

    public function testScreenshotIsSaved(): void
    {
        $this->web->open($this->base . '/index.php');
        $path = dirname(__DIR__, 2) . '/build/spec-evidence/smoke.png';
        $this->web->screenshot($path);
        self::assertSame("\x89PNG", substr((string) file_get_contents($path), 0, 4));
    }

    private function loginAsMember(): void
    {
        $this->web->open($this->base . '/login.php');
        $this->web->find('input[name="email"]')->fill(self::MEMBER_EMAIL);
        $this->web->find('input[name="password"]')->fill(self::MEMBER_PASSWORD);
        $this->web->find('form.auth-form button[type="submit"], form.auth-form input[type="submit"]')->click();
        // URL は新しいページの読み込みより先に変わるので、表示内容（ログアウト）で待つ
        self::assertTrue(
            $this->web->waitUntil(fn (WebDriver $w) => str_contains($w->bodyText(), 'ログアウト')),
            'ログイン後の画面にならない: ' . $this->web->bodyText(),
        );
    }

    private function waitForFile(string $path): bool
    {
        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            clearstatcache();
            if (is_file($path) && filesize($path) > 0) {
                return true;
            }
            usleep(200_000);
        }
        return false;
    }
}
