<?php
// Database functions for the activities table (club activities).

// Get all activities: upcoming/ongoing first (soonest first), completed ones last.
function getAllActivities($pdo){
    $stmt = $pdo->query("
        SELECT
            activity_id,
            activity_name,
            activity_description,
            activity_location,
            activity_date,
            activity_start_time,
            activity_end_time,
            activity_status
        FROM activities
        ORDER BY
            (activity_status = 'completed') ASC,
            activity_date ASC,
            activity_start_time ASC
    ");

    return $stmt->fetchAll();
}
?>