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

function cartRespond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function cartInteger($value): ?int
{
    if (!is_int($value) && !is_string($value)) {
        return null;
    }

    $result = filter_var($value, FILTER_VALIDATE_INT);
    return $result === false ? null : $result;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
    header('Allow: GET, POST, DELETE');
    cartRespond(405, ['message' => 'Method not allowed.']);
}

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
    cartRespond(401, ['message' => 'Please log in to access your cart.']);
}
$userId = $_SESSION['user_id'];

try {
    require __DIR__ . '/db.php';

    $userQuery = $pdo->prepare(
        'SELECT user_id
         FROM users
         WHERE user_id = :user_id AND account_status = \'active\'
         LIMIT 1'
    );
    $userQuery->execute(['user_id' => $userId]);
    if (!$userQuery->fetch()) {
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_phone']);
        cartRespond(403, ['message' => 'Please log in with an active customer account.']);
    }

    if ($method === 'GET') {
        $query = $pdo->prepare(
            'SELECT c.cart_id, c.quantity,
                    m.medicine_id AS id, m.medicine_name AS name, m.category,
                    m.requires_prescription,
                    MIN(CASE WHEN p.status = \'active\' THEN pm.price END) AS price,
                    COALESCE(SUM(CASE WHEN p.status = \'active\' THEN pm.quantity ELSE 0 END), 0) AS stock,
                    COUNT(DISTINCT CASE WHEN p.status = \'active\' THEN p.pharmacy_id END) AS pharmacy_count
             FROM cart c
             JOIN medicines m ON m.medicine_id = c.medicine_id
             LEFT JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
             LEFT JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
             WHERE c.user_id = :user_id AND m.is_active = 1
             GROUP BY c.cart_id, c.quantity, m.medicine_id, m.medicine_name,
                      m.category, m.requires_prescription
             ORDER BY c.added_at DESC'
        );
        $query->execute(['user_id' => $userId]);
        $items = $query->fetchAll();

        foreach ($items as &$item) {
            $item['cart_id'] = (int)$item['cart_id'];
            $item['id'] = (int)$item['id'];
            $item['quantity'] = (int)$item['quantity'];
            $item['price'] = $item['price'] === null ? null : (float)$item['price'];
            $item['stock'] = (int)$item['stock'];
            $item['pharmacy_count'] = (int)$item['pharmacy_count'];
            $item['requires_prescription'] = (bool)$item['requires_prescription'];
        }
        unset($item);

        cartRespond(200, ['items' => $items]);
    }

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== 0) {
        cartRespond(415, ['message' => 'Send cart changes as application/json.']);
    }

    try {
        $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        cartRespond(400, ['message' => 'Request body must contain valid JSON.']);
    }
    if (!is_array($input)) {
        cartRespond(400, ['message' => 'Request body must be a JSON object.']);
    }

    $action = isset($input['action']) && is_string($input['action']) ? trim($input['action']) : '';

    if ($action === 'clear') {
        $clear = $pdo->prepare('DELETE FROM cart WHERE user_id = :user_id');
        $clear->execute(['user_id' => $userId]);
        cartRespond(200, ['message' => 'Cart cleared.', 'items' => []]);
    }

    $medicineId = cartInteger($input['medicine_id'] ?? null);
    if ($medicineId === null || $medicineId < 1) {
        cartRespond(422, ['field' => 'medicine_id', 'message' => 'Provide a valid medicine ID.']);
    }

    if ($method === 'DELETE') {
        $delete = $pdo->prepare(
            'DELETE FROM cart WHERE user_id = :user_id AND medicine_id = :medicine_id'
        );
        $delete->execute(['user_id' => $userId, 'medicine_id' => $medicineId]);
        cartRespond(200, ['message' => 'Medicine removed from your cart.']);
    }

    if ($action === 'remove') {
        $delete = $pdo->prepare(
            'DELETE FROM cart WHERE user_id = :user_id AND medicine_id = :medicine_id'
        );
        $delete->execute(['user_id' => $userId, 'medicine_id' => $medicineId]);
        cartRespond(200, ['message' => 'Medicine removed from your cart.']);
    }

    $medicineQuery = $pdo->prepare(
        'SELECT m.medicine_id, m.requires_prescription,
                COALESCE(SUM(CASE WHEN p.status = \'active\' THEN pm.quantity ELSE 0 END), 0) AS stock,
                COUNT(DISTINCT CASE WHEN p.status = \'active\' THEN p.pharmacy_id END) AS pharmacy_count
         FROM medicines m
         LEFT JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
         LEFT JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
         WHERE m.medicine_id = :medicine_id AND m.is_active = 1
         GROUP BY m.medicine_id, m.requires_prescription
         LIMIT 1'
    );
    $medicineQuery->execute(['medicine_id' => $medicineId]);
    $medicine = $medicineQuery->fetch();
    if (!$medicine) {
        cartRespond(404, ['message' => 'Medicine not found.']);
    }
    if ((bool)$medicine['requires_prescription']) {
        cartRespond(422, ['message' => 'Prescription medicines cannot be added to the cart online.']);
    }

    $stock = (int)$medicine['stock'];
    $pharmacyCount = (int)$medicine['pharmacy_count'];
    if ($stock < 1 || $pharmacyCount < 1) {
        cartRespond(422, ['message' => 'This medicine is currently out of stock.']);
    }

    $limit = min(10, $stock);

    if ($action === 'set_quantity') {
        $quantity = cartInteger($input['quantity'] ?? null);
        if ($quantity === null || $quantity < 1 || $quantity > $limit) {
            cartRespond(422, [
                'field' => 'quantity',
                'message' => 'Quantity must be between 1 and ' . $limit . '.',
            ]);
        }

        $upsert = $pdo->prepare(
            'INSERT INTO cart (user_id, medicine_id, quantity)
             VALUES (:user_id, :medicine_id, :quantity)
             ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)'
        );
        $upsert->execute([
            'quantity' => $quantity,
            'user_id' => $userId,
            'medicine_id' => $medicineId,
        ]);
        cartRespond(200, ['message' => 'Cart quantity updated.', 'quantity' => $quantity]);
    }

    if ($action !== '' && $action !== 'add') {
        cartRespond(400, ['message' => 'Invalid cart action.']);
    }

    $pdo->beginTransaction();
    $insert = $pdo->prepare(
        'INSERT INTO cart (user_id, medicine_id, quantity)
         VALUES (:user_id, :medicine_id, 1)
         ON DUPLICATE KEY UPDATE quantity = LEAST(quantity + 1, :limit)'
    );
    $insert->execute([
        'user_id' => $userId,
        'medicine_id' => $medicineId,
        'limit' => $limit,
    ]);

    $quantityQuery = $pdo->prepare(
        'SELECT quantity
         FROM cart
         WHERE user_id = :user_id AND medicine_id = :medicine_id
         LIMIT 1'
    );
    $quantityQuery->execute(['user_id' => $userId, 'medicine_id' => $medicineId]);
    $quantity = (int)$quantityQuery->fetchColumn();
    $pdo->commit();

    cartRespond(200, [
        'message' => 'Medicine added to your cart.',
        'quantity' => $quantity,
    ]);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PharmaTrack cart database error: ' . $exception->getMessage());
    cartRespond(500, ['message' => 'Your cart is unavailable. Please try again later.']);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('PharmaTrack cart error: ' . $exception->getMessage());
    cartRespond(500, ['message' => 'Your cart is unavailable. Please try again later.']);
}
