<?php

declare(strict_types=1);

// orders / order_details の DB 操作（合計金額は持たず、order_details.price の合計で出す）
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

const ORDER_NO_SUFFIX_MAX = 999999;
const ORDER_NO_PATTERN = '/\AR[0-9]{12}\z/';
const ORDER_NO_MAX_ATTEMPTS = 5;      // 1 日 10 万件程度までを想定（それを超えるなら桁数を見直す）

// 空いている注文番号を引けなかった（購入画面では「時間をおいて再試行」を出す）
final class OrderNumberUnavailable extends RuntimeException
{
}

/**
 * 呼び出し側のトランザクションの中で使う。商品名・価格は今の値を注文詳細に保存する。
 * @param list<array{product_id: int|string, name: string, price: int|string}> $rows
 * @param (callable(): int)|null $drawSuffix 番号の末尾 6 桁を引く関数（テスト用。省略時は暗号論的乱数）
 * @return array{order_id: int, order_no: string}
 */
function create_order(PDO $pdo, int $memberId, array $rows, int $now, ?callable $drawSuffix = null): array
{
    $order = insert_order($pdo, $memberId, db_datetime($now), $drawSuffix ?? static fn (): int => random_int(0, ORDER_NO_SUFFIX_MAX));
    $orderId = $order['order_id'];

    $stmt = $pdo->prepare(
        'INSERT INTO order_details (order_id, product_id, member_id, product_name, price) VALUES (?, ?, ?, ?, ?)',
    );
    foreach ($rows as $row) {
        $stmt->execute([$orderId, (int) $row['product_id'], $memberId, $row['name'], (int) $row['price']]);
    }
    return $order;
}

/**
 * 番号が重複したときだけ引き直す（重複キーで失敗した INSERT は文だけ取り消され、トランザクションは続く）。
 * 外部キー違反・デッドロックなど他のエラーはそのまま投げる。
 * @param callable(): int $drawSuffix
 * @return array{order_id: int, order_no: string}
 */
function insert_order(PDO $pdo, int $memberId, string $orderDate, callable $drawSuffix): array
{
    $stmt = $pdo->prepare('INSERT INTO orders (order_no, member_id, order_date) VALUES (?, ?, ?)');
    for ($attempt = 1; $attempt <= ORDER_NO_MAX_ATTEMPTS; $attempt++) {
        $orderNo = format_order_number($drawSuffix(), $orderDate);
        try {
            $stmt->execute([$orderNo, $memberId, $orderDate]);
            return ['order_id' => (int) $pdo->lastInsertId(), 'order_no' => $orderNo];
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== MYSQL_DUPLICATE_ENTRY) {
                throw $e;
            }
        }
    }
    throw new OrderNumberUnavailable('注文番号を ' . ORDER_NO_MAX_ATTEMPTS . ' 回引いてもすべて使用済みでした');
}

/**
 * U10：自分の注文だけ（他人の注文・存在しない番号は null）。
 * @return array{order: array{order_id: int, order_no: string, order_date: string}, items: list<array>, total: int}|null
 */
function find_member_order(PDO $pdo, int $memberId, string $orderNo): ?array
{
    $stmt = $pdo->prepare('SELECT order_id, order_no, order_date FROM orders WHERE order_no = ? AND member_id = ?');
    $stmt->execute([$orderNo, $memberId]);
    $order = $stmt->fetch();
    if ($order === false) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT d.product_id, d.product_name, d.price, p.image, p.os_windows, p.os_mac'
        . ' FROM order_details d JOIN products p ON p.product_id = d.product_id'
        . ' WHERE d.order_id = ? ORDER BY d.product_id',
    );
    $stmt->execute([$order['order_id']]);
    $items = $stmt->fetchAll();

    return [
        'order' => $order,
        'items' => $items,
        'total' => array_sum(array_map(static fn (array $i): int => (int) $i['price'], $items)),
    ];
}

// 表示用の注文番号：R＋注文日 yyMMdd＋6 桁（常に 13 文字）。末尾は乱数で、販売数を推測させない
// （趙 11/30 決定、要確認 Q13 の置き換え）。番号は本人確認に使わない
function format_order_number(int $suffix, string $orderDate): string
{
    if ($suffix < 0 || $suffix > ORDER_NO_SUFFIX_MAX) {
        throw new InvalidArgumentException("注文番号の末尾が範囲外です: {$suffix}");
    }
    $yymmdd = substr($orderDate, 2, 2) . substr($orderDate, 5, 2) . substr($orderDate, 8, 2);
    return sprintf('R%s%06d', $yymmdd, $suffix);
}

// URL の注文番号：正しい形だけ通す。それ以外は null
function parse_order_number(mixed $value): ?string
{
    return is_string($value) && preg_match(ORDER_NO_PATTERN, $value) === 1 ? $value : null;
}
