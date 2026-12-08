<?php

// Start user session
function startUserSession($pdo){

    if(!isset($_SESSION['user_id'])){
        return false;
    }

    $user_id = $_SESSION['user_id'];

    $stmt = $pdo->prepare("
        INSERT INTO user_sessions(
            user_id,
            session_start
        )
        VALUES(
            :user_id,
            NOW()
        )
    ");

    $stmt->execute([
        'user_id' => $user_id
    ]);

    return $pdo->lastInsertId();

}

//End user session
function endUserSession($pdo){

    if(!isset($_SESSION['session_id'])){
        return false;
    }

    $session_id = $_SESSION['session_id'];

    // session_duration is stored in seconds
    $stmt = $pdo->prepare("
        UPDATE user_sessions
        SET
            session_end=NOW(),
            session_duration=TIMESTAMPDIFF(
                SECOND,
                session_start,
                NOW()
            )
        WHERE session_id = :session_id
            AND session_end IS NULL
    ");

    return $stmt->execute([
        'session_id' => $session_id
    ]);
}

// Function Check User for Active Session
function hasActiveUserSession($pdo,$user_id){

    $stmt = $pdo->prepare("
        SELECT session_id
        FROM user_sessions
        WHERE user_id = :user_id
        AND session_end IS NULL
        LIMIT 1
    ");

    $stmt->execute([
        'user_id' => $user_id
    ]);

    return (bool) $stmt->fetchColumn();
}

function getUserSessions($pdo){

    $stmt = $pdo->query("
        SELECT
            s.session_id,
            s.user_id,
            u.user_username,
            s.session_start,
            s.session_end,
            s.session_duration
        FROM user_sessions s
        INNER JOIN users u
            ON s.user_id = u.user_id
        ORDER BY s.session_start DESC
    ");

    return $stmt->fetchAll();
}
?>