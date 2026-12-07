<?php
/**
 * Backend Session & Security Guard
 * Location: dental_clinic/backend/config/session.php
 */
date_default_timezone_set('Asia/Manila');

if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle) {
        return $needle !== '' && mb_strpos((string)$haystack, (string)$needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) {
        return (string)$needle !== '' && strncmp((string)$haystack, (string)$needle, strlen((string)$needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle) {
        $haystack = (string)$haystack;
        $needle   = (string)$needle;
        return $needle !== '' && substr($haystack, -strlen($needle)) === $needle;
    }
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    if (getenv('VERCEL') || getenv('USE_DB_SESSIONS') === '1') {
        require_once __DIR__ . '/database.php';

        class DatabaseSessionHandler implements SessionHandlerInterface {
            private $pdo;
            private $tableChecked = false;

            private function db(): PDO {
                if ($this->pdo === null) {
                    $this->pdo = getDB();
                }
                if (!$this->tableChecked) {
                    $this->pdo->exec(
                        "CREATE TABLE IF NOT EXISTS php_sessions (
                            id VARCHAR(128) PRIMARY KEY,
                            data MEDIUMTEXT NOT NULL,
                            timestamp INT UNSIGNED NOT NULL,
                            INDEX idx_timestamp (timestamp)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                    );
                    $this->tableChecked = true;
                }
                return $this->pdo;
            }

            #[\ReturnTypeWillChange]
            public function open($path, $name) {
                $this->db();
                return true;
            }

            #[\ReturnTypeWillChange]
            public function close() {
                return true;
            }

            #[\ReturnTypeWillChange]
            public function read($id) {
                $stmt = $this->db()->prepare("SELECT data FROM php_sessions WHERE id = ?");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return $row ? (string)$row['data'] : '';
            }

            #[\ReturnTypeWillChange]
            public function write($id, $data) {
                $stmt = $this->db()->prepare(
                    "INSERT INTO php_sessions (id, data, timestamp) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE data = VALUES(data), timestamp = VALUES(timestamp)"
                );
                return $stmt->execute([$id, $data, time()]);
            }

            #[\ReturnTypeWillChange]
            public function destroy($id) {
                $stmt = $this->db()->prepare("DELETE FROM php_sessions WHERE id = ?");
                return $stmt->execute([$id]);
            }

            #[\ReturnTypeWillChange]
            public function gc($max_lifetime) {
                $stmt = $this->db()->prepare("DELETE FROM php_sessions WHERE timestamp < ?");
                $stmt->execute([time() - (int)$max_lifetime]);
                return $stmt->rowCount();
            }
        }

        session_set_save_handler(new DatabaseSessionHandler(), true);
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    $cookieParams = [
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ];
    session_set_cookie_params($cookieParams);
    session_start();
}

function get_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    $token = htmlspecialchars(get_csrf_token(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

function verify_csrf() {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'CSRF validation failed. Refresh and try again.']);
            exit;
        }
        die("<h3>403 Forbidden: Invalid Security (CSRF) Token</h3><p>Please return to the previous page and refresh.</p>");
    }
}

function requireAdminAuth() {
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        $loginUrl = get_base_url() . 'login/login.php';
        header("Location: $loginUrl");
        exit;
    }

    if ($_SESSION['role'] !== 'Admin') {
        http_response_code(403);
        die("<div style='font-family:sans-serif;max-width:500px;margin:80px auto;text-align:center;padding:30px;background:#fff1f2;border:1px solid #fecdd3;border-radius:12px;color:#9f1239;'>
            <h2>Access Denied</h2>
            <p>Your account role (<strong>" . htmlspecialchars($_SESSION['role']) . "</strong>) does not have authorization to access the Admin Panel.</p>
            <p><a href='" . get_base_url() . "logout/logout.php' style='color:#7c3aed;font-weight:bold;'>Click here to logout</a></p>
        </div>");
    }

    if (isset($_SESSION['status']) && $_SESSION['status'] !== 'Active') {
        session_destroy();
        header("Location: " . get_base_url() . "login/login.php?error=inactive");
        exit;
    }
}

function requireReceptionistAuth() {
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        $loginUrl = get_base_url() . 'login/login.php';
        header("Location: $loginUrl");
        exit;
    }

    if (!in_array($_SESSION['role'], ['Receptionist', 'Admin'])) {
        http_response_code(403);
        die("<div style='font-family:sans-serif;max-width:500px;margin:80px auto;text-align:center;padding:30px;background:#fff1f2;border:1px solid #fecdd3;border-radius:12px;color:#9f1239;'>
            <h2>Access Denied</h2>
            <p>Your account role (<strong>" . htmlspecialchars($_SESSION['role']) . "</strong>) does not have authorization to access the Front Desk Receptionist Portal.</p>
            <p><a href='" . get_base_url() . "logout/logout.php' style='color:#7c3aed;font-weight:bold;'>Logout</a></p>
        </div>");
    }

    if (isset($_SESSION['status']) && $_SESSION['status'] !== 'Active') {
        session_destroy();
        header("Location: " . get_base_url() . "login/login.php?error=inactive");
        exit;
    }
}

function requireCashierAuth() {
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        $loginUrl = get_base_url() . 'login/login.php';
        header("Location: $loginUrl");
        exit;
    }

    if (!in_array($_SESSION['role'], ['Cashier', 'Admin'])) {
        http_response_code(403);
        die("<div style='font-family:sans-serif;max-width:500px;margin:80px auto;text-align:center;padding:30px;background:#fff1f2;border:1px solid #fecdd3;border-radius:12px;color:#9f1239;'>
            <h2>Access Denied</h2>
            <p>Your account role (<strong>" . htmlspecialchars($_SESSION['role']) . "</strong>) does not have authorization to access the Cashier Billing Portal.</p>
            <p><a href='" . get_base_url() . "logout/logout.php' style='color:#7c3aed;font-weight:bold;'>Logout</a></p>
        </div>");
    }

    if (isset($_SESSION['status']) && $_SESSION['status'] !== 'Active') {
        session_destroy();
        header("Location: " . get_base_url() . "login/login.php?error=inactive");
        exit;
    }
}

function requirePatientAuth() {
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        $loginUrl = get_base_url() . 'login/login.php';
        header("Location: $loginUrl");
        exit;
    }

    if ($_SESSION['role'] !== 'Patient') {
        http_response_code(403);
        die("<div style='font-family:sans-serif;max-width:500px;margin:80px auto;text-align:center;padding:30px;background:#fff1f2;border:1px solid #fecdd3;border-radius:12px;color:#9f1239;'>
            <h2>Access Denied</h2>
            <p>Your account role (<strong>" . htmlspecialchars($_SESSION['role']) . "</strong>) does not have authorization to access the Patient Client Portal.</p>
            <p><a href='" . get_base_url() . "logout/logout.php' style='color:#7c3aed;font-weight:bold;'>Logout</a></p>
        </div>");
    }

    if (isset($_SESSION['status']) && $_SESSION['status'] !== 'Active') {
        session_destroy();
        header("Location: " . get_base_url() . "login/login.php?error=inactive");
        exit;
    }
}

function get_auth_user_id() {
    return (int)($_SESSION['user_id'] ?? 0);
}

function get_auth_patient_id() {
    return (int)($_SESSION['patient_id'] ?? 0);
}



function get_base_url() {
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    $pos = strpos($scriptDir, '/frontend');
    if ($pos !== false) {
        return substr($scriptDir, 0, $pos) . '/frontend/';
    }
    $posDc = strpos($scriptDir, '/dental_clinic');
    if ($posDc !== false) {
        return substr($scriptDir, 0, $posDc) . '/dental_clinic/frontend/';
    }
    if (getenv('VERCEL') || !is_dir(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/dental_clinic/frontend')) {
        return '/frontend/';
    }
    return '/dental_clinic/frontend/';
}

function set_flash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function get_flash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}
