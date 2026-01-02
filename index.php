<?php
session_start();
$loginError = isset($_SESSION['login_error']) ? $_SESSION['login_error'] : null;
unset($_SESSION['login_error']);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | LocalChat</title>
    <link rel="stylesheet" href="assets/style.css">
</head>

<body class="auth-body">
    <div class="auth-shell">
        <p class="eyebrow">LocalChat</p>
        <h1>Masuk ke Dashboard</h1>
        <p>Kelola ticket dan chat realtime dengan tim support.</p>
        <?php if ($loginError): ?>
            <div class="pill danger" style="margin-bottom:10px; display:inline-block;"><?php echo htmlspecialchars($loginError); ?></div>
        <?php endif; ?>

        <form action="auth/login.php" method="post" class="login-form">
            <input name="username" placeholder="Username" required>
            <input type="password" name="password" placeholder="Password" required>
            <button class="btn-primary" type="submit">Login</button>
        </form>
    </div>
</body>

</html>
