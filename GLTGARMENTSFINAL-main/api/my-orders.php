<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

glt_require_method('GET');
$user = glt_require_role('customer');
$pdo = glt_pdo();
$statement = $pdo->prepare(
    'SELECT order_id, jo_number, client_name_snapshot, organization_snapshot, email_snapshot,
            phone_snapshot, product_name_snapshot, category_snapshot, unit_label_snapshot,
            quantity, include_jersey_numbers, unit_price_snapshot, total_amount,
            required_downpayment, amount_paid, (total_amount - amount_paid) AS balance_due,
            payment_method, status, roster_submission_mode, pickup_date, pickup_time,
            finished_at, pickup_completed_at, notes, created_at, updated_at
     FROM job_orders
     WHERE user_id = :user_id
     ORDER BY created_at DESC
     LIMIT 100'
);
$statement->execute(['user_id' => $user['user_id']]);
$orders = $statement->fetchAll();

if ($orders !== []) {
    $orderIds = array_map(static fn(array $order): int => (int) $order['order_id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

    $rosterStatement = $pdo->prepare(
        "SELECT order_id, row_order, member_full_name, jersey_number, top_size, bottom_size, gender_fit
         FROM roster_members WHERE order_id IN ({$placeholders}) ORDER BY order_id, row_order"
    );
    $rosterStatement->execute($orderIds);
    $rosterByOrder = [];
    foreach ($rosterStatement->fetchAll() as $member) {
        $rosterByOrder[(int) $member['order_id']][] = $member;
    }

    $paymentsStatement = $pdo->prepare(
        "SELECT payment_id, order_id, payment_stage, amount, paid_at, reference_note
         FROM payments WHERE order_id IN ({$placeholders}) ORDER BY paid_at, payment_id"
    );
    $paymentsStatement->execute($orderIds);
    $paymentsByOrder = [];
    foreach ($paymentsStatement->fetchAll() as $payment) {
        $paymentsByOrder[(int) $payment['order_id']][] = $payment;
    }

    foreach ($orders as &$order) {
        $orderId = (int) $order['order_id'];
        $order['roster'] = $rosterByOrder[$orderId] ?? [];
        $order['payments'] = $paymentsByOrder[$orderId] ?? [];
    }
    unset($order);
}

glt_json(['orders' => $orders]);
