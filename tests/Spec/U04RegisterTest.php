<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

/**
 * テスト仕様書（利用者）U04 会員登録。
 */
final class U04RegisterTest extends SpecTestCase
{
    private const VALID = [
        'name' => '山田 花子', 'email' => 'hanako.yamada@example.com', 'password' => 'Passw0rd1',
        'password_confirm' => 'Passw0rd1', 'birth_year' => '2005', 'birth_month' => '4', 'birth_day' => '12',
        'nickname' => 'デュオプレイヤー', 'phone' => '090-1234-5678',
    ];

    /** 会員登録画面を開いて入力し「登録する」を押す（$overrides で一部の値を変える） */
    private function submitRegister(array $overrides = []): void
    {
        $this->open('register.php');
        foreach ([...self::VALID, ...$overrides] as $name => $value) {
            if (str_starts_with($name, 'birth_')) {
                $this->select($name, $value);
            } else {
                $this->fill($name, $value);
            }
        }
        $this->press('登録する');
    }

    private function assertStaysOnRegister(): void
    {
        self::assertSame('register.php', $this->path(), 'U05 へ進まない');
    }

    private function assertGoesToConfirm(): void
    {
        self::assertSame('register_confirm.php', $this->path(), '確認画面（U05）へ進む: ' . implode(' / ', $this->errors()));
    }

    private function memberCount(): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM members');
    }

    public function test_U04_001(): void
    {
        $this->open('register.php');
        foreach (['name', 'email', 'password', 'password_confirm', 'birth_year', 'birth_month', 'birth_day', 'nickname', 'phone'] as $name) {
            self::assertTrue($this->field($name)->isDisplayed(), "{$name} が表示される");
        }
        $body = $this->body();
        foreach (['氏名', 'メールアドレス', 'パスワード', 'パスワード（確認用）', '生年月日', 'ニックネーム（任意）', '電話番号（任意）', '登録する', 'すでに会員の方は ログイン'] as $label) {
            self::assertStringContainsString($label, $body);
        }
        self::assertSame([], $this->errors(), 'メッセージ表示欄は出ていない');
    }

    public function test_U04_002(): void
    {
        $this->submitRegister();
        $this->assertGoesToConfirm();
        $body = $this->body();
        foreach (['山田 花子', 'hanako.yamada@example.com', '2005年4月12日', 'デュオプレイヤー', '090-1234-5678'] as $value) {
            self::assertStringContainsString($value, $body);
        }
    }

    public function test_U04_003(): void
    {
        $this->submitRegister(['nickname' => '', 'phone' => '']);
        $this->assertGoesToConfirm();
        self::assertSame(2, substr_count($this->body(), '（未入力）'), 'ニックネーム・電話番号が（未入力）');
    }

    public function test_U04_004(): void
    {
        $this->open('register.php');
        $this->press('登録する');
        $this->assertStaysOnRegister();
        foreach (['name', 'email', 'password', 'password_confirm', 'birth_year'] as $name) {
            self::assertNotNull($this->fieldError($name), "{$name} の下にエラー");
        }
    }

    public function test_U04_005(): void
    {
        $fieldsWithErrorAnchor = [
            'name' => 'name', 'email' => 'email', 'password' => 'password', 'password_confirm' => 'password_confirm',
            'birth_year' => 'birth_year', 'birth_month' => 'birth_year', 'birth_day' => 'birth_year',
        ];
        foreach ($fieldsWithErrorAnchor as $field => $anchor) {
            $this->submitRegister([$field => '']);
            $this->assertStaysOnRegister();
            self::assertNotNull($this->fieldError($anchor), "{$field} を空にすると、その欄の下にエラー");
            self::assertCount(1, $this->errors(), "{$field} を空にしたとき、他の項目のエラーは出ない: " . implode(' / ', $this->errors()));
        }
    }

    public function test_U04_006(): void
    {
        $blockedByBrowser = [];
        foreach (['hanako.yamada', 'hanako@', '@example.com', 'hanako yamada@example.com', 'ｈａｎａｋｏ@example.com'] as $email) {
            $this->submitRegister(['email' => $email]);
            if ($this->path() === 'register.php' && $this->fieldError('email') === null && $this->browserBlocks('email')) {
                $blockedByBrowser[] = $email;
                continue;
            }
            $this->assertStaysOnRegister();
            self::assertNotNull($this->fieldError('email'), "{$email} はメール欄の下にエラー");
        }
        self::assertSame([], $blockedByBrowser, 'ブラウザの入力チェック（吹き出し）で止まり、メール欄の下のエラーは出ない: ' . implode(', ', $blockedByBrowser));
    }

    public function test_U04_007(): void
    {
        $this->submitRegister(['email' => SpecFixtures::email('A')]);
        $this->assertStaysOnRegister();
        self::assertStringContainsString('登録済み', (string) $this->fieldError('email'));
        self::assertSame(5, $this->memberCount(), '登録されない');
    }

    public function test_U04_008(): void
    {
        $this->submitRegister(['password' => 'Pass0rd', 'password_confirm' => 'Pass0rd']);
        $this->assertStaysOnRegister();
        self::assertNotNull($this->fieldError('password'), '7文字はエラー');

        $this->submitRegister(['password' => 'Passw0rd', 'password_confirm' => 'Passw0rd']);
        $this->assertGoesToConfirm();
    }

    public function test_U04_009(): void
    {
        foreach (['Password', '12345678', 'Ｐａｓｓｗ０ｒｄ１'] as $password) {
            $this->submitRegister(['password' => $password, 'password_confirm' => $password]);
            $this->assertStaysOnRegister();
            self::assertNotNull($this->fieldError('password'), "{$password} はエラー");
        }
    }

    public function test_U04_010(): void
    {
        foreach (['Passw0rd!', str_repeat('a', 71) . '1'] as $password) {
            $this->submitRegister(['password' => $password, 'password_confirm' => $password]);
            $this->assertGoesToConfirm();
        }
        $tooLong = str_repeat('a', 72) . '1';
        $this->submitRegister(['password' => $tooLong, 'password_confirm' => $tooLong]);
        $this->assertStaysOnRegister();
        self::assertNotNull($this->fieldError('password'), '73文字はパスワード欄の下にエラー');
    }

    public function test_U04_011(): void
    {
        $this->submitRegister(['password' => 'Passw0rd1', 'password_confirm' => 'Passw0rd2']);
        $this->assertStaysOnRegister();
        self::assertNotNull($this->fieldError('password_confirm'), '確認用欄の下にエラー');
    }

    public function test_U04_012(): void
    {
        foreach ([['2005', '2', '30'], ['2005', '4', '31'], ['2005', '2', '29']] as [$y, $m, $d]) {
            $this->submitRegister(['birth_year' => $y, 'birth_month' => $m, 'birth_day' => $d]);
            $this->assertStaysOnRegister();
            self::assertNotNull($this->fieldError('birth_year'), "{$y}/{$m}/{$d} はエラー");
        }
    }

    public function test_U04_013(): void
    {
        $this->submitRegister(['birth_year' => '2004', 'birth_month' => '2', 'birth_day' => '29']);
        $this->assertGoesToConfirm();

        $tomorrow = strtotime('tomorrow');
        $this->submitRegister(['birth_year' => date('Y', $tomorrow), 'birth_month' => date('n', $tomorrow), 'birth_day' => date('j', $tomorrow)]);
        $this->assertStaysOnRegister();
        self::assertNotNull($this->fieldError('birth_year'), '未来日はエラー');

        $this->submitRegister(['birth_year' => date('Y'), 'birth_month' => date('n'), 'birth_day' => date('j')]);
        $this->assertGoesToConfirm();
    }

    public function test_U04_014(): void
    {
        foreach (['あ' => false, 'あい' => true, str_repeat('あ', 20) => true, str_repeat('あ', 21) => false] as $nickname => $ok) {
            $this->submitRegister(['nickname' => (string) $nickname]);
            if ($ok) {
                $this->assertGoesToConfirm();
                continue;
            }
            $this->assertStaysOnRegister();
            self::assertNotNull($this->fieldError('nickname'), mb_strlen((string) $nickname) . '文字はエラー');
        }
    }

    public function test_U04_015(): void
    {
        foreach (['090-1234-5678' => true, '09012345678' => true, '０９０-１２３４-５６７８' => false, 'abc-defg-hijk' => false] as $phone => $ok) {
            $this->submitRegister(['phone' => (string) $phone]);
            if ($ok) {
                $this->assertGoesToConfirm();
                continue;
            }
            $this->assertStaysOnRegister();
            self::assertNotNull($this->fieldError('phone'), "{$phone} はエラー");
        }
    }

    public function test_U04_016(): void
    {
        foreach (['   ' => false, str_repeat('あ', 50) => true, str_repeat('あ', 51) => false] as $name => $ok) {
            $this->submitRegister(['name' => (string) $name]);
            if ($ok) {
                $this->assertGoesToConfirm();
                continue;
            }
            $this->assertStaysOnRegister();
            self::assertNotNull($this->fieldError('name'), '空白のみ・51文字はエラー');
        }
    }

    public function test_U04_017(): void
    {
        // ブラウザの入力チェックを通り、サーバー側で形式エラーになるメール（連続したドット）を使う
        $this->submitRegister(['email' => 'hanako..yamada@example.com', 'password' => 'Pass0rd', 'password_confirm' => 'Pass0rd1']);
        $this->assertStaysOnRegister();
        foreach (['email', 'password', 'password_confirm'] as $name) {
            self::assertNotNull($this->fieldError($name), "{$name} の下にエラーが同時に出る");
        }
    }

    public function test_U04_018(): void
    {
        $this->submitRegister(['password' => 'Pass0rd', 'password_confirm' => 'Pass0rd']);
        $this->assertStaysOnRegister();
        foreach (['name' => '山田 花子', 'email' => 'hanako.yamada@example.com', 'nickname' => 'デュオプレイヤー', 'phone' => '090-1234-5678',
            'birth_year' => '2005', 'birth_month' => '4', 'birth_day' => '12'] as $name => $value) {
            self::assertSame($value, $this->field($name)->property('value'), "{$name} は保持される");
        }
        self::assertSame('', $this->field('password')->property('value'), 'パスワードは空に戻る');
        self::assertSame('', $this->field('password_confirm')->property('value'), '確認用は空に戻る');
    }

    public function test_U04_019(): void
    {
        $script = '<script>alert(1)</script>';
        // 仕様書どおり氏名・ニックネームの両方に入れる。ニックネームは 25 文字で上限（20）を超えるため U04 に戻る
        $this->submitRegister(['name' => $script, 'nickname' => $script]);
        self::assertNull($this->web->alertText(), 'U04 の再表示でスクリプトは実行されない');
        self::assertSame($script, $this->field('name')->property('value'), '氏名は文字列のまま保持');
        self::assertSame($script, $this->field('nickname')->property('value'), 'ニックネームは文字列のまま保持');

        // U05 で確認する：氏名にスクリプト、ニックネームは上限内のタグ文字列
        $this->submitRegister(['name' => $script, 'nickname' => '<b>デュオ</b>']);
        $this->assertGoesToConfirm();
        self::assertNull($this->web->alertText(), 'U05 でスクリプトは実行されない');
        self::assertStringContainsString($script, $this->body(), '氏名は文字列として表示される');
        self::assertStringContainsString('<b>デュオ</b>', $this->body(), 'ニックネームも文字列として表示される');
    }

    public function test_U04_020(): void
    {
        $this->open('register.php');
        self::assertSame('password', $this->field('password')->attribute('type'));
        self::assertSame('password', $this->field('password_confirm')->attribute('type'));
    }

    public function test_U04_021(): void
    {
        $this->open('register.php');
        $this->clickLink('ログイン');
        self::assertSame('login.php', $this->path());
    }

    public function test_U04_022(): void
    {
        $this->open('register.php');
        foreach (self::VALID as $name => $value) {
            str_starts_with($name, 'birth_') ? $this->select($name, $value) : $this->fill($name, $value);
        }
        // 連打：同じボタンを続けて押す
        $this->web->script('var b = document.querySelector(".auth-form button[type=submit]"); b.click(); b.click(); return true;');
        self::assertTrue($this->waitForText('会員登録（確認）'), 'U05 が表示される');
        self::assertSame('register_confirm.php', $this->path());
        self::assertSame([], $this->errors(), 'エラーにならない');
    }

    public function test_U04_023(): void
    {
        // ドメインの各ラベルは 63 文字以内（メールの形式として正しい 254 文字）
        $label = str_repeat('a', 60);
        $email254 = str_repeat('b', 10) . '@' . implode('.', [$label, $label, $label, str_repeat('c', 57)]) . '.jp';
        self::assertSame(254, strlen($email254));
        $this->submitRegister(['email' => $email254]);
        $this->assertGoesToConfirm();

        $email255 = 'b' . $email254;
        $this->submitRegister(['email' => $email255]);
        $this->assertStaysOnRegister();
        self::assertNotNull($this->fieldError('email'), '255文字はメール欄の下にエラー');
    }
}
