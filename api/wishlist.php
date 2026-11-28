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

function wishlistRespond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function wishlistMedicineId($value): ?int
{
    if (!is_int($value) && !is_string($value)) {
        return null;
    }

    $id = filter_var($value, FILTER_VALIDATE_INT);
    return $id === false ? null : $id;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
    header('Allow: GET, POST, DELETE');
    wishlistRespond(405, ['message' => 'Method not allowed.']);
}

if (!isset($_SESSION['user_id']) || !is_int($_SESSION['user_id'])) {
    wishlistRespond(401, ['message' => 'Please log in to access your wishlist.']);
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
        wishlistRespond(403, ['message' => 'Please log in with an active customer account.']);
    }

    if ($method === 'GET') {
        $query = $pdo->prepare(
            'SELECT m.medicine_id AS id, m.medicine_name AS name, m.category,
                    m.requires_prescription,
                    MIN(CASE WHEN p.status = \'active\' THEN pm.price END) AS price,
                    COALESCE(SUM(CASE WHEN p.status = \'active\' THEN pm.quantity ELSE 0 END), 0) AS stock,
                    COUNT(DISTINCT CASE WHEN p.status = \'active\' THEN p.pharmacy_id END) AS pharmacy_count
             FROM wishlist_items wi
             JOIN medicines m ON m.medicine_id = wi.medicine_id
             LEFT JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
             LEFT JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
             WHERE wi.user_id = :user_id AND m.is_active = 1
             GROUP BY m.medicine_id, m.medicine_name, m.category, m.requires_prescription
             ORDER BY wi.created_at DESC'
        );
        $query->execute(['user_id' => $userId]);
        $medicines = $query->fetchAll();
        foreach ($medicines as &$medicine) {
            $medicine['id'] = (int)$medicine['id'];
            $medicine['price'] = $medicine['price'] === null ? null : (float)$medicine['price'];
            $medicine['stock'] = (int)$medicine['stock'];
            $medicine['pharmacy_count'] = (int)$medicine['pharmacy_count'];
            $medicine['requires_prescription'] = (bool)$medicine['requires_prescription'];
        }
        unset($medicine);

        wishlistRespond(200, ['medicines' => $medicines]);
    }

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== 0) {
        wishlistRespond(415, ['message' => 'Send wishlist changes as application/json.']);
    }

    try {
        $input = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        wishlistRespond(400, ['message' => 'Request body must contain valid JSON.']);
    }
    if (!is_array($input)) {
        wishlistRespond(400, ['message' => 'Request body must be a JSON object.']);
    }

    $medicineId = wishlistMedicineId($input['medicine_id'] ?? null);
    if ($medicineId === null || $medicineId < 1) {
        wishlistRespond(422, ['field' => 'medicine_id', 'message' => 'Provide a valid medicine ID.']);
    }

    if ($method === 'POST') {
        $medicineQuery = $pdo->prepare(
            'SELECT medicine_id FROM medicines WHERE medicine_id = :medicine_id AND is_active = 1 LIMIT 1'
        );
        $medicineQuery->execute(['medicine_id' => $medicineId]);
        if (!$medicineQuery->fetch()) {
            wishlistRespond(404, ['message' => 'Medicine not found.']);
        }

        $insert = $pdo->prepare(
            'INSERT INTO wishlist_items (user_id, medicine_id)
             VALUES (:user_id, :medicine_id)
             ON DUPLICATE KEY UPDATE medicine_id = VALUES(medicine_id)'
        );
        $insert->execute(['user_id' => $userId, 'medicine_id' => $medicineId]);
        wishlistRespond(200, ['message' => 'Medicine saved to your wishlist.']);
    }

    $delete = $pdo->prepare(
        'DELETE FROM wishlist_items WHERE user_id = :user_id AND medicine_id = :medicine_id'
    );
    $delete->execute(['user_id' => $userId, 'medicine_id' => $medicineId]);
    wishlistRespond(200, ['message' => 'Medicine removed from your wishlist.']);
} catch (PDOException $exception) {
    error_log('PharmaTrack wishlist database error: ' . $exception->getMessage());
    wishlistRespond(500, ['message' => 'Your wishlist is unavailable. Please try again later.']);
} catch (Throwable $exception) {
    error_log('PharmaTrack wishlist error: ' . $exception->getMessage());
    wishlistRespond(500, ['message' => 'Your wishlist is unavailable. Please try again later.']);
}
