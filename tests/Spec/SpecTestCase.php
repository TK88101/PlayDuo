<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use PDO;
use PHPUnit\Framework\TestCase;
use PlayDuo\Tests\Support\AppServer;
use PlayDuo\Tests\Support\TestDb;
use PlayDuo\Tests\Support\WebDriver;
use PlayDuo\Tests\Support\WebElement;
use Throwable;

/**
 * テスト仕様書の 1 ケース＝1 メソッド（test_U04_001 → U04-001）。Safari を実際に操作して確かめる。
 * 各ケースの前に、ブラウザ（Cookie・Storage）・DB（仕様書のテストデータ）・アップロード生成物を初期状態に戻す。
 * 各ケースの最後の画面を build/spec-evidence/<テストID>.png に残す（証跡）。
 */
abstract class SpecTestCase extends TestCase
{
    protected const ROOT = __DIR__ . '/../..';
    private const EVIDENCE_DIR = __DIR__ . '/../../build/spec-evidence';
    private const DESKTOP_WIDTH = 1280;
    private const PAGE_LOAD_WAIT_SECONDS = 2.0;

    protected PDO $pdo;
    protected WebDriver $web;
    protected string $base;

    protected function setUp(): void
    {
        self::removeGeneratedFiles();
        $this->pdo = TestDb::pdo();
        TestDb::truncateAll($this->pdo);
        SpecFixtures::load($this->pdo);
        $this->base = AppServer::baseUrl();
        $this->web = WebDriver::shared();
        $this->web->setViewportWidth(self::DESKTOP_WIDTH);
        $this->web->resetBrowserState($this->base);
    }

    protected function tearDown(): void
    {
        try {
            $this->web->screenshot(self::EVIDENCE_DIR . '/' . $this->specId() . '.png');
        } catch (Throwable) {
            // 証跡の保存に失敗してもケースの判定は変えない
        }
        self::removeGeneratedFiles();
    }

    /** test_U06a_001 → U06a-001 */
    protected function specId(): string
    {
        $name = (string) preg_replace('/^test_/', '', $this->name());
        return (string) preg_replace('/_(\d{3})$/', '-$1', $name);
    }

    /** 管理画面の登録で作られたファイルだけを消す（既存の配布物 downloads/g*.zip は消さない） */
    private static function removeGeneratedFiles(): void
    {
        $generated = [
            ...(glob(self::ROOT . '/assets/games/uploads/p*') ?: []),
            ...(glob(self::ROOT . '/downloads/p*.zip') ?: []),
        ];
        foreach ($generated as $file) {
            unlink($file);
        }
    }

    // ---- 画面操作 ----

    protected function open(string $path): void
    {
        $this->web->open($this->base . '/' . ltrim($path, '/'));
        $this->waitForReady();
    }

    /** 読み込みが終わるまで待つ（Safari はクリック後の遷移完了を待たずに応答を返すことがある） */
    protected function waitForReady(): void
    {
        $this->web->waitUntil(static function (WebDriver $w): bool {
            try {
                return $w->script('return document.readyState === "complete";') === true;
            } catch (Throwable) {
                return false;
            }
        }, self::PAGE_LOAD_WAIT_SECONDS);
    }

    /**
     * 画面が切り替わる操作をして、新しい画面の読み込み完了まで待つ。
     * Safari は URL を先に変えてから中身を差し替えるので、旧ページに目印を付けて「目印が消えた」ことで判定する。
     */
    protected function navigateBy(callable $action): void
    {
        $this->web->script('window.__specOldPage = true; return true;');
        $action();
        $this->web->waitUntil(static function (WebDriver $w): bool {
            try {
                return $w->script('return window.__specOldPage !== true && document.readyState === "complete";') === true;
            } catch (Throwable) {
                return false;
            }
        }, 5.0);
    }

    /** 要素をクリックし、新しい画面の読み込み完了まで待つ */
    protected function clickAndWait(string $css): void
    {
        $this->navigateBy(fn () => $this->web->find($css)->click());
    }

    /** 現在の画面（"login.php" や "mypage.php?id=5" の形） */
    protected function path(): string
    {
        $url = $this->web->currentUrl();
        $path = ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $query = parse_url($url, PHP_URL_QUERY);
        return is_string($query) ? $path . '?' . $query : $path;
    }

    protected function body(): string
    {
        return $this->web->bodyText();
    }

    protected function field(string $name): WebElement
    {
        return $this->web->find('[name="' . $name . '"]');
    }

    protected function fill(string $name, string $value): void
    {
        $this->field($name)->fill($value);
    }

    /** select を value で選ぶ */
    protected function select(string $name, string $value): void
    {
        $this->web->script(
            'var s = document.querySelector(\'[name="\' + arguments[0] + \'"]\'); s.value = arguments[1];'
            . ' s.dispatchEvent(new Event("change", {bubbles: true})); return s.value;',
            [$name, $value],
        );
    }

    /** 表示テキストが一致するボタンを押し、画面が切り替わる場合は読み込みまで待つ */
    protected function press(string $label): void
    {
        $this->clickByText('button, input[type="submit"]', $label);
    }

    /** 表示テキストが一致するリンクを押す */
    protected function clickLink(string $label): void
    {
        $this->clickByText('a', $label);
    }

    private function clickByText(string $css, string $label): void
    {
        foreach ($this->web->findAll($css) as $element) {
            $text = trim($element->text() !== '' ? $element->text() : (string) $element->attribute('value'));
            if ($text !== $label || !$element->isDisplayed()) {
                continue;
            }
            $this->web->script('window.__specOldPage = true; return true;');
            $element->click();
            $this->waitForNewPage();
            return;
        }
        self::fail("「{$label}」が見つかりません（{$css}）");
    }

    /** 押した結果ページが切り替わったら読み込み完了まで待つ。切り替わらない操作では待ち時間だけ過ぎる */
    private function waitForNewPage(): void
    {
        $this->web->waitUntil(static function (WebDriver $w): bool {
            try {
                return $w->script('return window.__specOldPage !== true && document.readyState === "complete";') === true;
            } catch (Throwable) {
                return false;
            }
        }, self::PAGE_LOAD_WAIT_SECONDS);
    }

    /** 本文に文字列が出るまで待つ */
    protected function waitForText(string $text, float $seconds = 5.0): bool
    {
        return $this->web->waitUntil(static fn (WebDriver $w): bool => str_contains($w->bodyText(), $text), $seconds);
    }

    /** 入力欄の下（ラベル・fieldset・.field の直後）に出るエラー文。無ければ null */
    protected function fieldError(string $name): ?string
    {
        $text = $this->web->script(<<<'JS'
            var el = document.querySelector('[name="' + arguments[0] + '"]');
            if (!el) { return null; }
            var anchor = el.closest('label, fieldset, .field') || el;
            var inner = anchor.matches('.field') ? anchor.querySelector('.error') : null;
            if (inner) { return inner.textContent.trim(); }
            var next = anchor.nextElementSibling;
            return next && next.classList.contains('error') ? next.textContent.trim() : null;
            JS, [$name]);
        return is_string($text) ? $text : null;
    }

    /** @return list<string> 画面上のエラー文（.error）すべて */
    protected function errors(): array
    {
        return array_values(array_map('strval', (array) $this->web->script(
            'return Array.from(document.querySelectorAll(".error")).map(function (e) { return e.textContent.trim(); });',
        )));
    }

    /** HTML5 の入力チェック（ブラウザの吹き出し）で、その欄が送信を止めているか */
    protected function browserBlocks(string $name): bool
    {
        return $this->web->script(
            'var el = document.querySelector(\'[name="\' + arguments[0] + \'"]\'); return !!el && !el.checkValidity();',
            [$name],
        ) === true;
    }

    // ---- ログイン ----

    protected function loginMember(string $key, string $password = SpecFixtures::PASSWORD): void
    {
        $this->open('login.php');
        $this->fill('email', SpecFixtures::email($key));
        $this->fill('password', $password);
        $this->press('ログイン');
        self::assertTrue($this->waitForText('ログアウト'), "会員{$key} でログインできない: " . $this->body());
    }

    protected function loginAdmin(): void
    {
        $this->open('admin/login.php');
        $this->fill('login_id', SpecFixtures::ADMIN_ID);
        $this->fill('password', SpecFixtures::ADMIN_PASSWORD);
        $this->press('ログイン');
        self::assertTrue($this->waitForText('管理メニュー'), '管理者でログインできない: ' . $this->body());
    }

    // ---- DB ----

    /** @param list<mixed> $params */
    protected function scalar(string $sql, array $params = []): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    /**
     * @param list<mixed> $params
     * @return array<string, mixed>|null
     */
    protected function row(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}
