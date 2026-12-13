<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/functions/csrf.php';

// Already logged in -> go to the dashboard that matches the role
if(isset($_SESSION['user_id'])){
    $role = $_SESSION['user_role'] ?? '';

    if($role === 'admin' || $role === 'officer' || $role === 'member'){
        redirect('app/' . $role . '/index.php');
    }

    // Unknown or missing role -> end the session (prevents a redirect loop)
    redirect('app/auth/signout.php');
}

$error = '';

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    requireCsrfToken();
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    if($login==='' || $password===''){
        $error = 'Invalid login credentials';
    } else {
        $result = loginUser($pdo,$login,$password);

        if($result===true){

            logActivity(
                $pdo,
                $_SESSION['user_id'],
                'login',
                'User signed in',
                'success'
            );

            // Go to the dashboard that matches the role
            redirect('app/' . $_SESSION['user_role'] . '/index.php');

        } elseif ($result==='account_inactive'){
            $error = 'Your account is not active. Please contact an administrator.';

            logActivity($pdo, null, 'login', 'Blocked login (account not active): ' . substr($login,0,100), 'failed');

        } elseif ($result==='member_inactive'){
            $error = 'Your membership is not active. Please contact an administrator.';

            logActivity($pdo, null, 'login', 'Blocked login (membership not active): ' . substr($login,0,100), 'failed');

        } elseif ($result==='active_session'){
            $error = 'This account is already logged into another device';

            logActivity($pdo, null, 'login', 'Blocked login (account already has an active session): ' . substr($login,0,100), 'failed');

        } else {
            $error = 'Invalid Login Credentials';

            logActivity($pdo, null, 'login', 'Failed login attempt for: ' . substr($login,0,100), 'failed');
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Club Management System - Sign In</title>
</head>
<body>
    <?php if ($error): ?>
        <p><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>
    <h1>Club Management System</h1>
    <h2>User Login</h2>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
        <label> Username or email </label>
        <input type="text"
                name="login"
                required
        >
        <br>
        <label>Password</label>
        <input type="password"
                name="password"
                required
        >
        <br>
        <button type="submit">Sign In</button>
    </form>
</body>
</html>