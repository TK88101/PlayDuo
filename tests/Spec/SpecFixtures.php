<?php

declare(strict_types=1);

namespace PlayDuo\Tests\Spec;

use PDO;
use RuntimeException;

require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/totp.php';
require_once __DIR__ . '/../../includes/recovery.php';

/**
 * テスト仕様書「5. テストデータ」のデータ（playduo_test 専用・値はすべて架空）。
 * 商品は sql/seed.sql の 8 件をそのまま使う（実在の画像・配布 ZIP を指す）。
 * 会員の 6 桁は totp_code(秘密鍵, ステップ) で計算する。復旧コードは固定値を password_hash して入れる。
 */
final class SpecFixtures
{
    public const PASSWORD = 'Passw0rd1';
    public const ADMIN_ID = 'admin';
    public const ADMIN_PASSWORD = 'admin1234';

    // 商品 ID（seed.sql の固定 ID）
    public const IRONLINE = 1;     // 鉄骨前線 ¥4,180 C Windows のみ
    public const NEONSIGHT = 2;    // ネオンサイト ¥3,300 C
    public const THOUSAND = 3;     // 千年樹オンライン ¥2,200 B
    public const CLOUDPATH = 4;    // 雲路の旅団 ¥2,860 A Mac のみ
    public const BLOCKFIELD = 5;   // ブロックフィールド開拓記 ¥2,480 A
    public const ARENA = 6;        // アリーナ・ゼロ ¥3,080 B
    public const TWINMOON = 7;     // 双月決闘 ¥2,640 B
    public const BAYLINE = 8;      // 湾岸シグナル ¥3,960 A

    /** 会員 A〜E（キー＝仕様書の呼び名）：氏名・メール・生年月日・認証アプリの秘密鍵 */
    public const MEMBERS = [
        'A' => ['山田 花子', 'test.a@example.com', '2005-04-12', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXA'],
        'B' => ['佐藤 健', 'test.b@example.com', '1998-08-20', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXB'],
        'C' => ['鈴木 葵', 'test.c@example.com', '2013-05-01', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXC'],
        'D' => ['高橋 蓮', 'test.d@example.com', '2001-01-15', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXD'],
        'E' => ['田中 陽菜', 'test.e@example.com', '1995-12-03', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXE'],
    ];

    /** 会員ごとの復旧コード（表示形式）。全員に同じ並びで 10 個を入れる */
    public const RECOVERY_CODES = [
        'ABCDE-FGHJK', 'LMNPQ-RSTUV', 'WXYZ2-34567', 'BCDEF-GHJKL', 'MNPQR-STUVW',
        'XYZ23-45678', 'CDEFG-HJKLM', 'NPQRS-TUVWX', 'YZ234-56789', 'DEFGH-JKLMN',
    ];

    /** @var array<string, string> password_hash は遅いので、同じ値は 1 回だけ計算する */
    private static array $hashes = [];

    private static function hash(string $plain): string
    {
        return self::$hashes[$plain] ??= password_hash($plain, PASSWORD_DEFAULT);
    }

    public static function load(PDO $pdo): void
    {
        self::insertProducts($pdo);
        $pdo->prepare('INSERT INTO admins (login_id, password) VALUES (?, ?)')
            ->execute([self::ADMIN_ID, self::hash(self::ADMIN_PASSWORD)]);
        foreach (array_keys(self::MEMBERS) as $key) {
            self::insertMember($pdo, $key);
        }
        // 会員B：購入履歴 3 件（ブロックフィールド開拓記・ネオンサイト 2026/10/02、双月決闘 2026/09/28）
        self::purchase($pdo, 'B', '2026-09-28 14:20:00', self::TWINMOON);
        self::purchase($pdo, 'B', '2026-10-02 10:05:00', self::BLOCKFIELD, self::NEONSIGHT);
        // 会員C：ブロックフィールド開拓記は購入済み（年齢制限でネオンサイトは買えない）
        self::purchase($pdo, 'C', '2026-10-01 09:00:00', self::BLOCKFIELD);
        // 会員E：退会検証用（購入履歴あり）
        self::purchase($pdo, 'E', '2026-09-29 18:30:00', self::THOUSAND);
    }

    /** 管理画面仕様書「5. テストデータ」の会員（M0001〜M0005＝member_id 1〜5）：氏名・メール・生年月日・退会済みか */
    public const ADMIN_MEMBERS = [
        ['山田 花子', 'hanako.yamada@example.com', '2005-04-12', false],
        ['佐藤 健', 'ken.sato@example.com', '1998-08-20', false],
        ['鈴木 葵', 'aoi.suzuki@example.com', '2010-02-20', false],
        ['高橋 蓮', 'ren.takahashi@example.com', '2001-01-15', true],
        ['田中 陽菜', 'hina.tanaka@example.com', '1995-12-03', false],
    ];

    /** 管理画面仕様書の注文マスタ：注文番号 => [会員番号, 注文日時, 商品 ID...] */
    public const ADMIN_ORDERS = [
        'R260925893025' => [2, '2026-09-25 12:10:00', self::BAYLINE],
        'R260928160742' => [1, '2026-09-28 15:30:00', self::TWINMOON],
        'R260929715308' => [4, '2026-09-29 20:10:00', self::IRONLINE, self::ARENA],
        'R261001039564' => [5, '2026-10-01 09:45:00', self::THOUSAND],
        'R261002482917' => [1, '2026-10-02 21:15:00', self::BLOCKFIELD, self::NEONSIGHT],
    ];

    /**
     * 管理画面のテスト用データ（管理画面仕様書の会員マスタ・注文マスタ。g07 アリーナ・ゼロは非公開）。
     * TRUNCATE 直後に呼ぶ前提（member_id が 1 から振られ、M0001〜M0005 と一致する）
     */
    public static function loadAdmin(PDO $pdo): void
    {
        self::insertProducts($pdo);
        $pdo->prepare('UPDATE products SET public_flag = 0 WHERE product_id = ?')->execute([self::ARENA]);
        $pdo->prepare('INSERT INTO admins (login_id, password) VALUES (?, ?)')
            ->execute([self::ADMIN_ID, self::hash(self::ADMIN_PASSWORD)]);
        $member = $pdo->prepare(
            'INSERT INTO members (name, email, password, birth_date, nickname, phone, totp_secret, withdrawal_flag, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        );
        foreach (self::ADMIN_MEMBERS as $i => [$name, $email, $birth, $withdrawn]) {
            $member->execute([$name, $email, self::hash(self::PASSWORD), $birth, null, '090-1234-000' . ($i + 1),
                self::MEMBERS['A'][3], $withdrawn ? 1 : 0, sprintf('2026-08-%02d 10:00:00', $i + 1)]);
        }
        $order = $pdo->prepare('INSERT INTO orders (order_no, member_id, order_date) VALUES (?, ?, ?)');
        $detail = $pdo->prepare(
            'INSERT INTO order_details (order_id, product_id, member_id, product_name, price)
             SELECT ?, product_id, ?, name, price FROM products WHERE product_id = ?',
        );
        foreach (self::ADMIN_ORDERS as $orderNo => $row) {
            [$memberId, $date] = $row;
            $productIds = array_slice($row, 2);
            $order->execute([$orderNo, $memberId, $date]);
            $orderId = (int) $pdo->lastInsertId();
            foreach ($productIds as $productId) {
                $detail->execute([$orderId, $memberId, $productId]);
            }
        }
    }

    public static function memberId(PDO $pdo, string $key): int
    {
        $stmt = $pdo->prepare('SELECT member_id FROM members WHERE email = ?');
        $stmt->execute([self::email($key)]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new RuntimeException("会員{$key} がいません");
        }
        return (int) $id;
    }

    public static function email(string $key): string
    {
        return self::MEMBERS[$key][1];
    }

    public static function secret(string $key): string
    {
        return self::MEMBERS[$key][3];
    }

    /** 今の 6 桁（時間窓の切り替わり直前なら次の窓まで待つ） */
    public static function currentCode(string $key): string
    {
        return self::codeFor(self::secret($key));
    }

    public static function codeFor(string $secret): string
    {
        $now = time();
        if (30 - ($now % 30) < 3) {
            sleep(30 - ($now % 30));
            $now = time();
        }
        return totp_code($secret, totp_step($now));
    }

    /** 会員 1 人を入れて、復旧コード 10 件も入れる */
    private static function insertMember(PDO $pdo, string $key): void
    {
        [$name, $email, $birth, $secret] = self::MEMBERS[$key];
        $pdo->prepare(
            'INSERT INTO members (name, email, password, birth_date, nickname, phone, totp_secret, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([$name, $email, self::hash(self::PASSWORD), $birth,
            'プレイヤー' . $key, '090-1234-5678', $secret, '2026-09-01 10:00:00']);
        $memberId = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare('INSERT INTO recovery_codes (member_id, code_hash, created_at) VALUES (?, ?, ?)');
        foreach (self::RECOVERY_CODES as $code) {
            $stmt->execute([$memberId, self::hash(normalize_recovery_code($code)), '2026-09-01 10:00:00']);
        }
    }

    private static function purchase(PDO $pdo, string $key, string $orderDate, int ...$productIds): void
    {
        $memberId = self::memberId($pdo, $key);
        $orderNo = 'R' . date('ymd', (int) strtotime($orderDate)) . sprintf('%06d', random_int(0, 999999));
        $pdo->prepare('INSERT INTO orders (order_no, member_id, order_date) VALUES (?, ?, ?)')
            ->execute([$orderNo, $memberId, $orderDate]);
        $orderId = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare(
            'INSERT INTO order_details (order_id, product_id, member_id, product_name, price)
             SELECT ?, product_id, ?, name, price FROM products WHERE product_id = ?',
        );
        foreach ($productIds as $productId) {
            $stmt->execute([$orderId, $memberId, $productId]);
        }
    }

    /** seed.sql の商品 INSERT 文だけを取り出して流す（USE playduo は流さない） */
    private static function insertProducts(PDO $pdo): void
    {
        $seed = (string) file_get_contents(__DIR__ . '/../../sql/seed.sql');
        if (preg_match('/INSERT INTO products \(.*?ON DUPLICATE KEY UPDATE.*?;/s', $seed, $m) !== 1) {
            throw new RuntimeException('seed.sql に商品の INSERT が見つかりません');
        }
        $pdo->exec($m[0]);
    }
}
