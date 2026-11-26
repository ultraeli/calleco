<?php
session_start();
require_once __DIR__ . '/navigation.php';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uname = trim($_POST['uname'] ?? '');
    $pwd = $_POST['pwd'] ?? '';

    if ($uname === '' || $pwd === '') {
        header('Location: login.php?error=required');
        exit;
    }

    require_once __DIR__ . '/db.php';

    if ($conn->connect_error) {
        header('Location: login.php?error=server');
        exit;
    }

    $stmt = $conn->prepare('SELECT uid, username, password FROM users WHERE username = ? LIMIT 1');

    if (!$stmt) {
        $conn->close();
        header('Location: login.php?error=server');
        exit;
    }

    $stmt->bind_param('s', $uname);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    $conn->close();

    if (!$row) {
        header('Location: login.php?error=invalid');
        exit;
    }

    $storedPassword = (string) $row['password'];
    $passwordMatches = password_verify($pwd, $storedPassword)
        || hash_equals($storedPassword, $pwd);

    if (!$passwordMatches) {
        header('Location: login.php?error=invalid');
        exit;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $row['uid'];
    $_SESSION['username'] = $row['username'];

    header('Location: dashboard.php');
    exit;
}

$error = $_GET['error'] ?? '';
$registered = isset($_GET['registered']);
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Staff Sign In | CALLE Co.</title>
        <link rel="stylesheet" href="login.css?v=<?= filemtime(__DIR__ . '/login.css') ?>">
        <link rel="stylesheet" href="navigation.css?v=<?= filemtime(__DIR__ . '/navigation.css') ?>">
    </head>
    <body class="auth-page">
        <main class="login-card">
            <h1>Login to CALLE Co.</h1>
            <p class="intro">Sign in to continue to the dashboard.</p>
            <?php if ($error === 'invalid'): ?>
                <p class="error" role="alert">Incorrect username or password.</p>
            <?php elseif ($error === 'required'): ?>
                <p class="error" role="alert">Enter your username and password.</p>
            <?php elseif ($error === 'server'): ?>
                <p class="error" role="alert">The login service is unavailable. Try again later.</p>
            <?php endif; ?>
            <?php if ($registered): ?>
                <p role="status">Account created. You can now sign in.</p>
            <?php endif; ?>
            <form action="login.php" method="post">
                <label for="username">Username</label>
                <input id="username" name="uname" type="text" autocomplete="username" required autofocus>
                <label for="password">Password</label>
                <input id="password" name="pwd" type="password" autocomplete="current-password" required>
                <button type="submit">Sign in</button>
            </form>
            <p class="intro2">Don't have an account? <a href="register.php">Create one.</a></p>
            <p class="intro3"><a href="../index.php">Go back to Home</a></p>
        </main>
    </body>
</html>
