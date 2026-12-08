<?php
require_once __DIR__ . '/../../config/config.php';

if(isset($_SESSION['user_id'])){
    logActivity(
        $pdo,
        $_SESSION['user_id'],
        'logout',
        'User signed out',
        'success'
    );
}
endUserSession($pdo);

$_SESSION =[];
session_destroy();

redirect('index.php');
?>