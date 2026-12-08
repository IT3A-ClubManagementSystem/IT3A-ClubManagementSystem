<?php
// Database functions for the users table (login accounts) and passwords.

// Validate a password. Returns an error message, or '' if it is valid.
function validatePassword($password){
    if(strlen($password) < 8){
        return 'Password must be at least 8 characters.';
    }
    if(strlen($password) > 72){
        return 'Password must be 72 characters or less.';
    }
    return '';
}

// Validate account form data (email, username, password). Returns '' if valid.
function validateAccountData($account){
    if($account['email']==='' || $account['username']==='' || $account['password']===''){
        return 'Email, username, and temporary password are required.';
    }
    if(strlen($account['email']) > 100 || !filter_var($account['email'], FILTER_VALIDATE_EMAIL)){
        return 'Enter a valid email address (100 characters or less).';
    }
    if(!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $account['username'])){
        return 'Username must be 3-50 characters: letters, numbers, dot, underscore, or dash.';
    }
    return validatePassword($account['password']);
}

// Check if an email is already used (optionally ignore one user)
function userEmailExists($pdo,$email,$exclude_user_id=0){
    $stmt = $pdo->prepare("
        SELECT user_id
        FROM users
        WHERE user_email = :email
            AND user_id <> :exclude_id
        LIMIT 1
    ");
    $stmt->execute(['email' => $email, 'exclude_id' => $exclude_user_id]);

    return (bool) $stmt->fetchColumn();
}

// Check if a username is already used (optionally ignore one user)
function userUsernameExists($pdo,$username,$exclude_user_id=0){
    $stmt = $pdo->prepare("
        SELECT user_id
        FROM users
        WHERE user_username = :username
            AND user_id <> :exclude_id
        LIMIT 1
    ");
    $stmt->execute(['username' => $username, 'exclude_id' => $exclude_user_id]);

    return (bool) $stmt->fetchColumn();
}

// Get the login account of a member (false if the member has none)
function getUserByMemberId($pdo,$member_id){
    $stmt = $pdo->prepare("
        SELECT user_id, user_email, user_username
        FROM users
        WHERE member_id = :member_id
        LIMIT 1
    ");
    $stmt->execute(['member_id' => $member_id]);

    return $stmt->fetch();
}

// Insert a user row with a temporary password (the member can change it after logging in).
// Throws PDOException on failure - callers handle it (addMember uses a transaction).
function insertUserRow($pdo,$member_id,$account){
    $stmt = $pdo->prepare("
        INSERT INTO users(
            member_id,
            user_email,
            user_username,
            user_password,
            user_status
        )
        VALUES(
            :member_id,
            :email,
            :username,
            :password,
            'active'
        )
    ");

    $stmt->execute([
        'member_id' => $member_id,
        'email'     => $account['email'],
        'username'  => $account['username'],
        'password'  => password_hash($account['password'], PASSWORD_DEFAULT)
    ]);

    return $pdo->lastInsertId();
}

// Allowed account statuses (must match the ENUM in the users table)
function userStatuses(){
    return ['active', 'inactive', 'locked'];
}

// Get all login accounts with the member's name, role, and status
function getAllUsers($pdo){
    $stmt = $pdo->query("
        SELECT
            u.user_id,
            u.user_username,
            u.user_email,
            u.user_status,
            m.member_first_name,
            m.member_last_name,
            m.member_role,
            m.member_status
        FROM users u
        INNER JOIN members m
            ON u.member_id = m.member_id
        ORDER BY u.user_id DESC
    ");

    return $stmt->fetchAll();
}

// Admin only: set an account to active, inactive, or locked.
// Returns true, 'self' (cannot change your own account), or false.
function setUserStatus($pdo,$user_id,$status){
    if(($_SESSION['user_role'] ?? '') !== 'admin' || !in_array($status, userStatuses(), true)){
        return false;
    }

    if((int)$user_id === (int)($_SESSION['user_id'] ?? 0)){
        return 'self';
    }

    try{
        $stmt = $pdo->prepare("
            UPDATE users
            SET user_status = :status
            WHERE user_id = :user_id
        ");

        return $stmt->execute([
            'status'  => $status,
            'user_id' => $user_id
        ]);

    } catch (PDOException $e) {
        error_log("User Status Error: " . $e->getMessage());
        return false;
    }
}

// Admin only: create a login account for an existing member. Returns user_id or false.
function createUser($pdo,$member_id,$account){
    if(($_SESSION['user_role'] ?? '') !== 'admin'){
        return false;
    }

    try{
        return insertUserRow($pdo, $member_id, $account);
    } catch (PDOException $e) {
        error_log("Create User Error: " . $e->getMessage());
        return false;
    }
}

// Admin only: set a new temporary password for a user.
function resetUserPassword($pdo,$user_id,$new_password){
    if(($_SESSION['user_role'] ?? '') !== 'admin'){
        return false;
    }

    try{
        $stmt = $pdo->prepare("
            UPDATE users
            SET user_password = :password
            WHERE user_id = :user_id
        ");

        return $stmt->execute([
            'password' => password_hash($new_password, PASSWORD_DEFAULT),
            'user_id'  => $user_id
        ]);

    } catch (PDOException $e) {
        error_log("Reset Password Error: " . $e->getMessage());
        return false;
    }
}

// Change the logged-in user's own password.
// Returns an error message, or '' when the password was changed.
function changeOwnPassword($pdo,$current,$new,$confirm){
    if(!isset($_SESSION['user_id'])){
        return 'You must be logged in.';
    }

    if($current==='' || $new==='' || $confirm===''){
        return 'Please fill in all fields.';
    }

    $error = validatePassword($new);
    if($error !== ''){
        return $error;
    }

    if($new !== $confirm){
        return 'The new passwords do not match.';
    }

    try{
        $stmt = $pdo->prepare("SELECT user_password FROM users WHERE user_id = :user_id LIMIT 1");
        $stmt->execute(['user_id' => $_SESSION['user_id']]);
        $hash = $stmt->fetchColumn();

        if(!$hash || !password_verify($current, $hash)){
            return 'Your current password is incorrect.';
        }

        if($new === $current){
            return 'The new password must be different from the current one.';
        }

        $stmt = $pdo->prepare("
            UPDATE users
            SET user_password = :password
            WHERE user_id = :user_id
        ");
        $stmt->execute([
            'password' => password_hash($new, PASSWORD_DEFAULT),
            'user_id'  => $_SESSION['user_id']
        ]);

        return '';

    } catch (PDOException $e) {
        error_log("Change Password Error: " . $e->getMessage());
        return 'Could not change the password.';
    }
}
?>