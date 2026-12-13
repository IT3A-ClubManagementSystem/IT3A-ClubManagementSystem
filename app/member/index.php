<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../functions/csrf.php';
require_once __DIR__ . '/../../functions/csv.php';
requireRole('member');

// CSRF protection: every POST request must carry a valid token
requireCsrfToken();

// Sections this role can open (section key => link label)
$sections = [
    'activities' => 'Activities',
    'attendance' => 'My Attendance',
    'password'   => 'Change Password'
];

// Current section (default: activities, the page members see after login).
// Unknown values fall back to activities.
$section = $_GET['section'] ?? 'activities';
if(!array_key_exists($section, $sections)){
    $section = 'activities';
}

$error = '';
$msg = '';

// ---------- CSV exports (?export=csv): runs before any HTML is sent ----------
if(($_GET['export'] ?? '') === 'csv' && $_SERVER['REQUEST_METHOD'] === 'GET'){
    if($section === 'attendance'){
        // Only the logged-in member's own records (member_id comes from the session)
        $rows = [];
        foreach(getMemberAttendance($pdo, $_SESSION['member_id']) as $r){
            $rows[] = [$r['activity_name'], $r['activity_location'], $r['activity_date'], $r['activity_start_time'], $r['activity_end_time'], $r['attendance_status'], $r['attendance_remarks']];
        }
        logActivity($pdo, $_SESSION['user_id'], 'export_csv', 'Exported own attendance', 'success');
        exportCsv('my_attendance', ['Activity', 'Location', 'Date', 'Start Time', 'End Time', 'Status', 'Remarks'], $rows);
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
            redirect('app/member/index.php?section=password&msg=changed');
        }

        logActivity($pdo, $_SESSION['user_id'], 'password_change', 'Password change failed', 'failed');
    }
}

// ---------- My Attendance section: data ----------
if($section === 'attendance'){
    // Only the logged-in member's own records (member_id comes from the session)
    $my_attendance = getMemberAttendance($pdo, $_SESSION['member_id']);
}

// ---------- Activities section: data ----------
if($section === 'activities'){
    // The member's own name for the welcome message
    $member = getMemberById($pdo, $_SESSION['member_id']);
    $member_name = $member
        ? $member['member_first_name'] . ' ' . $member['member_last_name']
        : $_SESSION['user_username'];

    $activities = getAllActivities($pdo);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Club Management System - Member</title>
</head>
<body>
    <h1>Club Management System</h1>

    <?php foreach ($sections as $key => $label): ?>
        <a href="index.php?section=<?= $key ?>"><?= $label ?></a>
    <?php endforeach; ?>

    <hr>

    <?php if ($section === 'activities'): ?>

        <h2>Welcome, <?= htmlspecialchars($member_name) ?>!</h2>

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
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

    <?php elseif ($section === 'attendance'): ?>

        <h2>My Attendance</h2>

        <p><a href="index.php?section=attendance&export=csv">Export CSV</a></p>

        <?php if (count($my_attendance) === 0): ?>
            <p>You have no attendance records yet.</p>
        <?php else: ?>
            <table border="1" cellpadding="5">
                <tr>
                    <th>Activity</th>
                    <th>Location</th>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Status</th>
                    <th>Remarks</th>
                </tr>
                <?php foreach ($my_attendance as $record): ?>
                    <tr>
                        <td><?= htmlspecialchars($record['activity_name']) ?></td>
                        <td><?= htmlspecialchars($record['activity_location']) ?></td>
                        <td><?= htmlspecialchars($record['activity_date']) ?></td>
                        <td><?= htmlspecialchars($record['activity_start_time']) ?>
                            - <?= htmlspecialchars($record['activity_end_time']) ?></td>
                        <td><?= htmlspecialchars($record['attendance_status']) ?></td>
                        <td><?= htmlspecialchars($record['attendance_remarks'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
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