<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use PlayDuo\Tests\Support\HttpClient;

/**
 * テスト仕様書（利用者）U05 確認・U17 認証アプリ設定・U18 復旧コード。
 * 「別タブ・別ブラウザ」の操作は、Safari とは別のセッション（HttpClient）で行う。
 */
final class U05U17U18RegisterFlowTest extends SpecTestCase
{
    private const EMAIL = 'hanako.yamada@example.com';
    private const PASSWORD = 'Passw0rd1';
    private const DOWNLOADED_CODES = 'PlayDuo_復旧コード.txt';

    private function fillRegister(string $password = self::PASSWORD, string $nickname = 'デュオプレイヤー', string $phone = '090-1234-5678'): void
    {
        $this->open('register.php');
        foreach (['name' => '山田 花子', 'email' => self::EMAIL, 'password' => $password, 'password_confirm' => $password,
            'nickname' => $nickname, 'phone' => $phone] as $name => $value) {
            $this->fill($name, $value);
        }
        foreach (['birth_year' => '2005', 'birth_month' => '4', 'birth_day' => '12'] as $name => $value) {
            $this->select($name, $value);
        }
        $this->press('登録する');
        self::assertSame('register_confirm.php', $this->path());
    }

    private function goToTotp(): string
    {
        $this->fillRegister();
        $this->press('登録する');
        self::assertSame('register_totp.php', $this->path());
        return trim($this->web->find('#totp_secret')->text());
    }

    private function goToRecovery(): string
    {
        $secret = $this->goToTotp();
        $this->fill('totp_code', SpecFixtures::codeFor($secret));
        $this->press('確認する');
        self::assertSame('register_recovery.php', $this->path());
        return $secret;
    }

    private function newMemberCount(): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM members WHERE email = ?', [self::EMAIL]);
    }

    /** 別ブラウザ：同じメールで U04→U05→U17 を通して登録を完了する */
    private function registerInOtherBrowser(): void
    {
        $other = new HttpClient($this->base);
        $token = $other->get('register.php')->csrfToken();
        $other->post('register.php', ['csrf_token' => $token, 'name' => '別 ブラウザ', 'email' => self::EMAIL,
            'password' => self::PASSWORD, 'password_confirm' => self::PASSWORD,
            'birth_year' => '2000', 'birth_month' => '1', 'birth_day' => '1', 'nickname' => '', 'phone' => '']);
        $other->post('register_confirm.php', ['csrf_token' => $token, 'action' => 'register']);
        $page = $other->get('register_totp.php')->body;
        self::assertSame(1, preg_match('/id="totp_secret">([A-Z2-7]+)</', $page, $m));
        $other->post('register_totp.php', ['csrf_token' => $token, 'totp_code' => SpecFixtures::codeFor($m[1])]);
        self::assertSame(1, $this->newMemberCount(), '別ブラウザで登録が完了している');
    }

    // ---- U05 ----

    public function test_U05_001(): void
    {
        $this->fillRegister();
        $body = $this->body();
        foreach (['山田 花子', self::EMAIL, '2005年4月12日', 'デュオプレイヤー', '090-1234-5678'] as $value) {
            self::assertStringContainsString($value, $body);
        }
    }

    public function test_U05_002(): void
    {
        $this->fillRegister('Passw0rd1234');
        self::assertStringContainsString('●●●●●●●●（表示しません）', $this->body());
        self::assertStringNotContainsString('Passw0rd1234', $this->web->source(), '実際の値はページに無い');
        self::assertSame(8, mb_substr_count($this->web->find('.password-mask')->text(), '●'), '桁数（12）は推測できない');
    }

    public function test_U05_003(): void
    {
        $this->fillRegister(self::PASSWORD, '', '');
        self::assertSame(2, substr_count($this->body(), '（未入力）'));
    }

    public function test_U05_004(): void
    {
        $this->fillRegister();
        self::assertStringContainsString('生年月日は登録後に変更できません。内容をご確認ください。', $this->body());
    }

    public function test_U05_005(): void
    {
        $this->fillRegister();
        $this->press('修正する');
        self::assertSame('register.php', $this->path());
        foreach (['name' => '山田 花子', 'email' => self::EMAIL, 'nickname' => 'デュオプレイヤー', 'phone' => '090-1234-5678',
            'birth_year' => '2005', 'birth_month' => '4', 'birth_day' => '12'] as $name => $value) {
            self::assertSame($value, $this->field($name)->property('value'), "{$name} は保持");
        }
        self::assertSame('', $this->field('password')->property('value'));
        self::assertSame('', $this->field('password_confirm')->property('value'));
    }

    public function test_U05_006(): void
    {
        $this->goToTotp();
        self::assertSame(0, $this->newMemberCount(), 'この時点では会員は登録されていない');
    }

    public function test_U05_007(): void
    {
        $this->goToTotp();
        $other = new HttpClient($this->base);
        $token = $other->get('login.php')->csrfToken();
        $res = $other->post('login.php', ['csrf_token' => $token, 'email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertSame(200, $res->status, '別タブのログインは成功しない（リダイレクトしない）');
        self::assertStringContainsString('メールアドレスまたはパスワードが違います', $res->body);
    }

    public function test_U05_008(): void
    {
        $before = (int) $this->scalar('SELECT COUNT(*) FROM recovery_codes');
        $this->goToTotp();
        self::assertSame(0, $this->newMemberCount(), '会員情報の行が増えていない');
        self::assertSame($before, (int) $this->scalar('SELECT COUNT(*) FROM recovery_codes'), '復旧コードの行が増えていない');
    }

    public function test_U05_009(): void
    {
        $this->fillRegister();
        $this->web->script('var b = Array.from(document.querySelectorAll("button")).find(function (x) { return x.value === "register"; }); b.click(); b.click(); return true;');
        self::assertTrue($this->waitForText('認証アプリの設定'), 'U17 が表示される');
        self::assertSame('register_totp.php', $this->path());
        self::assertSame([], $this->errors());
    }

    public function test_U05_010(): void
    {
        $this->goToTotp();
        $this->web->back();
        self::assertTrue($this->waitForText('会員登録（確認）'), '確認画面に戻る');
        $this->press('登録する');
        self::assertSame('register_totp.php', $this->path(), 'U17 が表示される');
        self::assertSame(0, $this->newMemberCount(), '会員は登録されない');
    }

    public function test_U05_011(): void
    {
        $this->open('register_confirm.php');
        self::assertSame('register.php', $this->path(), 'U04 へ誘導される');
        self::assertStringNotContainsString('会員登録（確認）', $this->body());
    }

    public function test_U05_012(): void
    {
        $this->fillRegister();
        $this->registerInOtherBrowser();
        $this->press('登録する');
        self::assertSame('register.php', $this->path(), 'U04 に戻る');
        self::assertStringContainsString('このメールアドレスは登録済みです', $this->body());
        self::assertSame(1, $this->newMemberCount(), '二重登録されない');
    }

    // ---- U17 ----

    public function test_U17_001(): void
    {
        $secret = $this->goToTotp();
        self::assertMatchesRegularExpression('/\A[A-Z2-7]{16,}\z/', $secret, '手入力用の秘密鍵');
        self::assertTrue($this->web->waitUntil(
            fn () => $this->web->script('var q = document.getElementById("qrcode"); return !!q.querySelector("canvas, img");') === true,
        ), 'QR コードが描かれる');
        self::assertTrue($this->field('totp_code')->isDisplayed(), '6桁の入力欄');
        self::assertStringContainsString('確認する', $this->body(), '送信ボタン');
    }

    public function test_U17_002(): void
    {
        $this->goToRecovery();
        $member = $this->row('SELECT member_id, password FROM members WHERE email = ?', [self::EMAIL]);
        self::assertNotNull($member, '会員 1 件が登録される');
        self::assertNotSame(self::PASSWORD, $member['password']);
        self::assertTrue(password_verify(self::PASSWORD, (string) $member['password']), 'パスワードはハッシュで保存');
        $hashes = $this->pdo->query('SELECT code_hash FROM recovery_codes WHERE member_id = ' . (int) $member['member_id'])->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(10, $hashes, '復旧コード 10 件');
        $shown = array_map(static fn ($e) => $e->text(), $this->web->findAll('.recovery-code'));
        foreach ($hashes as $hash) {
            self::assertStringStartsWith('$2y$', (string) $hash, '平文ではない');
            self::assertNotContains($hash, $shown);
        }
    }

    public function test_U17_003(): void
    {
        $this->goToTotp();
        $this->fill('totp_code', '000000');
        $this->press('確認する');
        self::assertSame('register_totp.php', $this->path(), 'U17 に残る');
        self::assertNotNull($this->fieldError('totp_code'), '入力欄の下にエラー');
        self::assertSame(0, $this->newMemberCount());
    }

    public function test_U17_004(): void
    {
        $this->goToTotp();
        foreach (['', '12345', '1234567', 'abcdef', '１２３４５６'] as $code) {
            $this->fill('totp_code', $code);
            $this->press('確認する');
            self::assertSame('register_totp.php', $this->path(), "「{$code}」はエラー");
            self::assertNotNull($this->fieldError('totp_code'), "「{$code}」はエラー表示");
        }
        self::assertSame(0, $this->newMemberCount());
    }

    public function test_U17_005(): void
    {
        $secret = $this->goToTotp();
        $this->fill('totp_code', totp_code($secret, totp_step(time()) - 2));
        $this->press('確認する');
        self::assertSame('register_totp.php', $this->path(), '60秒以上前の6桁はエラー');
        self::assertNotNull($this->fieldError('totp_code'));

        $this->fill('totp_code', totp_code($secret, totp_step(time()) - 1));
        $this->press('確認する');
        self::assertSame('register_recovery.php', $this->path(), '直前（30秒前）の6桁は通る');
    }

    public function test_U17_006(): void
    {
        $this->open('register_totp.php');
        self::assertSame('register.php', $this->path());
    }

    public function test_U17_007(): void
    {
        $secret = $this->goToTotp();
        $this->fill('totp_code', SpecFixtures::codeFor($secret));
        $this->web->script('var b = document.querySelector(".auth-form button[type=submit]"); b.click(); b.click(); return true;');
        self::assertTrue($this->waitForText('復旧コード'), 'U18 が表示される');
        self::assertSame(1, $this->newMemberCount(), '会員は 1 件のみ');

        // Safari の戻るは U17 ではなく U05 に戻る（POST のあとのリダイレクトで U17 の履歴が置き換わる。12/2 実測）。
        // 戻った画面で送信し直す（U17 なら 6 桁を、U05 なら「登録する」を押す）
        $this->web->back();
        $this->web->waitUntil(fn () => in_array($this->path(), ['register_totp.php', 'register_confirm.php', 'register.php'], true));
        if ($this->web->exists('[name="totp_code"]')) {
            $this->fill('totp_code', SpecFixtures::codeFor($secret));
            $this->press('確認する');
        } elseif ($this->path() === 'register_confirm.php') {
            $this->press('登録する');
        }
        self::assertSame('register.php', $this->path(), '戻ったあとの送信では U04 へ');
        self::assertSame(1, $this->newMemberCount());
    }

    public function test_U17_008(): void
    {
        $secret = $this->goToTotp();
        $this->registerInOtherBrowser();
        $this->fill('totp_code', SpecFixtures::codeFor($secret));
        $this->press('確認する');
        self::assertSame('register.php', $this->path(), 'U04 に戻る');
        self::assertStringContainsString('このメールアドレスは登録済みです', $this->body());
        self::assertSame(1, $this->newMemberCount(), '二重登録されない');
    }

    public function test_U17_009(): void
    {
        $secret = $this->goToTotp();
        $status = $this->web->script(<<<'JS'
            var form = document.querySelector('.auth-form');
            var data = new FormData(form);
            data.set('totp_code', arguments[0]);
            data.set('csrf_token', 'tampered');
            var xhr = new XMLHttpRequest();
            xhr.open('POST', location.href, false);
            xhr.send(new URLSearchParams(data));
            var bad = xhr.status;
            data.delete('csrf_token');
            xhr.open('POST', location.href, false);
            xhr.send(new URLSearchParams(data));
            return [bad, xhr.status];
            JS, [SpecFixtures::codeFor($secret)]);
        self::assertSame([400, 400], $status, '書き換え・欠落とも 400');
        self::assertSame(0, $this->newMemberCount(), '会員は登録されない');
    }

    // ---- U18 ----

    public function test_U18_001(): void
    {
        $this->goToRecovery();
        self::assertCount(10, $this->web->findAll('.recovery-code'));
        self::assertStringContainsString('この画面でしか表示されません。', $this->body());
        self::assertStringContainsString('次へ', $this->body());
    }

    public function test_U18_002(): void
    {
        $this->goToRecovery();
        $this->press('次へ');
        self::assertSame('login.php', $this->path());
        self::assertStringContainsString('会員登録が完了しました', $this->web->find('.message')->text());
        self::assertStringNotContainsString('ログアウト', $this->body(), '自動ログインしない');
    }

    public function test_U18_003(): void
    {
        $this->goToRecovery();
        $this->press('次へ');
        $this->fill('email', self::EMAIL);
        $this->fill('password', self::PASSWORD);
        $this->press('ログイン');
        self::assertTrue($this->waitForText('ログアウト'), 'ログインに成功する');
    }

    public function test_U18_004(): void
    {
        $this->goToRecovery();
        $this->web->refresh();
        $this->web->waitUntil(fn () => $this->path() === 'login.php');
        self::assertSame('login.php', $this->path(), 'U06 へ');
        self::assertFalse($this->web->exists('.recovery-code'), '復旧コードは表示されない');
    }

    public function test_U18_005(): void
    {
        $this->goToRecovery();
        $this->press('次へ');
        $this->web->back();
        $this->web->waitUntil(fn () => $this->path() !== 'register_recovery.php' || !$this->web->exists('.recovery-code'));
        self::assertFalse($this->web->exists('.recovery-code'), '戻るで復旧コードは表示されない');
        $this->open('register_recovery.php');
        self::assertFalse($this->web->exists('.recovery-code'), '直接アクセスでも表示されない');
    }

    public function test_U18_007(): void
    {
        $saved = (string) getenv('HOME') . '/Downloads/' . self::DOWNLOADED_CODES;
        self::assertFileDoesNotExist($saved, '~/Downloads に同名のファイルがあると判定できない');
        $this->goToRecovery();
        $codes = array_map(static fn ($e) => $e->text(), $this->web->findAll('.recovery-code'));

        $this->web->find('#copy-codes')->click();
        self::assertTrue($this->waitForText('コピーしました'), '「コピーしました」が表示される');
        $clip = (string) shell_exec('pbpaste');
        foreach ($codes as $code) {
            self::assertStringContainsString($code, $clip, 'クリップボードに 10 個のコード');
        }

        $this->web->find('#download-codes')->click();
        self::assertTrue($this->waitForText('保存しました'), '「保存しました」が表示される');
        self::assertTrue($this->web->waitUntil(static fn () => is_file($saved) && filesize($saved) > 0, 10), self::DOWNLOADED_CODES . ' が保存される');
        $text = (string) file_get_contents($saved);
        unlink($saved);
        foreach ($codes as $code) {
            self::assertStringContainsString($code, $text, '保存したファイルに 10 個のコード');
        }
    }

    public function test_U18_008(): void
    {
        $this->goToRecovery();
        $rows = $this->pdo->query(
            'SELECT r.code_hash, r.used_at FROM recovery_codes r JOIN members m USING (member_id) WHERE m.email = ' . $this->pdo->quote(self::EMAIL),
        )->fetchAll();
        self::assertCount(10, $rows);
        foreach ($rows as $row) {
            self::assertStringStartsWith('$2y$', (string) $row['code_hash'], 'ハッシュ化');
            self::assertNull($row['used_at'], '未使用');
        }
    }
}
