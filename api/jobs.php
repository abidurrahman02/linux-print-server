<?php
/** GET api/jobs.php → JSON list of jobs (admins see all, users see their own). */
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json');
if (!current_user()) {
    http_response_code(401);
    exit(json_encode(['error' => 'Sign in first']));
}
try {
    $jobs = $backend->jobs();
    if (!is_admin()) {
        $jobs = array_values(array_filter($jobs, fn ($j) => $j['user'] === current_user()));
    }
    echo json_encode($jobs, JSON_PRETTY_PRINT);
} catch (PrintError $e) {
    http_response_code(503);
    echo json_encode(['error' => $e->getMessage()]);
}
