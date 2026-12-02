<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

/**
 * テスト仕様書（利用者）U06 ログイン・U06-a エラー表示・U06-b ロック表示。
 * 「10 分経過」は DB の locked_at を過去にずらして再現する（待たない）。
 */
final class U06LoginTest extends SpecTestCase
{
    private const LOCK_MESSAGE = '10分後にもう一度お試しください';
    private const INVALID_MESSAGE = 'メールアドレスまたはパスワードが違います';

    private function login(string $email, string $password): void
    {
        $this->open('login.php');
        $this->fill('email', $email);
        $this->fill('password', $password);
        $this->press('ログイン');
    }

    private function failTimes(string $key, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->login(SpecFixtures::email($key), 'WrongPass1');
        }
    }

    private function isLoggedIn(): bool
    {
        return str_contains($this->body(), 'ログアウト');
    }

    private function shiftLock(string $key, int $secondsAgo): void
    {
        $this->pdo->prepare('UPDATE members SET locked_at = ? WHERE member_id = ?')
            ->execute([db_datetime(time() - $secondsAgo), SpecFixtures::memberId($this->pdo, $key)]);
    }

    private function withdraw(string $key): void
    {
        $this->pdo->prepare('UPDATE members SET withdrawal_flag = 1 WHERE member_id = ?')->execute([SpecFixtures::memberId($this->pdo, $key)]);
    }

    private function failureCount(string $key): int
    {
        return (int) $this->scalar('SELECT login_failure_count FROM members WHERE email = ?', [SpecFixtures::email($key)]);
    }

    public function test_U06_001(): void
    {
        $this->open('login.php');
        self::assertTrue($this->field('email')->isDisplayed());
        self::assertTrue($this->field('password')->isDisplayed());
        $body = $this->body();
        foreach (['ログイン', 'パスワードを忘れた場合', '新規会員登録', '※カートに追加するときにログインが必要です（閲覧・検索はログインなしで利用可）'] as $text) {
            self::assertStringContainsString($text, $body);
        }
        self::assertFalse($this->web->exists('.message, .form-alert, .locked'), '通常時はメッセージ表示欄が出ない');
    }

    public function test_U06_002(): void
    {
        // 会員登録完了直後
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
        $this->fill('totp_code', SpecFixtures::codeFor($secret));
        $this->press('確認する');
        $this->press('次へ');
        self::assertStringContainsString('会員登録が完了しました', $this->web->find('.message')->text(), '登録完了メッセージ');
        $this->web->refresh();
        $this->web->waitUntil(fn () => $this->web->exists('form.auth-form'));
        self::assertFalse($this->web->exists('.message'), '再読み込みでは表示されない');

        // パスワード再設定完了直後
        $this->open('password_reset.php');
        $this->fill('email', SpecFixtures::email('A'));
        $this->fill('code', SpecFixtures::RECOVERY_CODES[0]);
        $this->press('次へ');
        $this->fill('new_password', 'NewPassw0rd2');
        $this->fill('new_password_confirm', 'NewPassw0rd2');
        $this->press('パスワードを再設定する');
        self::assertStringContainsString('パスワードを再設定しました', $this->web->find('.message')->text(), '再設定完了メッセージ');
        $this->open('login.php');
        self::assertFalse($this->web->exists('.message'), '別経路で表示した場合は表示されない');
    }

    public function test_U06_003(): void
    {
        $this->open('mypage.php');
        self::assertSame('login.php', $this->path(), 'ログインが必要な画面から来た');
        $this->fill('email', SpecFixtures::email('A'));
        $this->fill('password', SpecFixtures::PASSWORD);
        $this->press('ログイン');
        self::assertTrue($this->isLoggedIn(), 'ヘッダーが「ログアウト」になる');
        self::assertSame('mypage.php', $this->path(), '元の画面へ戻る');

        $this->web->resetBrowserState($this->base);
        $this->login(SpecFixtures::email('A'), SpecFixtures::PASSWORD);
        self::assertSame('index.php', $this->path(), '元の画面が無ければトップ');
    }

    public function test_U06_004(): void
    {
        foreach ([['', SpecFixtures::PASSWORD], [SpecFixtures::email('A'), ''], ['', '']] as [$email, $password]) {
            $this->login($email, $password);
            self::assertFalse($this->isLoggedIn(), 'ログインできない');
            self::assertSame('login.php', $this->path());
            self::assertStringContainsString('入力内容をご確認のうえ、もう一度お試しください。', $this->body(), '入力を促すエラー');
        }
    }

    public function test_U06_005(): void
    {
        $this->login(SpecFixtures::email('A'), 'WrongPass1');
        self::assertStringContainsString(self::INVALID_MESSAGE, $this->web->find('.form-alert')->text());
    }

    public function test_U06_006(): void
    {
        $this->login('nobody@example.com', SpecFixtures::PASSWORD);
        $unknown = $this->web->find('.form-alert')->text();
        $this->login(SpecFixtures::email('A'), 'WrongPass1');
        self::assertSame($this->web->find('.form-alert')->text(), $unknown, 'パスワード誤りと同じメッセージ');
    }

    public function test_U06_007(): void
    {
        $this->failTimes('D', 4);
        self::assertStringContainsString(self::INVALID_MESSAGE, $this->body(), '4回目も通常のエラー');
        self::assertStringNotContainsString(self::LOCK_MESSAGE, $this->body());
        self::assertNull($this->scalar('SELECT locked_at FROM members WHERE email = ?', [SpecFixtures::email('D')]), 'ロックされない');
    }

    public function test_U06_008(): void
    {
        $this->failTimes('D', 5);
        self::assertStringContainsString(self::LOCK_MESSAGE, $this->web->find('.locked')->text(), 'U06-b の表示');
        self::assertNotNull($this->scalar('SELECT locked_at FROM members WHERE email = ?', [SpecFixtures::email('D')]), 'ロックされる');
    }

    public function test_U06_009(): void
    {
        $this->failTimes('D', 5);
        $this->login(SpecFixtures::email('D'), SpecFixtures::PASSWORD);
        self::assertFalse($this->isLoggedIn());
        self::assertStringContainsString(self::LOCK_MESSAGE, $this->body());
    }

    public function test_U06_010(): void
    {
        $this->failTimes('D', 5);
        $this->shiftLock('D', 595);   // ロックから 9 分台
        $this->login(SpecFixtures::email('D'), SpecFixtures::PASSWORD);
        self::assertFalse($this->isLoggedIn(), '10分経過前は不可');
        self::assertStringContainsString(self::LOCK_MESSAGE, $this->body());

        $this->shiftLock('D', 600);   // ちょうど 10 分
        $this->login(SpecFixtures::email('D'), SpecFixtures::PASSWORD);
        self::assertTrue($this->isLoggedIn(), '10分経過後はログインできる');
    }

    public function test_U06_011(): void
    {
        $this->failTimes('A', 4);
        $this->login(SpecFixtures::email('A'), SpecFixtures::PASSWORD);
        self::assertTrue($this->isLoggedIn());
        self::assertSame(0, $this->failureCount('A'), '成功でカウントがリセット');
        $this->press('ログアウト');
        $this->failTimes('A', 4);
        self::assertStringNotContainsString(self::LOCK_MESSAGE, $this->body(), '再度 4 回まではロックされない');
        $this->failTimes('A', 1);
        self::assertStringContainsString(self::LOCK_MESSAGE, $this->body(), '5 回でロック');
    }

    public function test_U06_012(): void
    {
        $this->open('login.php');
        $this->clickLink('パスワードを忘れた場合');
        self::assertSame('password_reset.php', $this->path());
        $this->open('login.php');
        $this->clickLink('新規会員登録');
        self::assertSame('register.php', $this->path());
    }

    public function test_U06_013(): void
    {
        $this->withdraw('E');
        $this->login(SpecFixtures::email('E'), SpecFixtures::PASSWORD);
        self::assertFalse($this->isLoggedIn());
    }

    public function test_U06_014(): void
    {
        $this->login("' OR '1'='1' --", 'anything');
        self::assertFalse($this->isLoggedIn(), 'ログインできない');
        $body = $this->body();
        foreach (['SQL', 'PDO', 'syntax', 'Fatal', 'Warning'] as $leak) {
            self::assertStringNotContainsString($leak, $body, 'SQL エラーは表示されない');
        }
    }

    public function test_U06_015(): void
    {
        $this->open('login.php');
        self::assertSame('post', strtolower((string) $this->web->find('form.auth-form')->attribute('method')), 'POST で送る');
        self::assertSame('password', $this->field('password')->attribute('type'), 'パスワードはマスク');
        $this->fill('email', SpecFixtures::email('A'));
        $this->fill('password', SpecFixtures::PASSWORD);
        $this->press('ログイン');
        self::assertTrue($this->isLoggedIn());
        $url = $this->web->currentUrl();
        self::assertStringNotContainsString('test.a', $url, 'URL にメールが含まれない');
        self::assertStringNotContainsString(SpecFixtures::PASSWORD, $url, 'URL にパスワードが含まれない');
    }

    public function test_U06_016(): void
    {
        $this->login(' ' . SpecFixtures::email('A') . ' ', SpecFixtures::PASSWORD);
        self::assertTrue($this->isLoggedIn(), '前後の空白は取り除く');
        $this->web->resetBrowserState($this->base);
        $this->login(strtoupper(SpecFixtures::email('A')), SpecFixtures::PASSWORD);
        self::assertTrue($this->isLoggedIn(), '大文字小文字を区別しない');
    }

    public function test_U06_017(): void
    {
        $this->loginMember('A');
        $this->open('login.php');
        self::assertSame('index.php', $this->path(), 'トップへ');
        self::assertFalse($this->web->exists('form.auth-form'), 'ログインフォームは表示されない');
    }

    public function test_U06_018(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->login('nobody@example.com', 'WrongPass1');
            self::assertStringContainsString(self::INVALID_MESSAGE, $this->body(), "{$i} 回目も通常のエラー");
            self::assertStringNotContainsString(self::LOCK_MESSAGE, $this->body());
        }
    }

    public function test_U06_019(): void
    {
        $this->failTimes('D', 3);
        for ($i = 0; $i < 2; $i++) {
            $this->open('password_reset.php');
            $this->fill('email', SpecFixtures::email('D'));
            $this->fill('code', '000000');
            $this->press('次へ');
        }
        $this->login(SpecFixtures::email('D'), SpecFixtures::PASSWORD);
        self::assertFalse($this->isLoggedIn(), '合計 5 回でロックされ、正しいパスワードでも入れない');
        self::assertStringContainsString(self::LOCK_MESSAGE, $this->body());
    }

    public function test_U06a_001(): void
    {
        $this->login(SpecFixtures::email('A'), 'WrongPass1');
        $alert = $this->web->find('.form-alert')->text();
        self::assertStringContainsString(self::INVALID_MESSAGE, $alert);
        self::assertStringContainsString('入力内容をご確認のうえ、もう一度お試しください。', $alert);
        self::assertSame(SpecFixtures::email('A'), $this->field('email')->property('value'), 'メールは保持');
        self::assertSame('', $this->field('password')->property('value'), 'パスワードは空');
    }

    public function test_U06a_002(): void
    {
        $this->login(SpecFixtures::email('A'), 'WrongPass1');
        $this->fill('password', SpecFixtures::PASSWORD);
        $this->press('ログイン');
        self::assertTrue($this->isLoggedIn());
    }

    public function test_U06b_001(): void
    {
        $this->failTimes('D', 5);
        $this->login(SpecFixtures::email('D'), SpecFixtures::PASSWORD);
        $locked = $this->web->find('.locked')->text();
        self::assertStringContainsString(self::LOCK_MESSAGE, $locked);
        self::assertStringContainsString('ログインに5回続けて失敗したため、一時的にログインできません。', $locked);
    }

    public function test_U06b_002(): void
    {
        $this->failTimes('D', 5);
        $this->login(SpecFixtures::email('A'), SpecFixtures::PASSWORD);
        self::assertTrue($this->isLoggedIn(), 'ロックは会員単位');
    }

    public function test_U06b_003(): void
    {
        $this->failTimes('D', 5);
        $this->clickLink('パスワードを忘れた場合');
        self::assertSame('password_reset.php', $this->path());
    }
}
