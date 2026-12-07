<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

glt_require_method('GET');
$user = glt_require_auth();
$orderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT);
if (!$orderId || $orderId < 1) {
    glt_json(['error' => 'A valid order_id is required.'], 422);
}

$pdo = glt_pdo();
$order = glt_find_order($pdo, $orderId, $user);
if (!$order) {
    glt_json(['error' => 'Order not found.'], 404);
}
if ($order['status'] !== 'Finished' || !$order['finished_at'] || $order['pickup_completed_at']) {
    glt_json(['error' => 'Pickup scheduling is available after production is finished.'], 409);
}

[$firstDate, $lastDate] = glt_pickup_window($order['finished_at']);
$countStatement = $pdo->prepare(
    "SELECT COUNT(*) FROM job_orders
     WHERE pickup_date = :pickup_date AND order_id <> :order_id AND status = 'Finished'"
);
$dates = [];
for ($date = $firstDate; $date <= $lastDate; $date = $date->modify('+1 day')) {
    $dateString = $date->format('Y-m-d');
    $isSunday = (int) $date->format('N') === 7;
    $countStatement->execute(['pickup_date' => $dateString, 'order_id' => $orderId]);
    $booked = (int) $countStatement->fetchColumn();
    $remaining = max(0, 5 - $booked);
    $dates[] = [
        'date' => $dateString,
        'closed' => $isSunday,
        'booked' => $booked,
        'remaining' => $isSunday ? 0 : $remaining,
        'available' => !$isSunday && $remaining > 0,
    ];
}

glt_json([
    'order_id' => $orderId,
    'window' => ['from' => $firstDate->format('Y-m-d'), 'through' => $lastDate->format('Y-m-d')],
    'daily_limit' => 5,
    'times' => ['09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00'],
    'dates' => $dates,
]);
