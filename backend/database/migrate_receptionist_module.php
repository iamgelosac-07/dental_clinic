<?php
/**
 * Migration Script for Receptionist Role Module
 * - Updates patients table (middle_name, created_by)
 * - Updates appointments table (status enum with 'Checked-in' and 'In Progress', check_in_time, checked_in_by)
 * - Creates services catalog table
 * Location: dental_clinic/backend/database/migrate_receptionist_module.php
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDB();
    echo "Connected to database.\nApplying Receptionist Module Schema Updates...\n";

    // 1. Check and add middle_name & created_by to patients table
    $patientCols = $db->query("SHOW COLUMNS FROM patients")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('middle_name', $patientCols)) {
        $db->exec("ALTER TABLE `patients` ADD COLUMN `middle_name` VARCHAR(50) NULL AFTER `first_name`");
        echo "✓ Added 'middle_name' column to patients table.\n";
    }
    if (!in_array('created_by', $patientCols)) {
        $db->exec("ALTER TABLE `patients` ADD COLUMN `created_by` INT NULL AFTER `is_archived`");
        echo "✓ Added 'created_by' column to patients table.\n";
    }

    // 2. Expand appointments status enum and add check_in columns
    $db->exec("
        ALTER TABLE `appointments` 
        MODIFY COLUMN `status` ENUM('Pending', 'Confirmed', 'Checked-in', 'In Progress', 'Completed', 'Cancelled', 'No-Show') NOT NULL DEFAULT 'Pending'
    ");
    echo "✓ Expanded 'status' enum in appointments table to include 'Checked-in' and 'In Progress'.\n";

    $apptCols = $db->query("SHOW COLUMNS FROM appointments")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('check_in_time', $apptCols)) {
        $db->exec("ALTER TABLE `appointments` ADD COLUMN `check_in_time` DATETIME NULL AFTER `cancellation_reason`");
        echo "✓ Added 'check_in_time' column to appointments table.\n";
    }
    if (!in_array('checked_in_by', $apptCols)) {
        $db->exec("ALTER TABLE `appointments` ADD COLUMN `checked_in_by` INT NULL AFTER `check_in_time`");
        echo "✓ Added 'checked_in_by' column to appointments table.\n";
    }

    // 3. Create Services Catalog Table
    $db->exec("
        CREATE TABLE IF NOT EXISTS `services` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `service_name` VARCHAR(150) NOT NULL UNIQUE,
            `category` VARCHAR(50) NOT NULL DEFAULT 'General Dentistry',
            `standard_fee` DECIMAL(10,2) DEFAULT 0.00,
            `duration_minutes` INT NOT NULL DEFAULT 30,
            `is_active` TINYINT(1) DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "✓ Table 'services' verified.\n";

    // Seed Dental Services
    $db->exec("
        INSERT INTO `services` (`service_name`, `category`, `standard_fee`, `duration_minutes`) VALUES
        ('Routine Dental Cleaning & Scaling', 'Preventive', 1500.00, 30),
        ('Composite Tooth Filling (Light-Cured)', 'Restorative', 1800.00, 45),
        ('Orthodontic Consultation & Evaluation', 'Orthodontics', 1000.00, 30),
        ('Orthodontic Bracket Adjustment', 'Orthodontics', 1200.00, 30),
        ('Simple Tooth Extraction', 'Oral Surgery', 2000.00, 45),
        ('Surgical Wisdom Tooth Removal', 'Oral Surgery', 7500.00, 60),
        ('Root Canal Therapy Evaluation', 'Endodontics', 1500.00, 45),
        ('Complete Root Canal Therapy (Molar)', 'Endodontics', 8500.00, 60),
        ('In-Clinic Laser Teeth Whitening', 'Cosmetic', 9500.00, 60),
        ('Porcelain Dental Crown & Bridge Prep', 'Prosthodontics', 12000.00, 60),
        ('Comprehensive Oral Examination & X-Ray', 'Diagnostic', 800.00, 30)
        ON DUPLICATE KEY UPDATE `standard_fee` = VALUES(`standard_fee`);
    ");
    echo "✓ Seeded 'services' catalog.\n";

    // 4. Update seed appointments for today so we have checked-in and waiting patients
    $today = date('Y-m-d');
    $db->exec("
        UPDATE `appointments`
        SET `status` = 'Checked-in', 
            `check_in_time` = NOW() - INTERVAL 25 MINUTE, 
            `checked_in_by` = 4
        WHERE `id` = 1 AND `appointment_date` = '{$today}';
    ");

    $db->exec("
        UPDATE `appointments`
        SET `status` = 'Confirmed'
        WHERE `id` = 2 AND `appointment_date` = '{$today}';
    ");

    echo "\nAll Receptionist Module migrations completed successfully!\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
    exit(1);
}
