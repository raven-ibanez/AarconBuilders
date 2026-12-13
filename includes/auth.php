<?php
/**
 * Aarcon Builders - Authentication & Session Management
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

/**
 * Check if a user is currently logged in
 */
function is_logged_in(): bool {
    return isset($_SESSION['user']) && !empty($_SESSION['user']['id']);
}

/**
 * Get the currently logged-in user data
 */
function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

/**
 * Check if the logged-in user is an administrator
 */
function is_admin(): bool {
    $user = current_user();
    return $user !== null && isset($user['role']) && $user['role'] === 'admin';
}

/**
 * Check if the logged-in user is an accountant
 */
function is_accountant(): bool {
    $user = current_user();
    return $user !== null && isset($user['role']) && $user['role'] === 'accountant';
}

/**
 * Check if the logged-in user is specifically an outsourced accountant (deprecated/removed role)
 */
function is_outsourced_accountant(): bool {
    return false;
}

/**
 * Get human-readable role label
 */
function get_user_role_label(?string $role = null): string {
    if ($role === null) {
        $user = current_user();
        $role = $user['role'] ?? 'accountant';
    }
    switch ($role) {
        case 'admin':
            return 'Administrator';
        case 'accountant':
        default:
            return 'Finance Officer';
    }
}


/**
 * Enforce authentication on protected pages
 */
function require_login(): void {
    if (!is_logged_in()) {
        $currentUri = $_SERVER['REQUEST_URI'] ?? 'index.php';
        $_SESSION['redirect_after_login'] = $currentUri;
        header('Location: login.php');
        exit;
    }
}

/**
 * Enforce admin privileges on restricted pages
 */
function require_admin(): void {
    require_login();
    if (!is_admin()) {
        set_flash('danger', 'Access restricted. You need Administrator privileges to access that section.');
        if (php_sapi_name() !== 'cli') {
            header('Location: index.php');
            exit;
        }
    }
}

/**
 * Enforce accountant privileges on accounting pages (strictly restricts admin role)
 */
function require_accountant(): void {
    require_login();
    if (is_admin()) {
        set_flash('info', 'As an Administrator, you only have access to the Administration module.');
        if (php_sapi_name() !== 'cli') {
            header('Location: admin.php');
            exit;
        }
    }
}

if (!defined('LOGIN_RATE_LIMIT_MAX_ATTEMPTS')) {
    define('LOGIN_RATE_LIMIT_MAX_ATTEMPTS', 5);
}
if (!defined('LOGIN_RATE_LIMIT_IP_MAX_ATTEMPTS')) {
    define('LOGIN_RATE_LIMIT_IP_MAX_ATTEMPTS', 5);
}
if (!defined('LOGIN_RATE_LIMIT_GLOBAL_ACCOUNT_MAX_ATTEMPTS')) {
    define('LOGIN_RATE_LIMIT_GLOBAL_ACCOUNT_MAX_ATTEMPTS', 10);
}
if (!defined('LOGIN_RATE_LIMIT_WINDOW_SECONDS')) {
    define('LOGIN_RATE_LIMIT_WINDOW_SECONDS', 900); // 15 minutes
}

/**
 * Determine client IP address safely (without trusting spoofable proxy headers)
 */
function get_client_ip(): string {
    $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    return substr($ip !== '' ? $ip : '127.0.0.1', 0, 64);
}

/**
 * Ensure login_attempts table exists (SQLite & MySQL compatible)
 */
function ensure_login_attempts_table(PDO $db): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    try {
        if (defined('DB_DRIVER') && DB_DRIVER === 'mysql') {
            $db->exec("CREATE TABLE IF NOT EXISTS login_attempts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                login_key VARCHAR(150) NOT NULL,
                ip_address VARCHAR(64) NOT NULL,
                attempted_at INT NOT NULL,
                is_success TINYINT(1) NOT NULL DEFAULT 0,
                INDEX idx_login_attempts_key_ip (login_key, ip_address, attempted_at),
                INDEX idx_login_attempts_ip (ip_address, attempted_at)
            )");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS login_attempts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                login_key VARCHAR(150) NOT NULL,
                ip_address VARCHAR(64) NOT NULL,
                attempted_at INTEGER NOT NULL,
                is_success INTEGER NOT NULL DEFAULT 0
            )");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_login_attempts_key_ip ON login_attempts(login_key, ip_address, attempted_at)");
            $db->exec("CREATE INDEX IF NOT EXISTS idx_login_attempts_ip ON login_attempts(ip_address, attempted_at)");
        }
    } catch (Exception $e) {
        // Non-fatal fallback
    }
}

/**
 * Format remaining cooldown seconds as human-readable text
 */
function format_rate_limit_wait(int $seconds): string {
    $seconds = max(1, $seconds);
    $mins = (int)floor($seconds / 60);
    $secs = $seconds % 60;
    if ($mins > 0 && $secs > 0) {
        return "{$mins} minute(s) and {$secs} second(s)";
    }
    if ($mins > 0) {
        return "{$mins} minute(s)";
    }
    return "{$secs} second(s)";
}

/**
 * Check whether login attempts for (username, IP) or IP exceed the rate limit window
 */
function check_login_rate_limit(string $usernameOrEmail, ?string $ip = null): array {
    $db = get_db();
    ensure_login_attempts_table($db);

    $loginKey = strtolower(trim($usernameOrEmail));
    $clientIp = $ip ?? get_client_ip();
    $now = time();
    $windowStart = $now - LOGIN_RATE_LIMIT_WINDOW_SECONDS;

    try {
        // Prune expired attempts outside the sliding window
        $pruneStmt = $db->prepare('DELETE FROM login_attempts WHERE attempted_at < ?');
        $pruneStmt->execute([$windowStart]);

        // 1. Check per-account + IP limit
        $acctStmt = $db->prepare('SELECT COUNT(*) AS cnt, MIN(attempted_at) AS oldest FROM login_attempts WHERE login_key = ? AND ip_address = ? AND is_success = 0 AND attempted_at >= ?');
        $acctStmt->execute([$loginKey, $clientIp, $windowStart]);
        $acctRow = $acctStmt->fetch(PDO::FETCH_ASSOC);
        $acctCount = (int)($acctRow['cnt'] ?? 0);

        if ($acctCount >= LOGIN_RATE_LIMIT_MAX_ATTEMPTS) {
            $oldest = (int)($acctRow['oldest'] ?? $now);
            $retryAfter = max(1, ($oldest + LOGIN_RATE_LIMIT_WINDOW_SECONDS) - $now);
            return [
                'allowed'            => false,
                'retry_after'        => $retryAfter,
                'remaining_attempts' => 0,
                'message'            => 'Too many failed login attempts for this account. Please wait ' . format_rate_limit_wait($retryAfter) . ' before trying again.'
            ];
        }

        // 2. Check IP-wide brute-force / username-spraying limit
        $ipStmt = $db->prepare('SELECT COUNT(*) AS cnt, MIN(attempted_at) AS oldest FROM login_attempts WHERE ip_address = ? AND is_success = 0 AND attempted_at >= ?');
        $ipStmt->execute([$clientIp, $windowStart]);
        $ipRow = $ipStmt->fetch(PDO::FETCH_ASSOC);
        $ipCount = (int)($ipRow['cnt'] ?? 0);

        if ($ipCount >= LOGIN_RATE_LIMIT_IP_MAX_ATTEMPTS) {
            $oldest = (int)($ipRow['oldest'] ?? $now);
            $retryAfter = max(1, ($oldest + LOGIN_RATE_LIMIT_WINDOW_SECONDS) - $now);
            return [
                'allowed'            => false,
                'retry_after'        => $retryAfter,
                'remaining_attempts' => 0,
                'message'            => 'Too many failed login attempts from your network address. Please wait ' . format_rate_limit_wait($retryAfter) . ' before trying again.'
            ];
        }

        // 3. Check global per-account limit across distributed IPs
        $globStmt = $db->prepare('SELECT COUNT(*) AS cnt, MIN(attempted_at) AS oldest FROM login_attempts WHERE login_key = ? AND is_success = 0 AND attempted_at >= ?');
        $globStmt->execute([$loginKey, $windowStart]);
        $globRow = $globStmt->fetch(PDO::FETCH_ASSOC);
        $globCount = (int)($globRow['cnt'] ?? 0);

        if ($globCount >= LOGIN_RATE_LIMIT_GLOBAL_ACCOUNT_MAX_ATTEMPTS) {
            $oldest = (int)($globRow['oldest'] ?? $now);
            $retryAfter = max(1, ($oldest + LOGIN_RATE_LIMIT_WINDOW_SECONDS) - $now);
            return [
                'allowed'            => false,
                'retry_after'        => $retryAfter,
                'remaining_attempts' => 0,
                'message'            => 'Too many failed login attempts for this account. Please wait ' . format_rate_limit_wait($retryAfter) . ' before trying again.'
            ];
        }

        $acctRemaining = max(0, LOGIN_RATE_LIMIT_MAX_ATTEMPTS - $acctCount);
        $ipRemaining   = max(0, LOGIN_RATE_LIMIT_IP_MAX_ATTEMPTS - $ipCount);

        return [
            'allowed'            => true,
            'retry_after'        => 0,
            'remaining_attempts' => min($acctRemaining, $ipRemaining),
            'message'            => ''
        ];
    } catch (Exception $e) {
        return [
            'allowed'            => true,
            'retry_after'        => 0,
            'remaining_attempts' => min(LOGIN_RATE_LIMIT_MAX_ATTEMPTS, LOGIN_RATE_LIMIT_IP_MAX_ATTEMPTS),
            'message'            => ''
        ];
    }
}

/**
 * Record a failed login attempt or clear failures on successful login
 */
function record_login_attempt(string $usernameOrEmail, bool $success, ?string $ip = null): int {
    $db = get_db();
    ensure_login_attempts_table($db);

    $loginKey = strtolower(trim($usernameOrEmail));
    $clientIp = $ip ?? get_client_ip();

    try {
        if ($success) {
            $delStmt = $db->prepare('DELETE FROM login_attempts WHERE (login_key = ? OR ip_address = ?) AND is_success = 0');
            $delStmt->execute([$loginKey, $clientIp]);
            return min(LOGIN_RATE_LIMIT_MAX_ATTEMPTS, LOGIN_RATE_LIMIT_IP_MAX_ATTEMPTS);
        }

        $insStmt = $db->prepare('INSERT INTO login_attempts (login_key, ip_address, attempted_at, is_success) VALUES (?, ?, ?, 0)');
        $insStmt->execute([$loginKey, $clientIp, time()]);

        $windowStart = time() - LOGIN_RATE_LIMIT_WINDOW_SECONDS;
        $cntStmt = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE login_key = ? AND ip_address = ? AND is_success = 0 AND attempted_at >= ?');
        $cntStmt->execute([$loginKey, $clientIp, $windowStart]);
        $acctFails = (int)$cntStmt->fetchColumn();

        $ipStmt = $db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND is_success = 0 AND attempted_at >= ?');
        $ipStmt->execute([$clientIp, $windowStart]);
        $ipFails = (int)$ipStmt->fetchColumn();

        $acctRemaining = max(0, LOGIN_RATE_LIMIT_MAX_ATTEMPTS - $acctFails);
        $ipRemaining   = max(0, LOGIN_RATE_LIMIT_IP_MAX_ATTEMPTS - $ipFails);
        return min($acctRemaining, $ipRemaining);
    } catch (Exception $e) {
        return min(LOGIN_RATE_LIMIT_MAX_ATTEMPTS, LOGIN_RATE_LIMIT_IP_MAX_ATTEMPTS);
    }
}

/**
 * Authenticate a user by username/email and password
 */
function authenticate_user(string $usernameOrEmail, string $password): array {
    $db = get_db();
    $loginTrimmed = trim($usernameOrEmail);
    $clientIp = get_client_ip();

    $rateCheck = check_login_rate_limit($loginTrimmed, $clientIp);
    if (!$rateCheck['allowed']) {
        try {
            $logStmt = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("LOGIN_BLOCKED", "AUTH", 0, ?)');
            $logStmt->execute(["Rate limit enforced for '{$loginTrimmed}' from IP {$clientIp}."]);
        } catch (Exception $e) {
            // Silently continue
        }
        return [
            'success'      => false,
            'rate_limited' => true,
            'retry_after'  => $rateCheck['retry_after'],
            'message'      => $rateCheck['message']
        ];
    }

    $stmt = $db->prepare('SELECT * FROM users WHERE (LOWER(username) = LOWER(:login) OR LOWER(email) = LOWER(:login)) LIMIT 1');
    $stmt->execute([':login' => $loginTrimmed]);
    $user = $stmt->fetch();

    $isValidUser = $user
        && ($user['status'] === 'active')
        && password_verify($password, $user['password']);

    if (!$isValidUser) {
        $remaining = record_login_attempt($loginTrimmed, false, $clientIp);
        $suffix = $remaining > 0 ? " ({$remaining} attempt(s) remaining)" : ' (Account temporarily locked for 15 minutes)';
        return [
            'success'      => false,
            'rate_limited' => ($remaining === 0),
            'message'      => 'Invalid username or password.' . $suffix
        ];
    }

    // Clear failed login attempts and rotate session ID on successful login
    record_login_attempt($loginTrimmed, true, $clientIp);
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }

    // Update last login timestamp
    try {
        $updateStmt = $db->prepare('UPDATE users SET last_login = datetime("now") WHERE id = ?');
        $updateStmt->execute([$user['id']]);
    } catch (Exception $e) {
        // Non-fatal if driver differs
    }

    // Set user session data
    $_SESSION['user'] = [
        'id'           => (int)$user['id'],
        'username'     => $user['username'],
        'full_name'    => $user['full_name'],
        'email'        => $user['email'],
        'role'         => $user['role'],
        'avatar_color' => $user['avatar_color'] ?? '#dc2626'
    ];

    // Log to audit log
    try {
        $logStmt = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("LOGIN", "AUTH", ?, ?)');
        $logStmt->execute([$user['id'], "User '{$user['username']}' ({$user['full_name']}) logged in successfully."]);
    } catch (Exception $e) {
        // Silently continue
    }

    return ['success' => true, 'user' => $_SESSION['user']];
}

/**
 * Log out current user
 */
function logout_user(): void {
    if (is_logged_in()) {
        $user = current_user();
        try {
            $db = get_db();
            $logStmt = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("LOGOUT", "AUTH", ?, ?)');
            $logStmt->execute([$user['id'] ?? 0, "User '{$user['username']}' logged out."]);
        } catch (Exception $e) {
            // Silently continue
        }
    }

    unset($_SESSION['user']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/**
 * Get setting value with cache
 */
function get_system_setting(string $key, string $default = ''): string {
    static $settingsCache = null;
    
    if ($settingsCache === null) {
        $settingsCache = [];
        try {
            $db = get_db();
            $rows = $db->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
            foreach ($rows as $r) {
                $settingsCache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Exception $e) {
            // Fallback
        }
    }

    return $settingsCache[$key] ?? $default;
}

/**
 * Update or insert a system setting
 */
function set_system_setting(string $key, string $value): bool {
    try {
        $db = get_db();
        $stmt = $db->prepare('INSERT INTO system_settings (setting_key, setting_value, updated_at) VALUES (?, ?, datetime("now")) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = datetime("now")');
        return $stmt->execute([$key, $value]);
    } catch (Exception $e) {
        // Fallback for MySQL or older SQLite syntax
        try {
            $stmt = $db->prepare('REPLACE INTO system_settings (setting_key, setting_value) VALUES (?, ?)');
            return $stmt->execute([$key, $value]);
        } catch (Exception $e2) {
            return false;
        }
    }
}

/**
 * Retrieve the hashed separate Finance Data Reset confirmation password directly from DB
 */
function get_finance_reset_password_hash(): string {
    try {
        $db = get_db();
        $stmt = $db->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute(['finance_reset_password_hash']);
        $val = $stmt->fetchColumn();
        return is_string($val) ? $val : '';
    } catch (Exception $e) {
        return '';
    }
}

/**
 * Check whether the Finance Data Reset password is still using the initial default
 */
function is_default_finance_reset_password(): bool {
    try {
        $db = get_db();
        $stmt = $db->prepare('SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute(['finance_reset_password_is_default']);
        $val = $stmt->fetchColumn();
        return $val === '1';
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Verify a candidate password against the separate Finance Data Reset confirmation password
 */
function verify_finance_reset_password(string $inputPassword): bool {
    if ($inputPassword === '') {
        return false;
    }
    $hash = get_finance_reset_password_hash();
    if ($hash === '') {
        return false;
    }
    return password_verify($inputPassword, $hash);
}

/**
 * Save a new separate Finance Data Reset confirmation password (hashed)
 */
function update_finance_reset_password(string $newPassword): bool {
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $ok1 = set_system_setting('finance_reset_password_hash', $hash);
    $ok2 = set_system_setting('finance_reset_password_is_default', '0');
    return $ok1 && $ok2;
}

/**
 * Verify a password against the currently logged-in administrator's login password
 */
function verify_current_admin_password(string $inputPassword): bool {
    if ($inputPassword === '' || !is_admin()) {
        return false;
    }
    $user = current_user();
    if (!$user || empty($user['id'])) {
        return false;
    }
    try {
        $db = get_db();
        $stmt = $db->prepare('SELECT password FROM users WHERE id = ? AND role = "admin" LIMIT 1');
        $stmt->execute([(int)$user['id']]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) && password_verify($inputPassword, $hash);
    } catch (Exception $e) {
        return false;
    }
}
