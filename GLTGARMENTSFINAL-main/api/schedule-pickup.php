<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

glt_require_method('POST');
$user = glt_require_auth();
glt_require_csrf();
$input = glt_input();
$orderId = filter_var($input['order_id'] ?? null, FILTER_VALIDATE_INT);
$pickupDateInput = $input['pickup_date'] ?? '';
$pickupTimeInput = $input['pickup_time'] ?? '';
if (!is_string($pickupDateInput) || !is_string($pickupTimeInput)) {
    glt_json(['error' => 'Pickup date and time must be text values.'], 422);
}
$pickupDate = trim($pickupDateInput);
$pickupTime = trim($pickupTimeInput);

if (!$orderId || $orderId < 1 || !glt_valid_date($pickupDate)) {
    glt_json(['error' => 'Provide a valid order_id and pickup_date (YYYY-MM-DD).'], 422);
}
if (!preg_match('/^(0[9]|1[0-7]):00(?::00)?$/', $pickupTime)) {
    glt_json(['error' => 'Choose an available pickup hour from 09:00 through 17:00.'], 422);
}
$pickupTime = strlen($pickupTime) === 5 ? $pickupTime . ':00' : $pickupTime;

$pdo = glt_pdo();
$pdo->beginTransaction();
try {
    $sql = 'SELECT * FROM job_orders WHERE order_id = :order_id';
    $parameters = ['order_id' => $orderId];
    if ($user['role'] !== 'admin') {
        $sql .= ' AND user_id = :user_id';
        $parameters['user_id'] = $user['user_id'];
    }
    $sql .= ' FOR UPDATE';
    $orderStatement = $pdo->prepare($sql);
    $orderStatement->execute($parameters);
    $order = $orderStatement->fetch();
    if (!$order) {
        $pdo->rollBack();
        glt_json(['error' => 'Order not found.'], 404);
    }
    if ($order['status'] !== 'Finished' || !$order['finished_at'] || $order['pickup_completed_at']) {
        $pdo->rollBack();
        glt_json(['error' => 'Pickup scheduling is available after production is finished.'], 409);
    }

    [$firstDate, $lastDate] = glt_pickup_window($order['finished_at']);
    $selectedDate = new DateTimeImmutable($pickupDate, new DateTimeZone('Asia/Manila'));
    if ($selectedDate < $firstDate || $selectedDate > $lastDate || (int) $selectedDate->format('N') === 7) {
        $pdo->rollBack();
        glt_json(['error' => 'Choose a Monday-Saturday date in the 14-day pickup window.'], 422);
    }

    $datesToLock = array_values(array_unique(array_filter([$order['pickup_date'], $pickupDate])));
    sort($datesToLock, SORT_STRING);
    foreach ($datesToLock as $dateToLock) {
        $insertLock = $pdo->prepare('INSERT IGNORE INTO pickup_day_locks (pickup_date) VALUES (:pickup_date)');
        $insertLock->execute(['pickup_date' => $dateToLock]);
        $lockDate = $pdo->prepare('SELECT pickup_date FROM pickup_day_locks WHERE pickup_date = :pickup_date FOR UPDATE');
        $lockDate->execute(['pickup_date' => $dateToLock]);
        $lockDate->fetchColumn();
    }

    $count = $pdo->prepare(
        "SELECT COUNT(*) FROM job_orders
         WHERE pickup_date = :pickup_date AND order_id <> :order_id AND status = 'Finished'"
    );
    $count->execute(['pickup_date' => $pickupDate, 'order_id' => $orderId]);
    if ((int) $count->fetchColumn() >= 5) {
        $pdo->rollBack();
        glt_json(['error' => 'This date is fully booked. Choose another available date.'], 409);
    }

    $update = $pdo->prepare(
        'UPDATE job_orders SET pickup_date = :pickup_date, pickup_time = :pickup_time,
         pickup_completed_at = NULL WHERE order_id = :order_id'
    );
    $update->execute([
        'pickup_date' => $pickupDate,
        'pickup_time' => $pickupTime,
        'order_id' => $orderId,
    ]);
    $pdo->commit();
    glt_json([
        'ok' => true,
        'order_id' => $orderId,
        'pickup_date' => $pickupDate,
        'pickup_time' => substr($pickupTime, 0, 5),
        'message' => 'Pickup appointment saved.',
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}
