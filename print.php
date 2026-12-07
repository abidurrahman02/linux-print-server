<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();

if (is_post()) {
    check_csrf();
    $file = $_FILES['document'] ?? null;
    $printer = $_POST['printer'] ?? '';
    $copies = filter_var($_POST['copies'] ?? '1', FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => $config['max_copies']]]);
    $extension = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));

    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        flash('error', 'Please choose a file to print.');
    } elseif (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        || $file['size'] > $config['max_upload_mb'] * 1024 * 1024) {
        flash('error', "File is larger than {$config['max_upload_mb']} MB.");
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        flash('error', 'The upload failed. Please try again.');
    } elseif (!in_array($extension, $config['allowed_types'], true)) {
        flash('error', 'Allowed file types: ' . implode(', ', $config['allowed_types']));
    } elseif ($copies === false) {
        flash('error', "Copies must be a number from 1 to {$config['max_copies']}.");
    } else {
        // Keep only safe characters in the name shown in the queue
        $title = preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($file['name']));
        $jobId = safely(fn () => $backend->submit($printer, $file['tmp_name'], $title, $copies, $user));
        if ($jobId) {
            flash('success', "Job $jobId sent to $printer.");
            redirect('jobs.php');
        }
    }
    redirect('print.php');
}

$printers = safely(fn () => $backend->printers(), []);

$title = 'Print a document';
require __DIR__ . '/includes/header.php';
?>
<h1>Print a document</h1>
<div class="card form-card">
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <label>Printer
      <select name="printer" required>
        <?php foreach ($printers as $p): if ($p['state'] === 'disabled') continue; ?>
          <option value="<?= h($p['name']) ?>" <?= $p['is_default'] ? 'selected' : '' ?>><?= h($p['name']) ?> — <?= h($p['state']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Document <span class="muted">(<?= h(implode(', ', $config['allowed_types'])) ?>; max <?= $config['max_upload_mb'] ?> MB)</span>
      <input type="file" name="document" required>
    </label>
    <label>Copies <input type="number" name="copies" value="1" min="1" max="<?= $config['max_copies'] ?>"></label>
    <button class="btn btn-primary" type="submit">Send to printer</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
