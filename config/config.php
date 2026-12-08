<?php
session_start();
require_once(__DIR__ . '/../functions/redirect.php');
require_once(__DIR__ . '/../functions/auth.php');
require_once(__DIR__ . '/../functions/sessions.php');
require_once(__DIR__ . '/../functions/activity.php');
require_once(__DIR__ . '/../functions/users.php');
require_once(__DIR__ . '/../functions/members.php');
require_once(__DIR__ . '/../functions/activities.php');
require_once(__DIR__ . '/../functions/attendance.php');

define('BASE_URL','http://localhost/ClubManagementSystem');

define('DB_HOST','localhost');
define('DB_NAME','club_management_system_db');
define('DB_USER','root');
define('DB_PASS','');

try{
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );

} catch(PDOException $e){
    die("Connection Failed: " . $e->getMessage());
}
?>