<?php

ini_set('display_errors', '0');
header('Content-Type: application/json');
header('Cache-Control: no-store');
require __DIR__.'/yesenterprise-app/app/Support/GitReleaseUpdate.php';

try {
    if (($_SERVER['HTTPS'] ?? '') !== 'on' && ($_SERVER['SERVER_PORT'] ?? '') !== '443') {
        throw new RuntimeException('Release operations require HTTPS.');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        echo '{"error":"Authenticated POST required."}';
        exit;
    }
    $body = file_get_contents('php://input', false, null, 0, 1025);
    if ($body === false || strlen($body) > 1024) {
        throw new RuntimeException('Invalid release request.');
    }
    $request = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    if (! is_array($request) || array_keys($request) !== ['action'] || ! is_string($request['action'])) {
        throw new RuntimeException('Invalid release action.');
    }
    $update = new App\Support\GitReleaseUpdate(__DIR__);
    echo json_encode($update->dispatch($request['action'], $_SERVER['HTTP_X_RELEASE_TOKEN'] ?? ''), JSON_THROW_ON_ERROR);
} catch (RuntimeException|JsonException $error) {
    error_log('Git release update blocked: '.$error->getMessage());
    http_response_code(409);
    echo '{"error":"Release blocked; inspect the private PHP log. Maintenance is not automatically removed."}';
}
