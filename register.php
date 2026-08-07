<?php
require __DIR__ . '/config.php';

if (logged_in()) {
    header('Location: dashboard.php');
    exit;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password2'] ?? '';

    if ($name === '' || $email === '' || $password === '') {
        $err = 'All fields are required.';
    } elseif (strlen($password) < 8) {
        $err = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $err = 'Passwords do not match.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Please enter a valid email address.';
    } else {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute(array($email));
        if ($stmt->fetch()) {
            $err = 'An account with this email already exists. <a href="login.php">Log in</a> instead.';
        } else {
            $stmt = db()->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'customer')");
            $stmt->execute(array($name, $email, password_hash($password, PASSWORD_DEFAULT)));
            session_regenerate_id(true);
            $_SESSION['uid']   = (int)db()->lastInsertId();
            $_SESSION['name']  = $name;
            $_SESSION['email'] = $email;
            $_SESSION['role']  = 'customer';
            header('Location: dashboard.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Customer Registration &mdash; DEV Water Technologies</title>
<link rel="stylesheet" href="css/style.css" />
</head>
<body>
<div class="container">
  <div class="auth-wrap">
    <div class="auth-card">
      <h1>Customer Registration</h1>
      <p class="hint">Create an account to view your dashboard and message our team.</p>
      <?php if ($err): ?>
        <p class="form-success error" style="display:block;"><?php echo $err; ?></p>
      <?php endif; ?>
      <form method="post" action="register.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
        <div class="form-group"><label>Full name</label><input type="text" name="name" required /></div>
        <div class="form-group"><label>Email</label><input type="email" name="email" required /></div>
        <div class="form-group"><label>Password (min 8 characters)</label><input type="password" name="password" required minlength="8" /></div>
        <div class="form-group"><label>Confirm password</label><input type="password" name="password2" required minlength="8" /></div>
        <button type="submit" class="btn btn-primary btn-block">Create Account</button>
      </form>
      <p class="auth-alt">Already have an account? <a href="login.php">Log in</a></p>
      <p class="auth-alt"><a href="index.html">&larr; Back to website</a></p>
    </div>
  </div>
</div>
</body>
</html>
