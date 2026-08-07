<?php
require __DIR__ . '/config.php';

if (logged_in()) {
    header('Location: ' . (role() === 'admin' ? 'projects.html?admin=1' : 'dashboard.php'));
    exit;
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $err = 'Please enter your email and password.';
    } else {
        $stmt = db()->prepare('SELECT id, name, email, password, role FROM users WHERE email = ? LIMIT 1');
        $stmt->execute(array($email));
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['uid']   = (int)$user['id'];
            $_SESSION['name']  = $user['name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role']  = $user['role'];
            header('Location: ' . ($user['role'] === 'admin' ? 'projects.html?admin=1' : 'dashboard.php'));
            exit;
        }
        $err = 'Invalid email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Login &mdash; DEV Water Technologies</title>
<link rel="stylesheet" href="css/style.css" />
</head>
<body>
<div class="container">
  <div class="auth-wrap">
    <div class="auth-card">
      <h1>Login</h1>
      <p class="hint">Admin: manage photos &nbsp;&bull;&nbsp; Customer: your dashboard</p>
      <?php if ($err): ?>
        <p class="form-success error" style="display:block;"><?php echo htmlspecialchars($err); ?></p>
      <?php endif; ?>
      <form method="post" action="login.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
        <div class="form-group"><label>Email</label><input type="email" name="email" required /></div>
        <div class="form-group"><label>Password</label><input type="password" name="password" required /></div>
        <button type="submit" class="btn btn-primary btn-block">Sign In</button>
      </form>
      <p class="auth-alt">New customer? <a href="register.php">Create an account</a></p>
      <p class="auth-alt"><a href="index.html">&larr; Back to website</a></p>
    </div>
  </div>
</div>
</body>
</html>
