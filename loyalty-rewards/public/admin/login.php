<?php
require __DIR__ . '/../../src/bootstrap.php';
require ROOT . '/src/rewards.php';

start_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (!rate_limit('admin', 5, 600)) {
        flash('Too many attempts. Wait 10 minutes.', 'error');
        redirect('login.php');
    }
    $admin = query('SELECT * FROM admins WHERE username = ?', [post_str('username')])->fetch();
    if ($admin && password_verify((string) ($_POST['password'] ?? ''), $admin['password_hash'])) {
        rate_forget('admin');
        session_regenerate_id(true);
        $_SESSION['admin'] = $admin['username'];
        redirect('index.php');
    }
    flash('Wrong username or password.', 'error');
    redirect('login.php');
}

layout_header('Owner login', '../'); ?>
<h1>Owner login</h1>
<form method="post" class="card"><?= csrf_field() ?>
  <label>Username <input name="username" required></label>
  <label>Password <input type="password" name="password" required></label>
  <button>Log in</button>
</form>
<?php layout_footer();
