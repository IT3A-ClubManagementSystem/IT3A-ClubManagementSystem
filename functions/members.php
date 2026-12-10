<?php
// Allowed values (must match the ENUMs in the members table)
function memberRoles(){
    return ['admin', 'officer', 'member'];
}

function memberStatuses(){
    return ['active', 'inactive'];
}

// Only admins may add, edit, delete, or change the status of members
function canManageMembers(){
    return (($_SESSION['user_role'] ?? '') === 'admin');
}

// Is this the member linked to the logged-in user?
function isOwnMember($member_id){
    return (int)$member_id === (int)($_SESSION['member_id'] ?? 0);
}

// Validate form data. Returns an error message, or '' if the data is valid.
function validateMemberData($data){
    if($data['student_id']==='' || $data['first_name']==='' || $data['last_name']==='' || $data['course']===''){
        return 'Student ID, first name, last name, and course are required.';
    }
    if(strlen($data['student_id']) > 50 || strlen($data['first_name']) > 50 || strlen($data['last_name']) > 50 || strlen($data['course']) > 50){
        return 'Student ID, names, and course must be 50 characters or less.';
    }
    if(strlen($data['year_level']) > 20){
        return 'Year level must be 20 characters or less.';
    }
    if(!in_array($data['role'], memberRoles(), true)){
        return 'Invalid role.';
    }
    if(!in_array($data['status'], memberStatuses(), true)){
        return 'Invalid status.';
    }
    return '';
}

// Get all members (newest first) with their login username and attendance count
function getAllMembers($pdo){
    $stmt = $pdo->query("
        SELECT
            m.member_id,
            m.member_student_id,
            m.member_first_name,
            m.member_last_name,
            m.member_course,
            m.member_year_level,
            m.member_role,
            m.member_status,
            u.user_username,
            (SELECT COUNT(*) FROM attendance a WHERE a.member_id = m.member_id) AS attendance_count
        FROM members m
        LEFT JOIN users u
            ON u.member_id = m.member_id
        ORDER BY m.member_id DESC
    ");

    return $stmt->fetchAll();
}

// Member directory for officers (and admins): basic details only, read-only.
// Login account details (username, email) are NOT included on purpose.
function getMemberDirectory($pdo){
    if(!in_array($_SESSION['user_role'] ?? '', ['admin', 'officer'], true)){
        return false;
    }

    $stmt = $pdo->query("
        SELECT
            member_id,
            member_student_id,
            member_first_name,
            member_last_name,
            member_course,
            member_year_level,
            member_role,
            member_status
        FROM members
        ORDER BY member_last_name ASC, member_first_name ASC
    ");

    return $stmt->fetchAll();
}

// Get one member by ID (false if not found)
function getMemberById($pdo,$member_id){
    $stmt = $pdo->prepare("
        SELECT
            member_id,
            member_student_id,
            member_first_name,
            member_last_name,
            member_course,
            member_year_level,
            member_role,
            member_status
        FROM members
        WHERE member_id = :member_id
        LIMIT 1
    ");

    $stmt->execute(['member_id' => $member_id]);

    return $stmt->fetch();
}

// Check if a student ID is already used (optionally ignore one member when editing)
function memberStudentIdExists($pdo,$student_id,$exclude_id=0){
    $stmt = $pdo->prepare("
        SELECT member_id
        FROM members
        WHERE member_student_id = :student_id
            AND member_id <> :exclude_id
        LIMIT 1
    ");

    $stmt->execute([
        'student_id' => $student_id,
        'exclude_id' => $exclude_id
    ]);

    return (bool) $stmt->fetchColumn();
}

// Add a member together with their login account (temporary password).
// Both rows are saved in one transaction: if one fails, neither is saved.
// Returns the new member_id, or false on failure.
function addMember($pdo,$data,$account){
    if(!canManageMembers()){
        return false;
    }

    try{
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            INSERT INTO members(
                member_student_id,
                member_first_name,
                member_last_name,
                member_course,
                member_year_level,
                member_role,
                member_status
            )
            VALUES(
                :student_id,
                :first_name,
                :last_name,
                :course,
                :year_level,
                :role,
                :status
            )
        ");

        $stmt->execute([
            'student_id' => $data['student_id'],
            'first_name' => $data['first_name'],
            'last_name'  => $data['last_name'],
            'course'     => $data['course'],
            'year_level' => $data['year_level'] === '' ? null : $data['year_level'],
            'role'       => $data['role'],
            'status'     => $data['status']
        ]);

        $member_id = $pdo->lastInsertId();

        // Create the login account for the new member (functions/users.php)
        insertUserRow($pdo, $member_id, $account);

        $pdo->commit();

        return $member_id;

    } catch (PDOException $e) {
        if($pdo->inTransaction()){
            $pdo->rollBack();
        }
        error_log("Add Member Error: " . $e->getMessage());
        return false;
    }
}

// Update a member. Returns true, 'self', or false.
// 'self' = an admin tried to remove their own admin role or deactivate themselves.
function updateMember($pdo,$member_id,$data){
    if(!canManageMembers()){
        return false;
    }

    if(isOwnMember($member_id) && ($data['role'] !== 'admin' || $data['status'] !== 'active')){
        return 'self';
    }

    try{
        $stmt = $pdo->prepare("
            UPDATE members
            SET
                member_student_id = :student_id,
                member_first_name = :first_name,
                member_last_name = :last_name,
                member_course = :course,
                member_year_level = :year_level,
                member_role = :role,
                member_status = :status
            WHERE member_id = :member_id
        ");

        return $stmt->execute([
            'student_id' => $data['student_id'],
            'first_name' => $data['first_name'],
            'last_name'  => $data['last_name'],
            'course'     => $data['course'],
            'year_level' => $data['year_level'] === '' ? null : $data['year_level'],
            'role'       => $data['role'],
            'status'     => $data['status'],
            'member_id'  => $member_id
        ]);

    } catch (PDOException $e) {
        error_log("Update Member Error: " . $e->getMessage());
        return false;
    }
}

// Activate or deactivate a member. Returns true, 'self', or false.
function setMemberStatus($pdo,$member_id,$status){
    if(!canManageMembers() || !in_array($status, memberStatuses(), true)){
        return false;
    }

    if(isOwnMember($member_id)){
        return 'self';
    }

    try{
        $stmt = $pdo->prepare("
            UPDATE members
            SET member_status = :status
            WHERE member_id = :member_id
        ");

        return $stmt->execute([
            'status'    => $status,
            'member_id' => $member_id
        ]);

    } catch (PDOException $e) {
        error_log("Member Status Error: " . $e->getMessage());
        return false;
    }
}

// Delete a member and their login account. Returns true, 'self', 'in_use', or false.
// A member with attendance records cannot be deleted (deactivate instead).
// The database also blocks it (ON DELETE RESTRICT).
function deleteMember($pdo,$member_id){
    if(!canManageMembers()){
        return false;
    }

    if(isOwnMember($member_id)){
        return 'self';
    }

    try{
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE member_id = :member_id");
        $stmt->execute(['member_id' => $member_id]);

        if((int)$stmt->fetchColumn() > 0){
            return 'in_use';
        }

        $pdo->beginTransaction();

        // Delete the login account first (users references members)
        $stmt = $pdo->prepare("DELETE FROM users WHERE member_id = :member_id");
        $stmt->execute(['member_id' => $member_id]);

        $stmt = $pdo->prepare("DELETE FROM members WHERE member_id = :member_id");
        $stmt->execute(['member_id' => $member_id]);

        $pdo->commit();

        return true;

    } catch (PDOException $e) {
        if($pdo->inTransaction()){
            $pdo->rollBack();
        }
        error_log("Delete Member Error: " . $e->getMessage());
        return false;
    }
}
?>