<?php
/**
 * Database Connection & Health Verification Diagnostic
 * Location: dental_clinic/backend/config/test_db.php
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/session.php';

$baseUrl = get_base_url();

$status = 'checking';
$tablesInfo = [];
$errorMsg = '';
$serverInfo = '';

try {
    $db = getDB();
    $status = 'connected';
    $serverInfo = $db->getAttribute(PDO::ATTR_SERVER_INFO);
    $driverName = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    $serverVersion = $db->getAttribute(PDO::ATTR_SERVER_VERSION);

    // Query tables and row counts
    $stmt = $db->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables as $t) {
        $count = $db->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
        $tablesInfo[] = [
            'name' => $t,
            'count' => $count
        ];
    }
} catch (Exception $e) {
    $status = 'error';
    $errorMsg = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Connection Diagnostic - Dental Clinic</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&family=Material+Symbols+Outlined&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: #f8fafc;
            color: #0f172a;
            margin: 0;
            padding: 40px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            box-sizing: border-box;
        }
        .diag-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.08);
            max-width: 640px;
            width: 100%;
            padding: 36px;
        }
        .diag-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 9999px;
            font-size: 13px;
            font-weight: 700;
        }
        .badge-success { background: #ccfbf1; color: #0f766e; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
            margin: 20px 0;
        }
        .data-table th, .data-table td {
            padding: 10px 14px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }
        .data-table th {
            background: #f1f5f9;
            color: #475569;
            font-weight: 600;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: #0284c7;
            color: #ffffff;
            text-decoration: none;
            font-weight: 700;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(2, 132, 199, 0.25);
        }
        .btn:hover { background: #0369a1; }
    </style>
</head>
<body>

<div class="diag-card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
        <h2 style="margin:0;font-size:22px;font-weight:800;">Database Connection Test</h2>
        <?php if ($status === 'connected'): ?>
            <span class="diag-badge badge-success">
                <span class="material-symbols-outlined" style="font-size:18px;">check_circle</span>
                <span>CONNECTED LIVE</span>
            </span>
        <?php else: ?>
            <span class="diag-badge badge-danger">
                <span class="material-symbols-outlined" style="font-size:18px;">error</span>
                <span>FAILED</span>
            </span>
        <?php endif; ?>
    </div>

    <?php if ($status === 'connected'): ?>
        <p style="color:#475569;font-size:14px;margin-bottom:16px;">
            The application is connected to the MySQL database <strong>dental_clinic_db</strong> via PDO with UTF8mb4 charset.
        </p>

        <div style="background:#f8fafc;padding:14px;border-radius:10px;border:1px solid #e2e8f0;font-size:13px;color:#334155;margin-bottom:20px;">
            <div><strong>Driver:</strong> <?= htmlspecialchars($driverName ?? 'mysql') ?></div>
            <div><strong>MySQL Version:</strong> <?= htmlspecialchars($serverVersion ?? 'Unknown') ?></div>
            <div><strong>Database Name:</strong> dental_clinic_db</div>
        </div>

        <h3 style="font-size:15px;margin-bottom:8px;color:#0f172a;">Active Tables in Database:</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Table Name</th>
                    <th style="text-align:right;">Total Records</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tablesInfo as $tbl): ?>
                    <tr>
                        <td style="font-family:monospace;font-weight:600;color:#0369a1;"><?= htmlspecialchars($tbl['name']) ?></td>
                        <td style="text-align:right;font-weight:700;"><?= $tbl['count'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div style="display:flex;justify-content:flex-end;gap:12px;margin-top:24px;">
            <a href="<?= $baseUrl ?>login/login.php" class="btn">
                <span>Go to Admin Login &rarr;</span>
            </a>
        </div>
    <?php else: ?>
        <p style="color:#991b1b;font-size:14px;">Connection error: <?= htmlspecialchars($errorMsg) ?></p>
    <?php endif; ?>
</div>

</body>
</html>
