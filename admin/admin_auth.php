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

require_once __DIR__ . '/../api/credentials.php';

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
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

if (in_array($action, ['medicine-list', 'pharmacy-inventory', 'medicine-save', 'medicine-delete'], true)) {
    try {
        require __DIR__ . '/../api/db.php';

        if ($action === 'medicine-list') {
            if (!isset($_SESSION['admin_id'])) {
                respond(403, ['message' => 'Admin sign-in is required.']);
            }
            $adminQuery = $pdo->prepare(
                'SELECT admin_id FROM admins WHERE admin_id = :admin_id AND is_active = 1 LIMIT 1'
            );
            $adminQuery->execute(['admin_id' => $_SESSION['admin_id']]);
            if (!$adminQuery->fetch()) {
                respond(403, ['message' => 'Admin sign-in is required.']);
            }

            $query = $pdo->query(
                'SELECT m.medicine_id, m.medicine_name AS name, m.category, m.description, m.image,
                        m.manufacturer, m.dosage_form, m.strength, m.requires_prescription,
                        pm.pharmacy_id, pm.price, pm.quantity AS stock, p.name AS pharmacy_name
                 FROM medicines m
                 JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
                 JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
                 WHERE m.is_active = 1
                 ORDER BY m.medicine_name, p.name'
            );
            respond(200, ['medicines' => $query->fetchAll()]);
        }

        if ($action === 'pharmacy-inventory') {
            if (!isset($_SESSION['pharmacy_id'])) {
                respond(403, ['message' => 'Sign in with an approved pharmacy account first.']);
            }
            $pharmacyQuery = $pdo->prepare(
                'SELECT pharmacy_id FROM pharmacies WHERE pharmacy_id = :pharmacy_id AND status = \'active\' LIMIT 1'
            );
            $pharmacyQuery->execute(['pharmacy_id' => $_SESSION['pharmacy_id']]);
            $pharmacy = $pharmacyQuery->fetch();
            if (!$pharmacy) {
                unset($_SESSION['pharmacy_id'], $_SESSION['pharmacy_name']);
                respond(403, ['message' => 'This pharmacy account is inactive.']);
            }
            $inventoryQuery = $pdo->prepare(
                'SELECT m.medicine_id, m.medicine_name AS name, m.category, m.description, m.image,
                        m.manufacturer, m.dosage_form, m.strength, m.requires_prescription,
                        pm.pharmacy_id, pm.price, pm.quantity AS stock
                 FROM medicines m
                 JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
                 WHERE pm.pharmacy_id = :pharmacy_id AND m.is_active = 1
                 ORDER BY m.medicine_name'
            );
            $inventoryQuery->execute(['pharmacy_id' => $pharmacy['pharmacy_id']]);
            respond(200, ['medicines' => $inventoryQuery->fetchAll()]);
        }

        $isAdmin = false;
        if (isset($_SESSION['admin_id'])) {
            $adminQuery = $pdo->prepare(
                'SELECT admin_id FROM admins WHERE admin_id = :admin_id AND is_active = 1 LIMIT 1'
            );
            $adminQuery->execute(['admin_id' => $_SESSION['admin_id']]);
            $isAdmin = (bool)$adminQuery->fetch();
        }

        $pharmacyId = null;
        if ($isAdmin) {
            $pharmacyId = filter_var($input['pharmacy_id'] ?? null, FILTER_VALIDATE_INT);
        } elseif (isset($_SESSION['pharmacy_id'])) {
            $pharmacyQuery = $pdo->prepare(
                'SELECT pharmacy_id FROM pharmacies WHERE pharmacy_id = :pharmacy_id AND status = \'active\' LIMIT 1'
            );
            $pharmacyQuery->execute(['pharmacy_id' => $_SESSION['pharmacy_id']]);
            $pharmacy = $pharmacyQuery->fetch();
            if ($pharmacy) {
                $pharmacyId = (int)$pharmacy['pharmacy_id'];
            }
        }
        if (!$pharmacyId) {
            respond(403, ['message' => 'Sign in with an active admin or pharmacy account first.']);
        }

        if ($action === 'medicine-delete') {
            $medicineId = filter_var($input['medicine_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$medicineId) {
                respond(422, ['message' => 'Choose a valid medicine.']);
            }
            $delete = $pdo->prepare(
                'DELETE FROM pharmacy_medicines WHERE medicine_id = :medicine_id AND pharmacy_id = :pharmacy_id'
            );
            $delete->execute(['medicine_id' => $medicineId, 'pharmacy_id' => $pharmacyId]);
            if ($delete->rowCount() !== 1) {
                respond(404, ['message' => 'Medicine not found in this pharmacy inventory.']);
            }
            $retire = $pdo->prepare(
                'UPDATE medicines SET is_active = 0
                 WHERE medicine_id = :medicine_id
                   AND NOT EXISTS (
                       SELECT 1 FROM pharmacy_medicines WHERE medicine_id = :inventory_medicine_id
                   )'
            );
            $retire->execute(['medicine_id' => $medicineId, 'inventory_medicine_id' => $medicineId]);
            respond(200, ['message' => 'Medicine removed from this pharmacy inventory.']);
        }

        $medicineId = filter_var($input['medicine_id'] ?? null, FILTER_VALIDATE_INT);
        $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
        $category = isset($input['category']) && is_string($input['category']) ? trim($input['category']) : '';
        $description = isset($input['description']) && is_string($input['description']) ? trim($input['description']) : '';
        $manufacturer = isset($input['manufacturer']) && is_string($input['manufacturer']) ? trim($input['manufacturer']) : '';
        $dosageForm = isset($input['dosage_form']) && is_string($input['dosage_form']) ? trim($input['dosage_form']) : '';
        $strength = isset($input['strength']) && is_string($input['strength']) ? trim($input['strength']) : '';
        $image = isset($input['image']) && is_string($input['image']) ? trim($input['image']) : '';
        $price = filter_var($input['price'] ?? null, FILTER_VALIDATE_FLOAT);
        $stock = filter_var($input['stock'] ?? null, FILTER_VALIDATE_INT);
        $requiresPrescription = filter_var($input['requires_prescription'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isUpdate = (bool)$medicineId;
        $sourcePharmacyId = $isAdmin && $isUpdate
            ? filter_var($input['source_pharmacy_id'] ?? null, FILTER_VALIDATE_INT)
            : $pharmacyId;

        if ($name === '' || strlen($name) > 150) {
            respond(422, ['field' => 'name', 'message' => 'Medicine name is required and must be 150 characters or fewer.']);
        }
        if ($category === '' || strlen($category) > 100) {
            respond(422, ['field' => 'category', 'message' => 'Enter a category (100 characters or fewer).']);
        }
        if ($manufacturer === '' || strlen($manufacturer) > 150) {
            respond(422, ['field' => 'manufacturer', 'message' => 'Manufacturer is required and must be 150 characters or fewer.']);
        }
        if ($dosageForm === '' || strlen($dosageForm) > 50) {
            respond(422, ['field' => 'dosage_form', 'message' => 'Dosage form is required and must be 50 characters or fewer.']);
        }
        if ($strength === '' || strlen($strength) > 50) {
            respond(422, ['field' => 'strength', 'message' => 'Strength is required and must be 50 characters or fewer.']);
        }
        if (strlen($image) > 255) {
            respond(422, ['field' => 'image', 'message' => 'Image path must be 255 characters or fewer.']);
        }
        if (strlen($description) > 65535) {
            respond(422, ['field' => 'description', 'message' => 'Description is too long.']);
        }
        if ($price === false || $price <= 0 || $price > 99999999.99) {
            respond(422, ['field' => 'price', 'message' => 'Enter a valid price greater than zero.']);
        }
        if ($stock === false || $stock < 0) {
            respond(422, ['field' => 'stock', 'message' => 'Stock must be a whole number of zero or more.']);
        }
        $stockStatus = $stock === 0 ? 'out_of_stock' : ($stock <= 10 ? 'low_stock' : 'in_stock');

        $pdo->beginTransaction();
        if ($medicineId) {
            $existingInventory = $pdo->prepare(
                'SELECT medicine_id FROM pharmacy_medicines
                 WHERE medicine_id = :medicine_id AND pharmacy_id = :pharmacy_id LIMIT 1'
            );
            $existingInventory->execute(['medicine_id' => $medicineId, 'pharmacy_id' => $sourcePharmacyId]);
            if (!$existingInventory->fetch()) {
                $pdo->rollBack();
                respond(404, ['message' => 'Medicine not found in this pharmacy inventory.']);
            }
            $updateMedicine = $pdo->prepare(
                'UPDATE medicines
                 SET medicine_name = :name, category = :category, description = :description,
                     manufacturer = :manufacturer, dosage_form = :dosage_form, strength = :strength, image = :image,
                     requires_prescription = :requires_prescription, is_active = 1
                 WHERE medicine_id = :medicine_id'
            );
            $updateMedicine->execute([
                'name' => $name, 'category' => $category, 'description' => $description ?: null,
                'manufacturer' => $manufacturer, 'dosage_form' => $dosageForm, 'strength' => $strength,
                'image' => $image ?: null,
                'requires_prescription' => $requiresPrescription ? 1 : 0, 'medicine_id' => $medicineId,
            ]);
        } else {
            $findMedicine = $pdo->prepare(
                'SELECT medicine_id FROM medicines
                 WHERE BINARY LOWER(TRIM(medicine_name)) = BINARY LOWER(TRIM(:name))
                   AND BINARY LOWER(TRIM(strength)) = BINARY LOWER(TRIM(:strength))
                   AND BINARY LOWER(TRIM(dosage_form)) = BINARY LOWER(TRIM(:dosage_form))
                   AND BINARY LOWER(TRIM(manufacturer)) = BINARY LOWER(TRIM(:manufacturer))
                   AND is_active = 1
                 ORDER BY medicine_id LIMIT 1'
            );
            $findMedicine->execute([
                'name' => $name, 'strength' => $strength,
                'dosage_form' => $dosageForm, 'manufacturer' => $manufacturer,
            ]);
            $existingMedicine = $findMedicine->fetch();
            if ($existingMedicine) {
                $medicineId = (int)$existingMedicine['medicine_id'];
                $existingInventory = $pdo->prepare(
                    'SELECT medicine_id FROM pharmacy_medicines
                     WHERE medicine_id = :medicine_id AND pharmacy_id = :pharmacy_id LIMIT 1'
                );
                $existingInventory->execute(['medicine_id' => $medicineId, 'pharmacy_id' => $pharmacyId]);
                if ($existingInventory->fetch()) {
                    $pdo->rollBack();
                    respond(409, ['field' => 'name', 'message' => 'Your pharmacy already stocks this medicine. Edit its stock instead.']);
                }
                $updateMedicine = $pdo->prepare(
                    'UPDATE medicines
                     SET category = :category, description = :description, manufacturer = :manufacturer,
                         dosage_form = :dosage_form, image = :image,
                         requires_prescription = :requires_prescription
                     WHERE medicine_id = :medicine_id'
                );
                $updateMedicine->execute([
                    'category' => $category, 'description' => $description ?: null,
                    'manufacturer' => $manufacturer, 'dosage_form' => $dosageForm, 'image' => $image ?: null,
                    'requires_prescription' => $requiresPrescription ? 1 : 0, 'medicine_id' => $medicineId,
                ]);
            } else {
                $insertMedicine = $pdo->prepare(
                    'INSERT INTO medicines
                        (medicine_name, category, description, manufacturer, dosage_form, strength, image, requires_prescription)
                     VALUES
                        (:name, :category, :description, :manufacturer, :dosage_form, :strength, :image, :requires_prescription)'
                );
                $insertMedicine->execute([
                    'name' => $name, 'category' => $category, 'description' => $description ?: null,
                    'manufacturer' => $manufacturer, 'dosage_form' => $dosageForm, 'strength' => $strength,
                    'image' => $image ?: null,
                    'requires_prescription' => $requiresPrescription ? 1 : 0,
                ]);
                $medicineId = (int)$pdo->lastInsertId();
            }
        }

        $saveInventory = $pdo->prepare(
            'INSERT INTO pharmacy_medicines (pharmacy_id, medicine_id, price, quantity, stock_status)
             VALUES (:pharmacy_id, :medicine_id, :price, :quantity, :stock_status)
             ON DUPLICATE KEY UPDATE price = VALUES(price), quantity = VALUES(quantity), stock_status = VALUES(stock_status)'
        );
        $saveInventory->execute([
            'pharmacy_id' => $pharmacyId, 'medicine_id' => $medicineId,
            'price' => $price, 'quantity' => $stock, 'stock_status' => $stockStatus,
        ]);
        if ($isUpdate && $sourcePharmacyId !== $pharmacyId) {
            $removeSourceInventory = $pdo->prepare(
                'DELETE FROM pharmacy_medicines WHERE medicine_id = :medicine_id AND pharmacy_id = :pharmacy_id'
            );
            $removeSourceInventory->execute(['medicine_id' => $medicineId, 'pharmacy_id' => $sourcePharmacyId]);
        }
        $pdo->commit();
        respond($isUpdate ? 200 : 201, [
            'message' => $isUpdate ? 'Medicine and stock updated.' : 'Medicine added to pharmacy inventory.',
        ]);
    } catch (PDOException $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('PharmaTrack medicine inventory database error: ' . $exception->getMessage());
        respond(500, ['message' => 'Medicine inventory is unavailable. Check that the PharmaTrack database was imported from pharmatrack (1).sql, then try again.']);
    } catch (Throwable $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('PharmaTrack medicine inventory error: ' . $exception->getMessage());
        respond(500, ['message' => 'Medicine inventory is unavailable. Please try again later.']);
    }
}

if ($action === 'session') {
    try {
        require __DIR__ . '/../api/db.php';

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
        require __DIR__ . '/../api/db.php';
        $adminQuery = $pdo->prepare(
            'SELECT admin_id FROM admins WHERE admin_id = :admin_id AND is_active = 1 LIMIT 1'
        );
        $adminQuery->execute(['admin_id' => $_SESSION['admin_id']]);
        if (!$adminQuery->fetch()) {
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
            respond(403, ['message' => 'Admin sign-in is required.']);
        }

        if ($action === 'pharmacy-admin-list') {
            $passwordViewingAvailable = credentialKeyAvailable();
            $hasInventoryTable = (int)$pdo->query(
                'SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = \'pharmacy_medicines\''
            )->fetchColumn() > 0;
            $medicineCount = $hasInventoryTable
                ? '(SELECT COUNT(*) FROM pharmacy_medicines pm
                    JOIN medicines m ON m.medicine_id = pm.medicine_id
                    WHERE pm.pharmacy_id = p.pharmacy_id AND m.is_active = 1)'
                : '0';
            $query = $pdo->query(
                'SELECT p.pharmacy_id, p.name, p.address, p.phone, p.email, p.username,
                        p.password_encrypted, p.status, '
                . $medicineCount . ' AS medicine_count
                 FROM pharmacies p ORDER BY p.created_at DESC, p.pharmacy_id DESC'
            );
            $pharmacies = $query->fetchAll();
            foreach ($pharmacies as &$pharmacy) {
                $pharmacy['password'] = $passwordViewingAvailable
                    ? decryptCredentialPassword($pharmacy['password_encrypted'])
                    : null;
                unset($pharmacy['password_encrypted']);
            }
            unset($pharmacy);
            respond(200, [
                'pharmacies' => $pharmacies,
                'password_view_available' => $passwordViewingAvailable,
            ]);
        }

        if ($action === 'pharmacy-admin-delete') {
            $pharmacyId = filter_var($input['pharmacy_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$pharmacyId) {
                respond(422, ['message' => 'Choose a valid pharmacy.']);
            }

            $pdo->beginTransaction();
            $existing = $pdo->prepare(
                'SELECT pharmacy_id FROM pharmacies WHERE pharmacy_id = :pharmacy_id FOR UPDATE'
            );
            $existing->execute(['pharmacy_id' => $pharmacyId]);
            if (!$existing->fetch()) {
                $pdo->rollBack();
                respond(404, ['message' => 'Pharmacy not found.']);
            }

            $hasOrderPharmacyColumn = (int)$pdo->query(
                'SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = \'orders\' AND column_name = \'pharmacy_id\''
            )->fetchColumn() > 0;
            if ($hasOrderPharmacyColumn) {
                $orders = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE pharmacy_id = :pharmacy_id');
                $orders->execute(['pharmacy_id' => $pharmacyId]);
                if ((int)$orders->fetchColumn() > 0) {
                    $pdo->rollBack();
                    respond(409, ['message' => 'This pharmacy has order history and cannot be deleted.']);
                }
            }

            $delete = $pdo->prepare('DELETE FROM pharmacies WHERE pharmacy_id = :pharmacy_id');
            $delete->execute(['pharmacy_id' => $pharmacyId]);
            if ($delete->rowCount() !== 1) {
                $pdo->rollBack();
                respond(404, ['message' => 'Pharmacy not found.']);
            }
            $pdo->commit();
            respond(200, ['message' => 'Pharmacy and its inventory deleted.']);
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
                $params['password_encrypted'] = encryptCredentialPasswordIfAvailable($password);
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
            'password_encrypted' => encryptCredentialPasswordIfAvailable($password),
            'status' => $status,
        ]);
        respond(201, ['message' => 'Pharmacy added.']);
    } catch (PDOException $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $isIntegrityViolation = (string)$exception->getCode() === '23000';
        if ($isIntegrityViolation && $action === 'pharmacy-admin-save') {
            respond(409, ['message' => 'A pharmacy already uses this phone, email or username.']);
        }
        if ($isIntegrityViolation && $action === 'pharmacy-admin-delete') {
            respond(409, ['message' => 'This pharmacy is still linked to records that must be preserved.']);
        }
        error_log('PharmaTrack pharmacy admin database error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy service is unavailable. Please try again later.']);
    } catch (PharmaTrackCredentialException $exception) {
        error_log('PharmaTrack pharmacy credential error: ' . $exception->getMessage());
        respond(503, ['message' => $exception->getMessage()]);
    } catch (Throwable $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('PharmaTrack pharmacy admin error: ' . $exception->getMessage());
        respond(500, ['message' => 'The pharmacy service is unavailable. Please try again later.']);
    }
}

if (in_array($action, ['customer-admin-list', 'customer-status-update'], true)) {
    if (!isset($_SESSION['admin_id'])) {
        respond(403, ['message' => 'Admin sign-in is required.']);
    }

    try {
        require __DIR__ . '/../api/db.php';
        $adminQuery = $pdo->prepare(
            'SELECT admin_id FROM admins WHERE admin_id = :admin_id AND is_active = 1 LIMIT 1'
        );
        $adminQuery->execute(['admin_id' => $_SESSION['admin_id']]);
        if (!$adminQuery->fetch()) {
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
            respond(403, ['message' => 'Admin sign-in is required.']);
        }

        if ($action === 'customer-admin-list') {
            $hasEncryptedPassword = databaseHasColumn($pdo, 'users', 'password_encrypted');
            $passwordViewingAvailable = $hasEncryptedPassword && credentialKeyAvailable();
            $passwordColumn = $hasEncryptedPassword ? 'u.password_encrypted' : 'NULL AS password_encrypted';
            $query = $pdo->query(
                'SELECT u.user_id, u.name, u.email, u.phone, DATE(u.created_at) AS created_at, u.last_login,
                        u.account_status, ' . $passwordColumn . ',
                        (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.user_id) AS order_count
                 FROM users u
                 ORDER BY u.created_at DESC, u.user_id DESC'
            );
            $users = $query->fetchAll();
            foreach ($users as &$user) {
                $user['password'] = $passwordViewingAvailable
                    ? decryptCredentialPassword($user['password_encrypted'])
                    : null;
                unset($user['password_encrypted']);
            }
            unset($user);
            respond(200, [
                'users' => $users,
                'password_view_available' => $passwordViewingAvailable,
            ]);
        }

        $userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);
        $status = isset($input['status']) && is_string($input['status']) ? $input['status'] : '';
        if (!$userId || !in_array($status, ['active', 'blocked'], true)) {
            respond(422, ['message' => 'Choose a valid customer and status.']);
        }
        $update = $pdo->prepare(
            'UPDATE users SET account_status = :status
             WHERE user_id = :user_id AND account_status <> :current_status'
        );
        $update->execute(['status' => $status, 'user_id' => $userId, 'current_status' => $status]);
        if ($update->rowCount() !== 1) {
            $existing = $pdo->prepare('SELECT user_id FROM users WHERE user_id = :user_id');
            $existing->execute(['user_id' => $userId]);
            if (!$existing->fetch()) {
                respond(404, ['message' => 'Customer not found.']);
            }
        }
        respond(200, ['message' => 'Customer status updated.']);
    } catch (PDOException $exception) {
        error_log('PharmaTrack customer admin database error: ' . $exception->getMessage());
        respond(500, ['message' => 'The customer service is unavailable. Please try again later.']);
    } catch (PharmaTrackCredentialException $exception) {
        error_log('PharmaTrack customer credential error: ' . $exception->getMessage());
        respond(503, ['message' => $exception->getMessage()]);
    } catch (Throwable $exception) {
        error_log('PharmaTrack customer admin error: ' . $exception->getMessage());
        respond(500, ['message' => 'The customer service is unavailable. Please try again later.']);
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
        require __DIR__ . '/../api/db.php';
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
            'password_encrypted' => encryptCredentialPassword($password),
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
        require __DIR__ . '/../api/db.php';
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

if (in_array($action, ['pharmacy-dashboard', 'order-list', 'order-status-update'], true)) {
    try {
        require __DIR__ . '/../api/db.php';

        $isAdmin = false;
        if (isset($_SESSION['admin_id'])) {
            $adminQuery = $pdo->prepare(
                'SELECT admin_id FROM admins WHERE admin_id = :admin_id AND is_active = 1 LIMIT 1'
            );
            $adminQuery->execute(['admin_id' => $_SESSION['admin_id']]);
            $isAdmin = (bool)$adminQuery->fetch();
            if (!$isAdmin) {
                unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
            }
        }

        $pharmacy = null;
        if (!$isAdmin && isset($_SESSION['pharmacy_id'])) {
            $pharmacyQuery = $pdo->prepare(
                'SELECT pharmacy_id, name FROM pharmacies WHERE pharmacy_id = :pharmacy_id AND status = \'active\' LIMIT 1'
            );
            $pharmacyQuery->execute(['pharmacy_id' => $_SESSION['pharmacy_id']]);
            $pharmacy = $pharmacyQuery->fetch();
            if (!$pharmacy) {
                unset($_SESSION['pharmacy_id'], $_SESSION['pharmacy_name']);
            }
        }
        if (!$isAdmin && !$pharmacy) {
            respond(403, ['message' => 'Sign in with an active admin or pharmacy account first.']);
        }
        if ($action === 'pharmacy-dashboard' && !$pharmacy) {
            respond(403, ['message' => 'Sign in with an approved pharmacy account first.']);
        }
        $pharmacyId = $pharmacy ? (int)$pharmacy['pharmacy_id'] : null;

        if ($action === 'order-status-update') {
            $orderId = filter_var($input['order_id'] ?? null, FILTER_VALIDATE_INT);
            $status = isset($input['status']) && is_string($input['status']) ? $input['status'] : '';
            $statuses = ['Order Placed', 'Confirmed', 'Preparing', 'Out for Delivery', 'Delivered', 'Cancelled'];
            if (!$orderId || !in_array($status, $statuses, true)) {
                respond(422, ['message' => 'Choose a valid order and status.']);
            }

            $sql = 'UPDATE orders
                    SET order_status = :status,
                        payment_status = CASE
                            WHEN :cancel_paid = \'Cancelled\' AND payment_status = \'Paid\' THEN \'Refund initiated\'
                            WHEN :cancel_other = \'Cancelled\' AND payment_status = \'Pay on delivery\' THEN \'Cancelled\'
                            ELSE payment_status
                        END
                    WHERE order_id = :order_id';
            $params = [
                'status' => $status,
                'cancel_paid' => $status,
                'cancel_other' => $status,
                'order_id' => $orderId,
            ];
            if (!$isAdmin) {
                $sql .= ' AND pharmacy_id = :pharmacy_id';
                $params['pharmacy_id'] = $pharmacyId;
            }
            $updateOrder = $pdo->prepare($sql);
            $updateOrder->execute($params);
            if ($updateOrder->rowCount() === 0) {
                $checkSql = 'SELECT order_id FROM orders WHERE order_id = :order_id';
                $checkParams = ['order_id' => $orderId];
                if (!$isAdmin) {
                    $checkSql .= ' AND pharmacy_id = :pharmacy_id';
                    $checkParams['pharmacy_id'] = $pharmacyId;
                }
                $checkOrder = $pdo->prepare($checkSql);
                $checkOrder->execute($checkParams);
                if (!$checkOrder->fetch()) {
                    respond(404, ['message' => 'Order not found for this account.']);
                }
            }
            respond(200, ['message' => 'Order status updated.']);
        }

        $orderSql = 'SELECT o.order_id AS id, o.order_number, o.user_id,
                            u.name AS customer_name, u.phone AS customer_phone,
                            o.pharmacy_id, o.pharmacy_name,
                            o.total_amount AS total, DATE(o.order_date) AS order_date,
                            o.order_status AS status, o.delivery_address, o.delivery_phone,
                            o.payment_method, o.payment_status,
                            COALESCE(GROUP_CONCAT(
                                CONCAT(oi.medicine_name, \' x\', oi.quantity)
                                ORDER BY oi.order_item_id SEPARATOR \', \'
                            ), \'\') AS items
                     FROM orders o
                     JOIN users u ON u.user_id = o.user_id
                     LEFT JOIN order_items oi ON oi.order_id = o.order_id';
        $params = [];
        if (!$isAdmin) {
            $orderSql .= ' WHERE o.pharmacy_id = :pharmacy_id';
            $params['pharmacy_id'] = $pharmacyId;
        }
        $orderSql .= ' GROUP BY o.order_id, o.order_number, o.user_id, u.name, u.phone,
                                o.pharmacy_id, o.pharmacy_name, o.total_amount, o.order_date,
                                o.order_status, o.delivery_address, o.delivery_phone,
                                o.payment_method, o.payment_status
                       ORDER BY o.order_date DESC';
        $orderQuery = $pdo->prepare($orderSql);
        $orderQuery->execute($params);
        $orders = $orderQuery->fetchAll();

        if ($action === 'order-list') {
            respond(200, ['orders' => $orders]);
        }

        $medicineQuery = $pdo->prepare(
            'SELECT m.medicine_id, m.medicine_name AS name, m.category, m.description, m.image,
                    m.manufacturer, m.dosage_form, m.strength, m.requires_prescription,
                    pm.pharmacy_id, pm.price, pm.quantity AS stock
             FROM medicines m
             JOIN pharmacy_medicines pm ON pm.medicine_id = m.medicine_id
             WHERE pm.pharmacy_id = :pharmacy_id AND m.is_active = 1
             ORDER BY m.medicine_name'
        );
        $medicineQuery->execute(['pharmacy_id' => $pharmacyId]);
        respond(200, [
            'pharmacy' => ['id' => $pharmacyId, 'name' => $pharmacy['name']],
            'medicines' => $medicineQuery->fetchAll(),
            'orders' => $orders,
        ]);
    } catch (PDOException $exception) {
        error_log('PharmaTrack order administration database error: ' . $exception->getMessage());
        respond(500, ['message' => 'Orders are unavailable. Please try again later.']);
    } catch (Throwable $exception) {
        error_log('PharmaTrack order administration error: ' . $exception->getMessage());
        respond(500, ['message' => 'Orders are unavailable. Please try again later.']);
    }
}

if ($action === 'support-list' || $action === 'support-update') {
    if (!isset($_SESSION['admin_id'])) {
        respond(403, ['message' => 'Admin sign-in is required.']);
    }

    try {
        require __DIR__ . '/../api/db.php';
        $adminQuery = $pdo->prepare(
            'SELECT admin_id FROM admins WHERE admin_id = :admin_id AND is_active = 1 LIMIT 1'
        );
        $adminQuery->execute(['admin_id' => $_SESSION['admin_id']]);
        if (!$adminQuery->fetch()) {
            unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
            respond(403, ['message' => 'Admin sign-in is required.']);
        }

        if ($action === 'support-list') {
            $query = $pdo->query(
                'SELECT t.ticket_id, t.user_id, u.name, u.email, u.phone,
                        t.subject, t.message, t.status, t.admin_reply, t.created_at, t.updated_at
                 FROM support_tickets t
                 JOIN users u ON u.user_id = t.user_id
                 ORDER BY t.created_at DESC'
            );
            respond(200, ['tickets' => $query->fetchAll()]);
        }

        $ticketId = filter_var($input['ticket_id'] ?? null, FILTER_VALIDATE_INT);
        $status = isset($input['status']) && is_string($input['status']) ? trim($input['status']) : '';
        $reply = isset($input['admin_reply']) && is_string($input['admin_reply']) ? trim($input['admin_reply']) : '';
        $statuses = ['Open', 'In Progress', 'Resolved', 'Closed'];
        if (!$ticketId) {
            respond(422, ['message' => 'Choose a valid support ticket.']);
        }
        if (!in_array($status, $statuses, true)) {
            respond(422, ['message' => 'Choose a valid ticket status.']);
        }
        if (strlen($reply) > 5000) {
            respond(422, ['message' => 'The reply must be 5000 characters or fewer.']);
        }
        $update = $pdo->prepare(
            'UPDATE support_tickets SET status = :status, admin_reply = :reply WHERE ticket_id = :ticket_id'
        );
        $update->execute([
            'status' => $status,
            'reply' => $reply !== '' ? $reply : null,
            'ticket_id' => $ticketId,
        ]);
        if ($update->rowCount() === 0) {
            $check = $pdo->prepare('SELECT ticket_id FROM support_tickets WHERE ticket_id = :ticket_id');
            $check->execute(['ticket_id' => $ticketId]);
            if (!$check->fetch()) {
                respond(404, ['message' => 'Support ticket not found.']);
            }
        }
        respond(200, ['message' => 'Support ticket updated.']);
    } catch (PDOException $exception) {
        error_log('PharmaTrack support admin database error: ' . $exception->getMessage());
        respond(500, ['message' => 'Customer support is unavailable. Check that the PharmaTrack database was imported from pharmatrack (1).sql, then try again.']);
    } catch (Throwable $exception) {
        error_log('PharmaTrack support admin error: ' . $exception->getMessage());
        respond(500, ['message' => 'Customer support is unavailable. Please try again later.']);
    }
}

if ($action === 'pharmacy-applications' || $action === 'pharmacy-application-status') {
    if (!isset($_SESSION['admin_id'])) {
        respond(403, ['message' => 'Admin sign-in is required.']);
    }

    try {
        require __DIR__ . '/../api/db.php';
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
    require __DIR__ . '/../api/db.php';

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
