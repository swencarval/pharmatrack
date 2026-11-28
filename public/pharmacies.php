<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['message' => 'Method not allowed.']);
    exit;
}

try {
    require __DIR__ . '/../api/db.php';

    $query = $pdo->query(
        'SELECT pharmacy_id AS id, name, address, phone, email
         FROM pharmacies
         WHERE status = \'active\'
         ORDER BY name, pharmacy_id'
    );

    echo json_encode(['pharmacies' => $query->fetchAll()], JSON_THROW_ON_ERROR);
} catch (PDOException $exception) {
    error_log('PharmaTrack public pharmacy directory database error: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'The pharmacy directory is unavailable. Please try again later.']);
} catch (JsonException $exception) {
    error_log('PharmaTrack public pharmacy directory response error: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'The pharmacy directory is unavailable. Please try again later.']);
}
