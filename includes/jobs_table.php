<?php /** @var array $jobs */ ?>
<?php if ($jobs): ?>
<div class="card table-wrap">
<table>
  <thead><tr><th>Job</th><th>Document</th><th>Printer</th><th>User</th><th>Size</th><th>Submitted</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($jobs as $j): ?>
    <tr>
      <td><code><?= h($j['job_id']) ?></code></td>
      <td><?= h($j['title'] ?: '—') ?></td>
      <td><?= h($j['printer']) ?></td>
      <td><?= h($j['user']) ?></td>
      <td><?= kb((int) $j['size']) ?></td>
      <td><?= h($j['submitted']) ?></td>
      <td><span class="pill pill-<?= h($j['status']) ?>"><?= h($j['status']) ?></span></td>
      <td>
        <?php if (in_array($j['status'], ['pending', 'printing'], true) && (is_admin() || $j['user'] === current_user())): ?>
          <form method="post" action="<?= h(url('actions.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="job_id" value="<?= h($j['job_id']) ?>">
            <button class="btn btn-small btn-danger">Cancel</button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php else: ?>
<p class="muted">No jobs to show.</p>
<?php endif; ?>
