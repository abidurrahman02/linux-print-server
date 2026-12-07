<?php
/** @var string $title */
$here = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php if (!empty($autoRefresh)): ?><meta http-equiv="refresh" content="5"><?php endif; ?>
  <title><?= h($title ?? 'Print Server') ?> · Linux Print Server</title>
  <link rel="stylesheet" href="<?= h(url('assets/style.css')) ?>">
</head>
<body>
<?php if (current_user()): ?>
<header class="topbar">
  <div class="brand">🖨️ Linux Print Server</div>
  <nav>
    <a href="<?= h(url('index.php')) ?>" class="<?= $here === 'index.php' ? 'active' : '' ?>">Dashboard</a>
    <a href="<?= h(url('print.php')) ?>" class="<?= $here === 'print.php' ? 'active' : '' ?>">Print</a>
    <a href="<?= h(url('jobs.php')) ?>" class="<?= $here === 'jobs.php' ? 'active' : '' ?>"><?= is_admin() ? 'All jobs' : 'My jobs' ?></a>
  </nav>
  <div class="user">
    <span class="badge <?= is_admin() ? 'badge-admin' : '' ?>"><?= is_admin() ? 'Administrator' : h(current_user()) ?></span>
    <a href="<?= h(url('logout.php')) ?>">Log out</a>
  </div>
</header>
<?php endif; ?>
<main class="container">
  <?php foreach (take_flashes() as [$type, $message]): ?>
    <div class="flash flash-<?= h($type) ?>"><?= h($message) ?></div>
  <?php endforeach; ?>
