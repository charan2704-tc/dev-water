<?php
// DEV Water Technologies - One-time installation wizard.
// Creates the database tables, the admin account, and generates config.php.
// DELETE install.php after it succeeds.
if (file_exists(__DIR__ . '/config.php')) {
    http_response_code(403);
    echo '<html><body style="font-family:sans-serif;padding:40px;">Already installed. For safety, delete the file <code>install.php</code> from your site.</body></html>';
    exit;
}

$err = '';
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $host   = trim($_POST['db_host'] ?? 'localhost');
    $name   = trim($_POST['db_name'] ?? '');
    $user   = trim($_POST['db_user'] ?? '');
    $pass   = $_POST['db_pass'] ?? '';
    $aName  = trim($_POST['admin_name'] ?? '');
    $aEmail = trim($_POST['admin_email'] ?? '');
    $aPass  = $_POST['admin_pass'] ?? '';
    $aPass2 = $_POST['admin_pass2'] ?? '';

    if ($name === '' || $user === '' || $aName === '' || $aEmail === '' || $aPass === '') {
        $err = 'All fields are required.';
    } elseif (strlen($aPass) < 8) {
        $err = 'Admin password must be at least 8 characters.';
    } elseif ($aPass !== $aPass2) {
        $err = 'Admin passwords do not match.';
    } elseif (!filter_var($aEmail, FILTER_VALIDATE_EMAIL)) {
        $err = 'Admin email is not valid.';
    } else {
        try {
            $pdo = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ));
            $pdo->exec("CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                email VARCHAR(190) NOT NULL,
                password VARCHAR(255) NOT NULL,
                role ENUM('admin','customer') NOT NULL DEFAULT 'customer',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NULL,
                sender_name VARCHAR(100) NOT NULL,
                sender_email VARCHAR(190) NOT NULL,
                subject VARCHAR(200) NOT NULL DEFAULT '',
                body TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'admin')");
            $stmt->execute(array($aName, $aEmail, password_hash($aPass, PASSWORD_DEFAULT)));

            $esc = function ($s) { return str_replace(array('\\', "'"), array('\\\\', "\\'"), $s); };
            $sample = file_get_contents(__DIR__ . '/config.sample.php');
            if ($sample === false) {
                throw new RuntimeException('config.sample.php is missing from the site folder.');
            }
            $cfg = str_replace(
                array('%%DB_HOST%%', '%%DB_NAME%%', '%%DB_USER%%', '%%DB_PASS%%', '%%ADMIN_EMAIL%%'),
                array($esc($host), $esc($name), $esc($user), $esc($pass), $esc($aEmail)),
                $sample
            );
            file_put_contents(__DIR__ . '/config.php', $cfg);
            @unlink(__DIR__ . '/config.sample.php');
            $done = true;
        } catch (Exception $e) {
            $err = 'Setup error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Install &mdash; DEV Water Technologies</title>
<link rel="stylesheet" href="css/style.css" />
<style>
body { padding: 40px 0; }
.hint { font-size: 0.9rem; color: #5b6b78; }
.step { color: var(--accent-deep); font-weight: 700; }
</style>
</head>
<body>
<div class="container">
  <div class="auth-wrap">
    <div class="auth-card">
      <?php if ($done): ?>
        <h1>Installation Complete</h1>
        <p>Your database and admin account are ready.</p>
        <ol>
          <li><strong>Delete <code>install.php</code></strong> from your server now.</li>
          <li>Go to <a href="login.php">login.php</a> and sign in with your admin email and password.</li>
          <li>Open <code>projects.html?admin=1</code> to upload photos.</li>
        </ol>
        <p class="hint">Customers can sign up at <a href="register.php">register.php</a>.</p>
      <?php elseif ($err): ?>
        <h1>Setup Failed</h1>
        <p class="form-success error" style="display:block;"><?php echo htmlspecialchars($err); ?></p>
        <p class="hint"><a href="install.php">Try again</a></p>
      <?php else: ?>
        <h1>Site Setup</h1>
        <p class="hint">Enter your MySQL database details (create a database in your hosting control panel, e.g. cPanel &rarr; MySQL Databases) and choose an admin login.</p>
        <?php if (!extension_loaded('pdo_mysql')): ?>
          <p class="form-success error" style="display:block;">PHP <strong>pdo_mysql</strong> extension is not enabled on this server. Enable it in your hosting PHP settings.</p>
        <?php endif; ?>
        <form method="post" action="install.php" autocomplete="off">
          <div class="form-group">
            <label>Database host <span class="hint">(usually <code>localhost</code> on shared hosting)</span></label>
            <input type="text" name="db_host" value="localhost" required />
          </div>
          <div class="form-group"><label>Database name</label><input type="text" name="db_name" required /></div>
          <div class="form-group"><label>Database username</label><input type="text" name="db_user" required /></div>
          <div class="form-group"><label>Database password</label><input type="password" name="db_pass" required /></div>
          <hr />
          <div class="form-group"><label>Admin full name</label><input type="text" name="admin_name" required /></div>
          <div class="form-group"><label>Admin email</label><input type="email" name="admin_email" required /></div>
          <div class="form-group"><label>Admin password (min 8 characters)</label><input type="password" name="admin_pass" required minlength="8" /></div>
          <div class="form-group"><label>Confirm admin password</label><input type="password" name="admin_pass2" required minlength="8" /></div>
          <button type="submit" class="btn btn-primary btn-block">Install Site</button>
        </form>
        <p class="auth-alt hint">Not sure where to find these? On Hostinger: hPanel &rarr; Databases &rarr; MySQL Databases. On cPanel: MySQL Databases.</p>
      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
