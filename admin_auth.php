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
    echo json_encode($payload);
    exit;
}

class PharmaTrackCredentialException extends RuntimeException
{
}

function pharmacyCredentialKey(): string
{
    $configuredKey = getenv('PHARMATRACK_CREDENTIAL_KEY');
    if ($configuredKey === false || $configuredKey === '') {
        $keyPath = getenv('PHARMATRACK_CREDENTIAL_KEY_FILE');
        if ($keyPath === false || $keyPath === '') {
            $keyPath = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'pharmatrack-credential.key';
        }
        $configuredKey = is_readable($keyPath) ? trim((string)file_get_contents($keyPath)) : '';
    }
    if ($configuredKey === false || !preg_match('/^[a-f0-9]{64}$/i', $configuredKey)) {
        throw new PharmaTrackCredentialException(
            'Password viewing is not configured. Set PHARMATRACK_CREDENTIAL_KEY or provide a secure credential key file.'
        );
    }
    if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
        throw new PharmaTrackCredentialException('Password viewing requires the PHP OpenSSL extension.');
    }

    $key = hex2bin($configuredKey);
    if ($key === false) {
        throw new PharmaTrackCredentialException('The pharmacy password encryption key is invalid.');
    }
    return $key;
}

function encryptPharmacyPassword(string $password): string
{
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $password,
        'aes-256-gcm',
        pharmacyCredentialKey(),
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );
    if ($ciphertext === false) {
        throw new PharmaTrackCredentialException('The pharmacy password could not be encrypted.');
    }
    return base64_encode($iv . $tag . $ciphertext);
}

function decryptPharmacyPassword(?string $encryptedPassword): ?string
{
    if ($encryptedPassword === null || $encryptedPassword === '') {
        return null;
    }
    $payload = base64_decode($encryptedPassword, true);
    if ($payload === false || strlen($payload) < 29) {
        throw new PharmaTrackCredentialException('A stored pharmacy password is invalid; reset that password.');
    }

    $password = openssl_decrypt(
        substr($payload, 28),
        'aes-256-gcm',
        pharmacyCredentialKey(),
        OPENSSL_RAW_DATA,
        substr($payload, 0, 12),
        substr($payload, 12, 16)
    );
    if ($password === false) {
        throw new PharmaTrackCredentialException('A stored pharmacy password cannot be decrypted; check the encryption key.');
    }
    return $password;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['message' => 'Method not allowed.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    respond(400, ['message' => 'Invalid request.']);
}

$action = isset($input['action']) && is_string($input['action']) ? $input['action'] : '';

if ($action === 'session') {
    try {
        require __DIR__ . '/../db.php';

        if (isset($_SESSION['pharmacy_id'])) {
            $query = $pdo->prepare(
                'SELECT pharmacy_id, name, status FROM pharmacies WHERE pharmacy_id = :pharmacy_id LIMIT 1'
            );
            $query->execute(['pharmacy_id' => $_SESSION['pharmacy_id']]);
            $pharmacy = $query->fetch();
            if (!$pharmacy || $pharmacy['status'] !== 'active') {
                unset($_SESSION['pharmacy_id'], $_SESSION['pharmacy_name']);
                respond(200, ['authenticated' => false]);
            }
            $_SESSION['pharmacy_name'] = $pharmacy['name'];
            respond(200, [
                'authenticated' => true,
                'user' => [
                    'role' => 'pharmacist',
                    'pharmacy_id' => (int)$pharmacy['pharmacy_id'],
                    'name' => $pharmacy['name'],
                ],
            ]);
        }

        if (!isset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role'])) {
            respond(200, ['authenticated' => false]);
        }

        $query = $pdo->prepare(
            'SELECT name, role FROM admins WHERE admin_id = :admin_id AND is_active = 1 LIMIT 1'
        );
        $query->execute(['admin_id' => $_SESSION['admin_id']]);
        $admin = $query->fetch();

        if (!$admin) {
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
            respond(200, ['authenticated' => false]);
        }

        $_SESSION['admin_name'] = $admin['name'];
        $_SESSION['admin_role'] = $admin['role'];
        respond(200, [
            'authenticated' => true,
            'user' => ['name' => $admin['name'], 'role' => $admin['role']],
        ]);
    } catch (PDOException $exception) {
        error_log('PharmaTrack admin database error: ' . $exception->getMessage());
        respond(500, ['message' => 'The admin service is unavailable. Please try again later.']);
    } catch (Throwable $exception) {
        error_log('PharmaTrack admin authentication error: ' . $exception->getMessage());
        respond(500, ['message' => 'The admin service is unavailable. Please try again later.']);
    }
}

if (in_array($action, ['pharmacy-admin-list', 'pharmacy-admin-save', 'pharmacy-admin-delete'], true)) {
    if (!isset($_SESSION['admin_id'])) {
        respond(403, ['message' => 'Admin sign-in is required.']);
    }

    try {
        require __DIR__ . '/../db.php';
        $adminQuery = $pdo->prepare(
            'SELECT admin_id FROM admins WHERE admin_id = :admin_id AND is_active = 1 LIMIT 1'
        );
        $adminQuery->execute(['admin_id' => $_SESSION['admin_id']]);
        if (!$adminQuery->fetch()) {
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
            respond(403, ['message' => 'Admin sign-in is required.']);
        }

        if ($action === 'pharmacy-admin-list') {
            pharmacyCredentialKey();
            $hasMedicinesTable = (int)$pdo->query(
                'SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = \'medicines\''
            )->fetchColumn() > 0;
            $medicineCount = $hasMedicinesTable
                ? '(SELECT COUNT(*) FROM medicines m
                    WHERE m.pharmacy_id = p.pharmacy_id AND m.is_active = 1)'
                : '0';
            $query = $pdo->query(
                'SELECT p.pharmacy_id, p.name, p.address, p.phone, p.email, p.username,
                        p.password_encrypted, p.status, '
                . $medicineCount . ' AS medicine_count
                 FROM pharmacies p ORDER BY p.created_at DESC, p.pharmacy_id DESC'
            );
            $pharmacies = $query->fetchAll();
            foreach ($pharmacies as &$pharmacy) {
                $pharmacy['password'] = decryptPharmacyPassword($pharmacy['password_encrypted']);
                unset($pharmacy['password_encrypted']);
            }
            unset($pharmacy);
            respond(200, ['pharmacies' => $pharmacies]);
        }

        if ($action === 'pharmacy-admin-delete') {
            $pharmacyId = filter_var($input['pharmacy_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$pharmacyId) {
                respond(422, ['message' => 'Choose a valid pharmacy.']);
            }

            $dependencies = $pdo->prepare(
                'SELECT
                   (SELECT COUNT(*) FROM medicines WHERE pharmacy_id = :medicine_pharmacy_id) AS medicine_count,
                   (SELECT COUNT(*) FROM orders WHERE pharmacy_id = :order_pharmacy_id) AS order_count'
            );
            $dependencies->execute([
                'medicine_pharmacy_id' => $pharmacyId,
                'order_pharmacy_id' => $pharmacyId,
            ]);
            $counts = $dependencies->fetch();
            if ((int)$counts['medicine_count'] > 0 || (int)$counts['order_count'] > 0) {
                respond(409, ['message' => 'This pharmacy has medicines or orders and cannot be deleted.']);
            }

            $delete = $pdo->prepare('DELETE FROM pharmacies WHERE pharmacy_id = :pharmacy_id');
            $delete->execute(['pharmacy_id' => $pharmacyId]);
            if ($delete->rowCount() !== 1) {
                respond(404, ['message' => 'Pharmacy not found.']);
            }
            respond(200, ['message' => 'Pharmacy deleted.']);
        }

        $pharmacyId = filter_var($input['pharmacy_id'] ?? null, FILTER_VALIDATE_INT);
        $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
        $address = isset($input['address']) && is_string($input['address']) ? trim($input['address']) : '';
        $phone = isset($input['phone']) && is_string($input['phone']) ? trim($input['phone']) : '';
        $email = isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '';
        $username = isset($input['username']) && is_string($input['username']) ? strtolower(trim($input['username'])) : '';
        $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';
        $status = isset($input['status']) && is_string($input['status']) ? strtolower(trim($input['status'])) : '';

        if ($name === '' || strlen($name) > 150) {
            respond(422, ['field' => 'name', 'message' => 'Enter a pharmacy name (150 characters or fewer).']);
        }
        if ($address === '' || strlen($address) > 255) {
            respond(422, ['field' => 'address', 'message' => 'Enter a business address (255 characters or fewer).']);
        }
        if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
            respond(422, ['field' => 'phone', 'message' => 'Enter a valid contact phone number.']);
        }
        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            respond(422, ['field' => 'email', 'message' => 'Enter a valid business email address.']);
        }
        if (!preg_match('/^[a-z0-9_]{3,32}$/', $username)) {
            respond(422, ['field' => 'username', 'message' => 'Username must be 3 to 32 letters, numbers or underscores.']);
        }
        if (!in_array($status, ['pending', 'active', 'inactive'], true)) {
            respond(422, ['field' => 'status', 'message' => 'Choose a valid pharmacy status.']);
        }
        if (!$pharmacyId && ($password === '' || strlen($password) < 8
            || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password))) {
            respond(422, ['field' => 'password', 'message' => 'Use at least 8 characters, including a letter and a number.']);
        }
        if ($password !== '' && (strlen($password) < 8 || strlen($password) > 255
            || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password))) {
            respond(422, ['field' => 'password', 'message' => 'Use at least 8 characters, including a letter and a number.']);
        }

        if ($pharmacyId) {
            $updateSql = 'UPDATE pharmacies
                          SET name = :name, address = :address, phone = :phone, email = :email,
                              username = :username, status = :status';
            $params = [
                'name' => $name, 'address' => $address, 'phone' => $phone, 'email' => $email,
                'username' => $username, 'status' => $status, 'pharmacy_id' => $pharmacyId,
            ];
            if ($password !== '') {
                $updateSql .= ', password_hash = :password_hash, password_encrypted = :password_encrypted';
                $params['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                $params['password_encrypted'] = encryptPharmacyPassword($password);
            }
            $updateSql .= ' WHERE pharmacy_id = :pharmacy_id';
            $update = $pdo->prepare($updateSql);
            $update->execute($params);
            if ($update->rowCount() === 0) {
                $exists = $pdo->prepare('SELECT pharmacy_id FROM pharmacies WHERE pharmacy_id = :pharmacy_id');
                $exists->execute(['pharmacy_id' => $pharmacyId]);
                if (!$exists->fetch()) {
                    respond(404, ['message' => 'Pharmacy not found.']);
                }
            }
            respond(200, ['message' => 'Pharmacy updated.']);
        }

        $count = (int)$pdo->query('SELECT COUNT(*) FROM pharmacies')->fetchColumn();
        if ($count >= 5) {
            respond(409, ['message' => 'The maximum of 5 pharmacies has been reached.']);
        }

        $insert = $pdo->prepare(
            'INSERT INTO pharmacies
                (name, address, phone, email, username, password_hash, password_encrypted, status)
             VALUES
                (:name, :address, :phone, :email, :username, :password_hash, :password_encrypted, :status)'
        );
        $insert->execute([
            'name' => $name,
            'address' => $address,
            'phone' => $phone,
            'email' => $email,
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'password_encrypted' => encryptPharmacyPassword($password),
            'status' => $status,
        ]);
        respond(201, ['message' => 'Pharmacy added.']);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            respond(409, ['message' => 'A pharmacy already uses this phone, email or username.']);
        }
        error_log('PharmaTrack pharmacy admin database error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy service is unavailable. Please try again later.']);
    } catch (PharmaTrackCredentialException $exception) {
        error_log('PharmaTrack pharmacy credential error: ' . $exception->getMessage());
        respond(503, ['message' => $exception->getMessage()]);
    } catch (Throwable $exception) {
        error_log('PharmaTrack pharmacy admin error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy service is unavailable. Please try again later.']);
    }
}

if ($action === 'logout') {
    unset(
        $_SESSION['admin_id'],
        $_SESSION['admin_name'],
        $_SESSION['admin_role'],
        $_SESSION['pharmacy_id'],
        $_SESSION['pharmacy_name']
    );
    session_regenerate_id(true);
    respond(200, ['message' => 'Logged out.']);
}

if ($action === 'pharmacy-register') {
    $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
    $address = isset($input['address']) && is_string($input['address']) ? trim($input['address']) : '';
    $phone = isset($input['phone']) && is_string($input['phone']) ? trim($input['phone']) : '';
    $email = isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '';
    $username = isset($input['username']) && is_string($input['username']) ? strtolower(trim($input['username'])) : '';
    $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';

    if ($name === '' || strlen($name) > 150) {
        respond(422, ['field' => 'name', 'message' => 'Enter a pharmacy name (150 characters or fewer).']);
    }
    if ($address === '' || strlen($address) > 255) {
        respond(422, ['field' => 'address', 'message' => 'Enter a business address (255 characters or fewer).']);
    }
    if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
        respond(422, ['field' => 'phone', 'message' => 'Enter a valid contact phone number.']);
    }
    if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        respond(422, ['field' => 'email', 'message' => 'Enter a valid business email address.']);
    }
    if (!preg_match('/^[a-z0-9_]{3,32}$/', $username)) {
        respond(422, ['field' => 'username', 'message' => 'Username must be 3 to 32 letters, numbers or underscores.']);
    }
    if (strlen($password) < 8 || strlen($password) > 255
        || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        respond(422, ['field' => 'password', 'message' => 'Use at least 8 characters, including a letter and a number.']);
    }

    try {
        require __DIR__ . '/../db.php';
        $insert = $pdo->prepare(
            'INSERT INTO pharmacies
                (name, address, phone, email, username, password_hash, password_encrypted, status)
             VALUES
                (:name, :address, :phone, :email, :username, :password_hash, :password_encrypted, \'pending\')'
        );
        $insert->execute([
            'name' => $name,
            'address' => $address,
            'phone' => $phone,
            'email' => $email,
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'password_encrypted' => encryptPharmacyPassword($password),
        ]);
        respond(201, ['message' => 'Pharmacy application submitted for review.']);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') {
            respond(409, ['message' => 'A pharmacy already uses this phone, email or username.']);
        }
        error_log('PharmaTrack pharmacy registration database error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy registration service is unavailable. Please try again later.']);
    } catch (PharmaTrackCredentialException $exception) {
        error_log('PharmaTrack pharmacy registration credential error: ' . $exception->getMessage());
        respond(503, ['message' => $exception->getMessage()]);
    } catch (Throwable $exception) {
        error_log('PharmaTrack pharmacy registration error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy registration service is unavailable. Please try again later.']);
    }
}

if ($action === 'pharmacy-login') {
    $username = isset($input['username']) && is_string($input['username']) ? strtolower(trim($input['username'])) : '';
    $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';
    if (!preg_match('/^[a-z0-9_]{3,32}$/', $username) || $password === '' || strlen($password) > 255) {
        respond(422, ['message' => 'Enter a valid pharmacy username and password.']);
    }

    try {
        require __DIR__ . '/../db.php';
        $query = $pdo->prepare(
            'SELECT pharmacy_id, name, password_hash, status FROM pharmacies WHERE username = :username LIMIT 1'
        );
        $query->execute(['username' => $username]);
        $pharmacy = $query->fetch();
        if (!$pharmacy || !password_verify($password, $pharmacy['password_hash'])) {
            respond(401, ['message' => 'Incorrect username or password.']);
        }
        if ($pharmacy['status'] === 'pending') {
            respond(403, ['message' => 'Your pharmacy application is awaiting admin approval.']);
        }
        if ($pharmacy['status'] !== 'active') {
            respond(403, ['message' => 'This pharmacy account is inactive. Contact PharmaTrack support.']);
        }

        $update = $pdo->prepare('UPDATE pharmacies SET last_login = CURRENT_TIMESTAMP WHERE pharmacy_id = :pharmacy_id');
        $update->execute(['pharmacy_id' => $pharmacy['pharmacy_id']]);
        session_regenerate_id(true);
        unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
        $_SESSION['pharmacy_id'] = (int)$pharmacy['pharmacy_id'];
        $_SESSION['pharmacy_name'] = $pharmacy['name'];
        respond(200, [
            'message' => 'Logged in.',
            'user' => [
                'role' => 'pharmacist',
                'pharmacy_id' => (int)$pharmacy['pharmacy_id'],
                'name' => $pharmacy['name'],
            ],
        ]);
    } catch (PDOException $exception) {
        error_log('PharmaTrack pharmacy login database error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy authentication service is unavailable. Please try again later.']);
    } catch (Throwable $exception) {
        error_log('PharmaTrack pharmacy login error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy authentication service is unavailable. Please try again later.']);
    }
}

if (in_array($action, ['pharmacy-dashboard', 'medicine-save', 'medicine-delete', 'order-status-update'], true)) {
    if (!isset($_SESSION['pharmacy_id'])) {
        respond(403, ['message' => 'Sign in with an approved pharmacy account first.']);
    }

    try {
        require __DIR__ . '/../db.php';
        $pharmacyQuery = $pdo->prepare(
            'SELECT pharmacy_id, name FROM pharmacies WHERE pharmacy_id = :pharmacy_id AND status = \'active\' LIMIT 1'
        );
        $pharmacyQuery->execute(['pharmacy_id' => $_SESSION['pharmacy_id']]);
        $pharmacy = $pharmacyQuery->fetch();
        if (!$pharmacy) {
            unset($_SESSION['pharmacy_id'], $_SESSION['pharmacy_name']);
            respond(403, ['message' => 'This pharmacy account is inactive.']);
        }
        $pharmacyId = (int)$pharmacy['pharmacy_id'];

        if ($action === 'pharmacy-dashboard') {
            $medicineQuery = $pdo->prepare(
                'SELECT medicine_id, name, category, price, stock
                 FROM medicines
                 WHERE pharmacy_id = :pharmacy_id AND is_active = 1
                 ORDER BY name'
            );
            $medicineQuery->execute(['pharmacy_id' => $pharmacyId]);

            $orderQuery = $pdo->prepare(
                'SELECT o.order_id, o.user_id, u.name AS customer_name, u.phone AS customer_phone,
                        o.total, o.status, o.delivery_address, o.created_at,
                        GROUP_CONCAT(CONCAT(oi.medicine_name, \' x\', oi.quantity) ORDER BY oi.order_item_id SEPARATOR \', \') AS items
                 FROM orders o
                 JOIN users u ON u.user_id = o.user_id
                 LEFT JOIN order_items oi ON oi.order_id = o.order_id
                 WHERE o.pharmacy_id = :pharmacy_id
                 GROUP BY o.order_id, o.user_id, u.name, u.phone, o.total, o.status, o.delivery_address, o.created_at
                 ORDER BY o.created_at DESC'
            );
            $orderQuery->execute(['pharmacy_id' => $pharmacyId]);

            respond(200, [
                'pharmacy' => ['id' => $pharmacyId, 'name' => $pharmacy['name']],
                'medicines' => $medicineQuery->fetchAll(),
                'orders' => $orderQuery->fetchAll(),
            ]);
        }

        if ($action === 'medicine-save') {
            $medicineId = filter_var($input['medicine_id'] ?? null, FILTER_VALIDATE_INT);
            $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
            $category = isset($input['category']) && is_string($input['category']) ? trim($input['category']) : '';
            $price = filter_var($input['price'] ?? null, FILTER_VALIDATE_FLOAT);
            $stock = filter_var($input['stock'] ?? null, FILTER_VALIDATE_INT);
            $categories = ['Pain & Fever', 'Allergy', 'Supplements', 'Hydration', 'Cold & Cough', 'Digestive', 'First Aid', 'Other'];

            if ($name === '' || strlen($name) > 150) {
                respond(422, ['field' => 'name', 'message' => 'Medicine name is required and must be 150 characters or fewer.']);
            }
            if (!in_array($category, $categories, true)) {
                respond(422, ['field' => 'category', 'message' => 'Choose a valid medicine category.']);
            }
            if ($price === false || $price <= 0 || $price > 99999999.99) {
                respond(422, ['field' => 'price', 'message' => 'Enter a valid price greater than zero.']);
            }
            if ($stock === false || $stock < 0) {
                respond(422, ['field' => 'stock', 'message' => 'Stock must be a whole number of zero or more.']);
            }

            if ($medicineId) {
                $update = $pdo->prepare(
                    'UPDATE medicines SET name = :name, category = :category, price = :price, stock = :stock
                     WHERE medicine_id = :medicine_id AND pharmacy_id = :pharmacy_id AND is_active = 1'
                );
                $update->execute([
                    'name' => $name, 'category' => $category, 'price' => $price, 'stock' => $stock,
                    'medicine_id' => $medicineId, 'pharmacy_id' => $pharmacyId,
                ]);
                if ($update->rowCount() === 0) {
                    $check = $pdo->prepare(
                        'SELECT medicine_id FROM medicines WHERE medicine_id = :medicine_id AND pharmacy_id = :pharmacy_id AND is_active = 1'
                    );
                    $check->execute(['medicine_id' => $medicineId, 'pharmacy_id' => $pharmacyId]);
                    if (!$check->fetch()) {
                        respond(404, ['message' => 'Medicine not found in this pharmacy.']);
                    }
                }
                respond(200, ['message' => 'Medicine updated.']);
            }

            $insert = $pdo->prepare(
                'INSERT INTO medicines (pharmacy_id, name, category, price, stock)
                 VALUES (:pharmacy_id, :name, :category, :price, :stock)'
            );
            $insert->execute([
                'pharmacy_id' => $pharmacyId, 'name' => $name, 'category' => $category,
                'price' => $price, 'stock' => $stock,
            ]);
            respond(201, ['message' => 'Medicine added.']);
        }

        if ($action === 'medicine-delete') {
            $medicineId = filter_var($input['medicine_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$medicineId) {
                respond(422, ['message' => 'Choose a valid medicine.']);
            }
            $delete = $pdo->prepare(
                'UPDATE medicines SET is_active = 0 WHERE medicine_id = :medicine_id AND pharmacy_id = :pharmacy_id AND is_active = 1'
            );
            $delete->execute(['medicine_id' => $medicineId, 'pharmacy_id' => $pharmacyId]);
            if ($delete->rowCount() !== 1) {
                respond(404, ['message' => 'Medicine not found in this pharmacy.']);
            }
            respond(200, ['message' => 'Medicine removed from your active inventory.']);
        }

        $orderId = filter_var($input['order_id'] ?? null, FILTER_VALIDATE_INT);
        $status = isset($input['status']) && is_string($input['status']) ? $input['status'] : '';
        $statuses = ['Placed', 'Confirmed', 'Out for delivery', 'Delivered', 'Cancelled'];
        if (!$orderId || !in_array($status, $statuses, true)) {
            respond(422, ['message' => 'Choose a valid order and status.']);
        }
        $updateOrder = $pdo->prepare(
            'UPDATE orders SET status = :status WHERE order_id = :order_id AND pharmacy_id = :pharmacy_id'
        );
        $updateOrder->execute(['status' => $status, 'order_id' => $orderId, 'pharmacy_id' => $pharmacyId]);
        if ($updateOrder->rowCount() === 0) {
            $checkOrder = $pdo->prepare(
                'SELECT order_id FROM orders WHERE order_id = :order_id AND pharmacy_id = :pharmacy_id'
            );
            $checkOrder->execute(['order_id' => $orderId, 'pharmacy_id' => $pharmacyId]);
            if (!$checkOrder->fetch()) {
                respond(404, ['message' => 'Order not found for this pharmacy.']);
            }
        }
        respond(200, ['message' => 'Order status updated.']);
    } catch (PDOException $exception) {
        error_log('PharmaTrack pharmacy dashboard database error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy dashboard is unavailable. Please try again later.']);
    } catch (Throwable $exception) {
        error_log('PharmaTrack pharmacy dashboard error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy dashboard is unavailable. Please try again later.']);
    }
}

if ($action === 'pharmacy-applications' || $action === 'pharmacy-application-status') {
    if (!isset($_SESSION['admin_id'])) {
        respond(403, ['message' => 'Admin sign-in is required.']);
    }

    try {
        require __DIR__ . '/../db.php';
        $adminQuery = $pdo->prepare('SELECT admin_id FROM admins WHERE admin_id = :admin_id AND is_active = 1 LIMIT 1');
        $adminQuery->execute(['admin_id' => $_SESSION['admin_id']]);
        if (!$adminQuery->fetch()) {
            respond(403, ['message' => 'Admin sign-in is required.']);
        }

        if ($action === 'pharmacy-applications') {
            $query = $pdo->query(
                'SELECT pharmacy_id, name, address, phone, email, username, created_at
                 , status FROM pharmacies ORDER BY created_at ASC'
            );
            respond(200, ['applications' => $query->fetchAll()]);
        }

        $pharmacyId = filter_var($input['pharmacy_id'] ?? null, FILTER_VALIDATE_INT);
        $status = isset($input['status']) && is_string($input['status']) ? $input['status'] : '';
        if (!$pharmacyId || !in_array($status, ['active', 'inactive'], true)) {
            respond(422, ['message' => 'Choose a valid pharmacy and status.']);
        }
        $update = $pdo->prepare(
            'UPDATE pharmacies SET status = :status WHERE pharmacy_id = :pharmacy_id AND status <> :current_status'
        );
        $update->execute(['status' => $status, 'pharmacy_id' => $pharmacyId, 'current_status' => $status]);
        if ($update->rowCount() !== 1) {
            respond(409, ['message' => 'This application was already reviewed or no longer exists.']);
        }
        respond(200, ['message' => $status === 'active' ? 'Pharmacy approved.' : 'Pharmacy application declined.']);
    } catch (PDOException $exception) {
        error_log('PharmaTrack pharmacy review database error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy review service is unavailable. Please try again later.']);
    } catch (Throwable $exception) {
        error_log('PharmaTrack pharmacy review error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy review service is unavailable. Please try again later.']);
    }
}

if ($action !== 'login') {
    respond(400, ['message' => 'Invalid action.']);
}

$identifier = isset($input['username']) && is_string($input['username'])
    ? strtolower(trim($input['username']))
    : (isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '');
$password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';
$isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
if (($isEmail && strlen($identifier) > 255)
    || (!$isEmail && !preg_match('/^[a-z0-9_]{3,32}$/', $identifier))
    || $password === '' || strlen($password) > 255) {
    respond(422, ['message' => 'Enter a valid username or admin email and password.']);
}

try {
    require __DIR__ . '/../db.php';

    $query = $pdo->prepare(
        'SELECT admin_id, name, password_hash, role FROM admins
         WHERE (username = :username OR email = :email) AND is_active = 1 LIMIT 1'
    );
    $query->execute(['username' => $identifier, 'email' => $identifier]);
    $admin = $query->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        $update = $pdo->prepare('UPDATE admins SET last_login = CURRENT_TIMESTAMP WHERE admin_id = :admin_id');
        $update->execute(['admin_id' => $admin['admin_id']]);

        session_regenerate_id(true);
        unset($_SESSION['pharmacy_id'], $_SESSION['pharmacy_name']);
        $_SESSION['admin_id'] = (int)$admin['admin_id'];
        $_SESSION['admin_name'] = $admin['name'];
        $_SESSION['admin_role'] = $admin['role'];

        respond(200, [
            'message' => 'Logged in.',
            'user' => ['name' => $admin['name'], 'role' => $admin['role']],
        ]);
    }

    if (!$isEmail) {
        $pharmacyQuery = $pdo->prepare(
            'SELECT pharmacy_id, name, password_hash, status
             FROM pharmacies WHERE username = :username LIMIT 1'
        );
        $pharmacyQuery->execute(['username' => $identifier]);
        $pharmacy = $pharmacyQuery->fetch();

        if ($pharmacy && password_verify($password, $pharmacy['password_hash'])) {
            if ($pharmacy['status'] === 'pending') {
                respond(403, ['message' => 'Your pharmacy application is awaiting admin approval.']);
            }
            if ($pharmacy['status'] !== 'active') {
                respond(403, ['message' => 'This pharmacy account is inactive. Contact PharmaTrack support.']);
            }

            $update = $pdo->prepare(
                'UPDATE pharmacies SET last_login = CURRENT_TIMESTAMP WHERE pharmacy_id = :pharmacy_id'
            );
            $update->execute(['pharmacy_id' => $pharmacy['pharmacy_id']]);
            session_regenerate_id(true);
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
            $_SESSION['pharmacy_id'] = (int)$pharmacy['pharmacy_id'];
            $_SESSION['pharmacy_name'] = $pharmacy['name'];

            respond(200, [
                'message' => 'Logged in.',
                'user' => [
                    'role' => 'pharmacist',
                    'pharmacy_id' => (int)$pharmacy['pharmacy_id'],
                    'name' => $pharmacy['name'],
                ],
            ]);
        }
    }

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        respond(401, ['message' => 'Incorrect email or password.']);
    }
} catch (PDOException $exception) {
    error_log('PharmaTrack admin database error: ' . $exception->getMessage());
    respond(500, ['message' => 'The admin service is unavailable. Please try again later.']);
} catch (Throwable $exception) {
    error_log('PharmaTrack admin authentication error: ' . $exception->getMessage());
    respond(500, ['message' => 'The admin service is unavailable. Please try again later.']);
}
