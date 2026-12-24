<?php

/**
 * A stand-in for S3 on PHP's own server, for S3ServerTest. It works out every
 * signature again from what actually arrived, and keeps the files in the folder
 * named by EXORA_FAKE_S3.
 */

declare(strict_types=1);

use Exora\Storage\SignatureV4;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$signer = new SignatureV4('test-key', 'test-secret', 'us-east-1');
$method = (string) $_SERVER['REQUEST_METHOD'];
$url = 'http://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
$body = (string) file_get_contents('php://input');
$time = static fn (string $date): int => (int) strtotime($date);
$allowed = false;

if (isset($_GET['X-Amz-Signature'])) {
    $expected = $signer->presign((string) strtok($url, '?'), (int) $_GET['X-Amz-Expires'], $time((string) $_GET['X-Amz-Date']));
    $allowed = $method === 'GET' && str_ends_with($expected, 'X-Amz-Signature=' . $_GET['X-Amz-Signature']);
} elseif (preg_match('/SignedHeaders=([^,]+),/', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), $match) === 1) {
    $received = array_change_key_case(getallheaders());
    $headers = [];

    foreach (explode(';', $match[1]) as $name) {
        if ($name !== 'host') {
            $headers[$name] = (string) ($received[$name] ?? '');
        }
    }

    $expected = $signer->sign($method, $url, $body, $headers, $time($headers['x-amz-date'] ?? ''));
    $allowed = $expected['Authorization'] === $_SERVER['HTTP_AUTHORIZATION'];
}

if (!$allowed) {
    http_response_code(403);
    echo '<Error><Code>SignatureDoesNotMatch</Code></Error>';

    return;
}

$file = getenv('EXORA_FAKE_S3') . '/' . sha1(rawurldecode((string) parse_url($url, PHP_URL_PATH)));

if ($method === 'PUT') {
    file_put_contents($file, $body);
    file_put_contents($file . '.type', (string) ($_SERVER['CONTENT_TYPE'] ?? ''));
} elseif ($method === 'DELETE') {
    @unlink($file);
    @unlink($file . '.type');
    http_response_code(204);
} elseif (!is_file($file)) {
    http_response_code(404);
} else {
    header('Content-Type: ' . file_get_contents($file . '.type'));
    header('Content-Length: ' . filesize($file));

    if ($method === 'GET') {
        readfile($file);
    }
}
