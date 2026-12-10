<?php
// Database functions for the activities table (club activities).

// Allowed activity statuses (must match the ENUM in the activities table)
function activityStatuses(){
    return ['upcoming', 'ongoing', 'completed'];
}

// Only admins and officers may add and edit activities (only admins may delete them)
function canManageActivities(){
    return in_array($_SESSION['user_role'] ?? '', ['admin', 'officer'], true);
}

// Convert a time like "09:30" or "09:30:00" to "09:30:00". Returns false if invalid.
function normalizeTime($time){
    if(preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', $time, $m)){
        return $m[1] . ':' . $m[2] . ':' . ($m[4] ?? '00');
    }
    return false;
}

// Validate activity form data. Returns an error message, or '' if the data is valid.
function validateActivityData($data){
    if($data['name']==='' || $data['location']==='' || $data['date']==='' || $data['start_time']==='' || $data['end_time']===''){
        return 'Name, location, date, start time, and end time are required.';
    }
    if(strlen($data['name']) > 100 || strlen($data['location']) > 100){
        return 'Name and location must be 100 characters or less.';
    }
    if(strlen($data['description']) > 1000){
        return 'Description must be 1000 characters or less.';
    }

    $date = DateTime::createFromFormat('Y-m-d', $data['date']);
    if(!$date || $date->format('Y-m-d') !== $data['date']){
        return 'Enter a valid date.';
    }

    $start = normalizeTime($data['start_time']);
    $end = normalizeTime($data['end_time']);
    if($start === false || $end === false){
        return 'Enter valid start and end times.';
    }
    if($end <= $start){
        return 'The end time must be after the start time.';
    }

    if(!in_array($data['status'], activityStatuses(), true)){
        return 'Invalid status.';
    }

    return '';
}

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
            activity_status,
            (SELECT COUNT(*) FROM attendance a WHERE a.activity_id = activities.activity_id) AS attendance_count
        FROM activities
        ORDER BY
            (activity_status = 'completed') ASC,
            activity_date ASC,
            activity_start_time ASC
    ");

    return $stmt->fetchAll();
}

// Add an activity (admin or officer only). Returns the new activity_id, or false on failure.
function addActivity($pdo,$data){
    if(!canManageActivities()){
        return false;
    }

    try{
        $stmt = $pdo->prepare("
            INSERT INTO activities(
                activity_name,
                activity_description,
                activity_location,
                activity_date,
                activity_start_time,
                activity_end_time,
                activity_status
            )
            VALUES(
                :name,
                :description,
                :location,
                :date,
                :start_time,
                :end_time,
                :status
            )
        ");

        $stmt->execute([
            'name'        => $data['name'],
            'description' => $data['description'] === '' ? null : $data['description'],
            'location'    => $data['location'],
            'date'        => $data['date'],
            'start_time'  => normalizeTime($data['start_time']),
            'end_time'    => normalizeTime($data['end_time']),
            'status'      => $data['status']
        ]);

        return $pdo->lastInsertId();

    } catch (PDOException $e) {
        error_log("Add Activity Error: " . $e->getMessage());
        return false;
    }
}

// Get one activity by ID (false if not found)
function getActivityById($pdo,$activity_id){
    $stmt = $pdo->prepare("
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
        WHERE activity_id = :activity_id
        LIMIT 1
    ");

    $stmt->execute(['activity_id' => $activity_id]);

    return $stmt->fetch();
}

// Update an activity (admin or officer only). Returns true or false.
function updateActivity($pdo,$activity_id,$data){
    if(!canManageActivities()){
        return false;
    }

    if(!getActivityById($pdo, $activity_id)){
        return false;
    }

    try{
        $stmt = $pdo->prepare("
            UPDATE activities
            SET
                activity_name = :name,
                activity_description = :description,
                activity_location = :location,
                activity_date = :date,
                activity_start_time = :start_time,
                activity_end_time = :end_time,
                activity_status = :status
            WHERE activity_id = :activity_id
        ");

        return $stmt->execute([
            'name'        => $data['name'],
            'description' => $data['description'] === '' ? null : $data['description'],
            'location'    => $data['location'],
            'date'        => $data['date'],
            'start_time'  => normalizeTime($data['start_time']),
            'end_time'    => normalizeTime($data['end_time']),
            'status'      => $data['status'],
            'activity_id' => $activity_id
        ]);

    } catch (PDOException $e) {
        error_log("Update Activity Error: " . $e->getMessage());
        return false;
    }
}

// Delete an activity (ADMIN ONLY). Returns true, 'in_use', or false.
// An activity with attendance records cannot be deleted
// (the database also blocks it: ON DELETE RESTRICT).
function deleteActivity($pdo,$activity_id){
    if(($_SESSION['user_role'] ?? '') !== 'admin'){
        return false;
    }

    try{
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE activity_id = :activity_id");
        $stmt->execute(['activity_id' => $activity_id]);

        if((int)$stmt->fetchColumn() > 0){
            return 'in_use';
        }

        $stmt = $pdo->prepare("DELETE FROM activities WHERE activity_id = :activity_id");

        return $stmt->execute(['activity_id' => $activity_id]);

    } catch (PDOException $e) {
        error_log("Delete Activity Error: " . $e->getMessage());
        return false;
    }
}
?>