<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Support;

/**
 * WebDriver が返した 1 つの要素。
 */
final class WebElement
{
    public function __construct(private readonly WebDriver $driver, public readonly string $id)
    {
    }

    public function click(): void
    {
        $this->driver->elementCommand('POST', $this->id, '/click', []);
    }

    /** 入力欄へ文字を打つ。input[type=file] には絶対パスを渡すとファイル選択になる。 */
    public function type(string $text): void
    {
        $this->driver->elementCommand('POST', $this->id, '/value', ['text' => $text]);
    }

    public function clear(): void
    {
        $this->driver->elementCommand('POST', $this->id, '/clear', []);
    }

    /**
     * 入力欄に値を入れる。Safari の sendKeys は日本語や連続入力で文字が落ちることがある（12/2 実測：「花子」→「子」）ため、
     * 値を直接入れて input・change イベントを起こす（ページの JS からは手入力と同じに見える）。
     */
    public function fill(string $text): void
    {
        $this->driver->script(
            'var e = arguments[0]; e.focus(); e.value = arguments[1];'
            . ' e.dispatchEvent(new Event("input", {bubbles: true})); e.dispatchEvent(new Event("change", {bubbles: true}));'
            . ' return e.value;',
            [$this->reference(), $text],
        );
    }

    public function text(): string
    {
        return (string) $this->driver->elementCommand('GET', $this->id, '/text');
    }

    public function attribute(string $name): ?string
    {
        $value = $this->driver->elementCommand('GET', $this->id, '/attribute/' . rawurlencode($name));
        return $value === null ? null : (string) $value;
    }

    public function property(string $name): mixed
    {
        return $this->driver->elementCommand('GET', $this->id, '/property/' . rawurlencode($name));
    }

    /** 画面に見えているか（Safari は /displayed コマンドが無いので、スクリプトで大きさと visibility を見る） */
    public function isDisplayed(): bool
    {
        return $this->driver->script(
            'var e = arguments[0]; var s = getComputedStyle(e);'
            . ' return s.visibility !== "hidden" && s.display !== "none" && e.getClientRects().length > 0;',
            [$this->reference()],
        ) === true;
    }

    public function isEnabled(): bool
    {
        return (bool) $this->driver->elementCommand('GET', $this->id, '/enabled');
    }

    public function isSelected(): bool
    {
        return (bool) $this->driver->elementCommand('GET', $this->id, '/selected');
    }

    /** @return array{x: float, y: float, width: float, height: float} */
    public function rect(): array
    {
        $rect = (array) $this->driver->elementCommand('GET', $this->id, '/rect');
        return [
            'x' => (float) ($rect['x'] ?? 0), 'y' => (float) ($rect['y'] ?? 0),
            'width' => (float) ($rect['width'] ?? 0), 'height' => (float) ($rect['height'] ?? 0),
        ];
    }

    public function cssValue(string $property): string
    {
        return (string) $this->driver->elementCommand('GET', $this->id, '/css/' . rawurlencode($property));
    }

    /** @return array<string, string> スクリプト引数として渡すための参照 */
    public function reference(): array
    {
        return WebDriver::elementReference($this->id);
    }
}
