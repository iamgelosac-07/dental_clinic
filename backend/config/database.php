<?php
/**
 * Backend Database Configuration & PDO Utility
 * Location: dental_clinic/backend/config/database.php
 */

define('DEFAULT_DB_NAME', 'dental_clinic_db');

if (!function_exists('db')) {
    function db() {
        return getDB();
    }
}

function getDBConnectionConfig() {
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $dbname = getenv('DB_NAME') ?: DEFAULT_DB_NAME;
    
    $configuredPort = getenv('DB_PORT');
    $configuredUser = getenv('DB_USER');
    $configuredPass = getenv('DB_PASS');

    $candidates = [];

    if ($configuredUser !== false) {
        $candidates[] = [
            'host' => $host,
            'port' => (int)($configuredPort ?: 3306),
            'user' => $configuredUser,
            'pass' => $configuredPass !== false ? $configuredPass : ''
        ];
    }

    // Only fall back to local MAMP defaults when no remote DB_HOST is configured
    if (!getenv('DB_HOST')) {
        // Common MAMP (macOS and Windows) configurations
        $candidates[] = ['host' => $host, 'port' => 3306, 'user' => 'root', 'pass' => 'root'];
        $candidates[] = ['host' => $host, 'port' => 8889, 'user' => 'root', 'pass' => 'root'];
        $candidates[] = ['host' => $host, 'port' => 3306, 'user' => 'root', 'pass' => ''];
        $candidates[] = ['host' => $host, 'port' => 8889, 'user' => 'root', 'pass' => ''];
        $candidates[] = ['host' => 'localhost', 'port' => 3306, 'user' => 'root', 'pass' => 'root'];
        $candidates[] = ['host' => 'localhost', 'port' => 8889, 'user' => 'root', 'pass' => 'root'];
    }

    return [$dbname, $candidates];
}

function getDB() {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    list($dbname, $candidates) = getDBConnectionConfig();
    $lastError = null;

    $isRemoteDb = (bool)getenv('DB_HOST');
    $sslCa      = getenv('DB_SSL_CA');
    $useSsl     = $sslCa || in_array(strtolower((string)getenv('DB_SSL')), ['1', 'true', 'required'], true);

    foreach ($candidates as $cand) {
        try {
            $dsn = $isRemoteDb
                ? "mysql:host={$cand['host']};port={$cand['port']};dbname={$dbname};charset=utf8mb4"
                : "mysql:host={$cand['host']};port={$cand['port']};charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => $isRemoteDb ? 5 : 2,
            ];

            if ($useSsl) {
                $caCandidates = array_filter([
                    $sslCa ?: null,
                    '/etc/pki/tls/certs/ca-bundle.crt',
                    '/etc/ssl/certs/ca-certificates.crt',
                    '/etc/ssl/certs/ca-bundle.crt',
                    '/etc/ssl/cert.pem',
                    function_exists('openssl_get_cert_locations') ? (openssl_get_cert_locations()['default_cert_file'] ?? null) : null,
                ]);
                foreach ($caCandidates as $caCandidate) {
                    if (is_string($caCandidate) && $caCandidate !== '' && file_exists($caCandidate)) {
                        $options[PDO::MYSQL_ATTR_SSL_CA] = $caCandidate;
                        break;
                    }
                }
                if (!$sslCa && defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
                }
            }

            $tempPdo = new PDO($dsn, $cand['user'], $cand['pass'], $options);

            // Align MySQL/TiDB session timezone with Asia/Manila (+08:00)
            try {
                $tempPdo->exec("SET time_zone = '+08:00'");
            } catch (Exception $ignore) {}

            if (!$isRemoteDb) {
                // Ensure database exists in local MAMP
                $tempPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbname}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $tempPdo->exec("USE `{$dbname}`");
            }

            // Verify if tables exist, if not, auto-run setup.sql
            $tables = $tempPdo->query("SHOW TABLES LIKE 'users'")->fetchAll();
            if (empty($tables)) {
                $sqlPath = __DIR__ . '/../database/setup.sql';
                if (!file_exists($sqlPath)) {
                    $sqlPath = __DIR__ . '/setup.sql';
                }
                if (file_exists($sqlPath)) {
                    $sqlContent = file_get_contents($sqlPath);
                    $tempPdo->exec($sqlContent);
                }
            }

            $pdo = $tempPdo;
            return $pdo;
        } catch (PDOException $e) {
            $lastError = $e->getMessage();
            continue;
        }
    }

    error_log("Database connection error: " . (string)$lastError);
    if ($isRemoteDb || getenv('VERCEL')) {
        http_response_code(503);
        die("<div style='font-family:sans-serif;max-width:600px;margin:50px auto;padding:24px;background:#fff5f5;border:1px solid #feb2b2;border-radius:12px;color:#9b2c2c;'>
            <h2 style='margin-top:0;'>Service Temporarily Unavailable</h2>
            <p>Unable to connect to the database right now. Please try again shortly.</p>
        </div>");
    }

    die("<div style='font-family:sans-serif;max-width:600px;margin:50px auto;padding:24px;background:#fff5f5;border:1px solid #feb2b2;border-radius:12px;color:#9b2c2c;'>
        <h2 style='margin-top:0;'>Database Connection Error</h2>
        <p>Could not connect to MySQL server in your MAMP environment.</p>
        <p><strong>Diagnosis:</strong> Make sure MySQL Server is started in MAMP control panel.</p>
        <p><small style='color:#742a2a;'>Last error message: " . htmlspecialchars($lastError) . "</small></p>
        <hr style='border:none;border-top:1px solid #fed7d7;margin:16px 0;'/>
        <p style='font-size:14px;color:#4a5568;'>Tested standard MAMP ports 3306 &amp; 8889 with default credentials.</p>
    </div>");
}

function log_activity($action, $record_type, $record_id = null, $details = null) {
    try {
        $db = getDB();
        $userId = $_SESSION['user_id'] ?? null;
        $userName = $_SESSION['full_name'] ?? 'System';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $stmt = $db->prepare("
            INSERT INTO audit_logs (user_id, user_name, action, record_type, record_id, details, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $userName, $action, $record_type, $record_id, $details, $ip]);
    } catch (Exception $e) {
        error_log("Audit log error: " . $e->getMessage());
    }
}

function get_clinic_setting($key, $default = '') {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT setting_value FROM clinic_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        if ($row) {
            if ($key === 'clinic_name' && stripos($row['setting_value'], 'BrightSmile') !== false) {
                $db->prepare("UPDATE clinic_settings SET setting_value = 'D.O.C Clinic' WHERE setting_key = 'clinic_name'")->execute();
                return 'D.O.C Clinic';
            }
            return $row['setting_value'];
        }
        return $default;
    } catch (Exception $e) {
        return $default;
    }
}

/**
 * Generate a unique BILL-YYYY-XXXX code safely
 */
function generate_unique_bill_number(PDO $db, $year = null) {
    $yr = $year ?: date('Y');
    $nextId = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM bills")->fetchColumn();
    do {
        $candidate = sprintf("BILL-%s-%04d", $yr, $nextId);
        $chk = $db->prepare("SELECT COUNT(*) FROM bills WHERE bill_number = ?");
        $chk->execute([$candidate]);
        $exists = (int)$chk->fetchColumn() > 0;
        if ($exists) {
            $nextId++;
        }
    } while ($exists);
    return $candidate;
}

/**
 * Automatically create or update a Cashier bill when Admin saves a Dental Record
 */
function sync_dental_record_bill($recordId, $patientId, $dentistId, $appointmentId, $recordCode, $diagnosis, $treatment, $cost, $userId = null) {
    $cost = round((float)$cost, 2);
    if ($cost <= 0 || $patientId <= 0) {
        return null;
    }

    $db = getDB();
    $userId = $userId ?: ($_SESSION['user_id'] ?? 1);
    $itemDesc = trim($treatment . (!empty($diagnosis) ? " ({$diagnosis})" : ""));
    if (strlen($itemDesc) > 250) {
        $itemDesc = substr($itemDesc, 0, 247) . '...';
    }

    // 1. Check if a bill already exists for this dental record or linked appointment
    $existingBill = null;
    $findStmt = $db->prepare("
        SELECT b.*
        FROM bills b
        LEFT JOIN bill_items bi ON bi.bill_id = b.id
        WHERE bi.treatment_record_id = ?
           OR b.notes LIKE ?
           OR b.appointment_id = ?
        ORDER BY b.id DESC
        LIMIT 1
    ");
    $findStmt->execute([$recordId, "%{$recordCode}%", $appointmentId]);
    $existingBill = $findStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingBill) {
        $billId = (int)$existingBill['id'];
        // Update bill item and recalculate bill totals if not yet fully paid, or if cost changed
        $itemChk = $db->prepare("SELECT id FROM bill_items WHERE bill_id = ? ORDER BY id ASC LIMIT 1");
        $itemChk->execute([$billId]);
        $firstItemId = $itemChk->fetchColumn();

        if ($firstItemId) {
            $updItem = $db->prepare("
                UPDATE bill_items
                SET treatment_record_id = ?, description = ?, unit_price = ?, subtotal = quantity * ?
                WHERE id = ?
            ");
            $updItem->execute([$recordId, $itemDesc, $cost, $cost, $firstItemId]);
        } else {
            $insItem = $db->prepare("
                INSERT INTO bill_items (bill_id, treatment_record_id, description, quantity, unit_price, subtotal)
                VALUES (?, ?, ?, 1, ?, ?)
            ");
            $insItem->execute([$billId, $recordId, $itemDesc, $cost, $cost]);
        }

        $sumStmt = $db->prepare("SELECT COALESCE(SUM(subtotal), 0) FROM bill_items WHERE bill_id = ?");
        $sumStmt->execute([$billId]);
        $newTotal = max($cost, (float)$sumStmt->fetchColumn());
        $discount = (float)$existingBill['discount_amount'];
        $paid     = (float)$existingBill['paid_amount'];
        $balance  = max(0.00, ($newTotal - $discount) - $paid);
        $status   = ($balance <= 0.00 && $paid > 0) ? 'Paid' : (($paid > 0) ? 'Partially Paid' : 'Unpaid');

        $updBill = $db->prepare("
            UPDATE bills
            SET patient_id = ?, dentist_id = ?, appointment_id = COALESCE(?, appointment_id),
                total_amount = ?, balance_amount = ?, status = ?
            WHERE id = ?
        ");
        $updBill->execute([$patientId, $dentistId, $appointmentId, $newTotal, $balance, $status, $billId]);

        return $existingBill['bill_number'];
    }

    // 2. Otherwise create a new Unpaid Bill for the Cashier queue
    $billNumber = generate_unique_bill_number($db);
    $billNotes  = "Auto-billed from Dental Record {$recordCode}: {$diagnosis}";

    $insBill = $db->prepare("
        INSERT INTO bills (
            bill_number, patient_id, appointment_id, dentist_id,
            total_amount, discount_amount, paid_amount, balance_amount,
            status, notes, created_by
        ) VALUES (?, ?, ?, ?, ?, 0.00, 0.00, ?, 'Unpaid', ?, ?)
    ");
    $insBill->execute([
        $billNumber, $patientId, $appointmentId, $dentistId,
        $cost, $cost, $billNotes, $userId
    ]);
    $newBillId = (int)$db->lastInsertId();

    $insItem = $db->prepare("
        INSERT INTO bill_items (bill_id, treatment_record_id, description, quantity, unit_price, subtotal)
        VALUES (?, ?, ?, 1, ?, ?)
    ");
    $insItem->execute([$newBillId, $recordId, $itemDesc, $cost, $cost]);

    return $billNumber;
}

/**
 * Automatically create a Cashier bill when Admin marks an Appointment as Completed
 */
function sync_appointment_bill($appointmentId, $userId = null) {
    $appointmentId = (int)$appointmentId;
    if ($appointmentId <= 0) {
        return null;
    }

    $db = getDB();
    $userId = $userId ?: ($_SESSION['user_id'] ?? 1);

    // Check if bill already exists for this appointment
    $chkStmt = $db->prepare("SELECT bill_number FROM bills WHERE appointment_id = ? LIMIT 1");
    $chkStmt->execute([$appointmentId]);
    $existingNumber = $chkStmt->fetchColumn();
    if ($existingNumber) {
        return $existingNumber;
    }

    // Fetch appointment details
    $apptStmt = $db->prepare("SELECT * FROM appointments WHERE id = ? LIMIT 1");
    $apptStmt->execute([$appointmentId]);
    $appt = $apptStmt->fetch(PDO::FETCH_ASSOC);
    if (!$appt) {
        return null;
    }

    // Check if there is a dental record linked to this appointment with a cost
    $recStmt = $db->prepare("SELECT id, record_code, diagnosis, treatment_rendered, cost FROM dental_records WHERE appointment_id = ? AND cost > 0 LIMIT 1");
    $recStmt->execute([$appointmentId]);
    $linkedRec = $recStmt->fetch(PDO::FETCH_ASSOC);

    if ($linkedRec) {
        return sync_dental_record_bill(
            (int)$linkedRec['id'],
            (int)$appt['patient_id'],
            (int)$appt['dentist_id'],
            $appointmentId,
            $linkedRec['record_code'],
            $linkedRec['diagnosis'],
            $linkedRec['treatment_rendered'],
            (float)$linkedRec['cost'],
            $userId
        );
    }

    // Otherwise look up standard service fee
    $serviceType = trim($appt['service_type'] ?? 'Dental Consultation');
    $srvStmt = $db->prepare("SELECT id, standard_fee FROM services WHERE service_name = ? OR service_name LIKE ? LIMIT 1");
    $srvStmt->execute([$serviceType, "%{$serviceType}%"]);
    $srv = $srvStmt->fetch(PDO::FETCH_ASSOC);

    $serviceId = $srv ? (int)$srv['id'] : null;
    $fee       = ($srv && (float)$srv['standard_fee'] > 0) ? (float)$srv['standard_fee'] : 1000.00;

    $billNumber = generate_unique_bill_number($db);
    $billNotes  = "Auto-billed from Completed Appointment {$appt['appointment_code']} ({$serviceType})";

    $insBill = $db->prepare("
        INSERT INTO bills (
            bill_number, patient_id, appointment_id, dentist_id,
            total_amount, discount_amount, paid_amount, balance_amount,
            status, notes, created_by
        ) VALUES (?, ?, ?, ?, ?, 0.00, 0.00, ?, 'Unpaid', ?, ?)
    ");
    $insBill->execute([
        $billNumber,
        (int)$appt['patient_id'],
        $appointmentId,
        (int)$appt['dentist_id'],
        $fee,
        $fee,
        $billNotes,
        $userId
    ]);
    $newBillId = (int)$db->lastInsertId();

    $insItem = $db->prepare("
        INSERT INTO bill_items (bill_id, service_id, description, quantity, unit_price, subtotal)
        VALUES (?, ?, ?, 1, ?, ?)
    ");
    $insItem->execute([$newBillId, $serviceId, $serviceType, $fee, $fee]);

    return $billNumber;
}

/**
 * Synchronize all clinic data records across Admin, Dentist, Cashier, and Patient tables
 */
function auto_cancel_expired_appointments($db = null) {
    try {
        if ($db === null) {
            $db = getDB();
        }
        $todayPh = date('Y-m-d');
        $nowTimePh = date('H:i:s');
        $cancelExpiredStmt = $db->prepare("
            UPDATE appointments
            SET status = 'Cancelled',
                cancellation_reason = COALESCE(NULLIF(cancellation_reason, ''), 'Automatically cancelled: scheduled time slot has passed.')
            WHERE status IN ('Pending', 'Approved', 'Confirmed', 'Rescheduled')
              AND (
                  appointment_date < ?
                  OR (
                      appointment_date = ?
                      AND (CASE WHEN end_time IS NOT NULL AND end_time > start_time THEN end_time ELSE ADDTIME(start_time, '01:00:00') END) <= ?
                  )
              )
        ");
        $cancelExpiredStmt->execute([$todayPh, $todayPh, $nowTimePh]);
    } catch (Exception $ignore) {}
}

function sync_all_clinic_records() {
    static $alreadySynced = false;
    if ($alreadySynced) {
        return;
    }
    $alreadySynced = true;

    try {
        $db = getDB();

        // 0. Ensure billing tables use utf8mb4_unicode_ci to match clinical tables
        foreach (['bills', 'bill_items', 'payments', 'receipts', 'payment_adjustments'] as $tbl) {
            try {
                $db->exec("ALTER TABLE `{$tbl}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            } catch (Exception $ignore) {}
        }

        // Enforce 60 mins / patient slot duration across all dentist schedules
        try {
            $db->exec("UPDATE dentist_schedules SET slot_duration_minutes = 60 WHERE slot_duration_minutes != 60");
        } catch (Exception $ignore) {}

        // Auto-cancel expired bookings in real time once their scheduled time slot has passed (Asia/Manila)
        auto_cancel_expired_appointments($db);

        // Ensure primary Admin name is Dra. Julie B. Surara and Dentists are Dra. Julie B. Surara & Dra. Jhela Elorde
        try {
            $db->exec("UPDATE users SET full_name = 'Dra. Julie B. Surara' WHERE id = 1 OR (role = 'Admin' AND (username = 'admin' OR full_name LIKE '%Saclote%'))");
            $db->exec("UPDATE users SET full_name = 'Dra. Julie B. Surara (Orthodontist)', contact_number = '09171404904', email = 'DocDentalClinic@gmail.com' WHERE id = 2");
            $db->exec("UPDATE users SET contact_number = '09171404904' WHERE id = 1");
            $db->exec("UPDATE users SET full_name = 'Dra. Jhela Elorde (Endodontist)' WHERE id = 3 OR username = 'dr.reyes' OR full_name LIKE '%Miguel Reyes%'");
            $db->exec("UPDATE notifications SET message = REPLACE(REPLACE(REPLACE(message, 'Dr. Dr. Miguel Reyes, DMD (Endodontist)', 'Dra. Jhela Elorde (Endodontist)'), 'Dr. Miguel Reyes, DMD (Endodontist)', 'Dra. Jhela Elorde (Endodontist)'), 'Dr. Sarah Smith, DMD (Orthodontist)', 'Dra. Julie B. Surara (Orthodontist)') WHERE message LIKE '%Miguel Reyes%' OR message LIKE '%Sarah Smith%'");
            $db->exec("UPDATE audit_logs SET user_name = 'Dra. Jhela Elorde (Endodontist)' WHERE user_id = 3 OR user_name LIKE '%Miguel Reyes%'");
            $db->exec("UPDATE audit_logs SET user_name = 'Dra. Julie B. Surara (Orthodontist)' WHERE user_id = 2 OR user_name LIKE '%Sarah Smith%'");
            $db->exec("UPDATE clinic_settings SET setting_value = 'DocDentalClinic@gmail.com' WHERE setting_key = 'clinic_email'");
            $db->exec("UPDATE clinic_settings SET setting_value = '09171404904' WHERE setting_key = 'clinic_phone'");
            $db->exec("UPDATE clinic_settings SET setting_value = 'Block 1 Lot 10, Sampaguita St. Maligaya Park, Quezon City' WHERE setting_key = 'clinic_address' AND (setting_value LIKE '%Suite 402%' OR setting_value LIKE '%Medical Plaza%' OR setting_value = '')");
            if (!empty($_SESSION['role']) && $_SESSION['role'] === 'Admin' && (empty($_SESSION['full_name']) || stripos($_SESSION['full_name'], 'Saclote') !== false || $_SESSION['full_name'] === 'Administrator' || (int)($_SESSION['user_id'] ?? 0) === 1)) {
                $_SESSION['full_name'] = 'Dra. Julie B. Surara';
            }
        } catch (Exception $ignore) {}

        // 1. Link Patient user accounts to matching patient profiles (by email or full name)
        $unlinkedUsers = $db->query("
            SELECT u.id, u.full_name, u.email, u.contact_number
            FROM users u
            LEFT JOIN patients p ON p.user_id = u.id
            WHERE u.role = 'Patient' AND p.id IS NULL
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($unlinkedUsers as $u) {
            $matchStmt = $db->prepare("
                SELECT id FROM patients
                WHERE user_id IS NULL
                  AND (email = ? OR CONCAT(TRIM(first_name), ' ', TRIM(last_name)) = ?)
                ORDER BY id ASC LIMIT 1
            ");
            $matchStmt->execute([$u['email'], trim($u['full_name'])]);
            $ptId = (int)$matchStmt->fetchColumn();
            if ($ptId > 0) {
                $db->prepare("UPDATE patients SET user_id = ? WHERE id = ?")->execute([(int)$u['id'], $ptId]);
            }
        }

        // 2. Sync Dentist `treatment_records` into Admin `dental_records` if missing
        $missingInAdmin = $db->query("
            SELECT tr.*,
                   d.chief_complaint AS diag_complaint,
                   d.diagnosis_title AS diag_title
            FROM treatment_records tr
            LEFT JOIN diagnoses d ON tr.diagnosis_id = d.id
            LEFT JOIN dental_records dr ON (tr.appointment_id IS NOT NULL AND dr.appointment_id = tr.appointment_id)
                                       OR (dr.patient_id = tr.patient_id AND dr.examination_date = tr.procedure_date AND dr.treatment_rendered = tr.procedure_performed)
            WHERE dr.id IS NULL
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($missingInAdmin as $tr) {
            $year = date('Y', strtotime($tr['procedure_date'] ?: 'now'));
            $nextNum = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM dental_records")->fetchColumn();
            do {
                $recCode = sprintf("REC-%s-%04d", $year, $nextNum);
                $chk = $db->prepare("SELECT COUNT(*) FROM dental_records WHERE record_code = ?");
                $chk->execute([$recCode]);
                $exists = (int)$chk->fetchColumn() > 0;
                if ($exists) $nextNum++;
            } while ($exists);

            $complaint = !empty($tr['diag_complaint']) ? $tr['diag_complaint'] : 'Clinical dental treatment visit';
            $diagnosis = !empty($tr['diag_title']) ? $tr['diag_title'] : $tr['procedure_performed'];

            $insDr = $db->prepare("
                INSERT INTO dental_records (
                    record_code, patient_id, dentist_id, appointment_id, examination_date,
                    chief_complaint, diagnosis, treatment_rendered, prescriptions,
                    tooth_numbers, follow_up_date, cost, notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insDr->execute([
                $recCode,
                (int)$tr['patient_id'],
                (int)$tr['dentist_id'],
                !empty($tr['appointment_id']) ? (int)$tr['appointment_id'] : null,
                $tr['procedure_date'],
                $complaint,
                $diagnosis,
                $tr['procedure_performed'],
                $tr['prescriptions'],
                $tr['tooth_number'],
                $tr['recommended_follow_up_date'],
                (float)$tr['cost'],
                $tr['clinical_notes']
            ]);
        }

        // 3. Sync Admin `dental_records` into Dentist `treatment_records` if missing
        $missingInDentist = $db->query("
            SELECT dr.*
            FROM dental_records dr
            LEFT JOIN treatment_records tr ON (dr.appointment_id IS NOT NULL AND tr.appointment_id = dr.appointment_id)
                                           OR (tr.patient_id = dr.patient_id AND tr.procedure_date = dr.examination_date AND tr.procedure_performed = dr.treatment_rendered)
            WHERE tr.id IS NULL
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($missingInDentist as $dr) {
            $year = date('Y', strtotime($dr['examination_date'] ?: 'now'));
            $nextNum = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM treatment_records")->fetchColumn();
            do {
                $trCode = sprintf("TR-%s-%04d", $year, $nextNum);
                $chk = $db->prepare("SELECT COUNT(*) FROM treatment_records WHERE record_code = ?");
                $chk->execute([$trCode]);
                $exists = (int)$chk->fetchColumn() > 0;
                if ($exists) $nextNum++;
            } while ($exists);

            $hasFollowUp = !empty($dr['follow_up_date']) ? 1 : 0;
            $trStatus = $hasFollowUp ? 'Follow-up Needed' : 'Completed';

            $insTr = $db->prepare("
                INSERT INTO treatment_records (
                    record_code, patient_id, dentist_id, appointment_id,
                    procedure_performed, tooth_number, procedure_date, clinical_notes,
                    prescriptions, cost, follow_up_recommended, recommended_follow_up_date, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insTr->execute([
                $trCode,
                (int)$dr['patient_id'],
                (int)$dr['dentist_id'],
                !empty($dr['appointment_id']) ? (int)$dr['appointment_id'] : null,
                $dr['treatment_rendered'],
                $dr['tooth_numbers'],
                $dr['examination_date'],
                !empty($dr['notes']) ? $dr['notes'] : $dr['diagnosis'],
                $dr['prescriptions'],
                (float)$dr['cost'],
                $hasFollowUp,
                $dr['follow_up_date'],
                $trStatus
            ]);
        }

        // 4. Sync Patient-Dentist Assignments from Appointments & Dental Records
        $db->exec("
            INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status)
            SELECT DISTINCT patient_id, dentist_id, 1, CURDATE(), 'Auto-assigned from clinic schedule/records', 'Active'
            FROM appointments
            WHERE patient_id IS NOT NULL AND dentist_id IS NOT NULL
        ");
        $db->exec("
            INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status)
            SELECT DISTINCT patient_id, dentist_id, 1, CURDATE(), 'Auto-assigned from clinical records', 'Active'
            FROM dental_records
            WHERE patient_id IS NOT NULL AND dentist_id IS NOT NULL
        ");

        // 5. Sync unbilled Dental Records (cost > 0) and Completed Appointments to Cashier `bills`
        $unbilledRecords = $db->query("
            SELECT r.*
            FROM dental_records r
            LEFT JOIN bill_items bi ON bi.treatment_record_id = r.id
            LEFT JOIN bills b ON b.id = bi.bill_id OR (r.appointment_id IS NOT NULL AND b.appointment_id = r.appointment_id)
            WHERE r.cost > 0
              AND b.id IS NULL
              AND bi.id IS NULL
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($unbilledRecords as $rec) {
            sync_dental_record_bill(
                (int)$rec['id'],
                (int)$rec['patient_id'],
                (int)$rec['dentist_id'],
                !empty($rec['appointment_id']) ? (int)$rec['appointment_id'] : null,
                $rec['record_code'],
                $rec['diagnosis'],
                $rec['treatment_rendered'],
                (float)$rec['cost'],
                1
            );
        }

        $unbilledAppts = $db->query("
            SELECT a.id
            FROM appointments a
            LEFT JOIN bills b ON b.appointment_id = a.id
            WHERE a.status = 'Completed'
              AND b.id IS NULL
        ")->fetchAll(PDO::FETCH_COLUMN);

        foreach ($unbilledAppts as $apptId) {
            sync_appointment_bill((int)$apptId, 1);
        }
    } catch (Exception $e) {
        error_log("Sync clinic records error: " . $e->getMessage());
    }
}

/**
 * Alias for backward compatibility
 */
function backfill_missing_admin_bills() {
    sync_all_clinic_records();
}

/**
 * Calculate 7-14 day overdue late fee (+PHP 100/day) for unpaid/partially paid bills.
 */
function get_bill_late_fee_info(array $bill) {
    $baseBalance = max(0.0, (float)($bill['balance_amount'] ?? 0));
    $status = $bill['status'] ?? 'Unpaid';

    if ($status === 'Paid' || $baseBalance <= 0 || empty($bill['created_at'])) {
        return [
            'days_elapsed'      => 0,
            'penalty_days'      => 0,
            'late_fee'          => 0.0,
            'base_balance'      => $baseBalance,
            'effective_balance' => $baseBalance,
            'is_overdue'        => false,
        ];
    }

    $billedTs = strtotime(date('Y-m-d', strtotime($bill['created_at'])));
    $todayTs  = strtotime(date('Y-m-d'));
    $daysElapsed = max(0, (int)floor(($todayTs - $billedTs) / 86400));

    // Grace period: days 0-6. Penalty window: days 7-14 (+100 PHP/day, capped at day 14 = 8 days max).
    $penaltyDays = ($daysElapsed >= 7) ? min($daysElapsed - 6, 8) : 0;
    $lateFee     = (float)($penaltyDays * 100);

    return [
        'days_elapsed'      => $daysElapsed,
        'penalty_days'      => $penaltyDays,
        'late_fee'          => $lateFee,
        'base_balance'      => $baseBalance,
        'effective_balance' => $baseBalance + $lateFee,
        'is_overdue'        => $penaltyDays > 0,
    ];
}
