<?php
require __DIR__ . '/config.php';
require_customer();

$uid = (int)$_SESSION['uid'];
$sent = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $subject = trim($_POST['subject'] ?? '');
    $body    = trim($_POST['body'] ?? '');
    if ($body === '') {
        $sent = 'Please write a message first.';
    } else {
        $stmt = db()->prepare('INSERT INTO messages (user_id, sender_name, sender_email, subject, body) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute(array($uid, $_SESSION['name'], $_SESSION['email'], $subject, $body));

        $ok = @mail(
            ADMIN_EMAIL,
            'New message from ' . $_SESSION['name'],
            "From: {$_SESSION['name']} <{$_SESSION['email']}>\nSubject: {$subject}\n\n{$body}",
            "From: {$_SESSION['name']} <{$_SESSION['email']}>\r\nReply-To: {$_SESSION['email']}"
        );
        $sent = $ok
            ? 'Message sent. Our team will get back to you.'
            : 'Message saved. (Email notification could not be sent - our team will still see it.)';
    }
}

$user = db()->query("SELECT * FROM users WHERE id = $uid")->fetch();
$msgs = db()->prepare('SELECT subject, body, created_at FROM messages WHERE user_id = ? ORDER BY id DESC LIMIT 20');
$msgs->execute(array($uid));
$msgs = $msgs->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>My Dashboard &mdash; DEV Water Technologies</title>
<link rel="stylesheet" href="css/style.css" />
<style>
.dash-header { display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; padding:18px 0; }
.dash-header h1 { font-size:1.4rem; margin:0; }
.wrap { max-width:860px; margin:0 auto; padding:30px 0 70px; }
.dash-grid { display:grid; grid-template-columns:1fr 1fr; gap:22px; }
.dash-card { background:#fff; border:1px solid var(--gray-light); border-radius:var(--radius); box-shadow:var(--shadow); padding:26px 30px; }
.dash-card h2 { font-size:1.15rem; margin-top:0; }
.dash-meta { color:#5b6b78; font-size:.92rem; }
.msg-item { border:1px solid var(--gray-light); border-radius:10px; padding:14px 18px; margin-bottom:12px; background:var(--light); }
.msg-item h3 { margin:0 0 4px; font-size:.98rem; }
.msg-item .dash-meta { font-size:.82rem; }
.btn-muted { background:#eef2f5; color:var(--primary); }
@media (max-width: 640px) { .dash-grid { grid-template-columns:1fr; } }
</style>
</head>
<body>
<div class="container">
  <div class="dash-header">
    <a href="index.html"><img src="images/logo-cropped.png" alt="DEV Water Technologies" style="height:70px;" /></a>
    <nav>
      <a href="index.html" class="btn btn-muted">Website</a>
      <a href="logout.php" class="btn btn-primary">Logout</a>
    </nav>
  </div>
  <div class="wrap">
    <div class="dash-grid">
      <div class="dash-card">
        <h2>My Account</h2>
        <p class="dash-meta"><strong>Name:</strong> <?php echo htmlspecialchars($user['name']); ?></p>
        <p class="dash-meta"><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
        <p class="dash-meta"><strong>Member since:</strong> <?php echo htmlspecialchars(date('d M Y', strtotime($user['created_at']))); ?></p>
      </div>
      <div class="dash-card">
        <h2>Message Our Team</h2>
        <?php if ($sent): ?>
          <p class="form-success <?php echo strpos($sent, 'Please') === 0 ? 'error' : ''; ?>" style="display:block;"><?php echo $sent; ?></p>
        <?php endif; ?>
        <form method="post" action="dashboard.php">
          <input type="hidden" name="csrf" value="<?php echo htmlspecialchars(csrf_token()); ?>" />
          <div class="form-group"><label>Subject (optional)</label><input type="text" name="subject" /></div>
          <div class="form-group"><label>Message</label><textarea name="body" rows="5" required></textarea></div>
          <button type="submit" class="btn btn-primary">Send Message</button>
        </form>
      </div>
    </div>
    <div class="dash-card" style="margin-top:22px;">
      <h2>My Messages</h2>
      <?php if (!$msgs): ?>
        <p class="dash-meta">You have not sent any messages yet.</p>
      <?php endif; ?>
      <?php foreach ($msgs as $m): ?>
        <div class="msg-item">
          <h3><?php echo htmlspecialchars($m['subject'] !== '' ? $m['subject'] : '(no subject)'); ?></h3>
          <p style="margin:0;"><?php echo nl2br(htmlspecialchars($m['body'])); ?></p>
          <div class="dash-meta"><?php echo htmlspecialchars(date('d M Y, g:ia', strtotime($m['created_at']))); ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
</body>
</html>
