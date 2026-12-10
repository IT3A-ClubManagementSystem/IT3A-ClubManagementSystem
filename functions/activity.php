<?php
function logActivity($pdo,$user_id,$action,$description=null,$status='success'){
    try{
        // Get Client IP Address
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';

        // Get user agent (browser)
        $user_agent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',0,255);

        $stmt = $pdo->prepare("
        INSERT INTO activity_logs(
        user_id,
        activity_log_action,
        activity_log_description,
        activity_log_status,
        activity_log_ip_address,
        activity_log_user_agent
        ) VALUES (?,?,?,?,?,?)
        ");

        //EXECUTE THE INSERT
        $success = $stmt->execute([
            $user_id,
            $action,
            $description,
            $status,
            $ip,
            $user_agent
        ]);

        return $success;

    } catch (PDOException $e) {
        error_log("Activity Log Error: " . $e->getMessage());
        return false;
    }
}

function getActivityLogs($pdo,$limit=null){

    $sql = "
        SELECT
            l.activity_log_id,
            l.user_id,
            u.user_username,
            l.activity_log_action,
            l.activity_log_description,
            l.activity_log_status,
            l.activity_log_ip_address,
            l.activity_log_user_agent,
            l.activity_log_create_at
        FROM activity_logs l
        LEFT JOIN users u
            ON l.user_id = u.user_id
        ORDER BY l.activity_log_create_at DESC, l.activity_log_id DESC
    ";

    if($limit !== null){
        $sql .= " LIMIT :limit";
    }

    $stmt = $pdo->prepare($sql);

    if($limit !== null){
        $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    }

    $stmt->execute();

    return $stmt->fetchAll();
}
?>