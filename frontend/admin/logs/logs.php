<?php
/**
 * Activity Logs & Audit Trail Module
 * Location: dental_clinic/frontend/logs/logs.php
 */
$pageTitle = 'Activity Logs';
$activeNav = 'logs';
$customCss = 'logs.css';
$customJs  = 'logs.js';

require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireAdminAuth();

$db = getDB();

// Filters
$category    = trim($_GET['category'] ?? '');
$searchQuery = trim($_GET['q'] ?? ($_GET['user_search'] ?? ''));
$filterFrom  = $_GET['from'] ?? '';
$filterTo    = $_GET['to']   ?? '';
$period      = isset($_GET['period']) ? trim($_GET['period']) : (($filterFrom !== '' || $filterTo !== '') ? 'all' : 'today');
$page        = max(1, (int)($_GET['page'] ?? 1));

if ($period === 'today') {
    $filterFrom = date('Y-m-d');
    $filterTo   = date('Y-m-d');
} elseif ($period === 'this_week') {
    $filterFrom = date('Y-m-d', strtotime('monday this week'));
    $filterTo   = date('Y-m-d', strtotime('sunday this week'));
} elseif ($period === 'this_month') {
    $filterFrom = date('Y-m-01');
    $filterTo   = date('Y-m-t');
}
$perPage    = 100;
$offset     = ($page - 1) * $perPage;

// Build WHERE conditions
$where  = ['1=1'];
$params = [];

if ($category === 'auth') {
    $where[] = "(action LIKE '%LOGIN%' OR action LIKE '%LOGOUT%')";
} elseif ($category === 'appointments') {
    $where[] = "(record_type = 'appointments' OR action LIKE '%APPOINTMENT%')";
} elseif ($category === 'patients') {
    $where[] = "(record_type = 'patients' OR action LIKE '%PATIENT%')";
} elseif ($category === 'users') {
    $where[] = "(record_type = 'users' AND action NOT LIKE '%LOGIN%' AND action NOT LIKE '%LOGOUT%')";
} elseif ($category === 'clinical') {
    $where[] = "(record_type IN ('dental_records', 'schedules') OR action LIKE '%DENTAL%' OR action LIKE '%SCHEDULE%')";
} elseif ($category === 'billing') {
    $where[] = "(record_type IN ('bills', 'payments', 'receipts') OR action LIKE '%BILL%' OR action LIKE '%PAYMENT%' OR action LIKE '%RECEIPT%')";
} elseif ($category === 'security') {
    $where[] = "(action LIKE '%DELETE%' OR action LIKE '%FAILED%' OR action LIKE '%RESET%' OR action LIKE '%CANCEL%' OR action LIKE '%ARCHIVE%')";
}

if ($searchQuery !== '') {
    $where[]  = "(user_name LIKE ? OR action LIKE ? OR details LIKE ? OR record_type LIKE ? OR ip_address LIKE ?)";
    $like     = "%{$searchQuery}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($filterFrom !== '') {
    $where[]  = "DATE(created_at) >= ?";
    $params[] = $filterFrom;
}
if ($filterTo !== '') {
    $where[]  = "DATE(created_at) <= ?";
    $params[] = $filterTo;
}

$whereClause = implode(' AND ', $where);

// Summary KPI Counts
$todayDate = date('Y-m-d');
$kpi = [
    'total'   => 0,
    'today'   => 0,
    'auth'    => 0,
    'changes' => 0,
];

try {
    $kpiRow = $db->query("
        SELECT 
            COUNT(*) AS total_cnt,
            COALESCE(SUM(CASE WHEN DATE(created_at) = '$todayDate' THEN 1 ELSE 0 END), 0) AS today_cnt,
            COALESCE(SUM(CASE WHEN action LIKE '%LOGIN%' OR action LIKE '%LOGOUT%' THEN 1 ELSE 0 END), 0) AS auth_cnt,
            COALESCE(SUM(CASE WHEN action NOT LIKE '%LOGIN%' AND action NOT LIKE '%LOGOUT%' THEN 1 ELSE 0 END), 0) AS change_cnt
        FROM audit_logs
    ")->fetch(PDO::FETCH_ASSOC);

    if ($kpiRow) {
        $kpi['total']   = (int)$kpiRow['total_cnt'];
        $kpi['today']   = (int)$kpiRow['today_cnt'];
        $kpi['auth']    = (int)$kpiRow['auth_cnt'];
        $kpi['changes'] = (int)$kpiRow['change_cnt'];
    }
} catch (Exception $e) {
    error_log("Audit KPI error: " . $e->getMessage());
}

// Count total matching for pagination
$countStmt = $db->prepare("SELECT COUNT(*) FROM audit_logs WHERE $whereClause");
$countStmt->execute($params);
$totalLogs  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalLogs / $perPage));

// Fetch page of logs
$logsStmt = $db->prepare("
    SELECT * FROM audit_logs
    WHERE $whereClause
    ORDER BY created_at DESC, id DESC
    LIMIT $perPage OFFSET $offset
");
$logsStmt->execute($params);
$logs = $logsStmt->fetchAll();

function getActionBadgeClass(string $action): string {
    $a = strtoupper($action);
    if (str_contains($a, 'DELETE') || str_contains($a, 'FAILED') || str_contains($a, 'CANCEL')) {
        return 'log-pill-danger';
    }
    if (str_contains($a, 'CREATE') || str_contains($a, 'REGISTER')) {
        return 'log-pill-primary';
    }
    if (str_contains($a, 'UPDATE') || str_contains($a, 'RESCHEDULE') || str_contains($a, 'RESET') || str_contains($a, 'ARCHIVE') || str_contains($a, 'RESTORE')) {
        return 'log-pill-subtle';
    }
    if (str_contains($a, 'LOGIN') || str_contains($a, 'LOGOUT')) {
        return 'log-pill-neutral';
    }
    return 'log-pill-subtle';
}

$categories = [
    ''             => 'All Events',
    'auth'         => 'Authentication',
    'appointments' => 'Appointments',
    'patients'     => 'Patients',
    'users'        => 'Users',
    'clinical'     => 'Clinical & Schedules',
    'billing'      => 'Cashier & Billing',
    'security'     => 'Security & Deletions',
];

require_once __DIR__ . '/../shared/header.php';
?>

<!-- 4 Summary KPI Tiles -->
<div class="logs-metrics-grid">
    <div class="log-metric-card">
        <div class="log-metric-info">
            <span class="log-metric-label">Total Audit Events</span>
            <div class="log-metric-value"><?= number_format($kpi['total']) ?></div>
        </div>
        <div class="log-metric-icon">
            <span class="material-symbols-outlined">receipt_long</span>
        </div>
    </div>

    <div class="log-metric-card">
        <div class="log-metric-info">
            <span class="log-metric-label">Today's Activity</span>
            <div class="log-metric-value"><?= number_format($kpi['today']) ?></div>
        </div>
        <div class="log-metric-icon">
            <span class="material-symbols-outlined">today</span>
        </div>
    </div>

    <div class="log-metric-card">
        <div class="log-metric-info">
            <span class="log-metric-label">Sign-In &amp; Session Logs</span>
            <div class="log-metric-value"><?= number_format($kpi['auth']) ?></div>
        </div>
        <div class="log-metric-icon">
            <span class="material-symbols-outlined">shield_person</span>
        </div>
    </div>

    <div class="log-metric-card">
        <div class="log-metric-info">
            <span class="log-metric-label">Record Changes</span>
            <div class="log-metric-value"><?= number_format($kpi['changes']) ?></div>
        </div>
        <div class="log-metric-icon">
            <span class="material-symbols-outlined">edit_note</span>
        </div>
    </div>
</div>

<!-- Main Activity Logs Card -->
<div class="card logs-card">
    <div class="logs-header">
        <div>
            <h2 class="logs-title">System Audit Trail</h2>
            <p class="logs-subtitle">Showing <?= number_format(count($logs)) ?> of <?= number_format($totalLogs) ?> matching security and operational events</p>
        </div>
    </div>

    <!-- Category Filter Pills -->
    <div class="log-pills">
        <?php foreach ($categories as $catKey => $catLabel):
            $pillParams = array_filter([
                'category' => $catKey,
                'q'        => $searchQuery,
                'period'   => ($period !== '' && $period !== 'all') ? $period : '',
                'from'     => $filterFrom,
                'to'       => $filterTo,
            ]);
        ?>
            <a href="logs.php<?= !empty($pillParams) ? '?' . htmlspecialchars(http_build_query($pillParams)) : '' ?>"
               class="log-pill <?= $category === $catKey ? 'active' : '' ?>">
                <span><?= htmlspecialchars($catLabel) ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Maximized Search & Date Filter Bar -->
    <form method="GET" action="logs.php" id="logsFilterForm" class="logs-filter-bar">
        <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">

        <div class="logs-search-box">
            <span class="material-symbols-outlined">search</span>
            <input type="text"
                   name="q"
                   id="logSearchInput"
                   class="form-control search-input"
                   placeholder="Search by user, action, record details, module, or IP address..."
                   value="<?= htmlspecialchars($searchQuery) ?>">
        </div>

        <select name="period" id="logDatePeriod" class="form-select" style="width:auto; min-width:140px;" onchange="applyLogPeriod(this.value)" title="Quick Date Filter">
            <option value="today" <?= $period === 'today' ? 'selected' : '' ?>>Today</option>
            <option value="this_week" <?= $period === 'this_week' ? 'selected' : '' ?>>This Week</option>
            <option value="this_month" <?= $period === 'this_month' ? 'selected' : '' ?>>This Month</option>
            <option value="all" <?= $period === 'all' ? 'selected' : '' ?>>All</option>
        </select>

        <div class="logs-date-group">
            <span class="date-label">From</span>
            <input type="date" name="from" id="logDateFrom" class="form-control log-date-input" value="<?= htmlspecialchars($filterFrom) ?>" onchange="document.getElementById('logDatePeriod').value='all'">
        </div>

        <div class="logs-date-group">
            <span class="date-label">To</span>
            <input type="date" name="to" id="logDateTo" class="form-control log-date-input" value="<?= htmlspecialchars($filterTo) ?>" onchange="document.getElementById('logDatePeriod').value='all'">
        </div>

        <button type="submit" class="btn btn-primary log-filter-btn" style="height:42px;display:inline-flex;align-items:center;justify-content:center;">
            <span class="material-symbols-outlined" style="font-size:18px;">filter_alt</span>
            <span>Filter</span>
        </button>

        <?php if ($category !== '' || $searchQuery !== '' || ($period !== '' && $period !== 'all') || $filterFrom !== '' || $filterTo !== ''): ?>
            <a href="logs.php" class="btn btn-outline log-filter-btn" style="height:42px;display:inline-flex;align-items:center;justify-content:center;">
                <span class="material-symbols-outlined" style="font-size:18px;">close</span>
                <span>Reset</span>
            </a>
        <?php endif; ?>
    </form>

    <script>
    function applyLogPeriod(val) {
        if (val === 'all') {
            document.getElementById('logDateFrom').value = '';
            document.getElementById('logDateTo').value = '';
        }
        document.getElementById('logsFilterForm').submit();
    }
    </script>

    <!-- Logs Data Table -->
    <div class="table-responsive">
        <table class="data-table" id="logsTable">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Operator</th>
                    <th>Action</th>
                    <th>Module &amp; Target</th>
                    <th>Details</th>
                    <th style="text-align:right;">IP Address</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="6" class="logs-empty">No activity logs found matching the current filters.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log):
                        $badgeClass = getActionBadgeClass($log['action'] ?? '');
                        $userName = $log['user_name'] ?? 'System';
                        $initial = strtoupper(substr($userName, 0, 1));
                    ?>
                        <tr class="log-row">
                            <td>
                                <div class="log-cell-primary"><?= date('M j, Y', strtotime($log['created_at'])) ?></div>
                                <div class="log-cell-sub">
                                    <span><?= date('g:i:s A', strtotime($log['created_at'])) ?></span>
                                    <span class="log-id-inline">&bull; #<?= str_pad((string)$log['id'], 5, '0', STR_PAD_LEFT) ?></span>
                                </div>
                            </td>
                            <td>
                                <div class="log-operator-cell">
                                    <div class="log-user-avatar"><?= htmlspecialchars($initial) ?></div>
                                    <div>
                                        <div class="log-cell-name"><?= htmlspecialchars($userName) ?></div>
                                        <div class="log-cell-sub">
                                            <?= !empty($log['user_id']) ? 'User ID #' . (int)$log['user_id'] : 'System Process' ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="log-action-pill <?= $badgeClass ?>">
                                    <?= htmlspecialchars(str_replace('_', ' ', $log['action'])) ?>
                                </span>
                            </td>
                            <td>
                                <div class="log-cell-primary" style="text-transform:capitalize;">
                                    <?= htmlspecialchars(str_replace('_', ' ', $log['record_type'] ?? '-')) ?>
                                </div>
                                <div class="log-cell-sub">
                                    <?= !empty($log['record_id']) ? 'Record #' . (int)$log['record_id'] : 'Global' ?>
                                </div>
                            </td>
                            <td>
                                <div class="log-details-text">
                                    <?= htmlspecialchars($log['details'] ?? 'No details recorded.') ?>
                                </div>
                            </td>
                            <td style="text-align:right;">
                                <span class="log-ip-badge"><?= htmlspecialchars($log['ip_address'] ?? '127.0.0.1') ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div class="pagination-bar">
            <span class="page-info">Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($totalLogs) ?> total events)</span>
            <div style="display:flex;gap:8px;">
                <?php if ($page > 1): ?>
                    <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['page' => $page - 1]))) ?>" class="action-btn">
                        <span class="material-symbols-outlined">chevron_left</span>
                        <span>Previous</span>
                    </a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['page' => $page + 1]))) ?>" class="action-btn">
                        <span>Next</span>
                        <span class="material-symbols-outlined">chevron_right</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
