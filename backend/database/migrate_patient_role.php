<?php
/**
 * Database Migration: Patient Role, Google OAuth Fields & User-Patient Linkage
 * Location: dental_clinic/backend/database/migrate_patient_role.php
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDB();
    echo "Starting Patient Role & Google OAuth database migration...\n";

    // 1. Modify users.role ENUM to include 'Patient'
    $db->exec("
        ALTER TABLE users 
        MODIFY COLUMN role ENUM('Admin', 'Dentist', 'Receptionist', 'Cashier', 'Patient') NOT NULL DEFAULT 'Patient'
    ");
    echo " [OK] Updated users.role ENUM with 'Patient'\n";

    // 2. Allow password_hash to be NULL for passwordless Google OAuth accounts
    $db->exec("
        ALTER TABLE users 
        MODIFY COLUMN password_hash VARCHAR(255) NULL
    ");
    echo " [OK] Modified users.password_hash to allow NULL\n";

    // 3. Add google_id, auth_provider, email_verified_at to users if not exist
    $cols = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('google_id', $cols)) {
        $db->exec("ALTER TABLE users ADD COLUMN google_id VARCHAR(100) NULL UNIQUE AFTER password_hash");
        echo " [OK] Added google_id column to users\n";
    }

    if (!in_array('auth_provider', $cols)) {
        $db->exec("ALTER TABLE users ADD COLUMN auth_provider ENUM('local', 'google') NOT NULL DEFAULT 'local' AFTER google_id");
        echo " [OK] Added auth_provider column to users\n";
    }

    if (!in_array('email_verified_at', $cols)) {
        $db->exec("ALTER TABLE users ADD COLUMN email_verified_at TIMESTAMP NULL AFTER auth_provider");
        echo " [OK] Added email_verified_at column to users\n";
    }

    // 4. Add user_id to patients table if not exist
    $ptCols = $db->query("SHOW COLUMNS FROM patients")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('user_id', $ptCols)) {
        $db->exec("ALTER TABLE patients ADD COLUMN user_id INT(11) NULL AFTER patient_code");
        $db->exec("ALTER TABLE patients ADD INDEX idx_patients_user_id (user_id)");
        echo " [OK] Added user_id column with index to patients\n";
    }

    // 5. Create demo patient user account if not exists
    $demoPatientStmt = $db->prepare("SELECT id FROM users WHERE username = 'patient.demo' OR email = 'patient@example.com'");
    $demoPatientStmt->execute();
    $demoPatient = $demoPatientStmt->fetch();

    if (!$demoPatient) {
        $hash = password_hash('admin123', PASSWORD_BCRYPT);
        $insUser = $db->prepare("
            INSERT INTO users (full_name, username, email, contact_number, password_hash, role, status, auth_provider, email_verified_at)
            VALUES ('Juan Dela Cruz', 'patient.demo', 'patient@example.com', '09171234567', ?, 'Patient', 'Active', 'local', NOW())
        ");
        $insUser->execute([$hash]);
        $newUserId = (int)$db->lastInsertId();

        // Check if matching patient record exists, or create one
        $chkPt = $db->query("SELECT id FROM patients WHERE email = 'patient@example.com' OR patient_code = 'PT-2026-0001'")->fetch();
        if ($chkPt) {
            $db->prepare("UPDATE patients SET user_id = ? WHERE id = ?")->execute([$newUserId, $chkPt['id']]);
            echo " [OK] Linked existing patient #{$chkPt['id']} to demo patient user account\n";
        } else {
            $insPt = $db->prepare("
                INSERT INTO patients (patient_code, user_id, first_name, last_name, date_of_birth, gender, contact_number, email, address, is_archived)
                VALUES ('PT-2026-0099', ?, 'Juan', 'Dela Cruz', '1995-06-15', 'Male', '09171234567', 'patient@example.com', 'Block 1 Lot 10, Sampaguita St. Maligaya Park, Quezon City', 0)
            ");
            $insPt->execute([$newUserId]);
            $newPtId = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO medical_histories (patient_id, allergies, existing_conditions) VALUES (?, 'Penicillin', 'None reported')")->execute([$newPtId]);
            echo " [OK] Created demo patient record (PT-2026-0099) linked to user ID $newUserId\n";
        }
    } else {
        echo " [OK] Demo patient user already exists (ID: {$demoPatient['id']})\n";
    }

    echo "\nPatient Role & OAuth migration completed successfully!\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
