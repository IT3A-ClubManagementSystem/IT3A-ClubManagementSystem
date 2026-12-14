<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../functions/csrf.php';
require_once __DIR__ . '/../../functions/csv.php';
requireRole('admin');

// CSRF protection: every POST request must carry a valid token
requireCsrfToken();

// Sections this role can open (section key => link label)
$sections = [
    'activities' => 'Activities',
    'members'    => 'Members',
    'attendance' => 'Attendance',
    'logs'       => 'Activity Logs',
    'password'   => 'Change Password'
];

// Current section (default: activities, the page admins see after login).
// Unknown values fall back to activities.
$section = $_GET['section'] ?? 'activities';
if(!array_key_exists($section, $sections)){
    $section = 'activities';
}

$error = '';
$msg = '';

// ---------- CSV exports (?export=csv): runs before any HTML is sent ----------
if(($_GET['export'] ?? '') === 'csv' && $_SERVER['REQUEST_METHOD'] === 'GET'){
    if($section === 'members'){
        $rows = [];
        foreach(getAllMembers($pdo) as $m){
            $rows[] = [$m['member_id'], $m['member_student_id'], $m['member_first_name'], $m['member_last_name'], $m['member_course'], $m['member_year_level'], $m['member_role'], $m['member_status'], $m['user_username']];
        }
        logActivity($pdo, $_SESSION['user_id'], 'export_csv', 'Exported members', 'success');
        exportCsv('members', ['ID', 'Student ID', 'First Name', 'Last Name', 'Course', 'Year Level', 'Role', 'Status', 'Username'], $rows);
    }

    if($section === 'activities'){
        $rows = [];
        foreach(getAllActivities($pdo) as $a){
            $rows[] = [$a['activity_name'], $a['activity_description'], $a['activity_location'], $a['activity_date'], $a['activity_start_time'], $a['activity_end_time'], $a['activity_status']];
        }
        logActivity($pdo, $_SESSION['user_id'], 'export_csv', 'Exported activities', 'success');
        exportCsv('activities', ['Activity', 'Description', 'Location', 'Date', 'Start Time', 'End Time', 'Status'], $rows);
    }

    if($section === 'attendance' && (int)($_GET['activity_id'] ?? 0) > 0){
        $export_id = (int)$_GET['activity_id'];

        if(getActivityById($pdo, $export_id)){
            $rows = [];
            foreach(getActivityAttendanceSheet($pdo, $export_id) as $r){
                $rows[] = [$r['member_student_id'], $r['member_last_name'], $r['member_first_name'], $r['member_course'], $r['attendance_status'] ?? 'Not recorded', $r['attendance_remarks']];
            }
            logActivity($pdo, $_SESSION['user_id'], 'export_csv', 'Exported attendance for activity ID ' . $export_id, 'success');
            exportCsv('attendance_activity' . $export_id, ['Student ID', 'Last Name', 'First Name', 'Course', 'Status', 'Remarks'], $rows);
        }
    }

    if($section === 'logs'){
        $rows = [];
        foreach(getActivityLogs($pdo) as $l){
            $rows[] = [$l['activity_log_id'], $l['user_id'], $l['user_username'], $l['activity_log_action'], $l['activity_log_description'], $l['activity_log_status'], $l['activity_log_ip_address'], $l['activity_log_user_agent'], $l['activity_log_create_at']];
        }
        logActivity($pdo, $_SESSION['user_id'], 'export_csv', 'Exported activity logs', 'success');
        exportCsv('activity_logs', ['ID', 'User ID', 'Username', 'Action', 'Description', 'Status', 'IP Address', 'User Agent', 'Date & Time'], $rows);
    }
}

// ---------- Change Password section: request ----------
if($section === 'password'){
    if(($_GET['msg'] ?? '') === 'changed'){
        $msg = 'Your password was changed.';
    }

    if($_SERVER['REQUEST_METHOD'] === 'POST'){
        $error = changeOwnPassword(
            $pdo,
            $_POST['current_password'] ?? '',
            $_POST['new_password'] ?? '',
            $_POST['confirm_password'] ?? ''
        );

        if($error === ''){
            logActivity($pdo, $_SESSION['user_id'], 'password_change', 'User changed own password', 'success');
            redirect('app/admin/index.php?section=password&msg=changed');
        }

        logActivity($pdo, $_SESSION['user_id'], 'password_change', 'Password change failed', 'failed');
    }
}

// ---------- Members section: requests ----------
if($section === 'members'){

    // Messages shown after a successful action (?msg=...)
    $messages = [
        'added'       => 'Member added and login account created.',
        'updated'     => 'Member updated.',
        'deleted'     => 'Member and login account deleted.',
        'deactivated' => 'Member deactivated.',
        'activated'   => 'Member activated.'
    ];
    $msg = $messages[$_GET['msg'] ?? ''] ?? '';

    $action = $_GET['action'] ?? '';        // '', 'add', or 'edit'
    $edit_id = (int)($_GET['id'] ?? 0);

    // Form values (defaults for a new member)
    $form = [
        'student_id' => '',
        'first_name' => '',
        'last_name'  => '',
        'course'     => '',
        'year_level' => '',
        'role'       => 'member',
        'status'     => 'active'
    ];
    $account = ['email' => '', 'username' => '', 'password' => ''];
    $account_info = false;   // existing login account of the member being edited

    if($_SERVER['REQUEST_METHOD'] === 'POST'){
        $form_action = $_POST['form_action'] ?? '';
        $post_id = (int)($_POST['member_id'] ?? 0);

        // ----- Add or edit -----
        if($form_action === 'add' || $form_action === 'edit'){
            $action = $form_action;
            $edit_id = $post_id;

            $form = [
                'student_id' => trim($_POST['student_id'] ?? ''),
                'first_name' => trim($_POST['first_name'] ?? ''),
                'last_name'  => trim($_POST['last_name'] ?? ''),
                'course'     => trim($_POST['course'] ?? ''),
                'year_level' => trim($_POST['year_level'] ?? ''),
                'role'       => $_POST['role'] ?? '',
                'status'     => $_POST['status'] ?? ''
            ];
            $account = [
                'email'    => trim($_POST['email'] ?? ''),
                'username' => trim($_POST['username'] ?? ''),
                'password' => $_POST['password'] ?? ''
            ];

            $error = validateMemberData($form);

            if($error === '' && memberStudentIdExists($pdo, $form['student_id'], $form_action === 'edit' ? $edit_id : 0)){
                $error = 'That student ID is already used by another member.';
            }

            if($form_action === 'add'){
                // The login account is required when adding a member
                if($error === ''){
                    $error = validateAccountData($account);
                }
                if($error === '' && userEmailExists($pdo, $account['email'])){
                    $error = 'That email is already used by another account.';
                }
                if($error === '' && userUsernameExists($pdo, $account['username'])){
                    $error = 'That username is already taken.';
                }

                if($error === ''){
                    $new_id = addMember($pdo, $form, $account);

                    if($new_id){
                        logActivity($pdo, $_SESSION['user_id'], 'member_add', 'Added member ID ' . $new_id . ' with a login account', 'success');
                        redirect('app/admin/index.php?section=members&msg=added');
                    }
                    $error = 'Could not add the member.';
                }

            } else {
                // Edit: the account is optional here
                $account_info = getUserByMemberId($pdo, $edit_id);
                $create_account = false;

                if($error === ''){
                    if($account_info){
                        // Optional: set a new temporary password
                        if($account['password'] !== ''){
                            $error = validatePassword($account['password']);
                        }
                    } elseif($account['email'] !== '' || $account['username'] !== '' || $account['password'] !== ''){
                        // The member has no login yet: create one if the fields were filled in
                        $create_account = true;
                        $error = validateAccountData($account);

                        if($error === '' && userEmailExists($pdo, $account['email'])){
                            $error = 'That email is already used by another account.';
                        }
                        if($error === '' && userUsernameExists($pdo, $account['username'])){
                            $error = 'That username is already taken.';
                        }
                    }
                }

                if($error === ''){
                    $result = updateMember($pdo, $edit_id, $form);

                    if($result === true){
                        if($account_info && $account['password'] !== ''){
                            if(resetUserPassword($pdo, $account_info['user_id'], $account['password'])){
                                logActivity($pdo, $_SESSION['user_id'], 'password_reset', 'Reset password for member ID ' . $edit_id, 'success');
                            } else {
                                $error = 'Member saved, but the password could not be reset.';
                            }
                        } elseif($create_account){
                            if(createUser($pdo, $edit_id, $account)){
                                logActivity($pdo, $_SESSION['user_id'], 'user_create', 'Created login account for member ID ' . $edit_id, 'success');
                            } else {
                                $error = 'Member saved, but the login account could not be created.';
                            }
                        }

                        if($error === ''){
                            logActivity($pdo, $_SESSION['user_id'], 'member_update', 'Updated member ID ' . $edit_id, 'success');
                            redirect('app/admin/index.php?section=members&msg=updated');
                        }
                    } elseif($result === 'self'){
                        $error = 'You cannot remove your own admin role or deactivate your own account.';
                    } else {
                        $error = 'Could not update the member.';
                    }
                }
            }

            // Never show a typed password again
            $account['password'] = '';

        // ----- Delete -----
        } elseif($form_action === 'delete'){
            $result = deleteMember($pdo, $post_id);

            if($result === true){
                logActivity($pdo, $_SESSION['user_id'], 'member_delete', 'Deleted member ID ' . $post_id, 'success');
                redirect('app/admin/index.php?section=members&msg=deleted');
            } elseif($result === 'self'){
                $error = 'You cannot delete your own member record.';
            } elseif($result === 'in_use'){
                $error = 'This member has attendance records. Deactivate the member instead.';
            } else {
                $error = 'Could not delete the member.';
            }

        // ----- Activate / deactivate -----
        } elseif($form_action === 'activate' || $form_action === 'deactivate'){
            $new_status = ($form_action === 'activate') ? 'active' : 'inactive';
            $result = setMemberStatus($pdo, $post_id, $new_status);

            if($result === true){
                logActivity($pdo, $_SESSION['user_id'], 'member_' . $form_action, 'Set member ID ' . $post_id . ' to ' . $new_status, 'success');
                redirect('app/admin/index.php?section=members&msg=' . $form_action . 'd');
            } elseif($result === 'self'){
                $error = 'You cannot change the status of your own member record.';
            } else {
                $error = 'Could not change the member status.';
            }
        }

    } elseif($action === 'edit'){
        // Opening the edit form: load the member
        $member = getMemberById($pdo, $edit_id);

        if(!$member){
            redirect('app/admin/index.php?section=members');
        }

        $form = [
            'student_id' => $member['member_student_id'],
            'first_name' => $member['member_first_name'],
            'last_name'  => $member['member_last_name'],
            'course'     => $member['member_course'],
            'year_level' => $member['member_year_level'] ?? '',
            'role'       => $member['member_role'],
            'status'     => $member['member_status']
        ];
        $account_info = getUserByMemberId($pdo, $edit_id);
    }

    // Data for the members table
    if($action !== 'add' && $action !== 'edit'){
        $members = getAllMembers($pdo);
    }
}

// ---------- Activity Logs section: data ----------
if($section === 'logs'){
    // Record that the admin viewed the logs, then get all logs (newest first)
    logActivity($pdo, $_SESSION['user_id'], 'view_activity_logs', 'Viewed the activity logs', 'success');

    $logs = getActivityLogs($pdo);
}

// ---------- Attendance section: data ----------
if($section === 'attendance'){
    $attendance_activity_id = (int)($_GET['activity_id'] ?? 0);
    $attendance_activity = false;

    if(($_GET['msg'] ?? '') === 'saved'){
        $msg = 'Attendance saved.';
    }

    if($attendance_activity_id > 0){
        // One activity's attendance sheet
        $attendance_activity = getActivityById($pdo, $attendance_activity_id);

        if(!$attendance_activity){
            redirect('app/admin/index.php?section=attendance');
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST'){
            $saved = saveActivityAttendance(
                $pdo,
                $attendance_activity_id,
                $_POST['status'] ?? [],
                $_POST['remarks'] ?? []
            );

            if($saved === 'invalid'){
                $error = 'Invalid attendance data. Nothing was saved.';
            } elseif($saved === false){
                $error = 'Could not save the attendance.';
            } else {
                logActivity($pdo, $_SESSION['user_id'], 'attendance_save', 'Saved attendance for activity ID ' . $attendance_activity_id . ' (' . $saved . ' records)', 'success');
                redirect('app/admin/index.php?section=attendance&activity_id=' . $attendance_activity_id . '&msg=saved');
            }
        }

        $sheet = getActivityAttendanceSheet($pdo, $attendance_activity_id);

    } else {
        // The list of activities to choose from
        $activities = getAllActivities($pdo);
    }
}

// ---------- Activities section: data ----------
if($section === 'activities'){
    // The admin's own name for the welcome message
    $member = getMemberById($pdo, $_SESSION['member_id']);
    $admin_name = $member
        ? $member['member_first_name'] . ' ' . $member['member_last_name']
        : $_SESSION['user_username'];

    // Messages shown after a successful action (?msg=...)
    $messages = [
        'added'   => 'Activity added.',
        'updated' => 'Activity updated.',
        'deleted' => 'Activity deleted.'
    ];
    $msg = $messages[$_GET['msg'] ?? ''] ?? '';

    $action = $_GET['action'] ?? '';        // '', 'add', or 'edit'
    $edit_id = (int)($_GET['id'] ?? 0);

    // Form values (defaults for a new activity)
    $form = [
        'name'        => '',
        'description' => '',
        'location'    => '',
        'date'        => '',
        'start_time'  => '',
        'end_time'    => '',
        'status'      => 'upcoming'
    ];

    if($_SERVER['REQUEST_METHOD'] === 'POST'){
        $form_action = $_POST['form_action'] ?? '';
        $post_id = (int)($_POST['activity_id'] ?? 0);

        // ----- Add or edit -----
        if($form_action === 'add' || $form_action === 'edit'){
            $action = $form_action;
            $edit_id = $post_id;

            $form = [
                'name'        => trim($_POST['name'] ?? ''),
                'description' => trim($_POST['description'] ?? ''),
                'location'    => trim($_POST['location'] ?? ''),
                'date'        => trim($_POST['date'] ?? ''),
                'start_time'  => trim($_POST['start_time'] ?? ''),
                'end_time'    => trim($_POST['end_time'] ?? ''),
                'status'      => $_POST['status'] ?? ''
            ];

            $error = validateActivityData($form);

            if($error === ''){
                if($form_action === 'add'){
                    $new_id = addActivity($pdo, $form);

                    if($new_id){
                        logActivity($pdo, $_SESSION['user_id'], 'activity_add', 'Added activity ID ' . $new_id, 'success');
                        redirect('app/admin/index.php?section=activities&msg=added');
                    }
                    $error = 'Could not add the activity.';

                } else {
                    if(updateActivity($pdo, $edit_id, $form)){
                        logActivity($pdo, $_SESSION['user_id'], 'activity_update', 'Updated activity ID ' . $edit_id, 'success');
                        redirect('app/admin/index.php?section=activities&msg=updated');
                    }
                    $error = 'Could not update the activity.';
                }
            }

        // ----- Delete (admin only) -----
        } elseif($form_action === 'delete'){
            $result = deleteActivity($pdo, $post_id);

            if($result === true){
                logActivity($pdo, $_SESSION['user_id'], 'activity_delete', 'Deleted activity ID ' . $post_id, 'success');
                redirect('app/admin/index.php?section=activities&msg=deleted');
            } elseif($result === 'in_use'){
                $error = 'This activity has attendance records and cannot be deleted.';
            } else {
                $error = 'Could not delete the activity.';
            }
        }

    } elseif($action === 'edit'){
        // Opening the edit form: load the activity
        $activity = getActivityById($pdo, $edit_id);

        if(!$activity){
            redirect('app/admin/index.php?section=activities');
        }

        $form = [
            'name'        => $activity['activity_name'],
            'description' => $activity['activity_description'] ?? '',
            'location'    => $activity['activity_location'],
            'date'        => $activity['activity_date'],
            'start_time'  => substr($activity['activity_start_time'], 0, 5),
            'end_time'    => substr($activity['activity_end_time'], 0, 5),
            'status'      => $activity['activity_status']
        ];
    }

    $activities = getAllActivities($pdo);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Club Management System - Admin</title>
</head>
<body>
    <h1>Club Management System</h1>

    <?php foreach ($sections as $key => $label): ?>
        <a href="index.php?section=<?= $key ?>"><?= $label ?></a>
    <?php endforeach; ?>

    <hr>

    <?php if ($section === 'activities'): ?>

        <?php if ($action === 'add' || $action === 'edit'): ?>

            <h2><?= $action === 'add' ? 'Add Activity' : 'Edit Activity' ?></h2>

            <?php if ($error): ?>
                <p><strong><?= htmlspecialchars($error) ?></strong></p>
            <?php endif; ?>

            <form method="POST" action="index.php?section=activities&action=<?= $action ?>&id=<?= (int)$edit_id ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <input type="hidden" name="form_action" value="<?= $action ?>">
                <input type="hidden" name="activity_id" value="<?= (int)$edit_id ?>">

                <label>Activity Name</label>
                <input type="text" name="name" maxlength="100" required
                       value="<?= htmlspecialchars($form['name']) ?>">
                <br>
                <label>Description</label>
                <br>
                <textarea name="description" rows="4" cols="40" maxlength="1000"><?= htmlspecialchars($form['description']) ?></textarea>
                <br>
                <label>Location</label>
                <input type="text" name="location" maxlength="100" required
                       value="<?= htmlspecialchars($form['location']) ?>">
                <br>
                <label>Date</label>
                <input type="date" name="date" required
                       value="<?= htmlspecialchars($form['date']) ?>">
                <br>
                <label>Start Time</label>
                <input type="time" name="start_time" required
                       value="<?= htmlspecialchars($form['start_time']) ?>">
                <br>
                <label>End Time</label>
                <input type="time" name="end_time" required
                       value="<?= htmlspecialchars($form['end_time']) ?>">
                <br>
                <label>Status</label>
                <select name="status">
                    <?php foreach (activityStatuses() as $st): ?>
                        <option value="<?= $st ?>" <?= $form['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                    <?php endforeach; ?>
                </select>
                <br>
                <button type="submit"><?= $action === 'add' ? 'Add Activity' : 'Save Changes' ?></button>
                <a href="index.php?section=activities">Cancel</a>
            </form>

        <?php else: ?>

            <h2>Welcome, <?= htmlspecialchars($admin_name) ?>!</h2>

            <?php if ($msg): ?>
                <p><?= htmlspecialchars($msg) ?></p>
            <?php endif; ?>
            <?php if ($error): ?>
                <p><strong><?= htmlspecialchars($error) ?></strong></p>
            <?php endif; ?>

            <p><a href="index.php?section=activities&action=add">Add Activity</a>
                | <a href="index.php?section=activities&export=csv">Export CSV</a></p>

            <?php if (count($activities) === 0): ?>
                <p>No activities yet.</p>
            <?php else: ?>
                <table border="1" cellpadding="5">
                    <tr>
                        <th>Activity</th>
                        <th>Description</th>
                        <th>Location</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    <?php foreach ($activities as $activity): ?>
                        <tr>
                            <td><?= htmlspecialchars($activity['activity_name']) ?></td>
                            <td><?= htmlspecialchars($activity['activity_description'] ?? '') ?></td>
                            <td><?= htmlspecialchars($activity['activity_location']) ?></td>
                            <td><?= htmlspecialchars($activity['activity_date']) ?></td>
                            <td><?= htmlspecialchars($activity['activity_start_time']) ?>
                                - <?= htmlspecialchars($activity['activity_end_time']) ?></td>
                            <td><?= htmlspecialchars($activity['activity_status']) ?></td>
                            <td>
                                <a href="index.php?section=activities&action=edit&id=<?= (int)$activity['activity_id'] ?>">Edit</a>
                                <?php if ((int)$activity['attendance_count'] === 0): ?>
                                    <form method="POST" action="index.php?section=activities" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                                        <input type="hidden" name="activity_id" value="<?= (int)$activity['activity_id'] ?>">
                                        <button type="submit" name="form_action" value="delete"
                                                onclick="return confirm('Delete this activity? This cannot be undone.');">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <p>Activities with attendance records cannot be deleted.</p>
            <?php endif; ?>

        <?php endif; ?>

    <?php elseif ($section === 'members'): ?>

        <h2>Members</h2>

        <?php if ($msg): ?>
            <p><?= htmlspecialchars($msg) ?></p>
        <?php endif; ?>
        <?php if ($error): ?>
            <p><strong><?= htmlspecialchars($error) ?></strong></p>
        <?php endif; ?>

        <?php if ($action === 'add' || $action === 'edit'): ?>

            <h3><?= $action === 'add' ? 'Add Member' : 'Edit Member' ?></h3>

            <form method="POST" action="index.php?section=members&action=<?= $action ?>&id=<?= (int)$edit_id ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <input type="hidden" name="form_action" value="<?= $action ?>">
                <input type="hidden" name="member_id" value="<?= (int)$edit_id ?>">

                <label>Student ID</label>
                <input type="text" name="student_id" maxlength="50" required
                       value="<?= htmlspecialchars($form['student_id']) ?>">
                <br>
                <label>First Name</label>
                <input type="text" name="first_name" maxlength="50" required
                       value="<?= htmlspecialchars($form['first_name']) ?>">
                <br>
                <label>Last Name</label>
                <input type="text" name="last_name" maxlength="50" required
                       value="<?= htmlspecialchars($form['last_name']) ?>">
                <br>
                <label>Course</label>
                <input type="text" name="course" maxlength="50" required
                       value="<?= htmlspecialchars($form['course']) ?>">
                <br>
                <label>Year Level</label>
                <input type="text" name="year_level" maxlength="20"
                       value="<?= htmlspecialchars($form['year_level']) ?>">
                <br>
                <label>Role</label>
                <select name="role">
                    <?php foreach (memberRoles() as $r): ?>
                        <option value="<?= $r ?>" <?= $form['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                    <?php endforeach; ?>
                </select>
                <br>
                <label>Status</label>
                <select name="status">
                    <?php foreach (memberStatuses() as $s): ?>
                        <option value="<?= $s ?>" <?= $form['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
                <br>

                <h4>Login Account</h4>

                <?php if ($action === 'edit' && $account_info): ?>
                    <p>Username: <?= htmlspecialchars($account_info['user_username']) ?><br>
                       Email: <?= htmlspecialchars($account_info['user_email']) ?></p>
                    <label>New Temporary Password (leave blank to keep the current password)</label>
                    <input type="text" name="password" maxlength="72" autocomplete="off">
                    <br>
                    <p>Give the new temporary password to the member. They can change it from Change Password after logging in.</p>
                <?php else: ?>
                    <?php if ($action === 'edit'): ?>
                        <p>This member has no login account yet. Fill in all three fields to create one, or leave them blank.</p>
                    <?php endif; ?>
                    <label>Email</label>
                    <input type="email" name="email" maxlength="100" <?= $action === 'add' ? 'required' : '' ?>
                           value="<?= htmlspecialchars($account['email']) ?>">
                    <br>
                    <label>Username</label>
                    <input type="text" name="username" maxlength="50" <?= $action === 'add' ? 'required' : '' ?>
                           value="<?= htmlspecialchars($account['username']) ?>">
                    <br>
                    <label>Temporary Password (at least 8 characters)</label>
                    <input type="text" name="password" maxlength="72" autocomplete="off" <?= $action === 'add' ? 'required' : '' ?>>
                    <br>
                    <p>Give this temporary password to the member. They can change it from Change Password after logging in.</p>
                <?php endif; ?>

                <button type="submit"><?= $action === 'add' ? 'Add Member' : 'Save Changes' ?></button>
                <a href="index.php?section=members">Cancel</a>
            </form>

        <?php else: ?>

            <p><a href="index.php?section=members&action=add">Add Member</a>
                | <a href="index.php?section=members&export=csv">Export CSV</a></p>

            <?php if (count($members) === 0): ?>
                <p>No members yet.</p>
            <?php else: ?>
                <table border="1" cellpadding="5">
                    <tr>
                        <th>ID</th>
                        <th>Student ID</th>
                        <th>First Name</th>
                        <th>Last Name</th>
                        <th>Course</th>
                        <th>Year Level</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Username</th>
                        <th>Actions</th>
                    </tr>
                    <?php foreach ($members as $m): ?>
                        <?php
                            $is_self = ((int)$m['member_id'] === (int)$_SESSION['member_id']);
                            $has_attendance = ((int)$m['attendance_count'] > 0);
                        ?>
                        <tr>
                            <td><?= (int)$m['member_id'] ?></td>
                            <td><?= htmlspecialchars($m['member_student_id']) ?></td>
                            <td><?= htmlspecialchars($m['member_first_name']) ?></td>
                            <td><?= htmlspecialchars($m['member_last_name']) ?></td>
                            <td><?= htmlspecialchars($m['member_course']) ?></td>
                            <td><?= htmlspecialchars($m['member_year_level'] ?? '') ?></td>
                            <td><?= htmlspecialchars($m['member_role']) ?></td>
                            <td><?= htmlspecialchars($m['member_status']) ?></td>
                            <td><?= $m['user_username'] !== null ? htmlspecialchars($m['user_username']) : '(no account)' ?></td>
                            <td>
                                <a href="index.php?section=members&action=edit&id=<?= (int)$m['member_id'] ?>">Edit</a>

                                <?php if (!$is_self): ?>
                                    <form method="POST" action="index.php?section=members" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                                        <input type="hidden" name="member_id" value="<?= (int)$m['member_id'] ?>">
                                        <?php if ($m['member_status'] === 'active'): ?>
                                            <button type="submit" name="form_action" value="deactivate">Deactivate</button>
                                        <?php else: ?>
                                            <button type="submit" name="form_action" value="activate">Activate</button>
                                        <?php endif; ?>

                                        <?php if (!$has_attendance): ?>
                                            <button type="submit" name="form_action" value="delete"
                                                    onclick="return confirm('Delete this member and their login account? This cannot be undone.');">Delete</button>
                                        <?php endif; ?>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <p>Members with attendance records can only be deactivated, not deleted. A deactivated member cannot log in.</p>
            <?php endif; ?>

        <?php endif; ?>

    <?php elseif ($section === 'logs'): ?>

        <h2>Activity Logs</h2>

        <p><a href="index.php?section=logs&export=csv">Export CSV</a></p>

        <?php if (count($logs) === 0): ?>
            <p>No activity logs yet.</p>
        <?php else: ?>
            <table border="1" cellpadding="5">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User ID</th>
                        <th>Username</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>IP Address</th>
                        <th>User Agent</th>
                        <th>Date &amp; Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?= htmlspecialchars($log['activity_log_id']) ?></td>
                            <td><?= htmlspecialchars($log['user_id'] ?? '') ?></td>
                            <td><?= htmlspecialchars($log['user_username'] ?? '(none)') ?></td>
                            <td><?= htmlspecialchars($log['activity_log_action']) ?></td>
                            <td><?= htmlspecialchars($log['activity_log_description'] ?? '') ?></td>
                            <td><?= htmlspecialchars($log['activity_log_status']) ?></td>
                            <td><?= htmlspecialchars($log['activity_log_ip_address']) ?></td>
                            <td><?= htmlspecialchars($log['activity_log_user_agent']) ?></td>
                            <td><?= htmlspecialchars($log['activity_log_create_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

    <?php elseif ($section === 'attendance'): ?>

        <h2>Attendance</h2>

        <?php if ($msg): ?>
            <p><?= htmlspecialchars($msg) ?></p>
        <?php endif; ?>
        <?php if ($error): ?>
            <p><strong><?= htmlspecialchars($error) ?></strong></p>
        <?php endif; ?>

        <?php if ($attendance_activity): ?>

            <h3><?= htmlspecialchars($attendance_activity['activity_name']) ?></h3>
            <p>
                <?= htmlspecialchars($attendance_activity['activity_date']) ?>,
                <?= htmlspecialchars($attendance_activity['activity_start_time']) ?>
                - <?= htmlspecialchars($attendance_activity['activity_end_time']) ?>
                at <?= htmlspecialchars($attendance_activity['activity_location']) ?>
                (<?= htmlspecialchars($attendance_activity['activity_status']) ?>)
            </p>

            <?php if (count($sheet) === 0): ?>
                <p>There are no active members to record.</p>
            <?php else: ?>
                <form method="POST" action="index.php?section=attendance&activity_id=<?= (int)$attendance_activity_id ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                    <table border="1" cellpadding="5">
                        <tr>
                            <th>Student ID</th>
                            <th>Name</th>
                            <th>Course</th>
                            <th>Status</th>
                            <th>Remarks</th>
                        </tr>
                        <?php foreach ($sheet as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['member_student_id']) ?></td>
                                <td><?= htmlspecialchars($row['member_last_name'] . ', ' . $row['member_first_name']) ?></td>
                                <td><?= htmlspecialchars($row['member_course']) ?></td>
                                <td>
                                    <select name="status[<?= (int)$row['member_id'] ?>]">
                                        <?php if ($row['attendance_status'] === null): ?>
                                            <option value="" selected>Not recorded</option>
                                        <?php endif; ?>
                                        <?php foreach (attendanceStatuses() as $st): ?>
                                            <option value="<?= $st ?>" <?= $row['attendance_status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="remarks[<?= (int)$row['member_id'] ?>]" maxlength="255"
                                           value="<?= htmlspecialchars($row['attendance_remarks'] ?? '') ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                    <p>Members marked "Not recorded" are skipped. Choose a status to record them.</p>
                    <button type="submit">Save Attendance</button>
                    <a href="index.php?section=attendance">Back to activities</a>
                    | <a href="index.php?section=attendance&activity_id=<?= (int)$attendance_activity_id ?>&export=csv">Export CSV</a>
                </form>
            <?php endif; ?>

        <?php else: ?>

            <p>Choose an activity to record or edit its attendance.</p>

            <?php if (count($activities) === 0): ?>
                <p>No activities yet.</p>
            <?php else: ?>
                <table border="1" cellpadding="5">
                    <tr>
                        <th>Activity</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Records</th>
                        <th>Actions</th>
                    </tr>
                    <?php foreach ($activities as $activity): ?>
                        <tr>
                            <td><?= htmlspecialchars($activity['activity_name']) ?></td>
                            <td><?= htmlspecialchars($activity['activity_date']) ?></td>
                            <td><?= htmlspecialchars($activity['activity_start_time']) ?>
                                - <?= htmlspecialchars($activity['activity_end_time']) ?></td>
                            <td><?= htmlspecialchars($activity['activity_status']) ?></td>
                            <td><?= (int)$activity['attendance_count'] ?></td>
                            <td>
                                <a href="index.php?section=attendance&activity_id=<?= (int)$activity['activity_id'] ?>">Record / Edit Attendance</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>

        <?php endif; ?>

    <?php elseif ($section === 'password'): ?>

        <h2>Change Password</h2>

        <?php if ($msg): ?>
            <p><?= htmlspecialchars($msg) ?></p>
        <?php endif; ?>
        <?php if ($error): ?>
            <p><strong><?= htmlspecialchars($error) ?></strong></p>
        <?php endif; ?>

        <form method="POST" action="index.php?section=password">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <label>Current Password</label>
            <input type="password" name="current_password" required>
            <br>
            <label>New Password (at least 8 characters)</label>
            <input type="password" name="new_password" minlength="8" maxlength="72" required>
            <br>
            <label>Confirm New Password</label>
            <input type="password" name="confirm_password" minlength="8" maxlength="72" required>
            <br>
            <button type="submit">Change Password</button>
        </form>

    <?php else: ?>

        <h2><?= htmlspecialchars($sections[$section]) ?></h2>
        <p>This section is not built yet.</p>

    <?php endif; ?>

    <hr>

    <form action="<?= BASE_URL ?>/app/auth/signout.php" method="GET">
        <button type="submit">Sign Out</button>
    </form>
</body>
</html>