<?php
/**
 * User Management Module
 */
$pageTitle = 'User Management';
$activeNav = 'users';
$customCss = 'users.css?v=' . time();
$customJs = 'users.js?v=' . time();

require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireAdminAuth();

$db = getDB();
$currentAdminId = (int)$_SESSION['user_id'];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Create New User
    if ($action === 'create_user') {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $contactNumber = trim($_POST['contact_number'] ?? '');
        $role = $_POST['role'] ?? 'Receptionist';
        $status = $_POST['status'] ?? 'Active';
        $password = $_POST['password'] ?? '';

        if (empty($fullName) || empty($username) || empty($email) || empty($password)) {
            set_flash('error', 'Name, username, email, and password are required.');
        } elseif (strlen($password) < 6) {
            set_flash('error', 'Password must be at least 6 characters.');
        } else {
            try {
                $chk = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
                $chk->execute([$username, $email]);
                if ($chk->fetch()) {
                    set_flash('error', 'Username or email is already registered.');
                } else {
                    $db->beginTransaction();

                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $db->prepare("
                        INSERT INTO users (full_name, username, email, contact_number, password_hash, role, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$fullName, $username, $email, $contactNumber, $hash, $role, $status]);
                    $newId = (int)$db->lastInsertId();

                    if ($role === 'Dentist') {
                        $schedStmt = $db->prepare("
                            INSERT INTO dentist_schedules (dentist_id, day_of_week, start_time, end_time, slot_duration_minutes)
                            VALUES (?, 'Monday', '09:00:00', '17:00:00', 30)
                        ");
                        $schedStmt->execute([$newId]);
                    }

                    if ($role === 'Patient') {
                        $chkPt = $db->prepare("SELECT id, user_id FROM patients WHERE email = ? LIMIT 1");
                        $chkPt->execute([$email]);
                        $existingPt = $chkPt->fetch();

                        if ($existingPt) {
                            if (empty($existingPt['user_id'])) {
                                $db->prepare("UPDATE patients SET user_id = ? WHERE id = ?")->execute([$newId, $existingPt['id']]);
                            }
                        } else {
                            $parts = explode(' ', $fullName, 2);
                            $firstName = $parts[0];
                            $lastName = $parts[1] ?? 'Patient';

                            $year = date('Y');
                            $nextPtNum = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM patients")->fetchColumn();
                            $patientCode = sprintf("PT-%s-%04d", $year, $nextPtNum);

                            $insPt = $db->prepare("
                                INSERT INTO patients (
                                    patient_code, user_id, first_name, last_name,
                                    date_of_birth, gender, contact_number, email, address, is_archived, created_by
                                ) VALUES (?, ?, ?, ?, '1995-01-01', 'Other', ?, ?, 'Registered via User Management', 0, ?)
                            ");
                            $insPt->execute([$patientCode, $newId, $firstName, $lastName, $contactNumber, $email, $currentAdminId]);
                            $newPtId = (int)$db->lastInsertId();

                            $db->prepare("
                                INSERT INTO medical_histories (patient_id, allergies, existing_conditions)
                                VALUES (?, 'None reported', 'None reported')
                            ")->execute([$newPtId]);
                        }
                    }

                    $db->commit();
                    log_activity('USER_CREATE', 'users', $newId, "Created user: {$username} ({$role})");
                    set_flash('success', "User {$fullName} added.");
                    header("Location: users.php");
                    exit;
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log("Create user error: " . $e->getMessage());
                set_flash('error', 'Failed to create user account.');
            }
        }
    }

    // 2. Update User Information
    elseif ($action === 'update_user') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $contactNumber = trim($_POST['contact_number'] ?? '');
        $role = $_POST['role'] ?? 'Receptionist';
        $status = $_POST['status'] ?? 'Active';

        if ($userId === $currentAdminId) {
            $role = 'Admin';
            $status = 'Active';
        }

        $chk = $db->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
        $chk->execute([$username, $email, $userId]);
        if ($chk->fetch()) {
            set_flash('error', 'Username or email is already used by another account.');
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE users 
                    SET full_name = ?, username = ?, email = ?, contact_number = ?, role = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([$fullName, $username, $email, $contactNumber, $role, $status, $userId]);

                if ($role === 'Patient') {
                    $chkPt = $db->prepare("SELECT id FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
                    $chkPt->execute([$userId, $email]);
                    $existingPt = $chkPt->fetch();

                    $parts = explode(' ', $fullName, 2);
                    $firstName = $parts[0];
                    $lastName = $parts[1] ?? 'Patient';

                    if ($existingPt) {
                        $db->prepare("
                            UPDATE patients 
                            SET user_id = ?, first_name = ?, last_name = ?, email = ?, contact_number = ?
                            WHERE id = ?
                        ")->execute([$userId, $firstName, $lastName, $email, $contactNumber, $existingPt['id']]);
                    } else {
                        $year = date('Y');
                        $nextPtNum = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM patients")->fetchColumn();
                        $patientCode = sprintf("PT-%s-%04d", $year, $nextPtNum);

                        $insPt = $db->prepare("
                            INSERT INTO patients (
                                patient_code, user_id, first_name, last_name,
                                date_of_birth, gender, contact_number, email, address, is_archived, created_by
                            ) VALUES (?, ?, ?, ?, '1995-01-01', 'Other', ?, ?, 'Registered via User Management', 0, ?)
                        ");
                        $insPt->execute([$patientCode, $userId, $firstName, $lastName, $contactNumber, $email, $currentAdminId]);
                        $newPtId = (int)$db->lastInsertId();

                        $db->prepare("
                            INSERT INTO medical_histories (patient_id, allergies, existing_conditions)
                            VALUES (?, 'None reported', 'None reported')
                        ")->execute([$newPtId]);
                    }
                }

                log_activity('USER_UPDATE', 'users', $userId, "Updated user: {$username} ({$role}, {$status})");
                set_flash('success', "Updated {$fullName}.");
                header("Location: users.php");
                exit;
            } catch (Exception $e) {
                error_log("Update user error: " . $e->getMessage());
                set_flash('error', 'Failed to update user details.');
            }
        }
    }

    // 3. Toggle Account Status
    elseif ($action === 'toggle_status') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $newStatus = ($_POST['current_status'] === 'Active') ? 'Inactive' : 'Active';

        if ($userId === $currentAdminId) {
            set_flash('error', 'Cannot deactivate your own administrator account.');
        } else {
            $stmt = $db->prepare("UPDATE users SET status = ? WHERE id = ?");
            $stmt->execute([$newStatus, $userId]);

            log_activity('USER_STATUS_CHANGE', 'users', $userId, "Changed status to {$newStatus}");
            set_flash('success', "Account status set to {$newStatus}.");
            header("Location: users.php");
            exit;
        }
    }

    // 4. Reset Password
    elseif ($action === 'reset_password') {
        $userId = (int)($_POST['user_id'] ?? 0);
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (strlen($newPassword) < 6) {
            set_flash('error', 'Password must be at least 6 characters.');
        } elseif ($newPassword !== $confirmPassword) {
            set_flash('error', 'Passwords do not match.');
        } else {
            $hash = password_hash($newPassword, PASSWORD_BCRYPT);
            $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $stmt->execute([$hash, $userId]);

            log_activity('PASSWORD_RESET', 'users', $userId, "Reset password for user ID: {$userId}");
            set_flash('success', 'Password reset.');
            header("Location: users.php");
            exit;
        }
    }

    // 5. Archive User (soft delete)
    elseif ($action === 'delete_user') {
        $userId = (int)($_POST['user_id'] ?? 0);

        if ($userId <= 0) {
            set_flash('error', 'Invalid user selected.');
        } elseif ($userId === $currentAdminId) {
            set_flash('error', 'Cannot archive your own administrator account.');
        } else {
            try {
                $uStmt = $db->prepare("SELECT full_name, username, role FROM users WHERE id = ?");
                $uStmt->execute([$userId]);
                $targetUser = $uStmt->fetch();

                if (!$targetUser) {
                    set_flash('error', 'User not found.');
                } else {
                    $archStmt = $db->prepare("UPDATE users SET status = 'Archived' WHERE id = ?");
                    $archStmt->execute([$userId]);

                    log_activity('USER_ARCHIVE', 'users', $userId, "Archived user: {$targetUser['username']} ({$targetUser['role']})");
                    set_flash('success', "Moved {$targetUser['full_name']} to Archived.");
                    header("Location: users.php");
                    exit;
                }
            } catch (Exception $e) {
                error_log("Archive user error: " . $e->getMessage());
                set_flash('error', 'Unable to archive user account.');
            }
        }
        header("Location: users.php");
        exit;
    }

    // 6. Restore Archived User
    elseif ($action === 'restore_user') {
        $userId = (int)($_POST['user_id'] ?? 0);

        if ($userId <= 0) {
            set_flash('error', 'Invalid user selected.');
        } else {
            try {
                $uStmt = $db->prepare("SELECT full_name, username, role FROM users WHERE id = ?");
                $uStmt->execute([$userId]);
                $targetUser = $uStmt->fetch();

                if (!$targetUser) {
                    set_flash('error', 'User not found.');
                } else {
                    $resStmt = $db->prepare("UPDATE users SET status = 'Active' WHERE id = ?");
                    $resStmt->execute([$userId]);

                    log_activity('USER_RESTORE', 'users', $userId, "Restored user: {$targetUser['username']} ({$targetUser['role']})");
                    set_flash('success', "Restored {$targetUser['full_name']} to Active.");
                    header("Location: users.php?view=archived");
                    exit;
                }
            } catch (Exception $e) {
                error_log("Restore user error: " . $e->getMessage());
                set_flash('error', 'Unable to restore user account.');
            }
        }
        header("Location: users.php?view=archived");
        exit;
    }
}

require_once __DIR__ . '/../shared/header.php';

// Fetch all users with connected patient profile, dentist appointment/schedule counts, and cashier payment counts
$stmt = $db->query("
    SELECT u.id, u.full_name, u.username, u.email, u.contact_number, u.role, u.status, u.created_at,
           (SELECT p.patient_code FROM patients p WHERE p.user_id = u.id ORDER BY p.id ASC LIMIT 1) AS linked_patient_code,
           (SELECT COUNT(*) FROM appointments a WHERE a.dentist_id = u.id) AS dentist_appt_count,
           (SELECT COUNT(*) FROM dentist_schedules ds WHERE ds.dentist_id = u.id AND ds.is_active = 1) AS dentist_sched_count,
           (SELECT COUNT(*) FROM payments pay WHERE pay.cashier_id = u.id AND pay.status = 'Valid') AS cashier_pay_count
    FROM users u
    ORDER BY u.id ASC
");
$users = $stmt->fetchAll();

$initialView = (isset($_GET['view']) && $_GET['view'] === 'archived') ? 'archived' : 'active';

// Count roles & status for summary tiles and filter pills
$roleCounts = [
    'All' => 0,
    'Admin' => 0,
    'Dentist' => 0,
    'Receptionist' => 0,
    'Cashier' => 0,
    'Patient' => 0,
];
$activeCount = 0;
$inactiveCount = 0;
$archivedCount = 0;

foreach ($users as $u) {
    $uStatus = $u['status'] ?? '';
    if ($uStatus === 'Archived') {
        $archivedCount++;
        continue;
    }
    $roleCounts['All']++;
    if (isset($roleCounts[$u['role']])) {
        $roleCounts[$u['role']]++;
    }
    if ($uStatus === 'Active') {
        $activeCount++;
    } else {
        $inactiveCount++;
    }
}
$nonArchivedCount = $roleCounts['All'];
$staffCount = $roleCounts['Admin'] + $roleCounts['Dentist'] + $roleCounts['Receptionist'] + $roleCounts['Cashier'];
?>

<script>
document.body.setAttribute('data-current-user-id', '<?= $currentAdminId ?>');
document.body.setAttribute('data-initial-view', '<?= $initialView ?>');
</script>

<!-- User Summary Tiles -->
<div class="users-metrics-grid">
    <div class="user-metric-card">
        <div class="user-metric-info">
            <span class="user-metric-label">Total Users</span>
            <div class="user-metric-value"><?= number_format(count($users)) ?></div>
        </div>
        <div class="user-metric-icon">
            <span class="material-symbols-outlined">groups</span>
        </div>
    </div>

    <div class="user-metric-card">
        <div class="user-metric-info">
            <span class="user-metric-label">Active Users</span>
            <div class="user-metric-value"><?= number_format($activeCount) ?></div>
        </div>
        <div class="user-metric-icon">
            <span class="material-symbols-outlined">check_circle</span>
        </div>
    </div>

    <div class="user-metric-card">
        <div class="user-metric-info">
            <span class="user-metric-label">Clinic Staff</span>
            <div class="user-metric-value"><?= number_format($staffCount) ?></div>
        </div>
        <div class="user-metric-icon">
            <span class="material-symbols-outlined">badge</span>
        </div>
    </div>

    <div class="user-metric-card">
        <div class="user-metric-info">
            <span class="user-metric-label">Patient Accounts</span>
            <div class="user-metric-value"><?= number_format($roleCounts['Patient']) ?></div>
        </div>
        <div class="user-metric-icon">
            <span class="material-symbols-outlined">person</span>
        </div>
    </div>
</div>

<div class="card users-card">
    <!-- Top Header -->
    <div class="users-header">
        <div>
            <h2 class="users-title">User Management</h2>
            <p class="users-subtitle" id="usersSubtitleCount" data-total="<?= $nonArchivedCount ?>" data-archived="<?= $archivedCount ?>"><?= $nonArchivedCount ?> registered accounts across clinic roles</p>
        </div>
        <button type="button" class="btn btn-primary" onclick="openAddUserModal()">
            <span class="material-symbols-outlined" style="font-size:18px;">person_add</span>
            <span>Add User</span>
        </button>
    </div>

    <!-- Search & Role Filter Toolbar -->
    <div class="users-toolbar">
        <div class="users-search-box">
            <span class="material-symbols-outlined">search</span>
            <input type="text" id="userSearchInput" class="form-control search-input" placeholder="Search name, username, email..." oninput="applyUserFilters()">
        </div>

        <div class="users-view-pills" id="userViewPills">
            <button type="button" class="user-view-pill <?= $initialView === 'active' ? 'active' : '' ?>" data-view="active" onclick="setUserViewFilter(this)">
                <span>Accounts</span>
                <span class="user-view-pill-count"><?= $nonArchivedCount ?></span>
            </button>
            <button type="button" class="user-view-pill <?= $initialView === 'archived' ? 'active' : '' ?>" data-view="archived" onclick="setUserViewFilter(this)">
                <span>Archived</span>
                <span class="user-view-pill-count"><?= $archivedCount ?></span>
            </button>
        </div>

        <div class="users-filter-box">
            <select id="userRoleFilter" class="form-select user-role-select" onchange="applyUserFilters()">
                <?php foreach ($roleCounts as $roleKey => $count): ?>
                    <option value="<?= $roleKey === 'All' ? '' : htmlspecialchars($roleKey) ?>">
                        <?= htmlspecialchars($roleKey) ?> (<?= $count ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- Users Data Table -->
    <div class="table-responsive">
        <table class="data-table" id="usersTable">
            <thead>
                <tr>
                    <th>Account</th>
                    <th>Contact</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Joined</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="6" class="users-empty">No user accounts found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                        <?php
                            $isSelf = ((int)$u['id'] === $currentAdminId);
                            $isArchivedUser = (($u['status'] ?? '') === 'Archived');
                        ?>
                        <tr data-role="<?= htmlspecialchars($u['role']) ?>" data-status="<?= htmlspecialchars($u['status']) ?>">
                            <td>
                                <div class="user-cell">
                                    <div class="user-avatar-badge">
                                        <?= htmlspecialchars(strtoupper(substr($u['full_name'], 0, 1))) ?>
                                    </div>
                                    <div>
                                        <div class="user-cell-name" <?= $u['role'] === 'Dentist' ? 'style="color:var(--primary);"' : '' ?>>
                                            <?= htmlspecialchars($u['full_name']) ?>
                                            <?php if ($isSelf): ?>
                                                <span class="self-account-tag">You</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="user-cell-sub">@<?= htmlspecialchars($u['username']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="user-cell-primary"><?= htmlspecialchars($u['email']) ?></div>
                                <div class="user-cell-sub"><?= !empty($u['contact_number']) ? htmlspecialchars($u['contact_number']) : 'No phone' ?></div>
                            </td>
                            <td>
                                <span class="badge badge-<?= strtolower($u['role']) ?>">
                                    <?= htmlspecialchars($u['role']) ?>
                                </span>
                                <?php if ($u['role'] === 'Patient' && !empty($u['linked_patient_code'])): ?>
                                    <div class="user-cell-sub" style="margin-top:4px;">
                                        <a href="../patients/patients.php?search=<?= urlencode($u['linked_patient_code']) ?>"
                                           style="font-family:monospace;font-size:11px;color:var(--primary);text-decoration:none;"
                                           title="View linked patient profile">
                                            <?= htmlspecialchars($u['linked_patient_code']) ?>
                                        </a>
                                    </div>
                                <?php elseif ($u['role'] === 'Dentist'): ?>
                                    <div class="user-cell-sub" style="margin-top:4px;">
                                        <a href="../appointments/appointments.php?dentist_id=<?= (int)$u['id'] ?>"
                                           style="font-size:11.5px;color:var(--primary);text-decoration:none;"
                                           title="View dentist appointments">
                                            <?= (int)$u['dentist_appt_count'] ?> visits
                                        </a>
                                        <span>&bull;</span>
                                        <a href="../schedules/schedules.php?dentist_id=<?= (int)$u['id'] ?>"
                                           style="font-size:11.5px;color:var(--text-secondary);text-decoration:none;"
                                           title="View dentist schedules">
                                            <?= (int)$u['dentist_sched_count'] ?> days
                                        </a>
                                    </div>
                                <?php elseif ($u['role'] === 'Cashier'): ?>
                                    <div class="user-cell-sub" style="margin-top:4px;">
                                        <a href="../reports/reports.php?type=financial_collections"
                                           style="font-size:11.5px;color:var(--primary);text-decoration:none;"
                                           title="View cashier collections report">
                                            <?= (int)$u['cashier_pay_count'] ?> payments logged
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-<?= strtolower($u['status']) ?>">
                                    <?= htmlspecialchars($u['status']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="user-cell-sub"><?= date('M j, Y', strtotime($u['created_at'])) ?></span>
                            </td>
                            <td>
                                <div class="table-action-group">
                                    <?php if ($isArchivedUser): ?>
                                        <form method="POST" action="users.php" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="restore_user">
                                            <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                            <button type="submit" class="action-btn action-btn-restore" title="Restore user account">
                                                <span class="material-symbols-outlined">restore_from_trash</span>
                                                <span>Restore</span>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button"
                                                class="action-btn"
                                                title="Edit user"
                                                onclick='openEditUserModal(<?= htmlspecialchars(json_encode($u), ENT_QUOTES, "UTF-8") ?>)'>
                                            <span class="material-symbols-outlined">edit</span>
                                            <span>Edit</span>
                                        </button>

                                        <button type="button"
                                                class="action-btn"
                                                title="Reset password"
                                                onclick="openResetPasswordModal(<?= (int)$u['id'] ?>, '<?= htmlspecialchars(addslashes($u['full_name']), ENT_QUOTES, 'UTF-8') ?>')">
                                            <span class="material-symbols-outlined">key</span>
                                        </button>

                                        <?php if (!$isSelf): ?>
                                            <form method="POST" action="users.php" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <input type="hidden" name="current_status" value="<?= htmlspecialchars($u['status']) ?>">
                                                <button type="submit"
                                                        class="action-btn"
                                                        title="<?= $u['status'] === 'Active' ? 'Deactivate user' : 'Activate user' ?>">
                                                    <span class="material-symbols-outlined">
                                                        <?= $u['status'] === 'Active' ? 'person_off' : 'person_check' ?>
                                                    </span>
                                                </button>
                                            </form>

                                            <button type="button"
                                                    class="action-btn action-btn-danger"
                                                    title="Move user to Archived"
                                                    onclick="openDeleteUserModal(<?= (int)$u['id'] ?>, '<?= htmlspecialchars(addslashes($u['full_name']), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes($u['username']), ENT_QUOTES, 'UTF-8') ?>')">
                                                <span class="material-symbols-outlined">delete</span>
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="usersFilterEmptyRow" style="display:none;">
                        <td colspan="6" class="users-empty">No user accounts match the selected filter.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL 1: ADD USER -->
<div class="modal-overlay" id="addUserModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Add User</h3>
                <p class="modal-subtitle">Create a new staff or patient account</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('addUserModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="users.php" id="addUserForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_user">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Full Name *</label>
                        <input type="text" name="full_name" class="form-control" placeholder="Dr. Jane Doe" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Username *</label>
                        <input type="text" name="username" class="form-control" placeholder="jdoe" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Email Address *</label>
                        <input type="email" name="email" class="form-control" placeholder="user@docclinic.com" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Contact Number</label>
                        <input type="text" name="contact_number" class="form-control" placeholder="+63 917 123 4567">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Role *</label>
                        <select name="role" class="form-select" required>
                            <option value="Receptionist">Receptionist</option>
                            <option value="Dentist">Dentist</option>
                            <option value="Cashier">Cashier</option>
                            <option value="Patient">Patient</option>
                            <option value="Admin">Admin</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Status *</label>
                        <select name="status" class="form-select" required>
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Password *</label>
                    <input type="password" name="password" class="form-control" placeholder="Minimum 6 characters" minlength="6" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('addUserModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">person_add</span>
                    <span>Add User</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: EDIT USER -->
<div class="modal-overlay" id="editUserModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Edit User</h3>
                <p class="modal-subtitle">Update profile details and role permissions</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('editUserModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="users.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_user">
            <input type="hidden" name="user_id" id="edit_user_id">
            <div class="modal-body">
                <div id="selfEditWarning" class="self-edit-notice" style="display:none;">
                    <span class="material-symbols-outlined" style="font-size:16px;">lock</span>
                    <span>Role and status are locked on your active administrator account.</span>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Full Name *</label>
                        <input type="text" name="full_name" id="edit_full_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Username *</label>
                        <input type="text" name="username" id="edit_username" class="form-control" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Email Address *</label>
                        <input type="email" name="email" id="edit_email" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Contact Number</label>
                        <input type="text" name="contact_number" id="edit_contact_number" class="form-control">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">Role *</label>
                        <select name="role" id="edit_role" class="form-select" required>
                            <option value="Receptionist">Receptionist</option>
                            <option value="Dentist">Dentist</option>
                            <option value="Cashier">Cashier</option>
                            <option value="Patient">Patient</option>
                            <option value="Admin">Admin</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">Status *</label>
                        <select name="status" id="edit_status" class="form-select" required>
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('editUserModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">check</span>
                    <span>Save Changes</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: RESET PASSWORD -->
<div class="modal-overlay" id="resetPasswordModal">
    <div class="modal-box">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Reset Password</h3>
                <p class="modal-subtitle">Set a new password for <strong id="reset_user_name_display">User</strong></p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('resetPasswordModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="users.php" onsubmit="return validateResetPasswordForm()">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="user_id" id="reset_user_id">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">New Password *</label>
                    <input type="password" name="new_password" id="new_password" class="form-control" placeholder="Minimum 6 characters" minlength="6" required>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Confirm Password *</label>
                    <input type="password" name="confirm_password" id="confirm_password" class="form-control" placeholder="Re-enter password" minlength="6" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('resetPasswordModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">lock_reset</span>
                    <span>Update Password</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 4: DELETE USER -->
<div class="modal-overlay" id="deleteUserModal">
    <div class="modal-box" style="max-width:440px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Archive User Account</h3>
                <p class="modal-subtitle">This account will be moved to Archived and can be restored anytime</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('deleteUserModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="users.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_user">
            <input type="hidden" name="user_id" id="delete_user_id">
            <div class="modal-body">
                <div class="delete-confirm-box">
                    <div class="delete-target-name" id="delete_user_name_display">User Name</div>
                    <div class="delete-target-sub" id="delete_user_username_display">@username</div>
                </div>
                <p class="delete-warning-text">
                    Are you sure you want to delete this account? It will be moved to the Archived tab where you can restore it later.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('deleteUserModal')">Cancel</button>
                <button type="submit" class="btn btn-danger">
                    <span class="material-symbols-outlined" style="font-size:18px;">delete</span>
                    <span>Move to Archived</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
