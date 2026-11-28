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
        'SELECT m.medicine_id AS id, m.medicine_name AS name, m.category,
                m.description, m.image, m.manufacturer, m.dosage_form, m.strength,
                m.requires_prescription,
                MIN(CASE WHEN p.status = \'active\' THEN pm.price END) AS price,
                COALESCE(SUM(CASE WHEN p.status = \'active\' THEN pm.quantity ELSE 0 END), 0) AS stock,
                COUNT(DISTINCT CASE WHEN p.status = \'active\' THEN p.pharmacy_id END) AS pharmacy_count
         FROM medicines m
         LEFT JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
         LEFT JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
         WHERE m.is_active = 1
         GROUP BY m.medicine_id, m.medicine_name, m.category, m.description, m.image,
                  m.manufacturer, m.dosage_form, m.strength, m.requires_prescription, m.price
         ORDER BY m.medicine_name'
    );

    $medicines = $query->fetchAll();
    $pharmacyQuery = $pdo->query(
        'SELECT pm.medicine_id, p.pharmacy_id, p.name, p.address, p.phone,
                pm.price, pm.quantity AS stock, pm.stock_status
         FROM pharmacy_medicines pm
         JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
         JOIN medicines m ON m.medicine_id = pm.medicine_id
         WHERE p.status = \'active\' AND m.is_active = 1
         ORDER BY p.name'
    );
    $pharmaciesByMedicine = [];
    foreach ($pharmacyQuery->fetchAll() as $pharmacy) {
        $medicineId = (int)$pharmacy['medicine_id'];
        unset($pharmacy['medicine_id']);
        $pharmacy['pharmacy_id'] = (int)$pharmacy['pharmacy_id'];
        $pharmacy['price'] = (float)$pharmacy['price'];
        $pharmacy['stock'] = (int)$pharmacy['stock'];
        $pharmaciesByMedicine[$medicineId][] = $pharmacy;
    }

    foreach ($medicines as &$medicine) {
        $medicine['id'] = (int)$medicine['id'];
        $medicine['pharmacies'] = $pharmaciesByMedicine[$medicine['id']] ?? [];
    }
    unset($medicine);

    echo json_encode(['medicines' => $medicines], JSON_THROW_ON_ERROR);
} catch (PDOException $exception) {
    error_log('PharmaTrack public medicine catalogue database error: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'The medicine catalogue is unavailable. Please try again later.']);
} catch (JsonException $exception) {
    error_log('PharmaTrack public medicine catalogue response error: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'The medicine catalogue is unavailable. Please try again later.']);
}
