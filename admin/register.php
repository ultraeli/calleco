<?php
ini_set('session.use_strict_mode', '1');
$sessionCookie = session_get_cookie_params();
session_set_cookie_params([
    'lifetime' => $sessionCookie['lifetime'],
    'path' => $sessionCookie['path'] ?: '/',
    'domain' => $sessionCookie['domain'],
    'secure' => $sessionCookie['secure'] || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
require_once __DIR__ . '/navigation.php';

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function register_redirect(string $error): void
{
    header('Location: register.php?error=' . rawurlencode($error));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        register_redirect('csrf');
    }

    $uname = is_string($_POST['uname'] ?? null) ? trim($_POST['uname']) : '';
    $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
    $birthday = is_string($_POST['birthday'] ?? null) ? trim($_POST['birthday']) : '';
    $pwd = is_string($_POST['pwd'] ?? null) ? $_POST['pwd'] : '';
    $pwdConfirm = is_string($_POST['pwd_confirm'] ?? null) ? $_POST['pwd_confirm'] : '';

    if ($uname === '' || $email === '' || $birthday === '' || $pwd === '' || $pwdConfirm === '') {
        register_redirect('required');
    }

    if (!preg_match('/^[A-Za-z0-9._-]{3,35}$/', $uname)) {
        register_redirect('username');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        register_redirect('email');
    }

    $birthdayParts = explode('-', $birthday);
    $validBirthday = count($birthdayParts) === 3
        && strlen($birthdayParts[0]) === 4
        && strlen($birthdayParts[1]) === 2
        && strlen($birthdayParts[2]) === 2
        && checkdate((int) $birthdayParts[1], (int) $birthdayParts[2], (int) $birthdayParts[0])
        && $birthday <= date('Y-m-d');

    if (!$validBirthday) {
        register_redirect('birthday');
    }

    if (strlen($pwd) < 12 || strlen($pwd) > 72 || !hash_equals($pwd, $pwdConfirm)) {
        register_redirect('password');
    }

    require_once __DIR__ . '/db.php';

    if ($conn->connect_error) {
        register_redirect('server');
    }

    $check = $conn->prepare(
        'SELECT EXISTS(SELECT 1 FROM users WHERE username = ?) AS username_exists,
                EXISTS(SELECT 1 FROM users WHERE email = ?) AS email_exists'
    );

    if (!$check) {
        $conn->close();
        register_redirect('server');
    }

    $check->bind_param('ss', $uname, $email);
    $check->execute();
    $availability = $check->get_result()->fetch_assoc();
    $check->close();

    if (!empty($availability['username_exists'])) {
        $conn->close();
        register_redirect('exists');
    }

    if (!empty($availability['email_exists'])) {
        $conn->close();
        register_redirect('email_exists');
    }

    $hashedPassword = password_hash($pwd, PASSWORD_DEFAULT);
    $insert = $conn->prepare('INSERT INTO users (username, password, email, birthday) VALUES (?, ?, ?, ?)');

    if (!$insert) {
        $conn->close();
        register_redirect('server');
    }

    $insert->bind_param('ssss', $uname, $hashedPassword, $email, $birthday);
    $created = false;
    $insertError = null;
    try {
        $created = $insert->execute();
    } catch (mysqli_sql_exception $exception) {
        $insertError = $exception;
    }
    $insert->close();

    if (!$created) {
        if ($insertError !== null && $insertError->getCode() === 1062) {
            $raceCheck = $conn->prepare(
                'SELECT EXISTS(SELECT 1 FROM users WHERE username = ?) AS username_exists,
                        EXISTS(SELECT 1 FROM users WHERE email = ?) AS email_exists'
            );
            if (!$raceCheck) {
                error_log('Unable to verify a duplicate registration conflict.');
                $conn->close();
                register_redirect('server');
            }
            $raceCheck->bind_param('ss', $uname, $email);
            $raceCheck->execute();
            $availability = $raceCheck->get_result()->fetch_assoc();
            $raceCheck->close();
            $conn->close();
            register_redirect(!empty($availability['username_exists']) ? 'exists' : 'email_exists');
        }

        if ($insertError !== null) {
            error_log('Registration insert failed: ' . $insertError->getMessage());
        }
        $conn->close();
        register_redirect('server');
    }

    $conn->close();
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    header('Location: login.php?registered=1');
    exit;
}

$error = $_GET['error'] ?? '';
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
            <?php elseif ($error === 'email_exists'): ?>
                <p class="error" role="alert">That email address is already registered. Use another email or sign in.</p>
            <?php elseif ($error === 'birthday'): ?>
                <p class="error" role="alert">Enter a valid birthday that is not in the future.</p>
            <?php elseif ($error === 'password'): ?>
                <p class="error" role="alert">Password must be at least 12 characters, no more than 72 bytes, and match the confirmation.</p>
            <?php elseif ($error === 'exists'): ?>
                <p class="error" role="alert">That username is already registered.</p>
            <?php elseif ($error === 'csrf'): ?>
                <p class="error" role="alert">Your registration session expired. Please try again.</p>
            <?php elseif ($error === 'server'): ?>
                <p class="error" role="alert">Registration is unavailable. Try again later.</p>
            <?php endif; ?>
            <form action="register.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <label for="username">Username</label>
                <input id="username" name="uname" type="text" autocomplete="username" minlength="3" maxlength="35" required autofocus>
                <label for="email">Email</label>
                <input id="email" name="email" type="email" autocomplete="email" maxlength="254" required>
                <label for="birthday">Birthday</label>
                <input id="birthday" name="birthday" type="date" autocomplete="bday" max="<?= date('Y-m-d') ?>" required>
                <label for="password">Password</label>
                <input id="password" name="pwd" type="password" autocomplete="new-password" minlength="12" maxlength="72" required>
                <label for="password-confirmation">Confirm Password</label>
                <input id="password-confirmation" name="pwd_confirm" type="password" autocomplete="new-password" minlength="12" maxlength="72" required>
                <button type="submit">Create account</button>
            </form>
            <p class="intro2">Already registered? <a href="login.php">Sign in</a>.</p>
        </main>
    </body>
</html>