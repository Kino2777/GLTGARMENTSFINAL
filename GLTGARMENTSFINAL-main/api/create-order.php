<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

glt_require_method('POST');
$user = glt_require_role('customer');
glt_require_csrf();
$input = glt_input();

$productId = filter_var($input['product_id'] ?? null, FILTER_VALIDATE_INT);
$quantity = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT);
$mode = $input['roster_submission_mode'] ?? 'interactive_table';
$notesInput = $input['notes'] ?? '';
$rosterInput = $input['roster'] ?? [];
$includeInput = $input['include_jersey_numbers'] ?? false;

if (is_bool($includeInput)) {
    $requestedInclude = $includeInput;
} elseif (is_int($includeInput) && in_array($includeInput, [0, 1], true)) {
    $requestedInclude = $includeInput === 1;
} elseif (is_string($includeInput) && in_array(strtolower($includeInput), ['true', 'false', '1', '0'], true)) {
    $requestedInclude = in_array(strtolower($includeInput), ['true', '1'], true);
} else {
    $requestedInclude = null;
}

if ($requestedInclude === null) {
    glt_json(['error' => 'include_jersey_numbers must be a boolean.'], 422);
}
if (!$productId || $productId < 1 || !$quantity || $quantity < 1 || $quantity > 1000) {
    glt_json(['error' => 'Choose a valid product and a quantity from 1 to 1000.'], 422);
}
if (!is_string($mode) || !in_array($mode, ['interactive_table', 'file_upload'], true)) {
    glt_json(['error' => 'roster_submission_mode must be interactive_table or file_upload.'], 422);
}
if (!is_string($notesInput)) {
    glt_json(['error' => 'Notes must be text.'], 422);
}
$notes = trim($notesInput);
if (!is_array($rosterInput) || !array_is_list($rosterInput) || count($rosterInput) > 1000) {
    glt_json(['error' => 'Roster must be a list of no more than 1000 members.'], 422);
}
if ($mode === 'interactive_table' && count($rosterInput) !== $quantity) {
    glt_json(['error' => 'Interactive roster must contain exactly one member for every ordered unit.'], 422);
}
if (strlen($notes) > 5000) {
    glt_json(['error' => 'Notes must be 5000 characters or fewer.'], 422);
}

$roster = [];
foreach ($rosterInput as $index => $member) {
    if (!is_array($member)) {
        glt_json(['error' => 'Each roster entry must be an object.'], 422);
    }
    $name = $member['name'] ?? '';
    $number = $member['number'] ?? '';
    $topSize = $member['topSize'] ?? '';
    $bottomSize = $member['bottomSize'] ?? '';
    $gender = $member['gender'] ?? '';
    if (!is_string($name) || !is_string($number) || !is_string($topSize)
        || !is_string($bottomSize) || !is_string($gender)) {
        glt_json(['error' => 'Roster fields must be text.'], 422);
    }

    $name = trim($name);
    $number = trim($number);
    $topSize = trim($topSize);
    $bottomSize = trim($bottomSize);
    $gender = trim($gender);
    if ($name === '' || strlen($name) > 160 || strlen($number) > 12
        || strlen($topSize) > 20 || strlen($bottomSize) > 20 || strlen($gender) > 24) {
        glt_json(['error' => 'A roster name is required and roster fields must fit their size limits.'], 422);
    }
    $roster[] = [
        'row_order' => $index + 1,
        'name' => $name,
        'number' => $number === '' ? null : $number,
        'top_size' => $topSize === '' ? null : $topSize,
        'bottom_size' => $bottomSize === '' ? null : $bottomSize,
        'gender_fit' => $gender === '' ? null : $gender,
    ];
}

$pdo = glt_pdo();
$pdo->beginTransaction();
try {
    $productStatement = $pdo->prepare(
        'SELECT product_id, slug, name, category, base_price, unit_label, moq, jersey_number_mode
         FROM products WHERE product_id = :product_id AND is_active = 1 FOR UPDATE'
    );
    $productStatement->execute(['product_id' => $productId]);
    $product = $productStatement->fetch();
    if (!$product) {
        $pdo->rollBack();
        glt_json(['error' => 'Product is unavailable. Refresh the catalog and try again.'], 404);
    }
    if ($quantity < (int) $product['moq']) {
        $pdo->rollBack();
        glt_json(['error' => 'Quantity is below the product minimum order quantity.', 'minimum_order' => (int) $product['moq']], 422);
    }

    $includeNumbers = match ($product['jersey_number_mode']) {
        'always_enabled' => true,
        'disabled' => false,
        default => $requestedInclude,
    };

    $priceInCents = glt_money_cents((string) $product['base_price']);
    $totalInCents = $priceInCents * $quantity;
    $total = glt_cents_string($totalInCents);
    $downpayment = glt_cents_string(intdiv($totalInCents, 2) + ($totalInCents % 2));

    $year = (int) (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y');
    $insertSequence = $pdo->prepare('INSERT IGNORE INTO jo_sequences (sequence_year, last_number) VALUES (:year, 0)');
    $insertSequence->execute(['year' => $year]);
    $sequenceStatement = $pdo->prepare('SELECT last_number FROM jo_sequences WHERE sequence_year = :year FOR UPDATE');
    $sequenceStatement->execute(['year' => $year]);
    $nextNumber = (int) $sequenceStatement->fetchColumn() + 1;
    $updateSequence = $pdo->prepare('UPDATE jo_sequences SET last_number = :last_number WHERE sequence_year = :year');
    $updateSequence->execute(['last_number' => $nextNumber, 'year' => $year]);
    $joNumber = sprintf('JO-%04d-%03d', $year, $nextNumber);

    $insertOrder = $pdo->prepare(
        'INSERT INTO job_orders (
            jo_number, user_id, product_id, client_name_snapshot, organization_snapshot,
            email_snapshot, phone_snapshot, product_name_snapshot, category_snapshot,
            unit_label_snapshot, moq_snapshot, jersey_number_mode_snapshot, quantity,
            include_jersey_numbers, unit_price_snapshot, total_amount, required_downpayment,
            payment_method, roster_submission_mode, notes
         ) VALUES (
            :jo_number, :user_id, :product_id, :client_name, :organization,
            :email, :phone, :product_name, :category, :unit_label, :moq,
            :jersey_number_mode, :quantity, :include_numbers, :unit_price, :total_amount,
            :required_downpayment, \'face_to_face\', :roster_mode, :notes
         )'
    );
    $insertOrder->execute([
        'jo_number' => $joNumber,
        'user_id' => $user['user_id'],
        'product_id' => $product['product_id'],
        'client_name' => $user['full_name'],
        'organization' => $user['organization_name'],
        'email' => $user['email'],
        'phone' => $user['phone'],
        'product_name' => $product['name'],
        'category' => $product['category'],
        'unit_label' => $product['unit_label'],
        'moq' => $product['moq'],
        'jersey_number_mode' => $product['jersey_number_mode'],
        'quantity' => $quantity,
        'include_numbers' => $includeNumbers ? 1 : 0,
        'unit_price' => $product['base_price'],
        'total_amount' => $total,
        'required_downpayment' => $downpayment,
        'roster_mode' => $mode,
        'notes' => $notes === '' ? null : $notes,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    if ($roster !== []) {
        $insertMember = $pdo->prepare(
            'INSERT INTO roster_members
             (order_id, row_order, member_full_name, jersey_number, top_size, bottom_size, gender_fit)
             VALUES (:order_id, :row_order, :name, :number, :top_size, :bottom_size, :gender_fit)'
        );
        foreach ($roster as $member) {
            $insertMember->execute([
                'order_id' => $orderId,
                'row_order' => $member['row_order'],
                'name' => $member['name'],
                'number' => $includeNumbers ? $member['number'] : null,
                'top_size' => $member['top_size'],
                'bottom_size' => $member['bottom_size'],
                'gender_fit' => $member['gender_fit'],
            ]);
        }
    }

    $pdo->commit();
    glt_json([
        'ok' => true,
        'order_id' => $orderId,
        'jo_number' => $joNumber,
        'quantity' => $quantity,
        'unit_price' => $product['base_price'],
        'total_amount' => $total,
        'required_downpayment' => $downpayment,
        'status' => 'Pending Deposit',
    ], 201);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}
