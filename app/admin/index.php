<?php
require_once __DIR__ . '/../../config/config.php';
requireRole('admin');

// Sections this role can open (section key => link label)
$sections = [
    'dashboard'  => 'Dashboard',
    'members'    => 'Members',
    'users'      => 'User Accounts',
    'activities' => 'Activities',
    'attendance' => 'Attendance',
    'logs'       => 'Activity Logs',
    'sessions'   => 'User Sessions',
    'password'   => 'Change Password'
];

// Current section (default: dashboard). Unknown values fall back to dashboard.
$section = $_GET['section'] ?? 'dashboard';
if(!array_key_exists($section, $sections)){
    $section = 'dashboard';
}

// ---------- Section data ----------
if($section === 'dashboard'){
    $total_members = $pdo->query("SELECT COUNT(*) FROM members")->fetchColumn();
    $total_activities = $pdo->query("SELECT COUNT(*) FROM activities")->fetchColumn();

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
    <title>Club Management System - Admin</title>
</head>
<body>
    <h1>Club Management System</h1>

    <?php foreach ($sections as $key => $label): ?>
        <a href="index.php?section=<?= $key ?>"><?= $label ?></a>
    <?php endforeach; ?>

    <hr>

    <?php if ($section === 'dashboard'): ?>

        <h2>Admin Dashboard</h2>
        <p>Welcome, <?= htmlspecialchars($_SESSION['user_username']) ?></p>

        <ul>
            <li>Total members: <?= (int)$total_members ?></li>
            <li>Total activities: <?= (int)$total_activities ?></li>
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