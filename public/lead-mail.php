<?php
// Nexa Growth Solution website — new quote request notification (Hostinger PHP mail()).
// Called by the quote form AFTER the lead is saved in the database. Same-origin only:
// no CORS headers are sent. Reads only the recipient address from the database; no file writes.

// Recipient: the "Lead notification email" from Admin → Site Settings, read live from the database
// through a token-protected lookup (the address is never visible to visitors). $TO is the fallback
// used only if that lookup fails.
$TO = "info@nexagrowthsolution.com";
$DB_URL = "https://qatnrzckqmkaaayuangy.supabase.co";
$DB_PUBLIC_KEY = "sb_publishable_Me7YNyBGLVTSefytOVfvHw_avlJuJQx";
$MAIL_TOKEN = "3143ca9fea441ac8026ced076e405397b838c33141a49e79";
$SITE_NAME = "Nexa Growth Solution";
$DOMAIN = "nexagrowth.solutions";

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false]);
    exit;
}

// Accept JSON or form-encoded bodies.
$input = $_POST;
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $decoded = json_decode(file_get_contents('php://input', false, null, 0, 65536), true);
    $input = is_array($decoded) ? $decoded : [];
}

$fields = ['name', 'email', 'phone', 'practice_name', 'collections_range', 'message', 'sms_consent', 'source_page', 'website'];
$data = [];
foreach ($fields as $f) {
    $v = $input[$f] ?? '';
    if (is_bool($v)) { $v = $v ? 'yes' : 'no'; }
    $data[$f] = is_scalar($v) ? trim((string) $v) : '';
}

// Honeypot: real visitors never fill "website". Pretend success, send nothing.
if ($data['website'] !== '') {
    echo json_encode(['ok' => true]);
    exit;
}

// Removes CR/LF so values can never inject extra mail headers.
function one_line($value, $max = 200) {
    return substr(str_replace(["\r", "\n", "%0a", "%0d", "%0A", "%0D"], ' ', $value), 0, $max);
}

$name = one_line($data['name'], 120);
$email = one_line($data['email'], 255);

if ($name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}

// Live recipient lookup (3 s timeout); keeps $TO when it fails or returns nothing valid.
function lead_recipient($url, $key, $token, $fallback) {
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'timeout' => 3,
        'ignore_errors' => true,
        'header' => "Content-Type: application/json\r\napikey: {$key}\r\n",
        'content' => json_encode(['p_token' => $token]),
    ]]);
    $res = @file_get_contents(rtrim($url, '/') . '/rest/v1/rpc/lead_notification_email', false, $ctx);
    $email = is_string($res) ? json_decode($res, true) : null;
    return (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : $fallback;
}
$TO = lead_recipient($DB_URL, $DB_PUBLIC_KEY, $MAIL_TOKEN, $TO);

$siteName = one_line($SITE_NAME);
$subject = "New quote request from {$siteName} website — {$name}";
$encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

$lines = [
    "New quote request received on the {$siteName} website.",
    '',
    'Name: ' . $name,
    'Email: ' . $email,
    'Phone: ' . one_line($data['phone'], 40),
    'Practice name: ' . one_line($data['practice_name']),
    'Estimated collections: ' . one_line($data['collections_range']),
    'SMS consent: ' . one_line($data['sms_consent'], 10),
    'Source page: ' . one_line($data['source_page'], 300),
    'Submitted: ' . gmdate('Y-m-d H:i:s') . ' UTC',
    '',
    'Message:',
    substr($data['message'], 0, 4000),
];
$body = implode("\r\n", $lines);

$headers = [
    'From: ' . $siteName . ' Website <no-reply@' . one_line($DOMAIN) . '>',
    'Reply-To: ' . $email,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
];

$sent = mail(one_line($TO, 255), $encodedSubject, $body, implode("\r\n", $headers));

if (!$sent) {
    http_response_code(500);
    echo json_encode(['ok' => false]);
    exit;
}

echo json_encode(['ok' => true]);
