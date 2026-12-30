<?php
// Start the session to manage the user's login status.
session_start();
require __DIR__ . '/lib.php';
$db = appDb();
// Set the page mode and prepare a variable for validation messages.
$mode = $_GET['m'] ?? 'login';
$error = '';

// End the current session when the user selects Logout.
if (isset($_GET['logout'])) { session_destroy(); header('Location: index.php'); exit; }

// Process the submitted sign-up or sign-in form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $pw = $_POST['password'] ?? '';
    // Validate the submitted details when creating a new account.
    if (($_POST['do'] ?? '') === 'signup') {
        $mode = 'signup';
        $name = trim($_POST['name'] ?? '');
        if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Please enter your name and a valid email';
        elseif (mb_strlen($name) > 50) $error = 'Name must be at most 50 characters';
        elseif (strlen($pw) < 6) $error = 'Password must be at least 6 characters';
        elseif ($pw !== ($_POST['confirm'] ?? '')) $error = 'Passwords do not match';
        else {
            
try {
    $db->prepare('INSERT INTO user_account (name, email, password) VALUES (?, ?, ?)')
       ->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);

    header('Location: index.php?registered=1');
    exit;

} catch (PDOException $e) {
    $error = 'This email is already registered';
}
        }

    } else {
        // Check the email and password when the user signs in.
        $st = $db->prepare('SELECT * FROM user_account WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if ($u && password_verify($pw, $u['password'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = $u['user_id'];
            $_SESSION['name'] = $u['name'];
            header('Location: index.php'); exit;
        }
        $error = 'Wrong email or password';
    }
}
$in = !empty($_SESSION['uid']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width,initial-scale=1">
      <title>IoT-Driven Precision Weight Sensing System</title>
      <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700&family=Barlow:wght@400;500;600&display=swap" rel="stylesheet">
      <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>

<body>
<div class="phone">
<?php if (!$in): ?>
  <form class="center" method="post">
    <h1>IoT-Driven<br>Precision Weight<br>Sensing System</h1>
    <div class="hero"><img src="side.png" alt="" onerror="this.replaceWith(document.createTextNode(''))"></div>
    <?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    
<?php if ($mode === 'signup'): ?>
  <input type="hidden" name="do" value="signup">
  <input name="name" placeholder="Full Name" required>
  <input type="email" name="email" placeholder="Email" required>
  <input type="password" name="password" placeholder="Password" required>
  <input type="password" name="confirm" placeholder="Confirm Password" required>

  <button class="btn">Sign Up</button>
  <div style="font-size:13px">
    Already have an account?
    <a class="link" href="index.php" style="text-decoration:underline">Sign In</a>
  </div>

<?php else: ?>
  <input type="email" name="email" placeholder="Email" required>
  <input type="password" name="password" placeholder="Password" required>

  <button class="btn">Sign In</button>
  <div style="font-size:13px">
    Don't have an account?
    <a class="link" href="?m=signup" style="text-decoration:underline">Sign Up</a>
  </div>

<?php endif; ?>

  </form>
<?php else: ?>
  <div class="top">
    <button class="icon" onclick="toggleMenu()">☰</button>
    <span class="grow" id="title">Stock Dashboard</span>
    <button class="icon" onclick="show('alerts')">🔔<span class="count" id="count" style="display:none">0</span></button>
    <span class="uname"><?= htmlspecialchars($_SESSION['name']) ?></span>
    <a class="logout" href="?logout=1">Logout</a>
    <div id="menu">
      <a onclick="show('dash')">Dashboard</a>
      <a onclick="openGraph(sel)">Graph Analysis</a>
      <a onclick="show('alerts')">Alerts</a>
      <a onclick="show('settings')">Threshold Settings</a>
      <a href="api.php?action=csv">Stock History report (CSV)</a>
    </div>
  </div>

  <div class="view on" id="v-dash">
    <div class="tab"><span>Stock levels</span></div>
    <div>
      <div id="cards"><div class="empty">Loading...</div></div>
      
    </div>
  </div>

  <div class="view" id="v-graph">
    <div class="tab"><span>Stock History</span></div>
    <div class="range">
      <button data-h="1" onclick="setRange(1)">1 hour</button>
      <button data-h="24" onclick="setRange(24)" class="on">24 hours</button>
      <button data-h="168" onclick="setRange(168)">7 days</button>
    </div>
    <div id="graphs"></div>
  </div>

  <div class="view" id="v-alerts">
    <div class="tab"><span>Alerts</span></div>
    <div id="alerts"></div>
  </div>

  <div class="view" id="v-settings">
    <div class="tab"><span>Settings</span></div>
    <div id="settings"></div>
  </div>

<script src="app.js?v=<?= filemtime(__DIR__ . '/app.js') ?>"></script>
<?php endif; ?>
</div>
</body>
</html>
