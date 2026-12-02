<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use PlayDuo\Tests\Support\HttpClient;

/**
 * テスト仕様書（利用者）U14 パスワード再設定（本人確認）・U15 新パスワード・U16 退会。
 * 「10 分経過」は DB の locked_at を過去にずらして再現する。U15-013（本人確認の有効時間）は session の時刻なので自動補助。
 */
final class U14U15U16AccountRecoveryTest extends SpecTestCase
{
    private const NEW_PASSWORD = 'NewPassw0rd2';
    private const IDENTITY_ERROR = 'メールアドレスまたはコードが違います';
    private const LOCK_TEXT = '10分間お試しいただけません';

    private function identify(string $email, string $code): void
    {
        $this->open('password_reset.php');
        $this->fill('email', $email);
        $this->fill('code', $code);
        $this->press('次へ');
    }

    private function resetTo(string $password, ?string $confirm = null): void
    {
        $this->fill('new_password', $password);
        $this->fill('new_password_confirm', $confirm ?? $password);
        $this->press('パスワードを再設定する');
    }

    private function login(string $key, string $password): bool
    {
        $this->web->resetBrowserState($this->base);
        $this->open('login.php');
        $this->fill('email', SpecFixtures::email($key));
        $this->fill('password', $password);
        $this->press('ログイン');
        return str_contains($this->body(), 'ログアウト');
    }

    private function failLogin(string $key, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->login($key, 'WrongPass1');
        }
    }

    private function passwordHash(string $key): string
    {
        return (string) $this->scalar('SELECT password FROM members WHERE email = ?', [SpecFixtures::email($key)]);
    }

    private function shiftLock(string $key, int $secondsAgo): void
    {
        $this->pdo->prepare('UPDATE members SET locked_at = ? WHERE email = ?')
            ->execute([db_datetime(time() - $secondsAgo), SpecFixtures::email($key)]);
    }

    private function usedRecoveryCodes(string $key): int
    {
        return (int) $this->scalar(
            'SELECT COUNT(*) FROM recovery_codes r JOIN members m USING (member_id) WHERE m.email = ? AND r.used_at IS NOT NULL',
            [SpecFixtures::email($key)],
        );
    }

    private function withdrawInDb(string $key): void
    {
        $this->pdo->prepare('UPDATE members SET withdrawal_flag = 1 WHERE email = ?')->execute([SpecFixtures::email($key)]);
    }

    // ---- U14 ----

    public function test_U14_001(): void
    {
        $this->open('password_reset.php');
        self::assertTrue($this->field('email')->isDisplayed());
        self::assertTrue($this->field('code')->isDisplayed(), '6桁または復旧コードの入力欄（1つ）');
        self::assertCount(2, $this->web->findAll('.auth-form input:not([type=hidden])'), '入力欄はメールとコードの 2 つだけ');
        self::assertStringContainsString('次へ', $this->body());
        self::assertStringContainsString('ログイン画面に戻る', $this->body());
        self::assertFalse($this->web->exists('[name^="birth"]'), '生年月日の入力欄は無い');
    }

    public function test_U14_002(): void
    {
        $this->identify(SpecFixtures::email('A'), SpecFixtures::currentCode('A'));
        self::assertSame('password_reset_new.php', $this->path());
    }

    public function test_U14_003(): void
    {
        $this->identify('nobody@example.com', '123456');
        self::assertSame('password_reset.php', $this->path());
        self::assertStringContainsString(self::IDENTITY_ERROR, $this->body());
    }

    public function test_U14_004(): void
    {
        $this->identify(SpecFixtures::email('A'), '000000');
        self::assertSame('password_reset.php', $this->path());
        self::assertStringContainsString(self::IDENTITY_ERROR, $this->body());
    }

    public function test_U14_005(): void
    {
        $this->identify('nobody@example.com', '123456');
        $unknown = $this->errors();
        $this->identify(SpecFixtures::email('A'), '000000');
        self::assertSame($unknown, $this->errors(), '同じメッセージ');
    }

    public function test_U14_006(): void
    {
        foreach ([['', '123456'], ['abc@', '123456'], [SpecFixtures::email('A'), '']] as [$email, $code]) {
            $this->identify($email, $code);
            self::assertSame('password_reset.php', $this->path(), 'U15 に進めない');
            // 不正なメールは Safari の入力チェック（吹き出し）でエラーになり送信されない
            self::assertTrue($this->errors() !== [] || $this->browserBlocks('email'), "「{$email}」「{$code}」はエラー");
        }
    }

    public function test_U14_007(): void
    {
        $this->withdrawInDb('E');
        $this->identify(SpecFixtures::email('E'), SpecFixtures::currentCode('E'));
        self::assertSame('password_reset.php', $this->path(), '再設定できない');
        self::assertStringContainsString(self::IDENTITY_ERROR, $this->body(), 'メール未登録と同じメッセージ');
    }

    public function test_U14_008(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->identify(SpecFixtures::email('D'), '000000');
        }
        self::assertStringContainsString(self::LOCK_TEXT, $this->body(), '5回目でロックの表示');
        $this->identify(SpecFixtures::email('D'), SpecFixtures::currentCode('D'));
        self::assertSame('password_reset.php', $this->path(), '正しい6桁でも U15 に進めない');
    }

    public function test_U14_009(): void
    {
        $this->failLogin('D', 5);
        $this->identify(SpecFixtures::email('D'), SpecFixtures::currentCode('D'));
        self::assertStringContainsString(self::LOCK_TEXT, $this->body());
        $this->identify(SpecFixtures::email('D'), SpecFixtures::RECOVERY_CODES[0]);
        self::assertStringContainsString(self::LOCK_TEXT, $this->body(), 'ロック中は U15 に進めない');
        self::assertSame(0, $this->usedRecoveryCodes('D'), 'ロック中に入力した復旧コードは消費されない');

        $this->shiftLock('D', 600);
        $this->identify(SpecFixtures::email('D'), SpecFixtures::RECOVERY_CODES[0]);
        self::assertSame('password_reset_new.php', $this->path(), '10分後は U15 へ進める');
    }

    public function test_U14_010(): void
    {
        $this->open('password_reset.php');
        $this->clickLink('ログイン画面に戻る');
        self::assertSame('login.php', $this->path());
    }

    public function test_U14_011(): void
    {
        $this->open('password_reset_new.php');
        self::assertSame('password_reset.php', $this->path(), 'U15 は表示されない');
        self::assertFalse($this->web->exists('[name="new_password"]'));
    }

    public function test_U14_012(): void
    {
        $this->identify(SpecFixtures::email('A'), SpecFixtures::RECOVERY_CODES[0]);
        self::assertSame('password_reset_new.php', $this->path());
    }

    public function test_U14_013(): void
    {
        $this->identify(SpecFixtures::email('A'), SpecFixtures::RECOVERY_CODES[0]);
        self::assertSame('password_reset_new.php', $this->path());
        $this->web->resetBrowserState($this->base);
        $this->identify(SpecFixtures::email('A'), SpecFixtures::RECOVERY_CODES[0]);
        self::assertSame('password_reset.php', $this->path(), '使用済みのコードはエラー');
        $this->identify(SpecFixtures::email('A'), SpecFixtures::RECOVERY_CODES[1]);
        self::assertSame('password_reset_new.php', $this->path(), '未使用のコードは通る');
    }

    public function test_U14_014(): void
    {
        $code = SpecFixtures::RECOVERY_CODES[2];   // WXYZ2-34567
        $this->identify(SpecFixtures::email('A'), '  ' . strtolower(str_replace('-', '', $code)) . ' ');
        self::assertSame('password_reset_new.php', $this->path(), '小文字・ハイフンなし・前後空白でも同じコード');
    }

    public function test_U14_015(): void
    {
        $code = SpecFixtures::currentCode('A');
        $this->identify(SpecFixtures::email('A'), $code);
        self::assertSame('password_reset_new.php', $this->path());
        $this->web->resetBrowserState($this->base);
        $this->identify(SpecFixtures::email('A'), $code);
        self::assertSame('password_reset.php', $this->path(), '同じ6桁は 30 秒以内でもエラー');
    }

    public function test_U14_016(): void
    {
        // U17 で登録を終えた直後に、同じ 6 桁を U14 で使う
        $this->open('register.php');
        foreach (['name' => '登録 太郎', 'email' => 'new.member@example.com', 'password' => 'Passw0rd1', 'password_confirm' => 'Passw0rd1'] as $n => $v) {
            $this->fill($n, $v);
        }
        foreach (['birth_year' => '2000', 'birth_month' => '1', 'birth_day' => '1'] as $n => $v) {
            $this->select($n, $v);
        }
        $this->press('登録する');
        $this->press('登録する');
        $secret = trim($this->web->find('#totp_secret')->text());
        $code = SpecFixtures::codeFor($secret);
        $this->fill('totp_code', $code);
        $this->press('確認する');
        self::assertSame('register_recovery.php', $this->path());
        $this->identify('new.member@example.com', $code);
        self::assertSame('password_reset.php', $this->path(), '登録時の6桁は U14 で通らない');
    }

    public function test_U14_017(): void
    {
        $this->failLogin('D', 4);
        $this->identify(SpecFixtures::email('D'), SpecFixtures::currentCode('D'));
        self::assertSame('password_reset_new.php', $this->path());
        $this->resetTo(self::NEW_PASSWORD);
        self::assertSame('login.php', $this->path());
        self::assertFalse($this->login('D', 'WrongPass1'));
        self::assertStringContainsString('10分後にもう一度お試しください', $this->body(), '手順3でロックされる');
    }

    // ---- U15 ----

    private function toU15(string $key = 'A'): void
    {
        $this->identify(SpecFixtures::email($key), SpecFixtures::currentCode($key));
        self::assertSame('password_reset_new.php', $this->path());
    }

    public function test_U15_001(): void
    {
        $this->toU15();
        self::assertTrue($this->field('new_password')->isDisplayed());
        self::assertTrue($this->field('new_password_confirm')->isDisplayed());
        $body = $this->body();
        foreach (['半角英字・数字をそれぞれ含む8文字以上', 'パスワードを再設定する', 'ログイン画面に戻る',
            '再設定後はログイン画面から新しいパスワードでログインしてください', 'ログインのロックは解除されません'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        self::assertFalse($this->web->exists('.form-errors'), 'メッセージ欄はエラー時のみ');
    }

    public function test_U15_002(): void
    {
        $before = $this->passwordHash('A');
        $this->toU15();
        $this->resetTo(self::NEW_PASSWORD);
        self::assertSame('login.php', $this->path());
        self::assertStringContainsString('パスワードを再設定しました', $this->web->find('.message')->text());
        self::assertNotSame($before, $this->passwordHash('A'), 'DB のパスワードが更新される');
        self::assertTrue(password_verify(self::NEW_PASSWORD, $this->passwordHash('A')));
    }

    public function test_U15_003(): void
    {
        $this->toU15();
        $this->resetTo(self::NEW_PASSWORD);
        self::assertTrue($this->login('A', self::NEW_PASSWORD), '新PWでログインできる');
        self::assertFalse($this->login('A', SpecFixtures::PASSWORD), '旧PWではできない');
    }

    public function test_U15_004(): void
    {
        $before = $this->passwordHash('A');
        $this->toU15();
        $this->resetTo('', '');
        self::assertSame('password_reset_new.php', $this->path());
        self::assertNotSame([], $this->errors(), 'エラー');
        self::assertSame($before, $this->passwordHash('A'), '変更されない');
    }

    public function test_U15_005(): void
    {
        $this->toU15();
        foreach (['Pass0rd', str_repeat('a', 72) . '1'] as $bad) {
            $this->resetTo($bad);
            self::assertSame('password_reset_new.php', $this->path(), strlen($bad) . '文字はエラー');
            self::assertNotSame([], $this->errors());
        }
        $this->resetTo('Passw0rd');
        self::assertSame('login.php', $this->path(), '8文字は設定できる');

        $this->web->resetBrowserState($this->base);
        $this->toU15('B');
        $this->resetTo(str_repeat('a', 71) . '1');
        self::assertSame('login.php', $this->path(), '72文字は設定できる');
    }

    public function test_U15_006(): void
    {
        $this->toU15();
        foreach (['Password', '12345678', 'Ｐａｓｓｗ０ｒｄ１'] as $bad) {
            $this->resetTo($bad);
            self::assertSame('password_reset_new.php', $this->path(), "{$bad} はエラー");
            self::assertNotSame([], $this->errors());
        }
    }

    public function test_U15_007(): void
    {
        $before = $this->passwordHash('A');
        $this->toU15();
        $this->resetTo(self::NEW_PASSWORD, 'NewPassw0rd3');
        self::assertSame('password_reset_new.php', $this->path());
        self::assertNotSame([], $this->errors());
        self::assertSame($before, $this->passwordHash('A'));
    }

    public function test_U15_008(): void
    {
        $this->toU15();
        $this->resetTo(SpecFixtures::PASSWORD);
        self::assertSame('login.php', $this->path(), '同じパスワードでも再設定できる');
        self::assertTrue($this->login('A', SpecFixtures::PASSWORD));
    }

    public function test_U15_009(): void
    {
        $this->toU15('D');
        $other = new HttpClient($this->base);
        for ($i = 0; $i < 5; $i++) {
            $token = $other->get('login.php')->csrfToken();
            $other->post('login.php', ['csrf_token' => $token, 'email' => SpecFixtures::email('D'), 'password' => 'WrongPass1']);
        }
        $this->resetTo(self::NEW_PASSWORD);
        self::assertSame('login.php', $this->path(), '再設定は完了する');
        self::assertStringContainsString('パスワードを再設定しました', $this->body());
        self::assertFalse($this->login('D', self::NEW_PASSWORD), '再設定後もロックは解除されない');
        $this->shiftLock('D', 600);
        self::assertTrue($this->login('D', self::NEW_PASSWORD), '10分後は新しいパスワードでログインできる');
    }

    public function test_U15_010(): void
    {
        $before = $this->passwordHash('A');
        $this->toU15();
        $this->fill('new_password', self::NEW_PASSWORD);
        $this->fill('new_password_confirm', self::NEW_PASSWORD);
        $this->clickLink('ログイン画面に戻る');
        self::assertSame('login.php', $this->path());
        self::assertSame($before, $this->passwordHash('A'), '変更されない');
    }

    public function test_U15_011(): void
    {
        $this->toU15();
        $this->resetTo(self::NEW_PASSWORD);
        $after = $this->passwordHash('A');
        $this->web->back();
        $this->web->waitUntil(fn () => $this->path() !== 'login.php');
        if ($this->web->exists('[name="new_password"]')) {
            $this->resetTo('Another0rd9');
        }
        self::assertNotSame('password_reset_new.php', $this->path(), '再設定画面にとどまらない');
        self::assertSame($after, $this->passwordHash('A'), '再設定は行われない');
    }

    public function test_U15_012(): void
    {
        $beforeB = $this->passwordHash('B');
        $this->toU15();
        // 通信にメール・会員IDを書き足して送る（サーバーは session の会員だけを使うはず）
        $this->web->script(<<<'JS'
            var f = document.querySelector('.auth-form');
            [['email', arguments[0]], ['member_id', arguments[1]]].forEach(function (p) {
                var i = document.createElement('input'); i.type = 'hidden'; i.name = p[0]; i.value = p[1]; f.appendChild(i);
            });
            return true;
            JS, [SpecFixtures::email('B'), (string) SpecFixtures::memberId($this->pdo, 'B')]);
        $this->resetTo(self::NEW_PASSWORD);
        self::assertSame($beforeB, $this->passwordHash('B'), '他会員のパスワードは変更されない');
        self::assertTrue(password_verify(self::NEW_PASSWORD, $this->passwordHash('A')), '本人確認した会員Aだけが変わる');
    }

    public function test_U15_013(): void
    {
        $this->toU15();
        // U14 の通過時刻（サーバー側 session の issued_at）を 10 分前にずらす。php -S の session はファイル保存
        $sid = '';
        foreach ($this->web->cookies() as $cookie) {
            if (($cookie['name'] ?? '') === 'PLAYDUO_SID') {
                $sid = (string) $cookie['value'];
            }
        }
        // php -S は TMPDIR を受け取らずに起動するので、session は /var/tmp に保存される（12/2 実測。AppServer の環境変数）
        $candidates = array_filter(['/var/tmp/sess_' . $sid, sys_get_temp_dir() . '/sess_' . $sid], 'is_file');
        self::assertNotSame([], $candidates, 'session ファイル');
        $file = (string) reset($candidates);
        $data = (string) file_get_contents($file);
        $shifted = (string) preg_replace_callback(
            '/s:9:"issued_at";i:(\d+);/',
            static fn (array $m): string => 's:9:"issued_at";i:' . ((int) $m[1] - 600) . ';',
            $data,
            1,
            $count,
        );
        self::assertSame(1, $count, 'issued_at を書き換えた');
        file_put_contents($file, $shifted);

        $before = $this->passwordHash('A');
        $this->resetTo(self::NEW_PASSWORD);
        self::assertSame('password_reset.php', $this->path(), 'U14 へ戻る');
        self::assertStringContainsString('本人確認からやり直してください', $this->body(), 'やり直しの案内');
        self::assertSame($before, $this->passwordHash('A'), '再設定されない');
    }

    public function test_U15_014(): void
    {
        $this->toU15();
        // 別のブラウザでログインして U13 でパスワードを変更する
        $other = new HttpClient($this->base);
        $token = $other->get('login.php')->csrfToken();
        $other->post('login.php', ['csrf_token' => $token, 'email' => SpecFixtures::email('A'), 'password' => SpecFixtures::PASSWORD]);
        $page = $other->get('password_change.php');
        $other->post('password_change.php', ['csrf_token' => $page->csrfToken(), 'current_password' => SpecFixtures::PASSWORD,
            'new_password' => 'Changed0rd1', 'new_password_confirm' => 'Changed0rd1']);
        self::assertTrue(password_verify('Changed0rd1', $this->passwordHash('A')), '別ブラウザで変更済み');

        $this->resetTo(self::NEW_PASSWORD);
        self::assertSame('password_reset.php', $this->path(), 'U14 からやり直し');
        self::assertStringContainsString('本人確認からやり直してください', $this->body());
        self::assertTrue(password_verify('Changed0rd1', $this->passwordHash('A')), '再設定されない');
    }

    // ---- U16 ----

    private function toWithdraw(): void
    {
        $this->loginMember('E');
        $this->open('withdraw.php');
    }

    private function withdrawalFlag(): int
    {
        return (int) $this->scalar('SELECT withdrawal_flag FROM members WHERE email = ?', [SpecFixtures::email('E')]);
    }

    private function submitWithdraw(string $password, bool $agree): void
    {
        $this->fill('current_password', $password);
        if ($agree) {
            $this->field('agree')->click();
        }
        $this->press('退会する');
    }

    public function test_U16_001(): void
    {
        $this->toWithdraw();
        $body = $this->body();
        foreach (['アカウントおよび登録した会員情報は復元できません', '購入済みゲームの再ダウンロードができなくなります', '返金は行われません',
            '現在のパスワード', '必須', '上記の注意事項を確認し、退会することに同意します。', 'この操作は取り消せません', '退会せずに戻る', '退会する'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        self::assertSame('password', $this->field('current_password')->attribute('type'));
        self::assertFalse($this->field('agree')->isSelected(), '同意チェックは初期未選択');
        $toggle = $this->web->script(
            'var box = document.querySelector("[name=current_password]").closest(".field");'
            . ' return !!box.querySelector(\'button[aria-label*="表示"], button[aria-pressed], .password-toggle, [class*="toggle"]\');',
        );
        self::assertTrue($toggle === true, '現在のパスワード欄に表示切替（目のアイコン）');
    }

    public function test_U16_002(): void
    {
        $this->toWithdraw();
        $this->submitWithdraw(SpecFixtures::PASSWORD, true);
        self::assertSame('index.php', $this->path(), 'トップへ');
        self::assertStringContainsString('退会が完了しました', $this->body());
        self::assertStringNotContainsString('ログアウト', $this->body(), '未ログイン状態');
        self::assertSame(1, $this->withdrawalFlag());
    }

    public function test_U16_003(): void
    {
        $this->toWithdraw();
        $this->submitWithdraw(SpecFixtures::PASSWORD, true);
        self::assertFalse($this->login('E', SpecFixtures::PASSWORD), '退会後はログインできない');
    }

    public function test_U16_004(): void
    {
        $this->toWithdraw();
        $this->submitWithdraw(SpecFixtures::PASSWORD, true);
        $this->identify(SpecFixtures::email('E'), SpecFixtures::currentCode('E'));
        self::assertSame('password_reset.php', $this->path(), '6桁では再設定できない');
        $this->identify(SpecFixtures::email('E'), SpecFixtures::RECOVERY_CODES[0]);
        self::assertSame('password_reset.php', $this->path(), '復旧コードでも再設定できない');
    }

    public function test_U16_005(): void
    {
        $this->toWithdraw();
        $this->submitWithdraw(SpecFixtures::PASSWORD, true);
        $this->open('mypage.php?id=' . SpecFixtures::THOUSAND);
        self::assertSame('login.php', $this->path(), 'マイページはログイン要求');
        $this->open('download.php?id=' . SpecFixtures::THOUSAND);
        self::assertSame('login.php', $this->path(), 'ダウンロードもログイン要求');
    }

    public function test_U16_006(): void
    {
        $this->toWithdraw();
        $this->submitWithdraw(SpecFixtures::PASSWORD, false);
        self::assertSame('withdraw.php', $this->path());
        self::assertStringContainsString('注意事項に同意してください', $this->body());
        self::assertSame(0, $this->withdrawalFlag(), '退会されない');
    }

    public function test_U16_007(): void
    {
        $this->toWithdraw();
        $this->submitWithdraw('', true);
        self::assertSame('withdraw.php', $this->path());
        self::assertNotSame([], $this->errors());
        self::assertSame(0, $this->withdrawalFlag());
    }

    public function test_U16_008(): void
    {
        $this->toWithdraw();
        $this->submitWithdraw('WrongPass1', true);
        self::assertSame('withdraw.php', $this->path());
        self::assertNotSame([], $this->errors());
        self::assertSame(0, $this->withdrawalFlag());
    }

    public function test_U16_009(): void
    {
        $this->toWithdraw();
        $this->clickLink('退会せずに戻る');
        self::assertSame('mypage.php', $this->path(), 'U11 に戻る');
        self::assertSame(0, $this->withdrawalFlag());
        self::assertStringContainsString('ログアウト', $this->body(), '引き続きログイン中');
    }

    public function test_U16_010(): void
    {
        $this->loginMember('E');
        $this->open('mypage.php');
        $this->open('withdraw.php');
        $this->submitWithdraw(SpecFixtures::PASSWORD, true);
        $this->web->back();
        $this->web->waitUntil(fn () => $this->path() !== 'index.php');
        $this->web->refresh();
        $this->web->waitUntil(fn () => $this->path() === 'login.php');
        self::assertStringNotContainsString('購入履歴', $this->body(), 'マイページが表示されない');
        self::assertSame('login.php', $this->path(), 'ログイン要求');
    }

    public function test_U16_011(): void
    {
        $this->toWithdraw();
        $this->fill('current_password', SpecFixtures::PASSWORD);
        $this->field('agree')->click();
        $this->web->script('var b = document.querySelector(".button-danger"); b.click(); b.click(); return true;');
        $this->web->waitUntil(fn () => $this->path() === 'index.php');
        self::assertSame('index.php', $this->path());
        self::assertStringContainsString('退会', $this->body(), '完了メッセージ（退会が完了しました／すでに退会済みです）');
        self::assertSame(1, $this->withdrawalFlag(), '退会は 1 回');
    }

    public function test_U16_012(): void
    {
        $this->withdrawInDb('E');
        $this->open('register.php');
        foreach (['name' => '再 登録', 'email' => SpecFixtures::email('E'), 'password' => 'Passw0rd1', 'password_confirm' => 'Passw0rd1'] as $n => $v) {
            $this->fill($n, $v);
        }
        foreach (['birth_year' => '1995', 'birth_month' => '12', 'birth_day' => '3'] as $n => $v) {
            $this->select($n, $v);
        }
        $this->press('登録する');
        self::assertSame('register.php', $this->path(), '登録できない');
        self::assertStringContainsString('このメールアドレスは登録済みです', $this->body());
    }

    public function test_U16_013(): void
    {
        $memberId = SpecFixtures::memberId($this->pdo, 'E');
        $this->pdo->prepare('INSERT INTO carts (member_id, product_id) VALUES (?, ?)')->execute([$memberId, SpecFixtures::BLOCKFIELD]);
        $other = new HttpClient($this->base);
        $token = $other->get('login.php')->csrfToken();
        $other->post('login.php', ['csrf_token' => $token, 'email' => SpecFixtures::email('E'), 'password' => SpecFixtures::PASSWORD]);
        self::assertStringContainsString('ログアウト', $other->get('index.php')->body, '別ブラウザでもログイン中');

        $this->toWithdraw();
        $this->submitWithdraw(SpecFixtures::PASSWORD, true);
        self::assertStringNotContainsString('ログアウト', $other->get('index.php')->body, '別ブラウザは次の表示で未ログイン');
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM carts WHERE member_id = ?', [$memberId]), 'カートの商品は削除');
    }
}
