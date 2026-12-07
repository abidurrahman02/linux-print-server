<?php
/** Handles cancel / enable / disable buttons, then returns to the previous page. */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
if (!is_post()) {
    redirect('index.php');
}
check_csrf();

$action = $_POST['action'] ?? '';
$back = $action === 'cancel' ? 'jobs.php' : 'index.php';

if ($action === 'cancel') {
    $jobId = $_POST['job_id'] ?? '';
    $job = null;
    foreach (safely(fn () => $backend->jobs(), []) as $j) {
        if ($j['job_id'] === $jobId) {
            $job = $j;
        }
    }
    if (!$job) {
        flash('error', 'Job not found.');
    } elseif (!is_admin() && $job['user'] !== $user) {
        flash('error', 'You can only cancel your own jobs.');
    } elseif (safely(fn () => $backend->cancel($jobId) ?? true)) {
        flash('success', "Job $jobId cancelled.");
    }
} elseif (in_array($action, ['enable', 'disable'], true)) {
    $printer = $_POST['printer'] ?? '';
    if (!is_admin()) {
        flash('error', 'Administrator access is required for that action.');
    } elseif (safely(fn () => $backend->setEnabled($printer, $action === 'enable') ?? true)) {
        flash('success', "$printer {$action}d.");
    }
}
redirect($back);
