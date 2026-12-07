<?php
/** GET api/printers.php → JSON list of printers (sign-in required). */
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json');
if (!current_user()) {
    http_response_code(401);
    exit(json_encode(['error' => 'Sign in first']));
}
try {
    echo json_encode($backend->printers(), JSON_PRETTY_PRINT);
} catch (PrintError $e) {
    http_response_code(503);
    echo json_encode(['error' => $e->getMessage()]);
}
