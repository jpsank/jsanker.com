<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../src/jane/store.php';

// The store's live refresh: the rendered cards and a fingerprint, so the page only swaps them when something changed.
send_security_headers();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    echo json_encode(Jane\render(Jane\Inventory::load()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $t) {
    error_log('Jane store: ' . $t->getMessage());
    http_response_code(503);
    echo '{"error":"unavailable"}';
}
