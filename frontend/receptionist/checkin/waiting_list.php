<?php
/**
 * Receptionist Waiting Patients Module
 * Location: dental_clinic/frontend/receptionist/checkin/waiting_list.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();
$currentUserId = get_auth_user_id();
$todayDate = date('Y-m-d');

// Process-First Status Transitions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'call_in') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $appt = $db->prepare("SELECT a.*, p.first_name, p.last_name FROM appointments a JOIN patients p ON a.patient_id = p.id WHERE a.id = ?");
        $appt->execute([$apptId]);
        $row = $appt->fetch();

        if ($row && $row['status'] === 'Checked-in') {
            $db->beginTransaction();
            try {
                $upd = $db->prepare("UPDATE appointments SET status = 'In Progress' WHERE id = ?");
                $upd->execute([$apptId]);

                $hist = $db->prepare("
                    INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                    VALUES (?, 'Checked-in', 'In Progress', ?, 'Patient called in from waiting area to clinic operatory')
                ");
                $hist->execute([$apptId, $currentUserId]);

                $db->commit();
                log_activity('WAITING_CALL_IN', 'appointments', $apptId, "Called {$row['appointment_code']} into operatory");
                set_flash('success', "Patient {$row['first_name']} {$row['last_name']} called into consultation (Status: In Progress).");
                header("Location: waiting_list.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Status update failed: ' . $e->getMessage());
            }
        }
    } elseif ($action === 'finish_visit') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $appt = $db->prepare("SELECT a.*, p.first_name, p.last_name FROM appointments a JOIN patients p ON a.patient_id = p.id WHERE a.id = ?");
        $appt->execute([$apptId]);
        $row = $appt->fetch();

        if ($row && in_array($row['status'], ['In Progress', 'Checked-in'])) {
            $db->beginTransaction();
            try {
                $upd = $db->prepare("UPDATE appointments SET status = 'Completed' WHERE id = ?");
                $upd->execute([$apptId]);

                $hist = $db->prepare("
                    INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                    VALUES (?, ?, 'Completed', ?, 'Checkout finished at front desk')
                ");
                $hist->execute([$apptId, $row['status'], $currentUserId]);

                $db->commit();
                if (function_exists('sync_appointment_bill')) {
                    sync_appointment_bill($apptId, $currentUserId);
                }
                log_activity('APPOINTMENT_COMPLETE', 'appointments', $apptId, "Completed {$row['appointment_code']}");
                set_flash('success', "Visit completed for {$row['first_name']} {$row['last_name']} and synced to Cashier Billing.");
                header("Location: waiting_list.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Completion failed: ' . $e->getMessage());
            }
        }
    }
}

// Fetch Currently Waiting Patients (Status: Checked-in or In Progress for Today)
$sql = "
    SELECT a.*, 
           p.patient_code, p.first_name, p.last_name, p.contact_number,
           mh.allergies, mh.existing_conditions,
           u.full_name AS dentist_name,
           cb.full_name AS checked_in_by_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    LEFT JOIN medical_histories mh ON mh.patient_id = p.id
    JOIN users u ON a.dentist_id = u.id
    LEFT JOIN users cb ON a.checked_in_by = cb.id
    WHERE a.appointment_date = ? 
      AND a.status IN ('Checked-in', 'In Progress')
    ORDER BY 
        CASE WHEN a.status = 'Checked-in' THEN 1 ELSE 2 END,
        a.check_in_time ASC
";
$stmt = $db->prepare($sql);
$stmt->execute([$todayDate]);
$activeWaitingQueue = $stmt->fetchAll();

// Group by doctor
$waitingByDoctor = [];
$totalWaiting = 0;
$totalInProgress = 0;

foreach ($activeWaitingQueue as $item) {
    if ($item['status'] === 'Checked-in') $totalWaiting++;
    if ($item['status'] === 'In Progress') $totalInProgress++;

    $doc = $item['dentist_name'];
    if (!isset($waitingByDoctor[$doc])) {
        $waitingByDoctor[$doc] = [];
    }
    $waitingByDoctor[$doc][] = $item;
}

$pageTitle = 'Check-in / Patient Visits — Waiting Queue';
$activeNav = 'checkin';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Check-in / Patient Visits Module Sub-Navigation -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/checkin/checkin.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">how_to_reg</span>
            <span>Check-in Desk &amp; Walk-ins</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/checkin/waiting_list.php" class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">hourglass_top</span>
            <span>Live Waiting Queue (<?= $totalWaiting ?>)</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/schedules/schedules.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">calendar_clock</span>
            <span>Dentist Schedules</span>
        </a>
    </div>
    <button type="button" class="btn btn-secondary btn-sm" onclick="location.reload()">
        <span class="material-symbols-outlined" style="font-size:16px;">refresh</span>
        <span>Refresh Queue</span>
    </button>
</div>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:var(--primary); font-size:28px;">hourglass_top</span>
                Clinic Waiting Queue
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Real-time patient lobby monitoring. Tracks elapsed wait times and operatory transitions.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <a href="checkin.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">how_to_reg</span>
                Check-in Desk
            </a>
            <button type="button" class="btn btn-secondary btn-sm" onclick="location.reload()" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">refresh</span>
                Refresh Queue
            </button>
        </div>
    </div>
</div>

<!-- Overview Stats -->
<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px; margin-bottom:20px;">
    <div class="card" style="padding:16px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Waiting in Lobby</div>
        <div style="font-size:26px; font-weight:800; color:#7c3aed; margin-top:4px;"><?= $totalWaiting ?> Patients</div>
        <span style="font-size:11px; color:var(--text-secondary);">Awaiting doctor call-in</span>
    </div>

    <div class="card" style="padding:16px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">In Consultation</div>
        <div style="font-size:26px; font-weight:800; color:#7c3aed; margin-top:4px;"><?= $totalInProgress ?> Patients</div>
        <span style="font-size:11px; color:var(--text-secondary);">Currently inside operatory</span>
    </div>

    <div class="card" style="padding:16px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Active Doctors on Duty</div>
        <div style="font-size:26px; font-weight:800; color:#7c3aed; margin-top:4px;"><?= count($waitingByDoctor) ?> Doctors</div>
        <span style="font-size:11px; color:var(--text-secondary);">Handling active queues</span>
    </div>
</div>

<?php if (empty($activeWaitingQueue)): ?>
    <div class="card" style="text-align:center; padding:60px 20px;">
        <div style="width:64px; height:64px; border-radius:50%; background:#f3e8ff; color:#7c3aed; display:inline-flex; align-items:center; justify-content:center; margin-bottom:14px;">
            <span class="material-symbols-outlined" style="font-size:32px;">check_circle</span>
        </div>
        <h3 style="font-size:18px; font-weight:800; color:var(--text-primary);">Reception Lobby is Clear</h3>
        <p style="font-size:13px; color:var(--text-secondary); max-width:420px; margin:6px auto 16px;">
            There are currently no patients waiting in the reception area or inside consultation rooms.
        </p>
        <a href="checkin.php" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
            <span class="material-symbols-outlined" style="font-size:16px;">how_to_reg</span>
            Go to Check-in Desk
        </a>
    </div>
<?php else: ?>
    <!-- Active Queue List -->
    <div style="display:flex; flex-direction:column; gap:16px;">
        <?php foreach ($waitingByDoctor as $docName => $doctorPatients): ?>
            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; border-bottom:1px solid var(--border); padding-bottom:10px;">
                    <div style="display:flex; align-items:center; gap:8px;">
                        <span class="material-symbols-outlined" style="color:var(--primary); font-size:22px;">clinical_notes</span>
                        <h2 style="font-size:16px; font-weight:800; color:var(--primary);">
                            <?= htmlspecialchars($docName) ?>'s Operatory Queue
                        </h2>
                    </div>
                    <span class="badge" style="background:#f3e8ff; color:#7c3aed; font-weight:700;">
                        <?= count($doctorPatients) ?> in Queue
                    </span>
                </div>

                <div style="display:flex; flex-direction:column; gap:10px;">
                    <?php foreach ($doctorPatients as $patient): 
                        // Calculate elapsed wait minutes
                        $elapsedMins = 0;
                        if (!empty($patient['check_in_time'])) {
                            $elapsedMins = max(0, round((time() - strtotime($patient['check_in_time'])) / 60));
                        }

                        $timerClass = 'normal';
                        if ($elapsedMins > 30) $timerClass = 'long';
                        elseif ($elapsedMins > 15) $timerClass = 'moderate';
                    ?>
                        <div class="waiting-patient-card" style="<?= ($patient['status'] === 'In Progress') ? 'border-left: 4px solid #ea580c; background:#fff7ed;' : 'border-left: 4px solid #7c3aed;' ?>">
                            <!-- Left: Patient Info -->
                            <div style="display:flex; align-items:center; gap:14px;">
                                <div style="width:44px; height:44px; border-radius:50%; background:<?= ($patient['status'] === 'In Progress') ? '#ffedd5' : '#f3e8ff' ?>; color:<?= ($patient['status'] === 'In Progress') ? '#c2410c' : '#6d28d9' ?>; font-weight:800; display:flex; align-items:center; justify-content:center; font-size:16px;">
                                    <?= strtoupper(substr($patient['first_name'], 0, 1) . substr($patient['last_name'], 0, 1)) ?>
                                </div>

                                <div>
                                    <div style="display:flex; align-items:center; gap:8px;">
                                        <h3 style="font-size:15px; font-weight:800; color:var(--text-primary); margin:0;">
                                            <a href="../patients/profile.php?id=<?= $patient['patient_id'] ?>" style="color:inherit; text-decoration:none;">
                                                <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?>
                                            </a>
                                        </h3>
                                        <span style="font-family:monospace; font-weight:700; font-size:11px; color:var(--text-muted);">
                                            <?= htmlspecialchars($patient['patient_code']) ?>
                                        </span>
                                        <?php if ($patient['status'] === 'In Progress'): ?>
                                            <span class="badge" style="background:#fed7aa; color:#9a3412; font-weight:800; font-size:10px; padding:2px 8px;">
                                                IN OPERATORY
                                            </span>
                                        <?php else: ?>
                                            <span class="badge" style="background:#f3e8ff; color:#6d28d9; font-weight:800; font-size:10px; padding:2px 8px;">
                                                WAITING
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <div style="display:flex; align-items:center; gap:12px; font-size:12px; color:var(--text-secondary); margin-top:4px; flex-wrap:wrap;">
                                        <span><strong>Service:</strong> <?= htmlspecialchars($patient['service_type']) ?></span>
                                        <span>•</span>
                                        <span><strong>Scheduled:</strong> <?= date('h:i A', strtotime($patient['start_time'])) ?></span>
                                        <span>•</span>
                                        <span><strong>Checked In:</strong> <?= date('h:i A', strtotime($patient['check_in_time'])) ?></span>
                                        <?php if (!empty($patient['checked_in_by_name'])): ?>
                                            <span>(by <?= htmlspecialchars($patient['checked_in_by_name']) ?>)</span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if (!empty($patient['allergies'])): ?>
                                        <div style="margin-top:6px;">
                                            <span style="font-size:11px; font-weight:700; background:#fef2f2; color:#991b1b; padding:2px 6px; border-radius:4px; border:1px solid #fecaca;">
                                                Medical Alert: <?= htmlspecialchars($patient['allergies']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Right: Elapsed Timer & Quick Action Buttons -->
                            <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap; justify-content:flex-end;">
                                <?php if ($patient['status'] === 'Checked-in'): ?>
                                    <div class="wait-timer-pill <?= $timerClass ?>">
                                        <span class="material-symbols-outlined" style="font-size:14px;">hourglass_bottom</span>
                                        <span><?= $elapsedMins ?> mins elapsed</span>
                                    </div>

                                    <!-- Call in form -->
                                    <form method="POST" action="waiting_list.php" style="margin:0;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="call_in">
                                        <input type="hidden" name="appointment_id" value="<?= $patient['id'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:4px; font-size:12px; padding:6px 12px;">
                                            <span class="material-symbols-outlined" style="font-size:16px;">meeting_room</span>
                                            Call In Doctor
                                        </button>
                                    </form>

                                <?php elseif ($patient['status'] === 'In Progress'): ?>
                                    <span class="badge" style="background:#fff7ed; border:1px solid #fed7aa; color:#c2410c; font-weight:700; font-size:12px; padding:5px 10px;">
                                        In Consultation
                                    </span>

                                    <!-- Finish visit form -->
                                    <form method="POST" action="waiting_list.php" style="margin:0;" onsubmit="return confirm('Complete this patient visit?');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="finish_visit">
                                        <input type="hidden" name="appointment_id" value="<?= $patient['id'] ?>">
                                        <button type="submit" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:4px; font-size:12px; padding:6px 12px; color:#059669; border-color:#86efac;">
                                            <span class="material-symbols-outlined" style="font-size:16px;">task_alt</span>
                                            Finish Visit
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
