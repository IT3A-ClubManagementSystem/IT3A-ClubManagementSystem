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

// ---------- User Accounts section: requests ----------
if($section === 'users'){

    // Messages shown after a successful action (?msg=...)
    $messages = [
        'lock'       => 'Account locked.',
        'unlock'     => 'Account unlocked.',
        'deactivate' => 'Account deactivated.',
        'activate'   => 'Account activated.',
        'reset'      => 'Password reset. Give the new temporary password to the member.'
    ];
    $msg = $messages[$_GET['msg'] ?? ''] ?? '';

    if($_SERVER['REQUEST_METHOD'] === 'POST'){
        $form_action = $_POST['form_action'] ?? '';
        $post_id = (int)($_POST['user_id'] ?? 0);

        // ----- Lock / unlock / deactivate / activate -----
        if(in_array($form_action, ['lock', 'unlock', 'deactivate', 'activate'], true)){
            $status_map = [
                'lock'       => 'locked',
                'unlock'     => 'active',
                'deactivate' => 'inactive',
                'activate'   => 'active'
            ];
            $new_status = $status_map[$form_action];
            $result = setUserStatus($pdo, $post_id, $new_status);

            if($result === true){
                logActivity($pdo, $_SESSION['user_id'], 'user_' . $form_action, 'Set user ID ' . $post_id . ' to ' . $new_status, 'success');
                redirect('app/admin/index.php?section=users&msg=' . $form_action);
            } elseif($result === 'self'){
                $error = 'You cannot change the status of your own account.';
            } else {
                $error = 'Could not change the account status.';
            }

        // ----- Reset password -----
        } elseif($form_action === 'reset_password'){
            $error = validatePassword($_POST['new_password'] ?? '');

            if($error === '' && $post_id === (int)$_SESSION['user_id']){
                $error = 'Use Change Password to change your own password.';
            }

            if($error === ''){
                if(resetUserPassword($pdo, $post_id, $_POST['new_password'])){
                    logActivity($pdo, $_SESSION['user_id'], 'password_reset', 'Reset password for user ID ' . $post_id, 'success');
                    redirect('app/admin/index.php?section=users&msg=reset');
                }
                $error = 'Could not reset the password.';
            }
        }
    }

    $users = getAllUsers($pdo);
}

// ---------- Dashboard data ----------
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

            <p><a href="index.php?section=members&action=add">Add Member</a></p>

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

    <?php elseif ($section === 'users'): ?>

        <h2>User Accounts</h2>

        <?php if ($msg): ?>
            <p><?= htmlspecialchars($msg) ?></p>
        <?php endif; ?>
        <?php if ($error): ?>
            <p><strong><?= htmlspecialchars($error) ?></strong></p>
        <?php endif; ?>

        <?php if (count($users) === 0): ?>
            <p>No user accounts yet. Accounts are created when you add a member.</p>
        <?php else: ?>
            <table border="1" cellpadding="5">
                <tr>
                    <th>ID</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Member</th>
                    <th>Role</th>
                    <th>Member Status</th>
                    <th>Account Status</th>
                    <th>Actions</th>
                </tr>
                <?php foreach ($users as $u): ?>
                    <?php $is_self_user = ((int)$u['user_id'] === (int)$_SESSION['user_id']); ?>
                    <tr>
                        <td><?= (int)$u['user_id'] ?></td>
                        <td><?= htmlspecialchars($u['user_username']) ?></td>
                        <td><?= htmlspecialchars($u['user_email']) ?></td>
                        <td><?= htmlspecialchars($u['member_first_name'] . ' ' . $u['member_last_name']) ?></td>
                        <td><?= htmlspecialchars($u['member_role']) ?></td>
                        <td><?= htmlspecialchars($u['member_status']) ?></td>
                        <td><?= htmlspecialchars($u['user_status']) ?></td>
                        <td>
                            <?php if ($is_self_user): ?>
                                (your account)
                            <?php else: ?>
                                <form method="POST" action="index.php?section=users" style="display:inline;">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                                    <?php if ($u['user_status'] === 'active'): ?>
                                        <button type="submit" name="form_action" value="lock">Lock</button>
                                        <button type="submit" name="form_action" value="deactivate">Deactivate</button>
                                    <?php elseif ($u['user_status'] === 'locked'): ?>
                                        <button type="submit" name="form_action" value="unlock">Unlock</button>
                                        <button type="submit" name="form_action" value="deactivate">Deactivate</button>
                                    <?php else: ?>
                                        <button type="submit" name="form_action" value="activate">Activate</button>
                                    <?php endif; ?>
                                </form>
                                <br>
                                <form method="POST" action="index.php?section=users" style="display:inline;">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                                    <input type="hidden" name="form_action" value="reset_password">
                                    <input type="text" name="new_password" placeholder="New temporary password"
                                           minlength="8" maxlength="72" autocomplete="off" required>
                                    <button type="submit">Reset Password</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
            <p>A locked or inactive account cannot log in. Use Change Password to change your own password.</p>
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