<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Support;

use RuntimeException;

/**
 * macOS 標準の safaridriver（W3C WebDriver）を curl で操作する最小クライアント。
 * テスト仕様書の「自動可＝ブラウザの自動操作」を実ブラウザ（Safari）で行うために使う。新しいパッケージは入れない。
 *
 * 前提（README 参照）：Safari の「リモートオートメーションを許可」、`sudo safaridriver --enable`、
 * そして Safari を完全に終了しておくこと（起動中だとセッション作成が時間切れになる）。
 * Safari の WebDriver は同時に 1 セッションだけなので、テストは逐次実行する。
 */
final class WebDriver
{
    private const ELEMENT_KEY = 'element-6066-11e4-a52e-4f735466cecf';
    private const STARTUP_TIMEOUT_SECONDS = 10;
    private const SESSION_TIMEOUT_SECONDS = 60;
    private const COMMAND_TIMEOUT_SECONDS = 30;

    /** @var resource|null */
    private static $process = null;
    private static ?string $driverUrl = null;
    private static ?self $shared = null;

    private function __construct(private readonly string $sessionUrl)
    {
    }

    /** 全テストで 1 つのセッションを共有する（Safari は 1 セッションのみ）。 */
    public static function shared(): self
    {
        if (self::$shared !== null && !self::$shared->isAlive()) {
            // 自動操作の窓が閉じられた・Safari が落ちた：セッションを作り直す（以降のケースが巻き添えで落ちないように）
            self::shutdown();
        }
        if (self::$shared === null) {
            self::$shared = self::createSession();
            register_shutdown_function([self::class, 'shutdown']);
        }
        return self::$shared;
    }

    private function isAlive(): bool
    {
        try {
            $this->command('GET', '/url');
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    public static function shutdown(): void
    {
        if (self::$shared !== null) {
            try {
                self::call('DELETE', self::$shared->sessionUrl, null, self::COMMAND_TIMEOUT_SECONDS);
            } catch (RuntimeException) {
                // 終了時の後片付けなので、失敗してもプロセス停止へ進む
            }
            self::$shared = null;
        }
        if (is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
        }
        self::$process = null;
        self::$driverUrl = null;
    }

    private static function createSession(): self
    {
        $driverUrl = self::startDriver();
        $value = self::call('POST', $driverUrl . '/session', [
            'capabilities' => ['alwaysMatch' => ['browserName' => 'safari']],
        ], self::SESSION_TIMEOUT_SECONDS);
        $sessionId = is_array($value) ? (string) ($value['sessionId'] ?? '') : '';
        if ($sessionId === '') {
            throw new RuntimeException('safaridriver のセッションを作れませんでした（環境不備。Safari を終了してから再実行）');
        }
        return new self($driverUrl . '/session/' . $sessionId);
    }

    private static function startDriver(): string
    {
        if (self::$driverUrl !== null) {
            return self::$driverUrl;
        }
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            throw new RuntimeException("空きポートを取得できませんでした: {$errstr}");
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $port = (int) substr($name, strrpos($name, ':') + 1);

        $logFile = sys_get_temp_dir() . '/playduo-safaridriver.log';
        $process = proc_open(
            ['/usr/bin/safaridriver', '-p', (string) $port],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
            $pipes,
        );
        if (!is_resource($process)) {
            throw new RuntimeException('safaridriver を起動できませんでした');
        }
        self::$process = $process;
        $url = "http://127.0.0.1:{$port}";
        $deadline = microtime(true) + self::STARTUP_TIMEOUT_SECONDS;
        while (microtime(true) < $deadline) {
            $conn = @stream_socket_client("tcp://127.0.0.1:{$port}", $e, $s, 0.2);
            if ($conn !== false) {
                fclose($conn);
                self::$driverUrl = $url;
                return $url;
            }
            usleep(100_000);
        }
        self::shutdown();
        throw new RuntimeException('safaridriver が時間内に起動しませんでした');
    }

    /** @param array<string, mixed>|null $body */
    private static function call(string $method, string $url, ?array $body, int $timeout): mixed
    {
        $ch = curl_init($url);
        $options = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }
        curl_setopt_array($ch, $options);
        $raw = curl_exec($ch);
        if ($raw === false) {
            $error = curl_error($ch);
            throw new RuntimeException("WebDriver {$method} {$url} に失敗: {$error}");
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded) || !array_key_exists('value', $decoded)) {
            throw new RuntimeException("WebDriver の応答が不正です: {$raw}");
        }
        $value = $decoded['value'];
        if (is_array($value) && isset($value['error'])) {
            throw new WebDriverError((string) $value['error'], (string) ($value['message'] ?? ''));
        }
        return $value;
    }

    /** @param array<string, mixed>|null $body */
    private function command(string $method, string $path, ?array $body = null): mixed
    {
        if ($method === 'POST' && $body === null) {
            $body = [];
        }
        return self::call($method, $this->sessionUrl . $path, $body, self::COMMAND_TIMEOUT_SECONDS);
    }

    public function open(string $url): void
    {
        $this->command('POST', '/url', ['url' => $url]);
    }

    public function currentUrl(): string
    {
        return (string) $this->command('GET', '/url');
    }

    public function title(): string
    {
        return (string) $this->command('GET', '/title');
    }

    public function source(): string
    {
        return (string) $this->command('GET', '/source');
    }

    public function find(string $css): WebElement
    {
        $value = $this->command('POST', '/element', ['using' => 'css selector', 'value' => $css]);
        return new WebElement($this, self::elementId($value));
    }

    /** @return list<WebElement> */
    public function findAll(string $css): array
    {
        $values = $this->command('POST', '/elements', ['using' => 'css selector', 'value' => $css]);
        $elements = [];
        foreach ((array) $values as $value) {
            $elements[] = new WebElement($this, self::elementId($value));
        }
        return $elements;
    }

    public function exists(string $css): bool
    {
        return $this->findAll($css) !== [];
    }

    /** @param list<mixed> $args */
    public function script(string $script, array $args = []): mixed
    {
        return $this->command('POST', '/execute/sync', ['script' => $script, 'args' => $args]);
    }

    /** ページ全体の表示テキスト（document.body.innerText） */
    public function bodyText(): string
    {
        return (string) $this->script('return document.body ? document.body.innerText : "";');
    }

    public function setWindowSize(int $width, int $height): void
    {
        $this->command('POST', '/window/rect', ['width' => $width, 'height' => $height]);
    }

    /** CSS の判定に使われるビューポート幅（ウィンドウ外形ではない） */
    public function viewportWidth(): int
    {
        return (int) $this->script('return window.innerWidth;');
    }

    /** ビューポート幅が $width になるようウィンドウ幅を合わせる */
    public function setViewportWidth(int $width, int $height = 900): void
    {
        $this->setWindowSize($width, $height);
        $diff = $width - $this->viewportWidth();
        if ($diff !== 0) {
            $this->setWindowSize($width + $diff, $height);
        }
    }

    public function back(): void
    {
        $this->command('POST', '/back');
    }

    public function refresh(): void
    {
        $this->command('POST', '/refresh');
    }

    public function deleteAllCookies(): void
    {
        $this->command('DELETE', '/cookie');
    }

    /** @return list<array<string, mixed>> */
    public function cookies(): array
    {
        return array_values((array) $this->command('GET', '/cookie'));
    }

    /** Cookie・localStorage・sessionStorage を消す（ケースごとの初期化）。同じオリジンのページを開いてから消す。 */
    public function resetBrowserState(string $baseUrl): void
    {
        $this->open($baseUrl . '/assets/css/style.css');
        $this->deleteAllCookies();
        $this->script('try { localStorage.clear(); sessionStorage.clear(); } catch (e) {} return true;');
    }

    public function alertText(): ?string
    {
        try {
            return (string) $this->command('GET', '/alert/text');
        } catch (WebDriverError $e) {
            if ($e->errorCode === 'no such alert') {
                return null;
            }
            throw $e;
        }
    }

    public function acceptAlert(): void
    {
        $this->command('POST', '/alert/accept');
    }

    public function dismissAlert(): void
    {
        $this->command('POST', '/alert/dismiss');
    }

    public function screenshot(string $path): void
    {
        $png = base64_decode((string) $this->command('GET', '/screenshot'), true);
        if ($png === false) {
            throw new RuntimeException('スクリーンショットを取得できませんでした');
        }
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $png);
    }

    /** 条件が真になるまで待つ（遷移・JS の反映待ち） */
    public function waitUntil(callable $condition, float $seconds = 5.0): bool
    {
        $deadline = microtime(true) + $seconds;
        do {
            if ($condition($this) === true) {
                return true;
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);
        return false;
    }

    /**
     * @internal WebElement から使う
     * @param array<string, mixed>|null $body
     */
    public function elementCommand(string $method, string $elementId, string $path, ?array $body = null): mixed
    {
        return $this->command($method, '/element/' . $elementId . $path, $body);
    }

    /** @return array<string, string> スクリプト引数として要素を渡すときの参照 */
    public static function elementReference(string $elementId): array
    {
        return [self::ELEMENT_KEY => $elementId];
    }

    private static function elementId(mixed $value): string
    {
        if (!is_array($value) || !isset($value[self::ELEMENT_KEY])) {
            throw new RuntimeException('要素の参照が不正です');
        }
        return (string) $value[self::ELEMENT_KEY];
    }
}
