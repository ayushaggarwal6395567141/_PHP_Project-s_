<?php
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/rewards.php';

start_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name = post_str('name');
    $phone = normalize_phone(post_str('phone'));
    $password = (string) ($_POST['password'] ?? '');
    $error = null;
    if (!rate_limit('register', (int) env('REGISTRATIONS_PER_HOUR', '5'), 3600)) $error = 'Too many new accounts from this network. Try later.';
    elseif ($name === '' || mb_strlen($name) > 80) $error = 'Enter your name.';
    elseif ($phone === null) $error = 'Enter a 10-digit mobile number.';
    elseif (strlen($password) < 8 || strlen($password) > 72) $error = 'Password must be 8 to 72 characters.';
    elseif (post_str('consent') !== '1') $error = 'Please agree to the data use.';
    else {
        try {
            query('INSERT INTO customers (name, phone, password_hash) VALUES (?, ?, ?)',
                [$name, $phone, password_hash($password, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['customer_id'] = (int) db()->lastInsertId();
            redirect('dashboard.php');
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;
            $error = 'That number is already registered. Log in instead.';
        }
    }
    flash($error, 'error');
    redirect('register.php');
}

layout_header('Register'); ?>
<h1>Create your account</h1>
<form method="post" class="card"><?= csrf_field() ?>
  <label>Name <input name="name" maxlength="80" required></label>
  <label>Mobile number <input name="phone" inputmode="tel" required></label>
  <label>Password (8+ characters) <input type="password" name="password" minlength="8" maxlength="72" required></label>
  <label class="check"><input type="checkbox" name="consent" value="1" required>
    I agree that my name, number and reward history are stored to run this programme.</label>
  <button>Register</button>
</form>
<?php layout_footer();
