<?php
require_once __DIR__ . '/../../config/config.php';
requireRole('officer');

// Sections this role can open (section key => link label)
$sections = [
    'dashboard'  => 'Dashboard',
    'members'    => 'Member Directory',
    'activities' => 'Activities',
    'attendance' => 'Attendance',
    'password'   => 'Change Password'
];

// Current section (default: dashboard). Unknown values fall back to dashboard.
$section = $_GET['section'] ?? 'dashboard';
if(!array_key_exists($section, $sections)){
    $section = 'dashboard';
}

$error = '';
$msg = '';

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

// ---------- Section data ----------
if($section === 'dashboard'){
    $total_activities = $pdo->query("SELECT COUNT(*) FROM activities")->fetchColumn();
    $total_upcoming = $pdo->query("SELECT COUNT(*) FROM activities WHERE activity_status = 'upcoming'")->fetchColumn();

    $upcoming = $pdo->query("
        SELECT
            activity_name,
            activity_location,
            activity_date,
            activity_start_time,
            activity_end_time
        FROM activities
        WHERE activity_status = 'upcoming'
        ORDER BY activity_date ASC, activity_start_time ASC
        LIMIT 5
    ")->fetchAll();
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

    <?php if ($section === 'dashboard'): ?>

        <h2>Officer Dashboard</h2>
        <p>Welcome, <?= htmlspecialchars($_SESSION['user_username']) ?></p>

        <ul>
            <li>Total activities: <?= (int)$total_activities ?></li>
            <li>Upcoming activities: <?= (int)$total_upcoming ?></li>
        </ul>

        <h3>Upcoming Activities</h3>
        <?php if (count($upcoming) === 0): ?>
            <p>No upcoming activities.</p>
        <?php else: ?>
            <table border="1" cellpadding="5">
                <tr>
                    <th>Activity</th>
                    <th>Location</th>
                    <th>Date</th>
                    <th>Time</th>
                </tr>
                <?php foreach ($upcoming as $activity): ?>
                    <tr>
                        <td><?= htmlspecialchars($activity['activity_name']) ?></td>
                        <td><?= htmlspecialchars($activity['activity_location']) ?></td>
                        <td><?= htmlspecialchars($activity['activity_date']) ?></td>
                        <td><?= htmlspecialchars($activity['activity_start_time']) ?>
                            - <?= htmlspecialchars($activity['activity_end_time']) ?></td>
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