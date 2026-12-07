<?php
/**
 * Patient Primary Portal - Appointments Directory & Status Oversight
 * Location: dental_clinic/frontend/patient/appointments/appointments.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
require_once __DIR__ . '/../../../backend/config/notifications.php';
requirePatientAuth();

$db = getDB();
$userId = get_auth_user_id();

// Resolve patient profile
$ptStmt = $db->prepare("SELECT id, patient_code, first_name, last_name, contact_number, email FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
$ptStmt->execute([$userId, $_SESSION['email'] ?? '']);
$patient = $ptStmt->fetch();

if (!$patient) {
    // Fallback: create patient profile linked to this user account
    $year = date('Y');
    $ptCount = (int)$db->query("SELECT COUNT(*) FROM patients")->fetchColumn() + 1;
    $patientCode = sprintf("PT-%s-%04d", $year, $ptCount);
    $ins = $db->prepare("
        INSERT INTO patients (patient_code, user_id, first_name, last_name, date_of_birth, gender, contact_number, email, is_archived)
        VALUES (?, ?, ?, 'Patient', '1995-01-01', 'Other', ?, ?, 0)
    ");
    $ins->execute([$patientCode, $userId, $_SESSION['full_name'] ?? 'Patient', $_SESSION['contact_number'] ?? '09123456789', $_SESSION['email'] ?? '']);
    $patientId = (int)$db->lastInsertId();
    $patient = ['id' => $patientId, 'patient_code' => $patientCode, 'first_name' => $_SESSION['full_name'] ?? 'Patient', 'last_name' => ''];
}
$patientId = (int)$patient['id'];
$_SESSION['patient_id'] = $patientId;

// Process POST Actions: Cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel_appointment') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $reason = trim($_POST['cancellation_reason'] ?? 'Cancelled online by patient');

        // Security check: must belong to authenticated patient
        $chk = $db->prepare("SELECT * FROM appointments WHERE id = ? AND patient_id = ?");
        $chk->execute([$apptId, $patientId]);
        $appt = $chk->fetch();

        if ($appt && in_array($appt['status'], ['Pending', 'Approved', 'Confirmed']) && ($appt['appointment_date'] >= date('Y-m-d'))) {
            $db->beginTransaction();
            try {
                $upd = $db->prepare("UPDATE appointments SET status = 'Cancelled', cancellation_reason = ? WHERE id = ?");
                $upd->execute([$reason, $apptId]);

                $hist = $db->prepare("
                    INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                    VALUES (?, ?, 'Cancelled', ?, ?)
                ");
                $hist->execute([$apptId, $appt['status'], $userId, "Patient Cancelled: {$reason}"]);

                // Cancel pending automated reminders
                cancel_reminders_for_appointment($apptId);

                // Dispatch In-App Notification
                send_patient_notification(
                    $patientId,
                    $apptId,
                    'APPOINTMENT_CANCELLED',
                    'Appointment Cancelled',
                    "You have successfully cancelled appointment {$appt['appointment_code']} scheduled for {$appt['appointment_date']}. If you need to rebook, you may submit a new request anytime."
                );

                $db->commit();
                log_activity('PATIENT_APPT_CANCEL', 'appointments', $apptId, "Patient cancelled appointment {$appt['appointment_code']}");
                set_flash('success', "Appointment {$appt['appointment_code']} has been cancelled.");
                header("Location: appointments.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Cancellation error: ' . $e->getMessage());
            }
        } else {
            set_flash('error', 'Appointment cannot be cancelled (already processed or past date).');
        }
    }
}

// 1. KPI Counts
$cTotal = (int)$db->query("SELECT COUNT(*) FROM appointments WHERE patient_id = {$patientId}")->fetchColumn();
$cApproved = (int)$db->query("SELECT COUNT(*) FROM appointments WHERE patient_id = {$patientId} AND status IN ('Approved', 'Confirmed') AND appointment_date >= CURRENT_DATE")->fetchColumn();
$cPending = (int)$db->query("SELECT COUNT(*) FROM appointments WHERE patient_id = {$patientId} AND status = 'Pending'")->fetchColumn();
$cCompleted = (int)$db->query("SELECT COUNT(*) FROM appointments WHERE patient_id = {$patientId} AND status = 'Completed'")->fetchColumn();
$cHistory = (int)$db->query("SELECT COUNT(*) FROM appointments WHERE patient_id = {$patientId} AND (status IN ('Completed', 'Cancelled', 'Rejected', 'No-Show') OR appointment_date < CURRENT_DATE)")->fetchColumn();

// 2. Next Upcoming Approved Appointment
$nextApptStmt = $db->prepare("
    SELECT a.*, u.full_name AS dentist_name
    FROM appointments a
    JOIN users u ON a.dentist_id = u.id
    WHERE a.patient_id = ? 
      AND a.appointment_date >= CURRENT_DATE 
      AND a.status IN ('Approved', 'Confirmed')
    ORDER BY a.appointment_date ASC, a.start_time ASC
    LIMIT 1
");
$nextApptStmt->execute([$patientId]);
$nextAppt = $nextApptStmt->fetch();

// 3. Active Tab Filter
$tab = $_GET['tab'] ?? 'all';

// Fetch patient's appointments with dentist and reviewer details
$query = "
    SELECT a.*, 
           u.full_name AS dentist_name, u.email AS dentist_email,
           rev.full_name AS reviewer_name,
           b.status AS billing_status, b.bill_number, b.balance_amount
    FROM appointments a
    JOIN users u ON a.dentist_id = u.id
    LEFT JOIN users rev ON a.reviewed_by = rev.id
    LEFT JOIN bills b ON b.appointment_id = a.id
    WHERE a.patient_id = ?
";

if ($tab === 'approved') {
    $query .= " AND a.status IN ('Approved', 'Confirmed') AND a.appointment_date >= CURRENT_DATE";
} elseif ($tab === 'pending') {
    $query .= " AND a.status = 'Pending'";
} elseif ($tab === 'history') {
    $query .= " AND (a.status IN ('Completed', 'Cancelled', 'Rejected', 'No-Show') OR a.appointment_date < CURRENT_DATE)";
}

$query .= " ORDER BY a.appointment_date DESC, a.start_time DESC";

$stmt = $db->prepare($query);
$stmt->execute([$patientId]);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');
$clinicAddress = get_clinic_setting('clinic_address', 'Suite 402, Medical Plaza, Metro Manila');
$clinicPhone = get_clinic_setting('clinic_phone', '09171404904');

$pageTitle = 'My Appointments';
$activeNav = 'appointments';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Welcome Banner -->
<div class="patient-hero-card" style="background: linear-gradient(135deg, #6d28d9 0%, #8b5cf6 100%);">
    <div>
        <div style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
            <span class="badge" style="background:rgba(255,255,255,0.2); color:#fff; font-weight:700; font-size:11px; padding:3px 8px; border-radius:6px;">
                PATIENT PORTAL
            </span>
            <span style="color:rgba(255,255,255,0.85); font-size:12px;">D.O.C Clinic</span>
        </div>
        <h1 style="font-size:22px; font-weight:800; margin:0 0 4px; color:#ffffff;">
            Welcome, <?= htmlspecialchars($patient['first_name'] ?? $_SESSION['full_name']) ?>!
        </h1>
        <p style="margin:0; color:rgba(255,255,255,0.85); font-size:13px;">
            Manage your clinic appointments, check upcoming visit status, and book new consultations.
        </p>
    </div>
    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
        <a href="request.php" class="btn btn-secondary btn-sm" style="background:#ffffff; color:#7c3aed; font-weight:700; border:none; box-shadow:0 2px 4px rgba(0,0,0,0.1); display:inline-flex; align-items:center; gap:6px;">
            <span class="material-symbols-outlined" style="font-size:18px;">calendar_add_on</span>
            Request Appointment
        </a>
    </div>
</div>

<!-- 4 Key Appointment Metric Cards -->
<div style="display:grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap:16px; margin-bottom:24px;">
    <!-- Approved Upcoming Visits -->
    <div class="patient-metric-card" style="display:block; padding:20px 24px;">
        <div class="patient-metric-title">Approved Upcoming</div>
        <div class="patient-metric-value" style="color:var(--text-primary); margin:6px 0 4px 0;">
            <?= number_format($cApproved) ?>
        </div>
        <div class="patient-metric-subtext">Confirmed future visits</div>
    </div>

    <!-- Pending Requests -->
    <div class="patient-metric-card" style="display:block; padding:20px 24px;">
        <div class="patient-metric-title">Pending Requests</div>
        <div class="patient-metric-value" style="color:var(--text-primary); margin:6px 0 4px 0;">
            <?= number_format($cPending) ?>
        </div>
        <div class="patient-metric-subtext">Awaiting clinic review</div>
    </div>

    <!-- Completed Consultations -->
    <div class="patient-metric-card" style="display:block; padding:20px 24px;">
        <div class="patient-metric-title">Completed Visits</div>
        <div class="patient-metric-value" style="margin:6px 0 4px 0;"><?= number_format($cCompleted) ?></div>
        <div class="patient-metric-subtext">Finished dental procedures</div>
    </div>

    <!-- Total Lifetime Requests -->
    <div class="patient-metric-card" style="display:block; padding:20px 24px;">
        <div class="patient-metric-title">Total Bookings</div>
        <div class="patient-metric-value" style="margin:6px 0 4px 0;"><?= number_format($cTotal) ?></div>
        <div class="patient-metric-subtext">All-time appointments</div>
    </div>
</div>

<!-- Tabs Navigation -->
<div style="display:flex; gap:10px; margin-bottom:20px; border-bottom:1px solid #ede9fe; padding-bottom:8px; flex-wrap:wrap;">
    <a href="appointments.php?tab=all" class="btn btn-sm <?= ($tab === 'all') ? 'btn-primary' : 'btn-outline' ?>" style="border-radius:20px; font-size:12px; <?= ($tab === 'all') ? 'background:#7c3aed; border-color:#7c3aed; color:#fff;' : 'border-color:#ddd6fe; color:#7c3aed;' ?>">
        All Appointments (<?= $cTotal ?>)
    </a>
    <a href="appointments.php?tab=approved" class="btn btn-sm <?= ($tab === 'approved') ? 'btn-primary' : 'btn-outline' ?>" style="border-radius:20px; font-size:12px; <?= ($tab === 'approved') ? 'background:#7c3aed; border-color:#7c3aed; color:#fff;' : 'border-color:#ddd6fe; color:#7c3aed;' ?>">
        Approved &amp; Upcoming (<?= $cApproved ?>)
    </a>
    <a href="appointments.php?tab=pending" class="btn btn-sm <?= ($tab === 'pending') ? 'btn-primary' : 'btn-outline' ?>" style="border-radius:20px; font-size:12px; <?= ($tab === 'pending') ? 'background:#7c3aed; border-color:#7c3aed; color:#fff;' : 'border-color:#ddd6fe; color:#7c3aed;' ?>">
        Pending Requests (<?= $cPending ?>)
    </a>
    <a href="appointments.php?tab=history" class="btn btn-sm <?= ($tab === 'history') ? 'btn-primary' : 'btn-outline' ?>" style="border-radius:20px; font-size:12px; <?= ($tab === 'history') ? 'background:#7c3aed; border-color:#7c3aed; color:#fff;' : 'border-color:#ddd6fe; color:#7c3aed;' ?>">
        Past &amp; History (<?= $cHistory ?>)
    </a>
</div>

<!-- Appointments Table Card -->
<div class="card">
    <div class="card-body" style="padding:0;">
        <?php if (empty($appointments)): ?>
            <div style="padding:60px 20px; text-align:center; color:var(--text-muted);">
                <span class="material-symbols-outlined" style="font-size:48px; opacity:0.35;">event_available</span>
                <h3 style="font-size:16px; font-weight:700; margin-top:12px; color:#0f172a;">No appointments found in this view</h3>
                <p style="font-size:13px; margin:4px 0 16px;">Would you like to schedule a consultation with our dental team?</p>
                <a href="request.php" class="btn btn-primary btn-sm">
                    Request Appointment
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table patient-appts-table" style="margin:0;">
                    <thead>
                        <tr>
                            <th>Reference #</th>
                            <th>Service Requested</th>
                            <th>Doctor / Specialist</th>
                            <th>Date &amp; Time</th>
                            <th>Status</th>
                            <th>Approval / Notes</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $a): 
                            $isApproved = in_array($a['status'], ['Approved', 'Confirmed']);
                            $isPending  = ($a['status'] === 'Pending');
                            $canCancel  = ($isPending || $isApproved) && ($a['appointment_date'] >= date('Y-m-d'));

                            $badgeClass = 'badge-pending';
                            if ($isApproved) $badgeClass = 'badge-confirmed';
                            elseif ($a['status'] === 'Completed') $badgeClass = 'badge-completed';
                            elseif (in_array($a['status'], ['Cancelled', 'Rejected'])) $badgeClass = 'badge-cancelled';
                            elseif ($a['status'] === 'Checked-in' || $a['status'] === 'In Progress') $badgeClass = 'badge-progress';
                        ?>
                            <tr>
                                <td>
                                    <span style="font-family:monospace; font-weight:800; color:#7c3aed; font-size:13px;">
                                        <?= htmlspecialchars($a['appointment_code']) ?>
                                    </span>
                                    <div style="font-size:11px; color:#94a3b8;">
                                        Req: <?= date('M d, Y', strtotime($a['created_at'])) ?>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight:700; color:#0f172a; font-size:13px;">
                                        <?= htmlspecialchars($a['service_type']) ?>
                                    </div>
                                    <?php if (!empty($a['notes'])): ?>
                                        <div style="font-size:11px; color:#64748b; max-width:220px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                            <?= htmlspecialchars($a['notes']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span style="font-size:13px; font-weight:700; color:#7c3aed;">
                                        <?= htmlspecialchars($a['dentist_name']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="font-weight:700; font-size:13px; color:#0f172a;">
                                        <?= date('M d, Y', strtotime($a['appointment_date'])) ?>
                                    </div>
                                    <div style="font-size:11px; color:#64748b;">
                                        <?= date('h:i A', strtotime($a['start_time'])) ?> - <?= date('h:i A', strtotime($a['end_time'])) ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?>">
                                        <?= htmlspecialchars($a['status']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($isApproved && !empty($a['approved_at'])): ?>
                                        <div style="font-size:11px; color:#7c3aed; font-weight:600;">
                                            Approved <?= date('M d', strtotime($a['approved_at'])) ?>
                                        </div>
                                    <?php elseif ($a['status'] === 'Rejected' && !empty($a['rejection_reason'])): ?>
                                        <div style="font-size:11px; color:#dc2626; font-weight:600;">
                                            Reason: <?= htmlspecialchars($a['rejection_reason']) ?>
                                        </div>
                                    <?php elseif ($isPending): ?>
                                        <div style="font-size:11px; color:#6d28d9;">
                                            In front desk review
                                        </div>
                                    <?php else: ?>
                                        <div style="font-size:11px; color:#94a3b8;">
                                            -
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right;">
                                    <div style="display:inline-flex; align-items:center; gap:6px;">
                                        <button type="button" 
                                                class="btn btn-primary btn-sm" 
                                                style="padding:4px 10px; font-size:11px; background:#7c3aed; color:#ffffff; border-color:#7c3aed;"
                                                onclick='openApptDetailModal(<?= json_encode($a, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                            Details
                                        </button>

                                        <?php if ($canCancel): ?>
                                            <button type="button" 
                                                    class="btn btn-secondary btn-sm" 
                                                    style="padding:4px 8px; font-size:11px; color:#dc2626; border-color:#fca5a5;"
                                                    onclick="openCancelModal('<?= $a['id'] ?>', '<?= htmlspecialchars($a['appointment_code']) ?>')">
                                                Cancel
                                            </button>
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

<!-- Modal 1: Appointment Full Details View -->
<div class="modal" id="apptDetailModal">
    <div class="modal-backdrop" onclick="closePatientModal('apptDetailModal')"></div>
    <div class="modal-dialog" style="max-width:580px;">
        <div class="modal-header">
            <h3 style="margin:0; font-size:16px; font-weight:700; display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed;">event_note</span>
                Appointment Details
            </h3>
            <button type="button" class="modal-close" onclick="closePatientModal('apptDetailModal')">&times;</button>
        </div>
        <div class="modal-body" style="padding:24px;">
            <div style="display:flex; justify-content:space-between; align-items:center; padding-bottom:14px; margin-bottom:16px; border-bottom:1px solid #e2e8f0;">
                <div>
                    <span style="font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700;">Reference Code</span>
                    <div style="font-size:18px; font-weight:800; font-family:monospace; color:#7c3aed;" id="modalApptCode"></div>
                </div>
                <div id="modalStatusBadge"></div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px; font-size:13px; margin-bottom:18px;">
                <div>
                    <span style="color:#64748b; font-size:11px; display:block;">Patient Name &amp; Code:</span>
                    <strong style="color:#0f172a;" id="modalPatientName"><?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?></strong>
                </div>
                <div>
                    <span style="color:#64748b; font-size:11px; display:block;">Assigned Doctor:</span>
                    <strong style="color:#0f172a;" id="modalDentistName"></strong>
                </div>
                <div>
                    <span style="color:#64748b; font-size:11px; display:block;">Service / Procedure:</span>
                    <strong style="color:#0f172a;" id="modalServiceName"></strong>
                </div>
                <div>
                    <span style="color:#64748b; font-size:11px; display:block;">Scheduled Date &amp; Time:</span>
                    <strong style="color:#0f172a;" id="modalScheduleTime"></strong>
                </div>
                <div>
                    <span style="color:#64748b; font-size:11px; display:block;">Date Requested:</span>
                    <span id="modalCreatedAt" style="color:#334155;"></span>
                </div>
                <div>
                    <span style="color:#64748b; font-size:11px; display:block;">Date Approved:</span>
                    <span id="modalApprovedAt" style="color:#334155;"></span>
                </div>
            </div>

            <!-- Clinic Location Box -->
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px; margin-bottom:16px; font-size:12px; color:#334155; line-height:1.5;">
                <div style="font-weight:700; color:#0f172a; margin-bottom:2px; display:flex; align-items:center; gap:4px;">
                    <span class="material-symbols-outlined" style="font-size:15px; color:#7c3aed;">location_on</span>
                    <?= htmlspecialchars($clinicName) ?>
                </div>
                <div><?= htmlspecialchars($clinicAddress) ?></div>
                <div style="color:#64748b; font-size:11px; margin-top:2px;">Clinic Contact: <?= htmlspecialchars($clinicPhone) ?></div>
            </div>

            <!-- Notes & Instructions -->
            <div id="modalNotesSection" style="margin-bottom:16px; font-size:12px;">
                <span style="font-weight:700; color:#0f172a; display:block; margin-bottom:3px;">Appointment Notes / Clinic Instructions:</span>
                <div id="modalNotesText" style="background:#f1f5f9; padding:10px 12px; border-radius:8px; color:#475569;"></div>
            </div>

            <!-- Cancellation Policy Notice -->
            <div style="background:#fef3c7; border:1px solid #fde68a; border-radius:8px; padding:10px 12px; font-size:11px; color:#92400e; line-height:1.4;">
                <strong>Cancellation Policy:</strong> You may cancel or reschedule without penalty up to 2 hours before your scheduled consultation. For urgent same-day rescheduling, please call our clinic directly.
            </div>
        </div>
        <div class="modal-footer" style="padding:12px 24px; background:#f8fafc; display:flex; justify-content:flex-end;">
            <button type="button" class="btn btn-secondary btn-sm" onclick="closePatientModal('apptDetailModal')">Close</button>
        </div>
    </div>
</div>

<!-- Modal 2: Cancel Appointment Confirmation -->
<div class="modal" id="cancelApptModal">
    <div class="modal-backdrop" onclick="closePatientModal('cancelApptModal')"></div>
    <div class="modal-dialog" style="max-width:440px;">
        <div class="modal-header">
            <h3 style="margin:0; font-size:15px; font-weight:700; color:#dc2626; display:flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined">cancel</span>
                Confirm Cancellation
            </h3>
            <button type="button" class="modal-close" onclick="closePatientModal('cancelApptModal')">&times;</button>
        </div>
        <form action="appointments.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel_appointment">
            <input type="hidden" name="appointment_id" id="cancelApptId" value="">

            <div class="modal-body" style="padding:20px;">
                <p style="font-size:13px; color:#334155; margin:0 0 14px;">
                    Are you sure you want to cancel appointment <strong id="cancelApptCodeText"></strong>?
                </p>
                <div class="form-group" style="margin-bottom:0;">
                    <label for="cancelReason" class="form-label" style="font-size:12px; font-weight:700;">Reason for Cancellation (Optional):</label>
                    <textarea name="cancellation_reason" id="cancelReason" rows="3" class="form-control" placeholder="E.g. Schedule conflict, family emergency, feeling better..."></textarea>
                </div>
            </div>
            <div class="modal-footer" style="padding:12px 20px; display:flex; justify-content:flex-end; gap:8px;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="closePatientModal('cancelApptModal')">Keep Appointment</button>
                <button type="submit" class="btn btn-sm" style="background:#dc2626; color:#fff; border:none; padding:6px 14px;">
                    Confirm Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openPatientModal(id) {
    var m = document.getElementById(id);
    if (m) {
        m.classList.add('active');
        m.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
}

function closePatientModal(id) {
    var m = document.getElementById(id);
    if (m) {
        m.classList.remove('active');
        m.style.display = 'none';
        document.body.style.overflow = '';
    }
}

function openApptDetailModal(appt) {
    document.getElementById('modalApptCode').textContent = appt.appointment_code || '';
    document.getElementById('modalDentistName').textContent = appt.dentist_name || 'Specialist';
    document.getElementById('modalServiceName').textContent = appt.service_type || 'Consultation';
    document.getElementById('modalScheduleTime').textContent = appt.appointment_date + ' (' + appt.start_time + ' - ' + appt.end_time + ')';
    document.getElementById('modalCreatedAt').textContent = appt.created_at || 'N/A';
    document.getElementById('modalApprovedAt').textContent = appt.approved_at ? (appt.approved_at + ' (by ' + (appt.reviewer_name || 'Clinic Staff') + ')') : 'Awaiting Approval';

    var statusHtml = '<span class="badge badge-pending">' + appt.status + '</span>';
    if (appt.status === 'Approved' || appt.status === 'Confirmed') {
        statusHtml = '<span class="badge badge-confirmed">Approved</span>';
    } else if (appt.status === 'Completed') {
        statusHtml = '<span class="badge badge-completed">Completed</span>';
    } else if (appt.status === 'Cancelled' || appt.status === 'Rejected') {
        statusHtml = '<span class="badge badge-cancelled">' + appt.status + '</span>';
    }
    document.getElementById('modalStatusBadge').innerHTML = statusHtml;

    var notesText = appt.notes || 'No special instructions recorded.';
    if (appt.rejection_reason) {
        notesText += '\n\nRejection Notice: ' + appt.rejection_reason;
    }
    if (appt.cancellation_reason) {
        notesText += '\n\nCancellation Reason: ' + appt.cancellation_reason;
    }
    document.getElementById('modalNotesText').textContent = notesText;

    openPatientModal('apptDetailModal');
}

function openCancelModal(id, code) {
    document.getElementById('cancelApptId').value = id;
    document.getElementById('cancelApptCodeText').textContent = code;
    openPatientModal('cancelApptModal');
}
</script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
