<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $secure,
    'samesite' => 'Lax',
    'path' => '/',
]);
session_start();

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function requestInteger($value): ?int
{
    if (!is_int($value) && !is_string($value)) {
        return null;
    }

    $result = filter_var($value, FILTER_VALIDATE_INT);
    return $result === false ? null : $result;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    respond(405, ['message' => 'Method not allowed.']);
}

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
    respond(401, ['message' => 'Please log in to access your orders.']);
}
$userId = $_SESSION['user_id'];

try {
    require __DIR__ . '/db.php';

    $userQuery = $pdo->prepare(
        'SELECT user_id, phone, address
         FROM users
         WHERE user_id = :user_id AND account_status = \'active\'
         LIMIT 1'
    );
    $userQuery->execute(['user_id' => $userId]);
    $user = $userQuery->fetch();
    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_phone']);
        respond(403, ['message' => 'Please log in with an active customer account.']);
    }

    if ($method === 'GET') {
        $orderNumber = isset($_GET['order_number']) && is_string($_GET['order_number'])
            ? trim($_GET['order_number'])
            : '';

        if ($orderNumber !== '' && !preg_match('/^[A-Za-z0-9-]{1,24}$/', $orderNumber)) {
            respond(422, ['message' => 'Invalid order number.']);
        }

        $sql = 'SELECT o.order_id AS internal_id, o.order_number AS order_id,
                       DATE(o.order_date) AS order_date, o.total_amount,
                       o.order_status, o.payment_method, o.payment_status,
                       o.payment_ref, o.delivery_fee, o.discount,
                       o.expected_delivery, o.pharmacy_name AS pharmacy,
                       o.delivery_address, o.delivery_phone
                FROM orders o
                WHERE o.user_id = :user_id';
        $params = ['user_id' => $userId];

        if ($orderNumber !== '') {
            $sql .= ' AND o.order_number = :order_number';
            $params['order_number'] = $orderNumber;
        }
        $sql .= ' ORDER BY o.order_date DESC';
        if ($orderNumber === '') {
            $sql .= ' LIMIT 100';
        }

        $orderQuery = $pdo->prepare($sql);
        $orderQuery->execute($params);
        $orders = $orderQuery->fetchAll();

        if ($orderNumber !== '' && !$orders) {
            respond(404, ['message' => 'Order not found.']);
        }

        $internalIds = array_map(static function (array $order): int {
            return (int)$order['internal_id'];
        }, $orders);

        $itemsByOrder = [];
        if ($internalIds) {
            $placeholders = implode(',', array_fill(0, count($internalIds), '?'));
            $itemQuery = $pdo->prepare(
                'SELECT order_id, order_item_id, medicine_id,
                        medicine_name AS name, quantity, unit_price AS price
                 FROM order_items
                 WHERE order_id IN (' . $placeholders . ')
                 ORDER BY order_item_id'
            );
            $itemQuery->execute($internalIds);
            foreach ($itemQuery->fetchAll() as $item) {
                $internalId = (int)$item['order_id'];
                unset($item['order_id']);
                $item['order_item_id'] = (int)$item['order_item_id'];
                $item['medicine_id'] = $item['medicine_id'] === null ? null : (int)$item['medicine_id'];
                $item['quantity'] = (int)$item['quantity'];
                $item['price'] = (float)$item['price'];
                $itemsByOrder[$internalId][] = $item;
            }
        }

        foreach ($orders as &$order) {
            $internalId = (int)$order['internal_id'];
            unset($order['internal_id']);
            $order['total_amount'] = (float)$order['total_amount'];
            $order['delivery_fee'] = (float)$order['delivery_fee'];
            $order['discount'] = (float)$order['discount'];
            $order['items'] = $itemsByOrder[$internalId] ?? [];
        }
        unset($order);

        if ($orderNumber !== '') {
            respond(200, ['order' => $orders[0]]);
        }
        respond(200, ['orders' => $orders]);
    }

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== 0) {
        respond(415, ['message' => 'Send order details as application/json.']);
    }

    try {
        $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        respond(400, ['message' => 'Request body must contain valid JSON.']);
    }
    if (!is_array($input)) {
        respond(400, ['message' => 'Request body must be a JSON object.']);
    }

    if (($input['action'] ?? null) === 'cancel') {
        $orderNumber = isset($input['order_number']) && is_string($input['order_number'])
            ? trim($input['order_number'])
            : '';
        if (!preg_match('/^[A-Za-z0-9-]{1,24}$/', $orderNumber)) {
            respond(422, ['field' => 'order_number', 'message' => 'Provide a valid order number.']);
        }

        $pdo->beginTransaction();
        $orderQuery = $pdo->prepare(
            'SELECT order_id, pharmacy_id, order_status, payment_status
             FROM orders
             WHERE order_number = :order_number AND user_id = :user_id
             LIMIT 1
             FOR UPDATE'
        );
        $orderQuery->execute(['order_number' => $orderNumber, 'user_id' => $userId]);
        $order = $orderQuery->fetch();
        if (!$order) {
            $pdo->rollBack();
            respond(404, ['message' => 'Order not found.']);
        }
        if (!in_array($order['order_status'], ['Order Placed', 'Confirmed'], true)) {
            $pdo->rollBack();
            respond(409, ['message' => 'This order can no longer be cancelled.']);
        }

        if ($order['pharmacy_id'] !== null) {
            $itemsQuery = $pdo->prepare(
                'SELECT medicine_id, quantity
                 FROM order_items
                 WHERE order_id = :order_id AND medicine_id IS NOT NULL'
            );
            $itemsQuery->execute(['order_id' => $order['order_id']]);
            $inventoryQuery = $pdo->prepare(
                'SELECT quantity FROM pharmacy_medicines
                 WHERE pharmacy_id = :pharmacy_id AND medicine_id = :medicine_id
                 FOR UPDATE'
            );
            $inventoryUpdate = $pdo->prepare(
                'UPDATE pharmacy_medicines
                 SET quantity = :quantity, stock_status = :stock_status
                 WHERE pharmacy_id = :pharmacy_id AND medicine_id = :medicine_id'
            );
            foreach ($itemsQuery->fetchAll() as $item) {
                $inventoryQuery->execute([
                    'pharmacy_id' => $order['pharmacy_id'],
                    'medicine_id' => $item['medicine_id'],
                ]);
                $inventory = $inventoryQuery->fetch();
                if (!$inventory) {
                    continue;
                }
                $remaining = (int)$inventory['quantity'] + (int)$item['quantity'];
                $inventoryUpdate->execute([
                    'quantity' => $remaining,
                    'stock_status' => $remaining <= 10 ? 'low_stock' : 'in_stock',
                    'pharmacy_id' => $order['pharmacy_id'],
                    'medicine_id' => $item['medicine_id'],
                ]);
            }
        }

        $cancelOrder = $pdo->prepare(
            'UPDATE orders
             SET order_status = \'Cancelled\',
                 payment_status = CASE
                     WHEN payment_status = \'Paid\' THEN \'Refund initiated\'
                     ELSE \'Cancelled\'
                 END
             WHERE order_id = :order_id'
        );
        $cancelOrder->execute(['order_id' => $order['order_id']]);
        $pdo->commit();
        respond(200, ['message' => 'Order cancelled.']);
    }

    $defaultPharmacyId = requestInteger($input['pharmacy_id'] ?? null);

    $paymentMethod = isset($input['payment_method']) && is_string($input['payment_method'])
        ? trim($input['payment_method'])
        : '';
    if ($paymentMethod !== 'Cash on Delivery') {
        respond(422, [
            'field' => 'payment_method',
            'message' => 'Only Cash on Delivery is currently available for orders.',
        ]);
    }

    $deliveryAddress = isset($input['delivery_address']) && is_string($input['delivery_address'])
        ? trim($input['delivery_address'])
        : '';
    if ($deliveryAddress === '') {
        $deliveryAddress = trim((string)$user['address']);
    }
    if ($deliveryAddress === '' || strlen($deliveryAddress) > 500) {
        respond(422, [
            'field' => 'delivery_address',
            'message' => 'Provide a delivery address of 1 to 500 characters.',
        ]);
    }

    $deliveryPhone = isset($input['delivery_phone']) && is_string($input['delivery_phone'])
        ? trim($input['delivery_phone'])
        : trim((string)$user['phone']);
    if ($deliveryPhone !== '' && (strlen($deliveryPhone) > 20 || !preg_match('/^[0-9+(). -]+$/', $deliveryPhone))) {
        respond(422, ['field' => 'delivery_phone', 'message' => 'Enter a valid delivery phone number.']);
    }

    $requestedItems = $input['items'] ?? null;
    if (!is_array($requestedItems) || count($requestedItems) < 1 || count($requestedItems) > 50) {
        respond(422, ['field' => 'items', 'message' => 'An order must contain between 1 and 50 medicine items.']);
    }

    $items = [];
    $seenMedicineIds = [];
    foreach ($requestedItems as $requestedItem) {
        if (!is_array($requestedItem)) {
            respond(422, ['field' => 'items', 'message' => 'Each item must include a medicine ID and quantity.']);
        }

        $medicineId = requestInteger($requestedItem['medicine_id'] ?? null);
        $quantity = requestInteger($requestedItem['quantity'] ?? null);
        $pharmacyId = requestInteger($requestedItem['pharmacy_id'] ?? $defaultPharmacyId);
        if ($medicineId === null || $medicineId < 1 || $quantity === null || $quantity < 1
            || $quantity > 1000 || $pharmacyId === null || $pharmacyId < 1) {
            respond(422, ['field' => 'items', 'message' => 'Medicine IDs and quantities must be valid positive integers.']);
        }
        if (isset($seenMedicineIds[$medicineId])) {
            respond(422, ['field' => 'items', 'message' => 'Each medicine may only appear once in the item list.']);
        }

        $seenMedicineIds[$medicineId] = true;
        $items[] = [
            'medicine_id' => $medicineId,
            'quantity' => $quantity,
            'pharmacy_id' => $pharmacyId,
        ];
    }

    $itemsByPharmacy = [];
    foreach ($items as $item) {
        $itemsByPharmacy[$item['pharmacy_id']][] = $item;
    }
    ksort($itemsByPharmacy, SORT_NUMERIC);

    $pdo->beginTransaction();

    $pharmacyQuery = $pdo->prepare(
        'SELECT pharmacy_id, name
         FROM pharmacies
         WHERE pharmacy_id = :pharmacy_id AND status = \'active\'
         LIMIT 1'
    );

    $inventoryQuery = $pdo->prepare(
        'SELECT pm.quantity, pm.price, m.medicine_name, m.requires_prescription
         FROM pharmacy_medicines pm
         JOIN medicines m ON m.medicine_id = pm.medicine_id
         WHERE pm.pharmacy_id = :pharmacy_id
           AND pm.medicine_id = :medicine_id
           AND m.is_active = 1
         FOR UPDATE'
    );
    $stockUpdate = $pdo->prepare(
        'UPDATE pharmacy_medicines
         SET quantity = :quantity, stock_status = :stock_status
         WHERE pharmacy_id = :pharmacy_id AND medicine_id = :medicine_id'
    );
    $orderInsert = $pdo->prepare(
        'INSERT INTO orders (
            order_number, user_id, pharmacy_id, pharmacy_name,
            payment_method, payment_status, delivery_address, delivery_phone,
            items_total, delivery_fee, discount, total_amount
         ) VALUES (
            :order_number, :user_id, :pharmacy_id, :pharmacy_name,
            :payment_method, \'Pay on delivery\', :delivery_address, :delivery_phone,
            :items_total, :delivery_fee, :discount, :total_amount
         )'
    );
    $itemInsert = $pdo->prepare(
        'INSERT INTO order_items (order_id, medicine_id, medicine_name, quantity, unit_price)
         VALUES (:order_id, :medicine_id, :medicine_name, :quantity, :unit_price)'
    );
    $placedOrders = [];

    foreach ($itemsByPharmacy as $pharmacyId => $pharmacyItems) {
        $pharmacyQuery->execute(['pharmacy_id' => $pharmacyId]);
        $pharmacy = $pharmacyQuery->fetch();
        if (!$pharmacy) {
            $pdo->rollBack();
            respond(409, [
                'field' => 'items',
                'message' => 'A selected pharmacy is no longer available.',
            ]);
        }

        usort($pharmacyItems, static function (array $left, array $right): int {
            return $left['medicine_id'] <=> $right['medicine_id'];
        });
        $itemRows = [];
        $itemsTotalCents = 0;
        foreach ($pharmacyItems as $item) {
            $inventoryQuery->execute([
                'pharmacy_id' => $pharmacyId,
                'medicine_id' => $item['medicine_id'],
            ]);
            $inventory = $inventoryQuery->fetch();
            if (!$inventory) {
                $pdo->rollBack();
                respond(409, [
                    'field' => 'items',
                    'message' => 'One or more medicines are not available at the selected pharmacy.',
                ]);
            }
            if ((int)$inventory['requires_prescription'] === 1) {
                $pdo->rollBack();
                respond(422, [
                    'field' => 'items',
                    'medicine_id' => $item['medicine_id'],
                    'message' => 'Prescription verification is not available yet, so this medicine cannot be ordered online.',
                ]);
            }

            $available = (int)$inventory['quantity'];
            if ($available < $item['quantity']) {
                $pdo->rollBack();
                respond(409, [
                    'field' => 'items',
                    'medicine_id' => $item['medicine_id'],
                    'message' => 'There is not enough stock to fulfill the requested quantity.',
                ]);
            }

            $unitPrice = (string)$inventory['price'];
            $unitPriceCents = (int)round((float)$unitPrice * 100);
            $itemsTotalCents += $unitPriceCents * $item['quantity'];
            if ($itemsTotalCents > 9999999999) {
                $pdo->rollBack();
                respond(422, ['field' => 'items', 'message' => 'The order total is too large.']);
            }

            $remaining = $available - $item['quantity'];
            $stockStatus = $remaining === 0
                ? 'out_of_stock'
                : ($remaining <= 10 ? 'low_stock' : 'in_stock');
            $stockUpdate->execute([
                'quantity' => $remaining,
                'stock_status' => $stockStatus,
                'pharmacy_id' => $pharmacyId,
                'medicine_id' => $item['medicine_id'],
            ]);

            $itemRows[] = [
                'medicine_id' => $item['medicine_id'],
                'medicine_name' => $inventory['medicine_name'],
                'quantity' => $item['quantity'],
                'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
            ];
        }

        $deliveryFee = '0.00';
        $discount = '0.00';
        $itemsTotal = number_format($itemsTotalCents / 100, 2, '.', '');
        $orderNumber = 'PT' . strtoupper(bin2hex(random_bytes(6)));
        $orderInsert->execute([
            'order_number' => $orderNumber,
            'user_id' => $userId,
            'pharmacy_id' => $pharmacyId,
            'pharmacy_name' => $pharmacy['name'],
            'payment_method' => $paymentMethod,
            'delivery_address' => $deliveryAddress,
            'delivery_phone' => $deliveryPhone !== '' ? $deliveryPhone : null,
            'items_total' => $itemsTotal,
            'delivery_fee' => $deliveryFee,
            'discount' => $discount,
            'total_amount' => $itemsTotal,
        ]);
        $internalOrderId = (int)$pdo->lastInsertId();
        foreach ($itemRows as $itemRow) {
            $itemInsert->execute([
                'order_id' => $internalOrderId,
                'medicine_id' => $itemRow['medicine_id'],
                'medicine_name' => $itemRow['medicine_name'],
                'quantity' => $itemRow['quantity'],
                'unit_price' => $itemRow['unit_price'],
            ]);
        }
        $placedOrders[] = [
            'order_id' => $orderNumber,
            'pharmacy' => $pharmacy['name'],
            'total_amount' => (float)$itemsTotal,
        ];
    }

    $pdo->commit();
    $response = [
        'message' => 'Order placed successfully.',
        'orders' => $placedOrders,
        'payment_status' => 'Pay on delivery',
    ];
    if (count($placedOrders) === 1) {
        $response['order_id'] = $placedOrders[0]['order_id'];
        $response['total_amount'] = $placedOrders[0]['total_amount'];
    }
    respond(201, $response);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PharmaTrack order API database error: ' . $exception->getMessage());
    respond(500, ['message' => 'Orders are unavailable. Please try again later.']);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PharmaTrack order API error: ' . $exception->getMessage());
    respond(500, ['message' => 'Orders are unavailable. Please try again later.']);
}
