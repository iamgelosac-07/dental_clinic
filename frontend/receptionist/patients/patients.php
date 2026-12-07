<?php
/**
 * Receptionist Role - Patient List & Directory Module
 * Location: dental_clinic/frontend/receptionist/patients/patients.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();
$receptionistId = get_auth_user_id();

// Parameters
$searchQuery = trim($_GET['search'] ?? '');
$filterStatus = $_GET['status'] ?? 'Active'; // 'Active', 'Archived', 'All'
$sortBy       = $_GET['sort'] ?? 'name_asc';

// Handle POST actions (Archive / Restore)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'archive_patient') {
        $patientId = (int)($_POST['patient_id'] ?? 0);
        $stmt = $db->prepare("UPDATE patients SET is_archived = 1 WHERE id = ?");
        $stmt->execute([$patientId]);
        log_activity('PATIENT_ARCHIVE', 'patients', $patientId, "Receptionist archived patient record ID {$patientId}");
        set_flash('success', 'Patient record has been archived.');
        header("Location: patients.php?status=Active");
        exit;
    } elseif ($action === 'restore_patient') {
        $patientId = (int)($_POST['patient_id'] ?? 0);
        $stmt = $db->prepare("UPDATE patients SET is_archived = 0 WHERE id = ?");
        $stmt->execute([$patientId]);
        log_activity('PATIENT_RESTORE', 'patients', $patientId, "Receptionist restored patient record ID {$patientId}");
        set_flash('success', 'Patient record has been restored to active list.');
        header("Location: patients.php?status=Archived");
        exit;
    }
}

// Build SQL query
$sql = "
    SELECT p.*, mh.blood_type, mh.allergies, mh.existing_conditions,
           (SELECT COUNT(*) FROM appointments a WHERE a.patient_id = p.id) AS total_appointments,
           (
               SELECT a.appointment_date 
               FROM appointments a 
               WHERE a.patient_id = p.id AND a.appointment_date >= CURRENT_DATE AND a.status NOT IN ('Cancelled', 'Completed')
               ORDER BY a.appointment_date ASC, a.start_time ASC 
               LIMIT 1
           ) AS next_visit_date
    FROM patients p
    LEFT JOIN medical_histories mh ON mh.patient_id = p.id
    WHERE 1=1
";
$params = [];

if ($filterStatus === 'Active') {
    $sql .= " AND p.is_archived = 0";
} elseif ($filterStatus === 'Archived') {
    $sql .= " AND p.is_archived = 1";
}

if (!empty($searchQuery)) {
    $sql .= " AND (p.first_name LIKE ? OR p.last_name LIKE ? OR p.patient_code LIKE ? OR p.contact_number LIKE ? OR p.email LIKE ?)";
    $like = "%{$searchQuery}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

// Sorting
switch ($sortBy) {
    case 'name_desc':
        $sql .= " ORDER BY p.last_name DESC, p.first_name DESC";
        break;
    case 'id_desc':
        $sql .= " ORDER BY p.id DESC";
        break;
    case 'id_asc':
        $sql .= " ORDER BY p.id ASC";
        break;
    case 'name_asc':
    default:
        $sql .= " ORDER BY p.last_name ASC, p.first_name ASC";
        break;
}

$stmt = $db->prepare($sql);
$stmt->execute($params);
$patients = $stmt->fetchAll();

$pageTitle = 'Patient Management — Directory';
$activeNav = 'patients';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Patient Management Module Sub-Navigation -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/patients/patients.php" class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">groups</span>
            <span>Patient Directory (<?= count($patients) ?>)</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/patients/register.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">person_add</span>
            <span>Register New Patient</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/records/records.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">folder_shared</span>
            <span>Patient Records (Limited Access)</span>
        </a>
    </div>
</div>

<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div>
            <h3 style="font-size: 16px; font-weight: 700;">Patient Records Directory (<?= count($patients) ?>)</h3>
            <p style="font-size: 13px; color: var(--text-secondary); margin-top: 2px;">
                Complete list of registered clinic patients across the shared database.
            </p>
        </div>
        <a href="<?= $baseUrl ?>receptionist/patients/register.php" class="btn btn-teal">
            <span class="material-symbols-outlined">person_add</span>
            <span>Register New Patient</span>
        </a>
    </div>

    <!-- Search & Filter Controls -->
    <div class="card-body" style="background: var(--bg-canvas); border-bottom: 1px solid var(--border); padding: 14px 20px;">
        <form method="GET" action="patients.php" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <div style="flex: 2; min-width: 220px;">
                <label class="form-label" style="font-size: 12px;">Search Patients</label>
                <div class="search-input-wrapper">
                    <span class="material-symbols-outlined">search</span>
                    <input type="text" name="search" class="form-control search-input" 
                           placeholder="Search by name, ID (e.g. PT-2026-001), phone, or email..." 
                           value="<?= htmlspecialchars($searchQuery) ?>">
                </div>
            </div>

            <div style="flex: 1; min-width: 140px;">
                <label class="form-label" style="font-size: 12px;">Status</label>
                <select name="status" class="form-control">
                    <option value="Active" <?= $filterStatus === 'Active' ? 'selected' : '' ?>>Active Records</option>
                    <option value="Archived" <?= $filterStatus === 'Archived' ? 'selected' : '' ?>>Archived</option>
                    <option value="All" <?= $filterStatus === 'All' ? 'selected' : '' ?>>All Records</option>
                </select>
            </div>

            <div style="flex: 1; min-width: 150px;">
                <label class="form-label" style="font-size: 12px;">Sort Order</label>
                <select name="sort" class="form-control">
                    <option value="name_asc" <?= $sortBy === 'name_asc' ? 'selected' : '' ?>>Name (A - Z)</option>
                    <option value="name_desc" <?= $sortBy === 'name_desc' ? 'selected' : '' ?>>Name (Z - A)</option>
                    <option value="id_desc" <?= $sortBy === 'id_desc' ? 'selected' : '' ?>>Newest Registered</option>
                    <option value="id_asc" <?= $sortBy === 'id_asc' ? 'selected' : '' ?>>Oldest Registered</option>
                </select>
            </div>

            <div style="display: flex; gap: 8px; align-items:center;">
                <button type="submit" class="btn btn-teal" style="height:42px; padding:0 16px; display:inline-flex; align-items:center; justify-content:center;">
                    <span class="material-symbols-outlined">filter_list</span>
                    <span>Filter</span>
                </button>
                <a href="patients.php" class="btn btn-secondary" style="height:42px; padding:0 12px; display:inline-flex; align-items:center; justify-content:center;" title="Reset Filters">
                    <span class="material-symbols-outlined">restart_alt</span>
                </a>
            </div>
        </form>
    </div>

    <!-- Data Table -->
    <div class="card-body" style="padding: 0;">
        <?php if (empty($patients)): ?>
            <div style="padding: 50px 20px; text-align: center; color: var(--text-muted);">
                <span class="material-symbols-outlined" style="font-size: 48px; opacity: 0.5;">person_search</span>
                <p style="margin-top: 12px; font-size: 15px; font-weight: 600;">No patient records found.</p>
                <p style="font-size: 13px; margin-top: 4px;">Click "Register New Patient" to add an individual to the system.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Patient ID</th>
                            <th>Patient Full Name</th>
                            <th>Age / Sex</th>
                            <th>Contact Information</th>
                            <th>Medical Alerts</th>
                            <th>Total Visits</th>
                            <th>Next Visit</th>
                            <th>Status</th>
                            <th style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($patients as $p): 
                            $age = '';
                            if (!empty($p['date_of_birth'])) {
                                $dob = new DateTime($p['date_of_birth']);
                                $now = new DateTime();
                                $age = $now->diff($dob)->y . 'y';
                            }
                            $fullName = trim($p['first_name'] . ' ' . ($p['middle_name'] ? $p['middle_name'] . ' ' : '') . $p['last_name']);
                            $hasAllergy = !empty($p['allergies']) && strtolower(trim($p['allergies'])) !== 'none' && strtolower(trim($p['allergies'])) !== 'none reported';
                        ?>
                        <tr>
                            <td style="font-family: monospace; font-weight: 700; color: var(--primary);">
                                <?= htmlspecialchars($p['patient_code']) ?>
                            </td>
                            <td>
                                <div style="font-weight: 700; color: var(--text-primary); font-size: 13px;">
                                    <?= htmlspecialchars($fullName) ?>
                                </div>
                                <div style="display:flex; align-items:center; gap:6px;">
                                    <span style="font-size: 11px; color: var(--text-muted);">
                                        DOB: <?= htmlspecialchars($p['date_of_birth']) ?>
                                    </span>
                                    <?php if (!empty($p['user_id'])): ?>
                                        <span class="badge" style="font-size:9px; padding:1px 5px; background:#f3e8ff; color:#6d28d9; font-weight:700;">Online Portal</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="font-size: 12px;">
                                <span><?= htmlspecialchars($age) ?></span>
                                <span style="color: var(--text-muted);">•</span>
                                <span><?= htmlspecialchars($p['gender']) ?></span>
                            </td>
                            <td style="font-size: 12px;">
                                <div><span class="material-symbols-outlined" style="font-size: 13px; vertical-align: text-bottom; color: var(--text-muted);">call</span> <?= htmlspecialchars($p['contact_number']) ?></div>
                                <?php if (!empty($p['email'])): ?>
                                    <div style="font-size: 11px; color: var(--text-muted);"><?= htmlspecialchars($p['email']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($hasAllergy): ?>
                                    <span class="medical-chip danger" title="<?= htmlspecialchars($p['allergies']) ?>">
                                        <span class="material-symbols-outlined" style="font-size: 11px;">warning</span>
                                        <?= htmlspecialchars(substr($p['allergies'], 0, 14)) ?>
                                    </span>
                                <?php elseif (!empty($p['existing_conditions']) && strtolower($p['existing_conditions']) !== 'none'): ?>
                                    <span class="medical-chip warning">
                                        <?= htmlspecialchars(substr($p['existing_conditions'], 0, 14)) ?>
                                    </span>
                                <?php else: ?>
                                    <span style="font-size: 12px; color: var(--text-muted);">None</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size: 13px; font-weight: 600; text-align: center;">
                                <?= $p['total_appointments'] ?>
                            </td>
                            <td style="font-size: 12px;">
                                <?php if (!empty($p['next_visit_date'])): ?>
                                    <span style="color: var(--teal); font-weight: 700;">
                                        <?= date('M d, Y', strtotime($p['next_visit_date'])) ?>
                                    </span>
                                <?php else: ?>
                                    <span style="color: var(--text-muted);">None</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($p['is_archived']): ?>
                                    <span class="badge badge-draft">Archived</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Active</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right; white-space: nowrap;">
                                <div style="display: inline-flex; gap: 6px;">
                                    <a href="profile.php?id=<?= $p['id'] ?>" class="btn btn-teal btn-sm" title="View & Edit Profile">
                                        <span class="material-symbols-outlined" style="font-size: 15px;">account_box</span>
                                        <span>Profile</span>
                                    </a>
                                    <?php if ($p['is_archived']): ?>
                                        <form method="POST" action="patients.php" style="margin: 0;" onsubmit="return confirm('Restore this patient to active list?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="restore_patient">
                                            <input type="hidden" name="patient_id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm" title="Restore Patient">
                                                <span class="material-symbols-outlined" style="font-size: 15px;">unarchive</span>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="patients.php" style="margin: 0;" onsubmit="return confirm('Are you sure you want to archive this patient record?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="archive_patient">
                                            <input type="hidden" name="patient_id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm" title="Archive Patient">
                                                <span class="material-symbols-outlined" style="font-size: 15px;">archive</span>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
