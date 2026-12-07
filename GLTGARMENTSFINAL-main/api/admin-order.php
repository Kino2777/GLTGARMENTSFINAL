<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

glt_require_method('POST');
$admin = glt_require_role('admin');
glt_require_csrf();
$input = glt_input();
$orderId = filter_var($input['order_id'] ?? null, FILTER_VALIDATE_INT);
$action = $input['action'] ?? null;

if (!$orderId || $orderId < 1 || !is_string($action)) {
    glt_json(['error' => 'Provide a valid order_id and action.'], 422);
}
if (!in_array($action, ['record_payment', 'set_status', 'mark_picked_up'], true)) {
    glt_json(['error' => 'Unsupported order action.'], 422);
}

$amount = null;
$stage = null;
$referenceNote = null;
$nextStatus = null;
if ($action === 'record_payment') {
    $amountInput = $input['amount'] ?? null;
    $stage = $input['payment_stage'] ?? null;
    $referenceNote = $input['reference_note'] ?? null;
    if (!is_string($amountInput) && !is_int($amountInput)) {
        glt_json(['error' => 'Send the payment amount as a decimal string with at most two places.'], 422);
    }
    $amountInput = trim((string) $amountInput);
    if (!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $amountInput)
        || !is_string($stage) || !in_array($stage, ['downpayment', 'balance'], true)) {
        glt_json(['error' => 'Enter a positive amount and choose downpayment or balance.'], 422);
    }
    if ($referenceNote !== null && (!is_string($referenceNote) || strlen($referenceNote) > 500)) {
        glt_json(['error' => 'Reference note must be 500 characters or fewer.'], 422);
    }
    $amountCents = glt_money_cents($amountInput);
    if ($amountCents <= 0) {
        glt_json(['error' => 'Payment amount must be greater than zero.'], 422);
    }
    $amount = glt_cents_string($amountCents);
} elseif ($action === 'set_status') {
    $nextStatus = $input['status'] ?? null;
    if (!is_string($nextStatus) || !in_array($nextStatus, ['In Production', 'Finished'], true)) {
        glt_json(['error' => 'Status must be In Production or Finished.'], 422);
    }
}

$pdo = glt_pdo();
$pdo->beginTransaction();
try {
    $orderStatement = $pdo->prepare('SELECT * FROM job_orders WHERE order_id = :order_id FOR UPDATE');
    $orderStatement->execute(['order_id' => $orderId]);
    $order = $orderStatement->fetch();
    if (!$order) {
        $pdo->rollBack();
        glt_json(['error' => 'Order not found.'], 404);
    }

    if ($action === 'record_payment') {
        $newPaidCents = glt_money_cents((string) $order['amount_paid']) + $amountCents;
        if ($newPaidCents > glt_money_cents((string) $order['total_amount'])) {
            $pdo->rollBack();
            glt_json(['error' => 'Payment exceeds the remaining order balance.'], 422);
        }
        $payment = $pdo->prepare(
            'INSERT INTO payments (order_id, recorded_by_admin_id, payment_stage, amount, reference_note)
             VALUES (:order_id, :admin_id, :stage, :amount, :reference_note)'
        );
        $payment->execute([
            'order_id' => $orderId,
            'admin_id' => $admin['user_id'],
            'stage' => $stage,
            'amount' => $amount,
            'reference_note' => $referenceNote,
        ]);
        $updatePaid = $pdo->prepare('UPDATE job_orders SET amount_paid = :amount_paid WHERE order_id = :order_id');
        $updatePaid->execute(['amount_paid' => glt_cents_string($newPaidCents), 'order_id' => $orderId]);
    } elseif ($action === 'set_status') {
        if ($nextStatus === 'In Production'
            && ($order['status'] !== 'Pending Deposit'
                || glt_money_cents((string) $order['amount_paid']) < glt_money_cents((string) $order['required_downpayment']))) {
            $pdo->rollBack();
            glt_json(['error' => 'Record the required 50% downpayment before moving this order into production.'], 409);
        }
        if ($nextStatus === 'Finished' && $order['status'] !== 'In Production') {
            $pdo->rollBack();
            glt_json(['error' => 'Only an order in production can be marked finished.'], 409);
        }
        $updateStatus = $pdo->prepare('UPDATE job_orders SET status = :status WHERE order_id = :order_id');
        $updateStatus->execute(['status' => $nextStatus, 'order_id' => $orderId]);
    } else {
        if ($order['status'] !== 'Finished' || !$order['pickup_date'] || $order['pickup_date'] > date('Y-m-d')) {
            $pdo->rollBack();
            glt_json(['error' => 'Only finished orders scheduled for today or earlier can be marked picked up.'], 409);
        }
        if ($order['pickup_completed_at'] !== null) {
            $pdo->rollBack();
            glt_json(['error' => 'This order has already been marked picked up.'], 409);
        }
        $markPickedUp = $pdo->prepare(
            'UPDATE job_orders SET pickup_completed_at = CURRENT_TIMESTAMP WHERE order_id = :order_id'
        );
        $markPickedUp->execute(['order_id' => $orderId]);
    }

    $updatedStatement = $pdo->prepare(
        'SELECT order_id, jo_number, status, total_amount, required_downpayment, amount_paid,
                (total_amount - amount_paid) AS balance_due, pickup_date, pickup_time, pickup_completed_at
         FROM job_orders WHERE order_id = :order_id'
    );
    $updatedStatement->execute(['order_id' => $orderId]);
    $updatedOrder = $updatedStatement->fetch();
    $pdo->commit();
    glt_json(['ok' => true, 'order' => $updatedOrder]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}
