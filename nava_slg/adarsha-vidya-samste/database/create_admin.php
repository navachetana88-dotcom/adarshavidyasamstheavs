<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function prompt(string $message): string
{
    fwrite(STDOUT, $message);
    $value = fgets(STDIN);
    return $value === false ? '' : rtrim($value, "\r\n");
}

function databaseDsn(): string
{
    $dsn = getenv('ADARSHA_DB_DSN') ?: '';
    if ($dsn !== '') {
        return $dsn;
    }

    $jdbcUrl = getenv('ADARSHA_DB_URL') ?: '';
    if (str_starts_with($jdbcUrl, 'jdbc:mysql://')) {
        $url = substr($jdbcUrl, strlen('jdbc:mysql://'));
        $queryPosition = strpos($url, '?');
        $main = $queryPosition === false ? $url : substr($url, 0, $queryPosition);
        [$hostPort, $database] = array_pad(explode('/', $main, 2), 2, 'adarsha_vidya');
        [$host, $port] = array_pad(explode(':', $hostPort, 2), 2, '3306');
        return "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
    }

    $host = getenv('ADARSHA_DB_HOST') ?: '127.0.0.1';
    $port = getenv('ADARSHA_DB_PORT') ?: '3306';
    $database = getenv('ADARSHA_DB_NAME') ?: 'adarsha_vidya';
    return "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
}

$username = trim(prompt('New admin username (3-80 letters, numbers, dot, underscore or hyphen): '));
if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $username)) {
    fwrite(STDERR, "Username must be 3-80 characters and contain only letters, numbers, dots, underscores or hyphens.\n");
    exit(1);
}

$password = prompt('New admin password (minimum 12 characters): ');
$confirmation = prompt('Confirm admin password: ');
if (strlen($password) < 12) {
    fwrite(STDERR, "Password must be at least 12 characters.\n");
    exit(1);
}
if (!hash_equals($password, $confirmation)) {
    fwrite(STDERR, "Passwords do not match.\n");
    exit(1);
}

try {
    $pdo = new PDO(databaseDsn(), getenv('ADARSHA_DB_USER') ?: '', getenv('ADARSHA_DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->beginTransaction();
    if ((int)$pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() > 0) {
        $pdo->rollBack();
        fwrite(STDERR, "An administrator already exists. This command only creates the first admin account.\n");
        exit(1);
    }

    $salt = random_bytes(16);
    $hash = hash_pbkdf2('sha256', $password, $salt, 210000, 32, true);
    $encodedHash = 'PBKDF2$' . base64_encode($salt) . '$' . base64_encode($hash);
    $statement = $pdo->prepare('INSERT INTO admin_users(username,password_hash,active) VALUES(?,?,TRUE)');
    $statement->execute([$username, $encodedHash]);
    $pdo->commit();

    fwrite(STDOUT, "Administrator account '{$username}' created. Sign in at /admin/.\n");
} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Could not create the administrator account. Check the database configuration and schema.\n");
    error_log('Adarsha admin bootstrap error: ' . $error->getMessage());
    exit(1);
} finally {
    if (isset($password)) {
        $password = '';
    }
    if (isset($confirmation)) {
        $confirmation = '';
    }
}
