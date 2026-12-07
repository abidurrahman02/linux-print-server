<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}
if (is_post()) {
    check_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if (!preg_match('/^[A-Za-z0-9._-]{2,32}$/', $username)) {
        flash('error', 'Username must be 2–32 letters, numbers, dots, dashes or underscores.');
    } elseif ($username === 'admin' && !hash_equals($config['admin_password'], $password)) {
        flash('error', 'Wrong administrator password.');
    } else {
        session_regenerate_id(true);
        $_SESSION['user'] = $username;
        $_SESSION['role'] = $username === 'admin' ? 'admin' : 'user';
        redirect('index.php');
    }
    redirect('login.php');
}

$title = 'Sign in';
require __DIR__ . '/includes/header.php';
?>
<div class="login-card card">
  <h1>🖨️ Print Server</h1>
  <p class="muted">Sign in with your username to print. Use <code>admin</code> for printer management.</p>
  <form method="post">
    <?= csrf_field() ?>
    <label>Username <input name="username" autocomplete="username" required autofocus></label>
    <label>Password <span class="muted">(administrator only)</span>
      <input name="password" type="password" autocomplete="current-password"></label>
    <button class="btn btn-primary" type="submit">Sign in</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
