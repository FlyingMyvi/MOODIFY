<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kuala_Lumpur');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

require __DIR__ . '/config.php';

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

$raw = file_get_contents('php://input');
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (stripos($contentType, 'application/json') !== false) {
    $input = json_decode((string) $raw, true);
    if (!is_array($input)) {
        respond(400, ['ok' => false, 'error' => 'Invalid JSON payload.']);
    }
} else {
    $input = $_POST;
}

function text_field(array $input, string $key, int $maxLength): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }

    $value = trim($value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    return mb_substr($value, 0, $maxLength);
}

if (text_field($input, 'website', 200) !== '') {
    respond(422, ['ok' => false, 'error' => 'Unable to submit this form.']);
}

$name = text_field($input, 'name', 80);
$gender = text_field($input, 'gender', 40);
$email = text_field($input, 'email', 120);
$type = text_field($input, 'type', 40);
$message = text_field($input, 'message', 1500);

$allowedGenders = ['Female', 'Male'];
$allowedTypes = ['Suggestion', 'Complaint', 'Enquiry'];

$errors = [];

if (mb_strlen($name) < 2) {
    $errors['name'] = 'Please enter your name (at least 2 characters).';
}

if (!in_array($gender, $allowedGenders, true)) {
    $errors['gender'] = 'Please select a gender.';
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Please enter a valid email address.';
}

if (!in_array($type, $allowedTypes, true)) {
    $errors['type'] = 'Please choose a feedback type.';
}

if (mb_strlen($message) < 10) {
    $errors['message'] = 'Please write at least 10 characters.';
}

if ($errors !== []) {
    respond(422, [
        'ok' => false,
        'error' => 'Please check the highlighted fields and try again.',
        'fields' => $errors,
    ]);
}

$reference = 'MOOD-' . strtoupper(bin2hex(random_bytes(3)));
$submittedAt = date('c');
$submittedAtDb = date('Y-m-d H:i:s');

try {
    $link = db_connect();

    $stmt = mysqli_prepare(
        $link,
        'INSERT INTO feedback (reference, name, gender, email, type, message, submitted_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    mysqli_stmt_bind_param(
        $stmt,
        'sssssss',
        $reference,
        $name,
        $gender,
        $email,
        $type,
        $message,
        $submittedAtDb
    );
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    mysqli_close($link);
} catch (Throwable $error) {
    error_log('MOODIFY feedback database error: ' . $error->getMessage());
    respond(500, [
        'ok' => false,
        'error' => 'Feedback storage is temporarily unavailable. Please try again.',
    ]);
}

respond(200, [
    'ok' => true,
    'reference' => $reference,
    'submittedAt' => $submittedAt,
    'storage' => 'MySQL',
]);
