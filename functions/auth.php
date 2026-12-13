<?php
function loginUser($pdo,$login,$password){
    // Get the account together with the member's role and status
    $sql = "
        SELECT
            u.user_id,
            u.member_id,
            u.user_email,
            u.user_username,
            u.user_password,
            u.user_status,
            m.member_role,
            m.member_status
        FROM users u
        INNER JOIN members m
            ON u.member_id = m.member_id
        WHERE u.user_email = :login_email
            OR u.user_username = :login_username
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':login_email'    => $login,
        ':login_username' => $login
    ]);

    $user = $stmt->fetch();

    // No account found
    if(!$user){
        return false;
    }

    // Wrong password
    if (!password_verify($password, $user['user_password'])){
        return false;
    }

    // Check the account status (users.user_status)
    if($user['user_status'] !== 'active'){
        return 'account_inactive';
    }

    // Check the membership status (members.member_status)
    if($user['member_status'] !== 'active'){
        return 'member_inactive';
    }

    //Check if user already has an session
    if(hasActiveUserSession($pdo, $user['user_id'])){
        return 'active_session';
    }

    // Create a new session id after login (security)
    session_regenerate_id(true);

    // Start with a fresh CSRF token after login
    unset($_SESSION['csrf_token']);

    //SESSION VARIABLE
    $_SESSION['user_id']=$user['user_id'];
    $_SESSION['member_id']=$user['member_id'];
    $_SESSION['user_email']=$user['user_email'];
    $_SESSION['user_username']=$user['user_username'];
    $_SESSION['user_role']=$user['member_role'];

    // Intialize session in database (user_sessions table)
    $_SESSION['session_id'] = startUserSession($pdo);
    return true;
}

function requireLogin(){
    if(!isset($_SESSION['user_id'])){
        header('Location: '. BASE_URL . '/index.php');
        exit;
    }
}

function requireRole($role){
    requireLogin();

    if($_SESSION['user_role'] !== $role){
        http_response_code(403);
        die('Access Denied');
    }
}

?>