<?php
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/rewards.php';

start_session();
// A code scanned from a QR link is kept until the customer has logged in.
if (!empty($_GET['code']) && is_string($_GET['code'])) $_SESSION['scanned'] = substr(normalize_code($_GET['code']), 0, 20);
if (!empty($_SESSION['customer_id'])) redirect('dashboard.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (!rate_limit('login', 10, 600)) {
        flash('Too many login attempts. Wait 10 minutes.', 'error');
        redirect('index.php');
    }
    $c = query('SELECT * FROM customers WHERE phone = ?', [normalize_phone(post_str('phone')) ?? ''])->fetch();
    if ($c && password_verify((string) ($_POST['password'] ?? ''), $c['password_hash']) && $c['status'] === 'active') {
        rate_forget('login');
        session_regenerate_id(true);
        $_SESSION['customer_id'] = (int) $c['id'];
        redirect('dashboard.php');
    }
    flash('Wrong phone number or password, or the account is blocked.', 'error');
    redirect('index.php');
}

layout_header('Log in'); ?>
<h1>Earn rewards with every box</h1>
<p>Find the code inside your box, enter it here and collect points.</p>
<form method="post" class="card"><?= csrf_field() ?>
  <label>Mobile number <input name="phone" inputmode="tel" required></label>
  <label>Password <input type="password" name="password" required></label>
  <button>Log in</button>
</form>
<p>New here? <a href="register.php">Create an account</a></p>
<?php layout_footer();
