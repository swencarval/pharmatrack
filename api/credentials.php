<?php
declare(strict_types=1);

class PharmaTrackCredentialException extends RuntimeException
{
}

function credentialKey(): string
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
        throw new PharmaTrackCredentialException('The credential encryption key is invalid.');
    }
    return $key;
}

function credentialKeyAvailable(): bool
{
    try {
        credentialKey();
        return true;
    } catch (PharmaTrackCredentialException $exception) {
        return false;
    }
}

function encryptCredentialPassword(string $password): string
{
    $key = credentialKey();
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $password,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );
    if ($ciphertext === false) {
        throw new PharmaTrackCredentialException('The password could not be encrypted.');
    }
    return base64_encode($iv . $tag . $ciphertext);
}

function encryptCredentialPasswordIfAvailable(string $password): ?string
{
    return credentialKeyAvailable() ? encryptCredentialPassword($password) : null;
}

function decryptCredentialPassword(?string $encryptedPassword): ?string
{
    if ($encryptedPassword === null || $encryptedPassword === '') {
        return null;
    }
    $payload = base64_decode($encryptedPassword, true);
    if ($payload === false || strlen($payload) < 29) {
        throw new PharmaTrackCredentialException('A stored password is invalid; reset that password.');
    }

    $key = credentialKey();
    $password = openssl_decrypt(
        substr($payload, 28),
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        substr($payload, 0, 12),
        substr($payload, 12, 16)
    );
    if ($password === false) {
        throw new PharmaTrackCredentialException('A stored password cannot be decrypted; check the encryption key.');
    }
    return $password;
}

function databaseHasColumn(PDO $pdo, string $table, string $column): bool
{
    $query = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name'
    );
    $query->execute(['table_name' => $table, 'column_name' => $column]);
    return (int)$query->fetchColumn() > 0;
}
