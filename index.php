<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();
$printers = safely(fn () => $backend->printers(), []);
$jobs = safely(fn () => $backend->jobs(), []);
$active = array_values(array_filter($jobs, fn ($j) => in_array($j['status'], ['pending', 'printing'], true)));
$stats = [
    'Printers' => count($printers),
    'Online' => count(array_filter($printers, fn ($p) => $p['state'] !== 'disabled')),
    'Jobs in queue' => count($active),
    'Completed' => count(array_filter($jobs, fn ($j) => $j['status'] === 'completed')),
];
$jobs = array_slice($active, 0, 8);

$title = 'Dashboard';
$autoRefresh = true;
require __DIR__ . '/includes/header.php';
?>
<h1>Dashboard</h1>
<section class="stats">
  <?php foreach ($stats as $label => $number): ?>
    <div class="stat card"><span><?= $number ?></span><?= $label ?></div>
  <?php endforeach; ?>
</section>

<h2>Printers</h2>
<section class="grid">
  <?php foreach ($printers as $p): ?>
    <div class="card printer">
      <div class="printer-head">
        <strong><?= h($p['name']) ?></strong>
        <?php if ($p['is_default']): ?><span class="badge">default</span><?php endif; ?>
      </div>
      <div class="muted"><?= h($p['description'] ?: 'Shared via CUPS / Samba') ?></div>
      <div class="status status-<?= h($p['state']) ?>">● <?= h(ucfirst($p['state'])) ?></div>
      <?php if (is_admin()): ?>
        <form method="post" action="actions.php">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="<?= $p['state'] === 'disabled' ? 'enable' : 'disable' ?>">
          <input type="hidden" name="printer" value="<?= h($p['name']) ?>">
          <button class="btn btn-small"><?= $p['state'] === 'disabled' ? 'Enable' : 'Disable' ?></button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if (!$printers): ?>
    <p class="muted">No printers found. Add one in CUPS at <code>http://localhost:631</code>.</p>
  <?php endif; ?>
</section>

<h2>Active queue</h2>
<?php require __DIR__ . '/includes/jobs_table.php'; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
