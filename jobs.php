<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$jobs = safely(fn () => $backend->jobs(), []);
if (!is_admin()) {
    $jobs = array_values(array_filter($jobs, fn ($j) => $j['user'] === $user));
}
$jobs = array_reverse($jobs);

$title = 'Jobs';
$autoRefresh = true;
require __DIR__ . '/includes/header.php';
?>
<h1><?= is_admin() ? 'All print jobs' : 'My print jobs' ?></h1>
<?php require __DIR__ . '/includes/jobs_table.php'; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
