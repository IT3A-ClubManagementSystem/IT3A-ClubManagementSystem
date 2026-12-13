<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../functions/csrf.php';
require_once __DIR__ . '/../../functions/csv.php';
requireRole('officer');

// CSRF protection: every POST request must carry a valid token
requireCsrfToken();

// Sections this role can open (section key => link label)
$sections = [
    'activities' => 'Activities',
    'members'    => 'Member Directory',
    'attendance' => 'Attendance',
    'password'   => 'Change Password'
];

// Current section (default: activities, the page officers see after login).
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
        foreach(getMemberDirectory($pdo) as $m){
            $rows[] = [$m['member_student_id'], $m['member_first_name'], $m['member_last_name'], $m['member_course'], $m['member_year_level'], $m['member_role'], $m['member_status']];
        }
        logActivity($pdo, $_SESSION['user_id'], 'export_csv', 'Exported member directory', 'success');
        exportCsv('member_directory', ['Student ID', 'First Name', 'Last Name', 'Course', 'Year Level', 'Role', 'Status'], $rows);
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
            redirect('app/officer/index.php?section=password&msg=changed');
        }

        logActivity($pdo, $_SESSION['user_id'], 'password_change', 'Password change failed', 'failed');
    }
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
            redirect('app/officer/index.php?section=attendance');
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
                redirect('app/officer/index.php?section=attendance&activity_id=' . $attendance_activity_id . '&msg=saved');
            }
        }

        $sheet = getActivityAttendanceSheet($pdo, $attendance_activity_id);

    } else {
        // The list of activities to choose from
        $activities = getAllActivities($pdo);
    }
}

// ---------- Member Directory section: data ----------
if($section === 'members'){
    $directory = getMemberDirectory($pdo);
}

// ---------- Activities section: data ----------
if($section === 'activities'){
    // The officer's own name for the welcome message
    $member = getMemberById($pdo, $_SESSION['member_id']);
    $officer_name = $member
        ? $member['member_first_name'] . ' ' . $member['member_last_name']
        : $_SESSION['user_username'];

    // Messages shown after a successful action (?msg=...)
    $messages = [
        'added'   => 'Activity added.',
        'updated' => 'Activity updated.'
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
                        redirect('app/officer/index.php?section=activities&msg=added');
                    }
                    $error = 'Could not add the activity.';

                } else {
                    if(updateActivity($pdo, $edit_id, $form)){
                        logActivity($pdo, $_SESSION['user_id'], 'activity_update', 'Updated activity ID ' . $edit_id, 'success');
                        redirect('app/officer/index.php?section=activities&msg=updated');
                    }
                    $error = 'Could not update the activity.';
                }
            }
        }

    } elseif($action === 'edit'){
        // Opening the edit form: load the activity
        $activity = getActivityById($pdo, $edit_id);

        if(!$activity){
            redirect('app/officer/index.php?section=activities');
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
    <title>Club Management System - Officer</title>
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

            <h2>Welcome, <?= htmlspecialchars($officer_name) ?>!</h2>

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
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>

        <?php endif; ?>

    <?php elseif ($section === 'members'): ?>

        <h2>Member Directory</h2>

        <p><a href="index.php?section=members&export=csv">Export CSV</a></p>

        <?php if (count($directory) === 0): ?>
            <p>No members yet.</p>
        <?php else: ?>
            <table border="1" cellpadding="5">
                <tr>
                    <th>Student ID</th>
                    <th>First Name</th>
                    <th>Last Name</th>
                    <th>Course</th>
                    <th>Year Level</th>
                    <th>Role</th>
                    <th>Status</th>
                </tr>
                <?php foreach ($directory as $m): ?>
                    <tr>
                        <td><?= htmlspecialchars($m['member_student_id']) ?></td>
                        <td><?= htmlspecialchars($m['member_first_name']) ?></td>
                        <td><?= htmlspecialchars($m['member_last_name']) ?></td>
                        <td><?= htmlspecialchars($m['member_course']) ?></td>
                        <td><?= htmlspecialchars($m['member_year_level'] ?? '') ?></td>
                        <td><?= htmlspecialchars($m['member_role']) ?></td>
                        <td><?= htmlspecialchars($m['member_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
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