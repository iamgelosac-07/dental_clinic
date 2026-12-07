<?php
/**
 * Migration Script for Cashier Role Module
 * Creates bills, bill_items, payments, receipts, payment_adjustments tables
 * Expands users.role enum and seeds cashier user account.
 */
require_once __DIR__ . '/../config/database.php';

try {
    $db = getDB();
    echo "Starting Cashier Module Database Migration...\n";

    // 1. Expand users.role ENUM to include 'Cashier'
    $db->exec("ALTER TABLE users MODIFY COLUMN role ENUM('Admin','Dentist','Receptionist','Cashier') NOT NULL DEFAULT 'Receptionist'");
    echo "[OK] users.role ENUM modified to include 'Cashier'.\n";

    // 2. Seed default Cashier user if not exists
    $chkCashier = $db->query("SELECT id FROM users WHERE username = 'cashier'")->fetch();
    if (!$chkCashier) {
        $passHash = password_hash('admin123', PASSWORD_DEFAULT);
        $ins = $db->prepare("
            INSERT INTO users (full_name, username, email, contact_number, password_hash, role, status)
            VALUES (?, ?, ?, ?, ?, 'Cashier', 'Active')
        ");
        $ins->execute([
            'Elena Ramos (Cashier)',
            'cashier',
            'cashier@brightsmile.com',
            '09175558899',
            $passHash
        ]);
        echo "[OK] Default Cashier user created (cashier / admin123).\n";
    } else {
        echo "[INFO] Cashier user already exists (ID: {$chkCashier['id']}).\n";
    }

    // 3. Create bills table
    $db->exec("
        CREATE TABLE IF NOT EXISTS bills (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bill_number VARCHAR(30) NOT NULL UNIQUE,
            patient_id INT NOT NULL,
            appointment_id INT NULL,
            dentist_id INT NULL,
            total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            balance_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            status ENUM('Unpaid','Partially Paid','Paid') NOT NULL DEFAULT 'Unpaid',
            notes TEXT NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_patient (patient_id),
            INDEX idx_appointment (appointment_id),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "[OK] Table 'bills' ready.\n";

    // 4. Create bill_items table
    $db->exec("
        CREATE TABLE IF NOT EXISTS bill_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bill_id INT NOT NULL,
            service_id INT NULL,
            treatment_record_id INT NULL,
            description VARCHAR(255) NOT NULL,
            quantity INT NOT NULL DEFAULT 1,
            unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_bill (bill_id),
            CONSTRAINT fk_bill_items_bill FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "[OK] Table 'bill_items' ready.\n";

    // 5. Create payments table
    $db->exec("
        CREATE TABLE IF NOT EXISTS payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            transaction_number VARCHAR(30) NOT NULL UNIQUE,
            bill_id INT NOT NULL,
            patient_id INT NOT NULL,
            cashier_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            payment_method ENUM('Cash','GCash','Bank Transfer','Credit Card','Debit Card') NOT NULL DEFAULT 'Cash',
            payment_reference VARCHAR(100) NULL,
            payment_date DATETIME NOT NULL,
            status ENUM('Valid','Voided') NOT NULL DEFAULT 'Valid',
            notes TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_bill (bill_id),
            INDEX idx_patient (patient_id),
            INDEX idx_cashier (cashier_id),
            INDEX idx_status (status),
            INDEX idx_date (payment_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "[OK] Table 'payments' ready.\n";

    // 6. Create receipts table
    $db->exec("
        CREATE TABLE IF NOT EXISTS receipts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            receipt_number VARCHAR(30) NOT NULL UNIQUE,
            payment_id INT NOT NULL,
            bill_id INT NOT NULL,
            patient_id INT NOT NULL,
            issued_by INT NOT NULL,
            issued_at DATETIME NOT NULL,
            reprint_count INT NOT NULL DEFAULT 0,
            last_reprinted_at DATETIME NULL,
            notes TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_payment (payment_id),
            INDEX idx_bill (bill_id),
            INDEX idx_patient (patient_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "[OK] Table 'receipts' ready.\n";

    // 7. Create payment_adjustments table (for voids, discounts, reversals with audit trail)
    $db->exec("
        CREATE TABLE IF NOT EXISTS payment_adjustments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            payment_id INT NULL,
            bill_id INT NOT NULL,
            adjustment_type ENUM('Void','Discount','Correction') NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            reason TEXT NOT NULL,
            approved_by INT NULL,
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_bill (bill_id),
            INDEX idx_payment (payment_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    echo "[OK] Table 'payment_adjustments' ready.\n";

    // 8. Seed initial sample bills from existing patients and appointments/treatments if bills table is empty
    $billCount = (int)$db->query("SELECT COUNT(*) FROM bills")->fetchColumn();
    if ($billCount === 0) {
        echo "Seeding initial bills from existing patients...\n";
        
        $patients = $db->query("SELECT id, patient_code, first_name, last_name FROM patients WHERE is_archived = 0 ORDER BY id ASC LIMIT 5")->fetchAll();
        $adminId = 1;
        $cashierUser = $db->query("SELECT id FROM users WHERE username = 'cashier'")->fetch();
        $cashierId = $cashierUser ? (int)$cashierUser['id'] : $adminId;

        $billIndex = 1;
        $payIndex = 1;
        $rcptIndex = 1;

        foreach ($patients as $pt) {
            $ptId = (int)$pt['id'];
            // Find an appointment or treatment record if available
            $appt = $db->query("SELECT id, dentist_id, service_type FROM appointments WHERE patient_id = {$ptId} LIMIT 1")->fetch();
            $apptId = $appt ? (int)$appt['id'] : null;
            $dentistId = $appt && !empty($appt['dentist_id']) ? (int)$appt['dentist_id'] : 2; // Dr. Smith default

            $billNum = sprintf("BILL-%s-%04d", date('Y'), $billIndex++);

            // Determine service and cost
            $services = [
                ['name' => 'Dental Cleaning (Oral Prophylaxis)', 'cost' => 1200.00],
                ['name' => 'Composite Tooth Filling', 'cost' => 1800.00],
                ['name' => 'Tooth Extraction (Simple)', 'cost' => 1500.00],
                ['name' => 'Root Canal Therapy', 'cost' => 6000.00],
                ['name' => 'Comprehensive Oral Exam', 'cost' => 800.00]
            ];
            $srv = $services[($billIndex - 2) % count($services)];
            $totalAmount = $srv['cost'];
            $discount = ($billIndex === 2) ? 200.00 : 0.00;
            $netAmount = $totalAmount - $discount;

            // Vary status: Bill 1: Paid, Bill 2: Partially Paid, Bill 3: Unpaid, Bill 4: Paid, Bill 5: Unpaid
            $status = 'Unpaid';
            $paidAmount = 0.00;
            $balance = $netAmount;

            if ($billIndex === 2) { // 1st created bill: Paid
                $status = 'Paid';
                $paidAmount = $netAmount;
                $balance = 0.00;
            } elseif ($billIndex === 3) { // 2nd created bill: Partially Paid
                $status = 'Partially Paid';
                $paidAmount = 1000.00;
                $balance = $netAmount - 1000.00;
            } elseif ($billIndex === 5) { // 4th created bill: Paid
                $status = 'Paid';
                $paidAmount = $netAmount;
                $balance = 0.00;
            }

            $stmtBill = $db->prepare("
                INSERT INTO bills (bill_number, patient_id, appointment_id, dentist_id, total_amount, discount_amount, paid_amount, balance_amount, status, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Standard clinical charge', ?)
            ");
            $stmtBill->execute([$billNum, $ptId, $apptId, $dentistId, $totalAmount, $discount, $paidAmount, $balance, $status, $adminId]);
            $newBillId = $db->lastInsertId();

            // Insert item
            $stmtItem = $db->prepare("
                INSERT INTO bill_items (bill_id, description, quantity, unit_price, subtotal)
                VALUES (?, ?, 1, ?, ?)
            ");
            $stmtItem->execute([$newBillId, $srv['name'], $totalAmount, $totalAmount]);

            // If paid or partially paid, create payment record & receipt
            if ($paidAmount > 0) {
                $payNum = sprintf("PAY-%s-%04d", date('Y'), $payIndex++);
                $rcptNum = sprintf("OR-%s-%04d", date('Y'), $rcptIndex++);

                $payDate = date('Y-m-d H:i:s', strtotime('-' . ($billIndex) . ' hours'));
                $method = ($billIndex % 2 === 0) ? 'Cash' : 'GCash';
                $ref = ($method === 'GCash') ? 'GC-' . rand(100000000, 999999999) : null;

                $stmtPay = $db->prepare("
                    INSERT INTO payments (transaction_number, bill_id, patient_id, cashier_id, amount, payment_method, payment_reference, payment_date, status, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Valid', 'Standard cashier collection')
                ");
                $stmtPay->execute([$payNum, $newBillId, $ptId, $cashierId, $paidAmount, $method, $ref, $payDate]);
                $newPayId = $db->lastInsertId();

                $stmtRcpt = $db->prepare("
                    INSERT INTO receipts (receipt_number, payment_id, bill_id, patient_id, issued_by, issued_at, reprint_count)
                    VALUES (?, ?, ?, ?, ?, ?, 0)
                ");
                $stmtRcpt->execute([$rcptNum, $newPayId, $newBillId, $ptId, $cashierId, $payDate]);
            }
        }
        echo "[OK] Initial seed bills, payments, and receipts generated successfully.\n";
    }

    echo "\nCashier Module Migration Completed Successfully!\n";
} catch (Exception $e) {
    echo "MIGRATION ERROR: " . $e->getMessage() . "\n";
}
