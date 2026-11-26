<?php
session_start();
require_once __DIR__ . '/navigation.php';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uname = trim($_POST['uname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $birthday = trim($_POST['birthday'] ?? '');
    $pwd = $_POST['pwd'] ?? '';
    $pwdConfirm = $_POST['pwd_confirm'] ?? '';
    $usernameQuery = urlencode($uname);
    $emailQuery = urlencode($email);
    $birthdayQuery = urlencode($birthday);

    if ($uname === '' || $email === '' || $birthday === '' || $pwd === '' || $pwdConfirm === '') {
        header("Location: register.php?error=required&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $uname)) {
        header("Location: register.php?error=username&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        header("Location: register.php?error=email&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    $birthdayParts = explode('-', $birthday);
    $validBirthday = count($birthdayParts) === 3
        && strlen($birthdayParts[0]) === 4
        && strlen($birthdayParts[1]) === 2
        && strlen($birthdayParts[2]) === 2
        && checkdate((int) $birthdayParts[1], (int) $birthdayParts[2], (int) $birthdayParts[0])
        && $birthday <= date('Y-m-d');

    if (!$validBirthday) {
        header("Location: register.php?error=birthday&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    if (strlen($pwd) < 8 || !hash_equals($pwd, $pwdConfirm)) {
        header("Location: register.php?error=password&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    require_once __DIR__ . '/db.php';

    if ($conn->connect_error) {
        header("Location: register.php?error=server&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    $check = $conn->prepare('SELECT uid FROM users WHERE username = ? LIMIT 1');

    if (!$check) {
        $conn->close();
        header("Location: register.php?error=server&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    $check->bind_param('s', $uname);
    $check->execute();
    $existingUser = $check->get_result()->fetch_assoc();
    $check->close();

    if ($existingUser) {
        $conn->close();
        header("Location: register.php?error=exists&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    $hashedPassword = password_hash($pwd, PASSWORD_DEFAULT);
    $insert = $conn->prepare('INSERT INTO users (username, password, email, birthday) VALUES (?, ?, ?, ?)');

    if (!$insert) {
        $conn->close();
        header("Location: register.php?error=server&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    $insert->bind_param('ssss', $uname, $hashedPassword, $email, $birthday);
    $created = $insert->execute();
    $insert->close();
    $conn->close();

    if (!$created) {
        header("Location: register.php?error=exists&username=$usernameQuery&email=$emailQuery&birthday=$birthdayQuery");
        exit;
    }

    header('Location: login.php?registered=1');
    exit;
}

$error = $_GET['error'] ?? '';
$username = htmlspecialchars((string) ($_GET['username'] ?? ''), ENT_QUOTES, 'UTF-8');
$email = htmlspecialchars((string) ($_GET['email'] ?? ''), ENT_QUOTES, 'UTF-8');
$birthday = htmlspecialchars((string) ($_GET['birthday'] ?? ''), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Create Account</title>
        <link rel="stylesheet" href="register.css?v=<?= filemtime(__DIR__ . '/register.css') ?>">
        <link rel="stylesheet" href="navigation.css?v=<?= filemtime(__DIR__ . '/navigation.css') ?>">
    </head>
    <body class="auth-page">
        <main class="register-card">
            <h1>Create Account</h1>
            <p class="intro">Register for access to the CALLE Co. dashboard.</p>
            <?php if ($error === 'required'): ?>
                <p class="error" role="alert">Complete all fields.</p>
            <?php elseif ($error === 'username'): ?>
                <p class="error" role="alert">Username must be 3-50 characters and use only letters, numbers, dots, dashes, or underscores.</p>
            <?php elseif ($error === 'email'): ?>
                <p class="error" role="alert">Enter a valid email address.</p>
            <?php elseif ($error === 'birthday'): ?>
                <p class="error" role="alert">Enter a valid birthday that is not in the future.</p>
            <?php elseif ($error === 'password'): ?>
                <p class="error" role="alert">Password must be at least 8 characters and match the confirmation.</p>
            <?php elseif ($error === 'exists'): ?>
                <p class="error" role="alert">That username is already registered.</p>
            <?php elseif ($error === 'server'): ?>
                <p class="error" role="alert">Registration is unavailable. Try again later.</p>
            <?php endif; ?>
            <form action="register.php" method="post">
                <label for="username">Username</label>
                <input id="username" name="uname" type="text" value="<?= $username ?>" autocomplete="username" minlength="3" maxlength="50" required autofocus>
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="<?= $email ?>" autocomplete="email" maxlength="254" required>
                <label for="birthday">Birthday</label>
                <input id="birthday" name="birthday" type="date" value="<?= $birthday ?>" autocomplete="bday" max="<?= date('Y-m-d') ?>" required>
                <label for="password">Password</label>
                <input id="password" name="pwd" type="password" autocomplete="new-password" minlength="8" required>
                <label for="password-confirmation">Confirm Password</label>
                <input id="password-confirmation" name="pwd_confirm" type="password" autocomplete="new-password" minlength="8" required>
                <button type="submit">Create account</button>
            </form>
            <p class="intro2">Already registered? <a href="login.php">Sign in</a>.</p>
        </main>
    </body>
</html>