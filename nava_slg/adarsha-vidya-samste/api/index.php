<?php
declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 20 * 60,
    'path' => '/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$liveServerOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedLiveServerOrigins = ['http://127.0.0.1:5500', 'http://localhost:5500'];
if (in_array($liveServerOrigin, $allowedLiveServerOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $liveServerOrigin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Max-Age: 600');
    header('Vary: Origin');
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function jsonResponse(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = getenv('ADARSHA_DB_DSN') ?: '';
    if ($dsn === '') {
        $jdbcUrl = getenv('ADARSHA_DB_URL') ?: '';
        if (str_starts_with($jdbcUrl, 'jdbc:mysql://')) {
            $url = substr($jdbcUrl, strlen('jdbc:mysql://'));
            $queryPos = strpos($url, '?');
            $main = $queryPos === false ? $url : substr($url, 0, $queryPos);
            $parts = explode('/', $main, 2);
            $hostPort = $parts[0];
            $database = $parts[1] ?? 'adarsha_vidya';
            $hostParts = explode(':', $hostPort, 2);
            $host = $hostParts[0];
            $port = $hostParts[1] ?? '3306';
            $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
        } else {
            $host = getenv('ADARSHA_DB_HOST') ?: '127.0.0.1';
            $port = getenv('ADARSHA_DB_PORT') ?: '3306';
            $database = getenv('ADARSHA_DB_NAME') ?: 'adarsha_vidya';
            $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
        }
    }

    $user = getenv('ADARSHA_DB_USER') ?: '';
    $password = getenv('ADARSHA_DB_PASSWORD') ?: '';
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function inputJson(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    return is_array($data) ? $data : [];
}

function textValue(array $data, string $key, int $maximum = 2000): string
{
    $value = trim((string)($data[$key] ?? ''));
    return mb_substr($value, 0, $maximum);
}

function isAdmin(): bool
{
    return !empty($_SESSION['adminId']);
}

function requireAdmin(): void
{
    if (!isAdmin()) {
        jsonResponse(401, ['message' => 'Authentication required']);
    }
}

function appBase(): string
{
    $liveServerOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (in_array($liveServerOrigin, ['http://127.0.0.1:5500', 'http://localhost:5500'], true)) {
        $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8081';
        return 'http://' . $host;
    }

    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $position = strpos($script, '/api/');
    return $position === false ? '' : rtrim(substr($script, 0, $position), '/');
}

function uploadRoot(string $category): string
{
    if (!preg_match('/^[a-z]{1,32}$/', $category)) {
        throw new RuntimeException('Invalid upload category.');
    }
    $configured = getenv('ADARSHA_UPLOAD_DIR');
    $root = $configured !== false && trim($configured) !== ''
        ? $configured
        : rtrim(getenv('HOME') ?: (getenv('USERPROFILE') ?: sys_get_temp_dir()), '/\\') . DIRECTORY_SEPARATOR . 'adarsha-uploads';
    $directory = realpath($root) ?: $root;
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create upload directory.');
    }
    $directory = realpath($directory) . DIRECTORY_SEPARATOR . $category;
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create upload category directory.');
    }
    return realpath($directory);
}

function sha256File(string $path): string
{
    return hash_file('sha256', $path);
}

function storedFilename(string $name): bool
{
    return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(jpg|png)$/', $name);
}

function validateAndStoreUpload(string $field, string $category): array
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Choose a JPG or PNG image.');
    }
    $file = $_FILES[$field];
    if ($file['size'] <= 0 || $file['size'] > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('Image must be 5 MB or smaller.');
    }
    $info = getimagesize($file['tmp_name']);
    if ($info === false) {
        throw new InvalidArgumentException('The selected file is not a valid image.');
    }
    $mime = $info['mime'] ?? '';
    if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
        throw new InvalidArgumentException('Only JPG and PNG images are supported.');
    }
    $width = (int)$info[0];
    $height = (int)$info[1];
    if ($width <= 0 || $height <= 0 || $width * $height > 16777216) {
        throw new InvalidArgumentException('Image dimensions must not exceed 16 megapixels.');
    }
    if (!function_exists('imagecreatefromjpeg') || !function_exists('imagecreatefrompng')) {
        throw new RuntimeException('The PHP GD extension is required for image uploads.');
    }

    $image = $mime === 'image/png'
        ? imagecreatefrompng($file['tmp_name'])
        : imagecreatefromjpeg($file['tmp_name']);
    if (!$image) {
        throw new InvalidArgumentException('The selected image is invalid.');
    }

    $directory = uploadRoot($category);
    $id = sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
    $extension = $mime === 'image/png' ? 'png' : 'jpg';
    $filename = $id . '.' . $extension;
    $path = $directory . DIRECTORY_SEPARATOR . $filename;

    if ($extension === 'png') {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $saved = imagepng($image, $path, 7);
    } else {
        $saved = imagejpeg($image, $path, 90);
    }
    imagedestroy($image);
    if (!$saved) {
        throw new RuntimeException('Could not save the uploaded image.');
    }
    return ['filename' => $filename, 'path' => $path];
}

function deleteStoredImage(string $category, ?string $filename): void
{
    if ($filename && storedFilename($filename)) {
        @unlink(uploadRoot($category) . DIRECTORY_SEPARATOR . $filename);
    }
}

$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$apiPosition = strpos($requestUri, '/api/');
$route = $apiPosition === false ? '/' : substr($requestUri, $apiPosition + 4);
$route = '/' . trim($route, '/');
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

try {
    if ($route === '/admissions' && $method === 'POST') {
        $data = inputJson();
        $student = textValue($data, 'studentName', 120);
        $guardian = textValue($data, 'guardianName', 120);
        $mobileDigits = preg_replace('/\D/', '', textValue($data, 'mobile', 18));
        $institution = textValue($data, 'institution', 80);
        $course = textValue($data, 'course', 120);
        $courses = [
            'Navachethana Convent' => ['Play Group','LKG','UKG','Class 1','Class 2','Class 3','Class 4','Class 5','Class 6','Class 7','Class 8','Class 9','Class 10'],
            'SLG PU College' => ['1st PUC Science','1st PUC Commerce','2nd PUC Science','2nd PUC Commerce'],
        ];
        if ($student === '' || $guardian === '' || strlen($mobileDigits) < 10 ||
            !isset($courses[$institution]) || !in_array($course, $courses[$institution], true) ||
            ($data['privacyConsent'] ?? '') !== 'true') {
            jsonResponse(400, ['message' => 'Please check required fields and privacy consent.']);
        }

        $subject = textValue($data, 'subjectCombination', 20);
        $medium = textValue($data, 'mediumOfInstruction', 20);
        if ($institution === 'SLG PU College') {
            $combinations = str_ends_with($course, 'Science') ? ['PCMB','PCMC'] : ['EBAS','EBAC'];
            if (!in_array($subject, $combinations, true) || !in_array($medium, ['Kannada','English','Hindi'], true)) {
                jsonResponse(400, ['message' => 'Choose a valid subject combination and medium of instruction.']);
            }
        } elseif ($subject !== '' || $medium !== '') {
            jsonResponse(400, ['message' => 'Subject combination and medium of instruction are only available for SLG PU College.']);
        }

        $email = textValue($data, 'email', 160);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(400, ['message' => 'Please provide a valid email address.']);
        }
        $gender = textValue($data, 'gender', 32);
        if (!in_array($gender, ['Female','Male','Other'], true)) {
            jsonResponse(400, ['message' => 'Please choose a valid gender.']);
        }
        $dob = textValue($data, 'dateOfBirth', 20);
        $dobDate = DateTimeImmutable::createFromFormat('Y-m-d', $dob);
        if (!$dobDate || $dobDate->format('Y-m-d') !== $dob || $dobDate > new DateTimeImmutable('today')) {
            jsonResponse(400, ['message' => 'Please provide a valid date of birth.']);
        }

        $percentage = null;
        if ($institution === 'SLG PU College') {
            $pct = textValue($data, 'sslcPercentage', 20);
            if (!preg_match('/^(?:\d{1,3})(?:\.\d{1,2})?$/', $pct)) {
                jsonResponse(400, ['message' => 'Enter a 10th percentage from 0 to 100, using up to two decimal places.']);
            }
            $percentage = (float)$pct;
            if ($percentage < 0 || $percentage > 100) {
                jsonResponse(400, ['message' => 'Enter a 10th percentage from 0 to 100, using up to two decimal places.']);
            }
            $percentage = number_format($percentage, 2, '.', '');
        }

        $state = textValue($data, 'state', 100);
        $district = textValue($data, 'district', 100);
        $reference = 'AVS-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $pdo = db();
        $slug = $institution === 'Navachethana Convent' ? 'navachethana' : 'slg-pu-college';
        $institutionRow = $pdo->prepare('SELECT id FROM institutions WHERE slug=?');
        $institutionRow->execute([$slug]);
        $institutionId = $institutionRow->fetchColumn();
        if (!$institutionId) {
            jsonResponse(500, ['message' => 'We could not save your enquiry. Please contact the office.']);
        }
        $sql = 'INSERT INTO admission_enquiries(reference_no,student_name,guardian_name,mobile,email,institution_id,course,subject_combination,medium_of_instruction,previous_institution,sslc_percentage,gender,date_of_birth,state,district,message,privacy_consent) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $reference, $student, $guardian, textValue($data, 'mobile', 18),
            $email ?: null, $institutionId, $course, $subject ?: null, $medium ?: null,
            textValue($data, 'previousInstitution', 180) ?: null, $percentage,
            $gender, $dob, $state ?: null, $district ?: null,
            textValue($data, 'message', 2000) ?: null, 1,
        ]);
        jsonResponse(201, ['message' => 'Enquiry received', 'reference' => $reference, 'detailsSaved' => true]);
    }

    if ($route === '/login' && $method === 'POST') {
        $data = inputJson();
        $username = textValue($data, 'username', 80);
        $password = (string)($data['password'] ?? '');
        if ($username === '' || $password === '') {
            jsonResponse(400, ['message' => 'Username and password are required']);
        }
        $stmt = db()->prepare('SELECT id,password_hash FROM admin_users WHERE username=? AND active=TRUE');
        $stmt->execute([$username]);
        $row = $stmt->fetch();
        $valid = false;
        if ($row) {
            $parts = explode('$', (string)$row['password_hash']);
            if (count($parts) === 3 && $parts[0] === 'PBKDF2') {
                $salt = base64_decode($parts[1], true);
                $expected = base64_decode($parts[2], true);
                if ($salt !== false && $expected !== false) {
                    $actual = hash_pbkdf2('sha256', $password, $salt, 210000, strlen($expected), true);
                    $valid = hash_equals($expected, $actual);
                }
            }
        }
        if (!$valid) {
            jsonResponse(401, ['message' => 'Invalid credentials']);
        }
        session_regenerate_id(true);
        $_SESSION['adminId'] = (int)$row['id'];
        $update = db()->prepare('UPDATE admin_users SET last_login_at=NOW() WHERE id=?');
        $update->execute([(int)$row['id']]);
        jsonResponse(200, ['message' => 'Authenticated']);
    }

    if ($route === '/password-reset/request' && $method === 'POST') {
        $data = inputJson();
        $username = textValue($data, 'username', 80);
        $recoveryEmail = getenv('ADARSHA_ADMIN_RECOVERY_EMAIL') ?: 'slgpucollege2023@gmail.com';
        $mailFrom = getenv('ADARSHA_MAIL_FROM') ?: '';
        $mailPassword = getenv('ADARSHA_DB_PASSWORD') ?: '';
        if (!function_exists('mail') || !filter_var($recoveryEmail, FILTER_VALIDATE_EMAIL) ||
            !filter_var($mailFrom, FILTER_VALIDATE_EMAIL) || $mailPassword === '') {
            jsonResponse(503, ['message' => 'Password recovery email is not configured on the server.']);
        }

        $stmt = db()->prepare('SELECT id FROM admin_users WHERE username=? AND active=TRUE');
        $stmt->execute([$username]);
        $adminId = $stmt->fetchColumn();
        if ($adminId) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $lockAdmin = $pdo->prepare('SELECT id FROM admin_users WHERE id=? AND active=TRUE FOR UPDATE');
                $lockAdmin->execute([(int)$adminId]);
                if ($lockAdmin->fetchColumn()) {
                    $recent = $pdo->prepare(
                        'SELECT requested_at,requested_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) AS within_limit ' .
                        'FROM admin_password_reset_codes WHERE admin_id=? FOR UPDATE'
                    );
                    $recent->execute([(int)$adminId]);
                    $lastRequest = $recent->fetch();
                    if (!$lastRequest || !(bool)$lastRequest['within_limit']) {
                        $code = (string)random_int(100000, 999999);
                        $codeHash = hash_hmac('sha256', $code, $mailPassword);
                        $save = $pdo->prepare(
                            'INSERT INTO admin_password_reset_codes(admin_id,code_hash,expires_at,requested_at,attempts) ' .
                            'VALUES(?,?,DATE_ADD(NOW(), INTERVAL 10 MINUTE),NOW(),0) ' .
                            'ON DUPLICATE KEY UPDATE code_hash=VALUES(code_hash),expires_at=VALUES(expires_at),requested_at=VALUES(requested_at),attempts=0'
                        );
                        $save->execute([(int)$adminId, $codeHash]);
                        $pdo->commit();

                        $subject = 'Administrator password reset code';
                        $message = "Your administrator password reset code is {$code}. It expires in 10 minutes. If you did not request this, ignore this email.";
                        $headers = "From: {$mailFrom}\r\nContent-Type: text/plain; charset=UTF-8";
                        if (!mail($recoveryEmail, $subject, $message, $headers)) {
                            jsonResponse(503, ['message' => 'The recovery email could not be sent. Check the server mail configuration and try again in one minute.']);
                        }
                    } else {
                        $pdo->commit();
                    }
                } else {
                    $pdo->commit();
                }
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $error;
            }
        }
        jsonResponse(200, ['message' => 'If that administrator exists, a reset code has been sent to the configured recovery email.']);
    }

    if ($route === '/password-reset/confirm' && $method === 'POST') {
        $data = inputJson();
        $username = textValue($data, 'username', 80);
        $code = textValue($data, 'code', 6);
        $password = (string)($data['password'] ?? '');
        if (!preg_match('/^\d{6}$/', $code) || strlen($password) < 12) {
            jsonResponse(400, ['message' => 'Enter the 6-digit code and a password of at least 12 characters.']);
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT a.id,r.code_hash,r.expires_at,r.expires_at > NOW() AS is_valid,r.attempts ' .
                'FROM admin_users a JOIN admin_password_reset_codes r ON r.admin_id=a.id ' .
                'WHERE a.username=? AND a.active=TRUE FOR UPDATE'
            );
            $stmt->execute([$username]);
            $reset = $stmt->fetch();
            if (!$reset || (int)$reset['attempts'] >= 5 || !(bool)$reset['is_valid']) {
                if ($reset) {
                    $delete = $pdo->prepare('DELETE FROM admin_password_reset_codes WHERE admin_id=?');
                    $delete->execute([(int)$reset['id']]);
                }
                $pdo->commit();
                jsonResponse(400, ['message' => 'The reset code is invalid or expired. Request a new code.']);
            }

            $expected = hash_hmac('sha256', $code, getenv('ADARSHA_DB_PASSWORD') ?: '');
            if (!hash_equals((string)$reset['code_hash'], $expected)) {
                $attempt = $pdo->prepare('UPDATE admin_password_reset_codes SET attempts=attempts+1 WHERE admin_id=?');
                $attempt->execute([(int)$reset['id']]);
                $pdo->commit();
                jsonResponse(400, ['message' => 'The reset code is invalid or expired. Request a new code.']);
            }

            $salt = random_bytes(16);
            $hash = hash_pbkdf2('sha256', $password, $salt, 210000, 32, true);
            $encodedHash = 'PBKDF2$' . base64_encode($salt) . '$' . base64_encode($hash);
            $update = $pdo->prepare('UPDATE admin_users SET password_hash=? WHERE id=?');
            $update->execute([$encodedHash, (int)$reset['id']]);
            $delete = $pdo->prepare('DELETE FROM admin_password_reset_codes WHERE admin_id=?');
            $delete->execute([(int)$reset['id']]);
            $pdo->commit();
            jsonResponse(200, ['message' => 'Password changed. Sign in with your new password.']);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    if ($route === '/logout' && $method === 'POST') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        jsonResponse(200, ['message' => 'Logged out']);
    }

    if ($route === '/admin/enquiries') {
        requireAdmin();
        if ($method === 'GET' && ($_GET['format'] ?? '') === 'csv') {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename=admission-enquiries.csv');
            echo "Reference,Student,Guardian,Mobile,Email,Status,Created,Subject combination,Language subject\n";
            $stmt = db()->query('SELECT reference_no,student_name,guardian_name,mobile,email,status,created_at,subject_combination,medium_of_instruction FROM admission_enquiries ORDER BY created_at DESC');
            foreach ($stmt as $row) {
                $values = [$row['reference_no'],$row['student_name'],$row['guardian_name'],$row['mobile'],$row['email'],$row['status'],$row['created_at'],$row['subject_combination'],$row['medium_of_instruction']];
                echo implode(',', array_map(fn($value) => '"' . str_replace('"', '""', (string)$value) . '"', $values)) . "\n";
            }
            exit;
        }
        if ($method === 'GET') {
            $stmt = db()->query('SELECT e.id,e.reference_no,e.student_name,e.mobile,e.course,e.status,e.created_at,i.name,e.subject_combination,e.medium_of_instruction FROM admission_enquiries e JOIN institutions i ON i.id=e.institution_id ORDER BY e.created_at DESC LIMIT 1000');
            $rows = [];
            foreach ($stmt as $row) {
                $rows[] = [
                    'id' => (int)$row['id'], 'reference' => $row['reference_no'],
                    'studentName' => $row['student_name'], 'mobile' => $row['mobile'],
                    'course' => $row['course'], 'status' => $row['status'],
                    'createdAt' => $row['created_at'], 'institution' => $row['name'],
                    'subjectCombination' => $row['subject_combination'],
                    'mediumOfInstruction' => $row['medium_of_instruction'],
                ];
            }
            jsonResponse(200, $rows);
        }
        if ($method === 'PATCH') {
            $data = inputJson();
            $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
            $status = (string)($data['status'] ?? '');
            if (!$id || !in_array($status, ['NEW','CONTACTED','ADMITTED','CLOSED'], true)) {
                jsonResponse(400, ['message' => 'Invalid update']);
            }
            $stmt = db()->prepare('UPDATE admission_enquiries SET status=? WHERE id=?');
            $stmt->execute([$status, $id]);
            if ($stmt->rowCount() === 0) {
                jsonResponse(404, ['message' => 'Not found']);
            }
            jsonResponse(200, ['message' => 'Updated']);
        }
    }

    if ($route === '/announcements') {
        if ($method === 'GET') {
            $stmt = db()->query('SELECT id,message,sort_order FROM announcements WHERE active=TRUE AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>=NOW()) ORDER BY sort_order,id');
            $rows = [];
            foreach ($stmt as $row) {
                $rows[] = ['id' => (int)$row['id'], 'message' => $row['message'], 'sortOrder' => (int)$row['sort_order']];
            }
            jsonResponse(200, $rows);
        }
        requireAdmin();
        if ($method === 'POST') {
            $data = inputJson();
            $message = mb_substr(trim((string)($data['message'] ?? '')), 0, 500);
            if ($message === '') {
                jsonResponse(400, ['message' => 'Message must be 1–500 characters']);
            }
            $stmt = db()->prepare('INSERT INTO announcements(message,active,sort_order) VALUES(?,TRUE,100)');
            $stmt->execute([$message]);
            jsonResponse(201, ['message' => 'Saved']);
        }
    }

    if (preg_match('#^/gallery/image/(campus|activities)/([0-9]+)$#', $route, $imageMatch) && $method === 'GET') {
        $category = $imageMatch[1];
        $id = (int)$imageMatch[2];
        $table = $category === 'campus' ? 'campus_gallery' : 'activities_gallery';
        $stmt = db()->prepare("SELECT image_path FROM {$table} WHERE id=? AND active=TRUE");
        $stmt->execute([$id]);
        $filename = $stmt->fetchColumn();
        if (!$filename || !storedFilename((string)$filename)) {
            http_response_code(404);
            exit;
        }
        $path = uploadRoot('gallery') . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . (str_ends_with($filename, '.png') ? 'image/png' : 'image/jpeg'));
        header('Cache-Control: public, max-age=3600');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    if ($route === '/gallery') {
        if ($method === 'GET') {
            $category = $_GET['category'] ?? 'activities';
            if (!in_array($category, ['campus','activities'], true)) {
                jsonResponse(400, ['message' => 'Choose campus or activities as the gallery category.']);
            }
            $table = $category === 'campus' ? 'campus_gallery' : 'activities_gallery';
            $stmt = db()->query("SELECT id,title,description,image_path,alt_text,event_date FROM {$table} WHERE active=TRUE ORDER BY event_date DESC,id DESC");
            $rows = [];
            foreach ($stmt as $row) {
                $stored = storedFilename((string)$row['image_path']);
                $imagePath = $stored
                    ? appBase() . "/api/gallery/image/{$category}/" . (int)$row['id']
                    : $row['image_path'];
                $rows[] = [
                    'id' => (int)$row['id'], 'title' => $row['title'],
                    'description' => $row['description'], 'altText' => $row['alt_text'],
                    'eventDate' => $row['event_date'], 'imagePath' => $imagePath,
                ];
            }
            jsonResponse(200, $rows);
        }
        requireAdmin();
        if ($method === 'POST') {
            $category = trim((string)($_POST['category'] ?? ''));
            if (!in_array($category, ['campus','activities'], true)) {
                jsonResponse(400, ['message' => 'Choose Campus Gallery or Activities and Celebrations.']);
            }
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 180);
            $altText = mb_substr(trim((string)($_POST['altText'] ?? '')), 0, 255);
            $description = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 2000);
            $eventDate = trim((string)($_POST['eventDate'] ?? ''));
            if ($title === '' || $altText === '') {
                jsonResponse(400, ['message' => 'Title and alt text are required.']);
            }
            if ($eventDate !== '') {
                $date = DateTimeImmutable::createFromFormat('Y-m-d', $eventDate);
                if (!$date || $date->format('Y-m-d') !== $eventDate) {
                    jsonResponse(400, ['message' => 'Choose a valid event date.']);
                }
            } else {
                $eventDate = null;
            }

            $saved = validateAndStoreUpload('image', 'gallery');
            $otherTable = $category === 'campus' ? 'activities_gallery' : 'campus_gallery';
            $hash = sha256File($saved['path']);
            $duplicate = false;
            foreach (db()->query("SELECT image_path FROM {$otherTable} WHERE active=TRUE") as $row) {
                $filename = (string)$row['image_path'];
                if (!storedFilename($filename)) continue;
                $existing = uploadRoot('gallery') . DIRECTORY_SEPARATOR . $filename;
                if (is_file($existing) && hash_equals($hash, sha256File($existing))) {
                    $duplicate = true;
                    break;
                }
            }
            if ($duplicate) {
                deleteStoredImage('gallery', $saved['filename']);
                $otherSection = $category === 'campus' ? 'Activities and Celebrations' : 'Campus Gallery';
                jsonResponse(409, ['message' => 'This photo is already in ' . $otherSection . '. Choose a different photo.']);
            }
            $table = $category === 'campus' ? 'campus_gallery' : 'activities_gallery';
            try {
                $pdo = db();
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("INSERT INTO {$table}(title,description,image_path,alt_text,event_date,active) VALUES(?,?,?,?,?,TRUE)");
                $stmt->execute([$title, $description ?: null, $saved['filename'], $altText, $eventDate]);
                $id = (int)$pdo->lastInsertId();
                $pdo->commit();
            } catch (Throwable $error) {
                if (db()->inTransaction()) db()->rollBack();
                deleteStoredImage('gallery', $saved['filename']);
                throw $error;
            }
            jsonResponse(201, ['id' => $id, 'message' => 'Photo added']);
        }
    }

    if (preg_match('#^/gallery/(campus|activities)/([0-9]+)$#', $route, $deleteMatch)) {
        requireAdmin();
        if ($method === 'DELETE') {
            $category = $deleteMatch[1];
            $id = (int)$deleteMatch[2];
            $table = $category === 'campus' ? 'campus_gallery' : 'activities_gallery';
            $stmt = db()->prepare("SELECT image_path FROM {$table} WHERE id=?");
            $stmt->execute([$id]);
            $filename = $stmt->fetchColumn();
            if (!$filename) jsonResponse(404, ['message' => 'Photo not found']);
            $delete = db()->prepare("DELETE FROM {$table} WHERE id=?");
            $delete->execute([$id]);
            deleteStoredImage('gallery', (string)$filename);
            jsonResponse(200, ['message' => 'Photo deleted']);
        }
    }

    if (preg_match('#^/management/image/([0-9]+)$#', $route, $managementImageMatch) && $method === 'GET') {
        $stmt = db()->prepare('SELECT image_path FROM management_profiles WHERE id=?');
        $stmt->execute([(int)$managementImageMatch[1]]);
        $filename = $stmt->fetchColumn();
        if (!$filename || !storedFilename((string)$filename)) {
            http_response_code(404);
            exit;
        }
        $path = uploadRoot('management') . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . (str_ends_with($filename, '.png') ? 'image/png' : 'image/jpeg'));
        header('Cache-Control: public, max-age=3600');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    if ($route === '/management') {
        if ($method === 'GET') {
            $stmt = db()->query('SELECT id,name,designation,image_path FROM management_profiles ORDER BY sort_order,id');
            $rows = [];
            foreach ($stmt as $row) {
                $rows[] = [
                    'id' => (int)$row['id'], 'name' => $row['name'],
                    'designation' => $row['designation'],
                    'imagePath' => appBase() . '/api/management/image/' . (int)$row['id'],
                ];
            }
            jsonResponse(200, $rows);
        }
        requireAdmin();
        if ($method === 'POST') {
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
            $designation = mb_substr(trim((string)($_POST['designation'] ?? '')), 0, 160);
            if ($name === '' || $designation === '') {
                jsonResponse(400, ['message' => 'Name and designation are required.']);
            }
            $saved = validateAndStoreUpload('image', 'management');
            try {
                $pdo = db();
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('INSERT INTO management_profiles(name,designation,image_path) VALUES(?,?,?)');
                $stmt->execute([$name, $designation, $saved['filename']]);
                $id = (int)$pdo->lastInsertId();
                $pdo->commit();
            } catch (Throwable $error) {
                if (db()->inTransaction()) db()->rollBack();
                deleteStoredImage('management', $saved['filename']);
                throw $error;
            }
            jsonResponse(201, ['id' => $id, 'message' => 'Management profile added']);
        }
    }

    if (preg_match('#^/management/([0-9]+)$#', $route, $managementDeleteMatch)) {
        requireAdmin();
        if ($method === 'DELETE') {
            $id = (int)$managementDeleteMatch[1];
            $stmt = db()->prepare('SELECT image_path FROM management_profiles WHERE id=?');
            $stmt->execute([$id]);
            $filename = $stmt->fetchColumn();
            if (!$filename) jsonResponse(404, ['message' => 'Profile not found']);
            $delete = db()->prepare('DELETE FROM management_profiles WHERE id=?');
            $delete->execute([$id]);
            deleteStoredImage('management', (string)$filename);
            jsonResponse(200, ['message' => 'Management profile deleted']);
        }
    }

    if ($route === '/contact') {
        if ($method === 'GET') {
            $stmt = db()->query('SELECT setting_key,setting_value FROM contact_settings');
            $settings = [];
            foreach ($stmt as $row) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
            jsonResponse(200, $settings);
        }
        requireAdmin();
        if ($method === 'PUT') {
            $allowed = ['landline','mobile_1','mobile_2','mobile_3','school_email','college_email'];
            $data = inputJson();
            $pdo = db();
            $stmt = $pdo->prepare('INSERT INTO contact_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
            foreach ($allowed as $key) {
                if (array_key_exists($key, $data)) {
                    $stmt->execute([$key, mb_substr(trim((string)$data[$key]), 0, 500)]);
                }
            }
            jsonResponse(200, ['message' => 'Updated']);
        }
    }

    jsonResponse(404, ['message' => 'Endpoint not found']);
} catch (InvalidArgumentException $error) {
    jsonResponse(400, ['message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Adarsha PHP API error: ' . $error->getMessage());
    jsonResponse(500, ['message' => 'The request could not be completed.']);
}
