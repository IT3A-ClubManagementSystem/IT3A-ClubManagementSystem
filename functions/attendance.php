<?php
// Database functions for the attendance table.
// Admins and officers record attendance. A member can only see their own records.

// Allowed attendance statuses (must match the ENUM in the attendance table)
function attendanceStatuses(){
    return ['present', 'absent', 'late', 'excused'];
}

// Only admins and officers may record or edit attendance
function canManageAttendance(){
    return in_array($_SESSION['user_role'] ?? '', ['admin', 'officer'], true);
}

// Get the attendance sheet of one activity: every active member with their
// record for this activity (status and remarks are null if not recorded yet).
// Inactive members are only listed if they already have a record.
function getActivityAttendanceSheet($pdo,$activity_id){
    $stmt = $pdo->prepare("
        SELECT
            m.member_id,
            m.member_student_id,
            m.member_first_name,
            m.member_last_name,
            m.member_course,
            m.member_status,
            a.attendance_status,
            a.attendance_remarks
        FROM members m
        LEFT JOIN attendance a
            ON a.member_id = m.member_id
            AND a.activity_id = :activity_id
        WHERE m.member_status = 'active'
            OR a.attendance_id IS NOT NULL
        ORDER BY m.member_last_name ASC, m.member_first_name ASC
    ");

    $stmt->execute(['activity_id' => $activity_id]);

    return $stmt->fetchAll();
}

// Save the attendance of one activity (admin or officer only).
// $statuses and $remarks are arrays keyed by member_id (from the form).
// A blank status means "not recorded": it is skipped (an existing record is left unchanged).
// Returns the number of records saved, 'invalid' for bad data, or false on failure.
function saveActivityAttendance($pdo,$activity_id,$statuses,$remarks){
    if(!canManageAttendance() || !is_array($statuses) || !is_array($remarks)){
        return false;
    }

    // Only members on this activity's sheet can be saved
    $allowed = [];
    foreach(getActivityAttendanceSheet($pdo, $activity_id) as $row){
        $allowed[(int)$row['member_id']] = true;
    }

    // Validate everything first, so nothing is saved if something is wrong
    $to_save = [];
    foreach($statuses as $member_id => $status){
        $member_id = (int)$member_id;

        if(!isset($allowed[$member_id])){
            continue;
        }

        $status = trim((string)$status);
        if($status === ''){
            continue;
        }

        $remark = trim((string)($remarks[$member_id] ?? ''));

        if(!in_array($status, attendanceStatuses(), true) || strlen($remark) > 255){
            return 'invalid';
        }

        $to_save[$member_id] = [
            'status' => $status,
            'remark' => $remark === '' ? null : $remark
        ];
    }

    try{
        $pdo->beginTransaction();

        $find = $pdo->prepare("
            SELECT attendance_id
            FROM attendance
            WHERE member_id = :member_id
                AND activity_id = :activity_id
            LIMIT 1
        ");

        $update = $pdo->prepare("
            UPDATE attendance
            SET
                attendance_status = :status,
                attendance_remarks = :remark
            WHERE attendance_id = :attendance_id
        ");

        $insert = $pdo->prepare("
            INSERT INTO attendance(
                member_id,
                activity_id,
                attendance_status,
                attendance_remarks
            )
            VALUES(
                :member_id,
                :activity_id,
                :status,
                :remark
            )
        ");

        foreach($to_save as $member_id => $data){
            $find->execute([
                'member_id'   => $member_id,
                'activity_id' => $activity_id
            ]);
            $attendance_id = $find->fetchColumn();

            if($attendance_id){
                $update->execute([
                    'status'        => $data['status'],
                    'remark'        => $data['remark'],
                    'attendance_id' => $attendance_id
                ]);
            } else {
                $insert->execute([
                    'member_id'   => $member_id,
                    'activity_id' => $activity_id,
                    'status'      => $data['status'],
                    'remark'      => $data['remark']
                ]);
            }
        }

        $pdo->commit();

        return count($to_save);

    } catch (PDOException $e) {
        if($pdo->inTransaction()){
            $pdo->rollBack();
        }
        error_log("Save Attendance Error: " . $e->getMessage());
        return false;
    }
}

// Get ONE member's own attendance records (newest activity first).
// The member_id must come from the logged-in user's session, never from the request.
function getMemberAttendance($pdo,$member_id){
    $stmt = $pdo->prepare("
        SELECT
            act.activity_name,
            act.activity_location,
            act.activity_date,
            act.activity_start_time,
            act.activity_end_time,
            att.attendance_status,
            att.attendance_remarks
        FROM attendance att
        INNER JOIN activities act
            ON att.activity_id = act.activity_id
        WHERE att.member_id = :member_id
        ORDER BY act.activity_date DESC, act.activity_start_time DESC
    ");

    $stmt->execute(['member_id' => $member_id]);

    return $stmt->fetchAll();
}
?>