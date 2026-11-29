<?php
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

function text_field(array $input, string $key, int $maxLength): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }

    $value = trim($value);
    $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';
    return mb_substr(trim($value), 0, $maxLength);
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if ($method === 'GET') {
    $track = filter_input(INPUT_GET, 'track', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 19],
    ]);

    if ($track === false || $track === null) {
        respond(422, ['ok' => false, 'error' => 'A valid track number is required.']);
    }

    try {
        $link = db_connect();
        $stmt = mysqli_prepare(
            $link,
            'SELECT comment_ref, user_name, body, created_at
             FROM comments
             WHERE track = ?
             ORDER BY created_at DESC, id DESC
             LIMIT 100'
        );
        mysqli_stmt_bind_param($stmt, 'i', $track);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $comments = [];

        while ($row = mysqli_fetch_assoc($result)) {
            $comments[] = [
                'id' => $row['comment_ref'],
                'user' => $row['user_name'],
                'text' => $row['body'],
                'at' => date('c', strtotime($row['created_at'])),
            ];
        }

        mysqli_free_result($result);
        mysqli_stmt_close($stmt);
        mysqli_close($link);
    } catch (Throwable $error) {
        error_log('MOODIFY comments database error: ' . $error->getMessage());
        respond(500, ['ok' => false, 'error' => 'Could not load comments.']);
    }

    respond(200, [
        'ok' => true,
        'track' => $track,
        'comments' => $comments,
        'storage' => 'MySQL',
    ]);
}

if ($method !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

$raw = file_get_contents('php://input');
if (strlen((string) $raw) > 4000) {
    respond(413, ['ok' => false, 'error' => 'Comment is too large.']);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (stripos($contentType, 'application/json') !== false) {
    $input = json_decode((string) $raw, true);
    if (!is_array($input)) {
        respond(400, ['ok' => false, 'error' => 'Invalid JSON payload.']);
    }
} else {
    $input = $_POST;
}

if (text_field($input, 'website', 200) !== '') {
    respond(422, ['ok' => false, 'error' => 'Unable to post this comment.']);
}

$trackRaw = $input['track'] ?? null;
$name = text_field($input, 'name', 24);
$text = text_field($input, 'text', 280);

$errors = [];

if (!is_numeric($trackRaw) || (int) $trackRaw < 0 || (int) $trackRaw > 19) {
    $errors['track'] = 'Unknown track.';
}

if ($name === '') {
    $errors['name'] = 'Please enter a username.';
}

if (mb_strlen($text) < 2) {
    $errors['text'] = 'Please write at least 2 characters.';
}

if ($errors !== []) {
    respond(422, [
        'ok' => false,
        'error' => 'Please check the highlighted fields and try again.',
        'fields' => $errors,
    ]);
}

$track = (int) $trackRaw;
$id = 'CMT-' . strtoupper(bin2hex(random_bytes(4)));
$createdAt = date('Y-m-d H:i:s');

try {
    $link = db_connect();
    $stmt = mysqli_prepare(
        $link,
        'INSERT INTO comments (comment_ref, track, user_name, body, created_at)
         VALUES (?, ?, ?, ?, ?)'
    );
    mysqli_stmt_bind_param($stmt, 'sisss', $id, $track, $name, $text, $createdAt);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    mysqli_close($link);
} catch (Throwable $error) {
    error_log('MOODIFY comments database error: ' . $error->getMessage());
    respond(500, ['ok' => false, 'error' => 'Comment storage is temporarily unavailable.']);
}

respond(200, [
    'ok' => true,
    'comment' => [
        'id' => $id,
        'user' => $name,
        'text' => $text,
        'at' => date('c', strtotime($createdAt)),
    ],
    'storage' => 'MySQL',
]);
