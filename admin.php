<?php
require __DIR__ . '/config.php';
require_admin();

$msgs = db()->query("SELECT m.id, m.sender_name, m.sender_email, m.subject, m.body, m.created_at, u.email AS user_email
                     FROM messages m LEFT JOIN users u ON u.id = m.user_id
                     ORDER BY m.id DESC LIMIT 50")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Admin &mdash; DEV Water Technologies</title>
<link rel="stylesheet" href="css/style.css" />
<style>
.dash-header { display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; padding:18px 0; }
.dash-header h1 { font-size:1.4rem; margin:0; }
.wrap { max-width:860px; margin:0 auto; padding:30px 0 70px; }
.dash-card { background:#fff; border:1px solid var(--gray-light); border-radius:var(--radius); box-shadow:var(--shadow); padding:26px 30px; margin-bottom:22px; }
.msg-item { border:1px solid var(--gray-light); border-radius:10px; padding:14px 18px; margin-bottom:12px; background:var(--light); }
.msg-item h3 { margin:0 0 4px; font-size:.98rem; }
.dash-meta { color:#5b6b78; font-size:.85rem; }
.actions { display:flex; gap:10px; flex-wrap:wrap; }
.btn-muted { background:#eef2f5; color:var(--primary); }
</style>
</head>
<body>
<div class="container">
  <div class="dash-header">
    <a href="index.html"><img src="images/logo-cropped.png" alt="DEV Water Technologies" style="height:70px;" /></a>
    <nav class="actions">
      <a href="projects.html?admin=1" class="btn btn-primary">Manage Photos</a>
      <a href="index.html" class="btn btn-muted">Website</a>
      <a href="logout.php" class="btn btn-muted">Logout</a>
    </nav>
  </div>
  <div class="wrap">
    <div class="dash-card">
      <h2>Welcome, <?php echo htmlspecialchars($_SESSION['name']); ?></h2>
      <p class="dash-meta">You are logged in as <strong>admin</strong> (<?php echo htmlspecialchars($_SESSION['email']); ?>).</p>
      <p>To add or remove project photos, open the <a href="projects.html?admin=1">project gallery admin</a>.</p>
    </div>
    <div class="dash-card">
      <h2>Customer Messages (<?php echo count($msgs); ?>)</h2>
      <?php if (!$msgs): ?>
        <p class="dash-meta">No customer messages yet.</p>
      <?php endif; ?>
      <?php foreach ($msgs as $m): ?>
        <div class="msg-item">
          <h3><?php echo htmlspecialchars($m['subject'] !== '' ? $m['subject'] : '(no subject)'); ?></h3>
          <p style="margin:0;"><?php echo nl2br(htmlspecialchars($m['body'])); ?></p>
          <div class="dash-meta">From: <?php echo htmlspecialchars($m['sender_name']); ?> &lt;<?php echo htmlspecialchars($m['sender_email']); ?>&gt; &mdash; <?php echo htmlspecialchars(date('d M Y, g:ia', strtotime($m['created_at']))); ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
</body>
</html>
