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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['message' => 'Method not allowed.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    respond(400, ['message' => 'Invalid request.']);
}

$action = isset($input['action']) && is_string($input['action']) ? $input['action'] : '';
$phone = isset($input['phone']) && is_string($input['phone']) ? trim($input['phone']) : '';
$password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';

if ($action === 'logout') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_phone']);
    session_regenerate_id(true);
    respond(200, ['message' => 'Logged out.']);
}

if ($action === 'session') {
    if (!isset($_SESSION['user_id'])) {
        respond(200, ['authenticated' => false]);
    }

    try {
        require __DIR__ . '/db.php';

        $query = $pdo->prepare(
            'SELECT name, email, phone, address, created_at, account_status
             FROM users WHERE user_id = :user_id LIMIT 1'
        );
        $query->execute(['user_id' => $_SESSION['user_id']]);
        $user = $query->fetch();

        if (!$user || $user['account_status'] !== 'active') {
            unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_phone']);
            respond(200, ['authenticated' => false]);
        }

        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_phone'] = $user['phone'];
        respond(200, [
            'authenticated' => true,
            'user' => [
                'name' => $user['name'],
                'email' => $user['email'],
                'phone' => $user['phone'],
                'address' => $user['address'],
                'created' => $user['created_at'],
            ],
        ]);
    } catch (PDOException $exception) {
        error_log('PharmaTrack authentication database error: ' . $exception->getMessage());
        respond(500, ['message' => 'The authentication service is unavailable. Please try again later.']);
    } catch (Throwable $exception) {
        error_log('PharmaTrack authentication error: ' . $exception->getMessage());
        respond(500, ['message' => 'The authentication service is unavailable. Please try again later.']);
    }
}

if ($action === 'support-list') {
    if (!isset($_SESSION['user_id'])) {
        respond(401, ['message' => 'Please log in to view your support queries.']);
    }
    try {
        require __DIR__ . '/db.php';
        $query = $pdo->prepare(
            'SELECT ticket_id, subject, message, status, admin_reply, created_at, updated_at
             FROM support_tickets
             WHERE user_id = :user_id
             ORDER BY created_at DESC'
        );
        $query->execute(['user_id' => $_SESSION['user_id']]);
        respond(200, ['tickets' => $query->fetchAll()]);
    } catch (PDOException $exception) {
        error_log('PharmaTrack customer support list database error: ' . $exception->getMessage());
        respond(500, ['message' => 'Your support queries are unavailable. Please try again later.']);
    } catch (Throwable $exception) {
        error_log('PharmaTrack customer support list error: ' . $exception->getMessage());
        respond(500, ['message' => 'Your support queries are unavailable. Please try again later.']);
    }
}

if ($action === 'support-submit') {
    if (!isset($_SESSION['user_id'])) {
        respond(401, ['message' => 'Please log in before sending a support query.']);
    }
    $subject = isset($input['subject']) && is_string($input['subject']) ? trim($input['subject']) : '';
    $message = isset($input['message']) && is_string($input['message']) ? trim($input['message']) : '';
    if (strlen($subject) < 3 || strlen($subject) > 150) {
        respond(422, ['message' => 'Subject must be between 3 and 150 characters.']);
    }
    if (strlen($message) < 10 || strlen($message) > 5000) {
        respond(422, ['message' => 'Message must be between 10 and 5000 characters.']);
    }
    try {
        require __DIR__ . '/db.php';
        $userQuery = $pdo->prepare(
            'SELECT user_id FROM users WHERE user_id = :user_id AND account_status = \'active\' LIMIT 1'
        );
        $userQuery->execute(['user_id' => $_SESSION['user_id']]);
        $user = $userQuery->fetch();
        if (!$user) {
            unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_phone']);
            respond(403, ['message' => 'Please log in with an active customer account.']);
        }
        $insert = $pdo->prepare(
            'INSERT INTO support_tickets (user_id, subject, message) VALUES (:user_id, :subject, :message)'
        );
        $insert->execute([
            'user_id' => (int)$user['user_id'],
            'subject' => $subject,
            'message' => $message,
        ]);
        respond(201, [
            'message' => 'Your support query was sent.',
            'ticket_id' => (int)$pdo->lastInsertId(),
        ]);
    } catch (PDOException $exception) {
        error_log('PharmaTrack support submission database error: ' . $exception->getMessage());
        respond(500, ['message' => 'Customer support is unavailable. Please try again later.']);
    } catch (Throwable $exception) {
        error_log('PharmaTrack support submission error: ' . $exception->getMessage());
        respond(500, ['message' => 'Customer support is unavailable. Please try again later.']);
    }
}

if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
    respond(422, ['field' => 'phone', 'message' => 'Enter a valid 10-digit mobile number.']);
}
if ($password === '' || strlen($password) > 255) {
    respond(422, ['field' => 'password', 'message' => 'Enter a valid password.']);
}

try {
    require __DIR__ . '/db.php';
    require_once __DIR__ . '/credentials.php';

    if ($action === 'register') {
        $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
        $name = preg_replace('/\s+/u', ' ', $name);
        $email = isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '';

        if ($name === '' || strlen($name) > 255 || !preg_match('/^[\p{L}][\p{L}\s.\'-]{1,59}$/u', $name)) {
            respond(422, ['field' => 'name', 'message' => 'Enter a valid full name.']);
        }
        if (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            respond(422, ['field' => 'email', 'message' => 'Enter a valid email address.']);
        }
        $address = isset($input['address']) && is_string($input['address']) ? trim($input['address']) : '';
        if (strlen($address) > 255) {
            respond(422, ['field' => 'address', 'message' => 'Address must be 255 characters or fewer.']);
        }
        if (strlen($password) < 6 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            respond(422, ['field' => 'password', 'message' => 'Use at least 6 characters, including a letter and a number.']);
        }

        $check = $pdo->prepare('SELECT phone, email FROM users WHERE phone = :phone OR email = :email LIMIT 1');
        $check->execute(['phone' => $phone, 'email' => $email]);
        $existing = $check->fetch();
        if ($existing) {
            $field = $existing['phone'] === $phone ? 'phone' : 'email';
            $message = $field === 'phone'
                ? 'An account with this phone number already exists.'
                : 'An account with this email address already exists.';
            respond(409, ['field' => $field, 'message' => $message]);
        }

        if (databaseHasColumn($pdo, 'users', 'password_encrypted')) {
            $encryptedPassword = encryptCredentialPasswordIfAvailable($password);
            $insert = $pdo->prepare(
                'INSERT INTO users
                    (name, email, phone, address, password_hash, password_encrypted)
                 VALUES
                    (:name, :email, :phone, :address, :password_hash, :password_encrypted)'
            );
            $insert->execute([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'address' => $address !== '' ? $address : null,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'password_encrypted' => $encryptedPassword,
            ]);
        } else {
            $insert = $pdo->prepare(
                'INSERT INTO users (name, email, phone, address, password_hash)
                 VALUES (:name, :email, :phone, :address, :password_hash)'
            );
            $insert->execute([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'address' => $address !== '' ? $address : null,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
        }

        respond(201, ['message' => 'Account created.']);
    }

    if ($action === 'login') {
        $hasEncryptedPassword = databaseHasColumn($pdo, 'users', 'password_encrypted');
        $passwordEncryptedColumn = $hasEncryptedPassword
            ? 'password_encrypted'
            : 'NULL AS password_encrypted';
        $query = $pdo->prepare(
            'SELECT user_id, name, email, phone, address, created_at, password_hash, account_status,
                    ' . $passwordEncryptedColumn . '
             FROM users WHERE phone = :phone LIMIT 1'
        );
        $query->execute(['phone' => $phone]);
        $user = $query->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            respond(401, ['message' => 'Incorrect phone number or password.']);
        }
        if ($user['account_status'] !== 'active') {
            respond(403, ['message' => 'This account is blocked. Contact PharmaTrack support for help.']);
        }

        $encryptedPassword = $hasEncryptedPassword && empty($user['password_encrypted'])
            ? encryptCredentialPasswordIfAvailable($password)
            : null;
        $updateSql = 'UPDATE users SET last_login = CURRENT_TIMESTAMP';
        $updateParams = ['user_id' => $user['user_id']];
        if ($encryptedPassword !== null) {
            $updateSql .= ', password_encrypted = :password_encrypted';
            $updateParams['password_encrypted'] = $encryptedPassword;
        }
        $update = $pdo->prepare($updateSql . ' WHERE user_id = :user_id');
        $update->execute($updateParams);

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['user_id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_phone'] = $user['phone'];

        respond(200, [
            'message' => 'Logged in.',
            'user' => [
                'name' => $user['name'],
                'email' => $user['email'],
                'phone' => $user['phone'],
                'address' => $user['address'],
                'created' => $user['created_at'],
            ],
        ]);
    }

    respond(400, ['message' => 'Invalid action.']);
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        respond(409, ['message' => 'An account with this phone number or email address already exists.']);
    }
    error_log('PharmaTrack authentication database error: ' . $exception->getMessage());
    respond(500, ['message' => 'The authentication service is unavailable. Please try again later.']);
} catch (Throwable $exception) {
    error_log('PharmaTrack authentication error: ' . $exception->getMessage());
    respond(500, ['message' => 'The authentication service is unavailable. Please try again later.']);
}
