<?php
declare(strict_types=1);

$configPath = __DIR__ . '/../config/config.php';
if (!is_file($configPath)) {
    http_response_code(500);
    exit('Configuration missing. Copy config/config.example.php to config/config.php.');
}
$config = require $configPath;

// Keep administrator and creator authentication in separate browser cookies.
// Each protected area selects its own session based on the current route.
$scriptName = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
$requestedContext = (string)($_GET['session_context'] ?? $_GET['scope'] ?? '');
if (in_array($requestedContext, ['admin', 'creator', 'public'], true)) {
    $sessionContext = $requestedContext;
} elseif (in_array($scriptName, ['admin.php', 'admin-content.php'], true)) {
    $sessionContext = 'admin';
} elseif (in_array($scriptName, ['workspace.php', 'content-edit.php', 'content-delete.php'], true)) {
    $sessionContext = 'creator';
} else {
    // Public-facing pages share the creator session by default. This keeps an
    // authenticated creator signed in while navigating between the homepage,
    // Marketplace, stories, articles, and other public modules even when a link
    // does not explicitly carry session_context=creator. The administrator
    // session remains isolated on admin routes, and callers may still request
    // an explicit public session with session_context=public.
    $sessionContext = 'creator';
}

function configure_app_session(string $context): void {
    global $config;
    $baseName = (string)$config['app']['session_name'];
    session_name(substr($baseName . '_' . strtoupper($context), 0, 128));
    session_set_cookie_params([
        'path' => '/',
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
}
configure_app_session($sessionContext);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// Keep Creator session context explicit on every internal navigation target.
// This covers ordinary links, links styled as buttons, forms, and links added
// dynamically by page scripts (including Marketplace cart controls).
if ($sessionContext === 'creator') {
    ob_start(static function (string $html): string {
        if (stripos($html, '</body>') === false) return $html;
        $script = <<<'HTML'
<script>
(function () {
    'use strict';
    function addCreatorContext(element, attribute) {
        var raw = element.getAttribute(attribute);
        if (!raw || raw.charAt(0) === '#' || /^(?:javascript:|mailto:|tel:|data:)/i.test(raw)) return;
        try {
            var url = new URL(raw, window.location.href);
            if (url.origin !== window.location.origin) return;
            if (!url.searchParams.has('session_context')) {
                url.searchParams.set('session_context', 'creator');
                element.setAttribute(attribute, url.pathname + url.search + url.hash);
            }
        } catch (error) { /* Leave malformed or unsupported targets unchanged. */ }
    }
    function process(root) {
        if (root.matches && root.matches('a[href]')) addCreatorContext(root, 'href');
        if (root.matches && root.matches('form[action]')) addCreatorContext(root, 'action');
        if (root.querySelectorAll) {
            root.querySelectorAll('a[href]').forEach(function (el) { addCreatorContext(el, 'href'); });
            root.querySelectorAll('form[action]').forEach(function (el) { addCreatorContext(el, 'action'); });
        }
    }
    process(document);
    document.addEventListener('click', function (event) {
        var link = event.target.closest && event.target.closest('a[href]');
        if (link) addCreatorContext(link, 'href');
    }, true);
    document.addEventListener('submit', function (event) {
        if (event.target && event.target.matches('form')) addCreatorContext(event.target, 'action');
    }, true);
    new MutationObserver(function (records) {
        records.forEach(function (record) {
            record.addedNodes.forEach(function (node) {
                if (node.nodeType === 1) process(node);
            });
        });
    }).observe(document.documentElement, { childList: true, subtree: true });
})();
</script>
HTML;
        return str_ireplace('</body>', $script . '</body>', $html);
    });
}

/**
 * Switch from the public sign-in session into the independent role session.
 * The public session remains separate, so logging out of one role cannot
 * invalidate the other role's cookie or server-side session.
 */
function switch_app_session_context(string $context): void {
    if (!in_array($context, ['admin', 'creator'], true)) {
        throw new InvalidArgumentException('Invalid session context.');
    }
    global $config;
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    configure_app_session($context);
    session_id('');
    session_start();
    session_regenerate_id(true);
}

$db = $config['db'];
$dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $db['host'], $db['name'], $db['charset']);
$pdo = new PDO($dsn, $db['user'], $db['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

// Joomla-style content taxonomy: one root category may contain one level of
// subcategories. Articles retain a required root category and may optionally
// reference one of its child categories.
$taxonomyColumnExists = static function(string $table, string $column) use ($pdo): bool {
    $check = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $check->execute([$table, $column]);
    return (int)$check->fetchColumn() > 0;
};
if (!$taxonomyColumnExists('categories', 'parent_id')) {
    $pdo->exec('ALTER TABLE categories ADD COLUMN parent_id BIGINT UNSIGNED NULL AFTER description');
    $pdo->exec('ALTER TABLE categories ADD INDEX idx_categories_parent (parent_id)');
}
if (!$taxonomyColumnExists('content', 'subcategory_id')) {
    $pdo->exec('ALTER TABLE content ADD COLUMN subcategory_id BIGINT UNSIGNED NULL AFTER category_id');
    $pdo->exec('ALTER TABLE content ADD INDEX idx_content_subcategory (subcategory_id)');
}
$taxonomyForeignKeyExists = static function(string $constraint) use ($pdo): bool {
    $check = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME IN (\'categories\',\'content\') AND CONSTRAINT_NAME=? AND CONSTRAINT_TYPE=\'FOREIGN KEY\'');
    $check->execute([$constraint]);
    return (int)$check->fetchColumn() > 0;
};
if (!$taxonomyForeignKeyExists('fk_categories_parent')) {
    $pdo->exec('ALTER TABLE categories ADD CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL');
}
if (!$taxonomyForeignKeyExists('fk_content_subcategory')) {
    $pdo->exec('ALTER TABLE content ADD CONSTRAINT fk_content_subcategory FOREIGN KEY (subcategory_id) REFERENCES categories(id) ON DELETE SET NULL');
}
// Creator profile presentation fields. Existing installations are upgraded safely.
$creatorProfileColumns = [
    'avatar_path' => 'VARCHAR(500) NULL',
    'banner_path' => 'VARCHAR(500) NULL',
    'short_bio' => 'VARCHAR(500) NULL',
    'facebook_url' => 'VARCHAR(500) NULL',
    'x_url' => 'VARCHAR(500) NULL',
    'youtube_url' => 'VARCHAR(500) NULL',
    'other_social_links' => 'LONGTEXT NULL',
    'affiliate_links' => 'LONGTEXT NULL',
    'direct_support_url' => 'VARCHAR(500) NULL',
    'ecommerce_url' => 'VARCHAR(500) NULL',
];
foreach ($creatorProfileColumns as $column => $definition) {
    if (!$taxonomyColumnExists('users', $column)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN {$column} {$definition}");
    }
}

$pdo->exec("INSERT INTO categories (name, slug, description, is_active, parent_id) VALUES ('Uncategorized', 'uncategorized', 'Articles that have not been assigned to a specific category.', 1, NULL) ON DUPLICATE KEY UPDATE description=VALUES(description), is_active=1, parent_id=NULL");

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): array {
    global $pdo;
    $user = current_user();
    if (!$user) { header('Location: ../index.php#sign-in-modal'); exit; }

    // Revalidate the account on every protected request so deleted or disabled
    // accounts cannot continue using an existing creator/admin session.
    $check = $pdo->prepare('SELECT id, account_status FROM users WHERE id = ? LIMIT 1');
    $check->execute([(int)($user['id'] ?? 0)]);
    $account = $check->fetch(PDO::FETCH_ASSOC);
    if (!$account || ($account['account_status'] ?? '') !== 'approved') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
        }
        session_destroy();
        header('Location: ../index.php?account_removed=1#sign-in-modal');
        exit;
    }
    return $user;
}
function require_admin(): array {
    $user = require_login();
    if (($user['role'] ?? '') !== 'system_admin') { http_response_code(403); exit('Forbidden'); }
    return $user;
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419); exit('Invalid security token. Refresh and try again.');
    }
}

/**
 * Sign-in CSRF tokens are stateless so two independent role logins submitted
 * from separate tabs cannot invalidate one another through shared PHP session
 * state. The signature is derived from server-only application configuration.
 */
function signin_csrf_secret(): string {
    global $config;
    $material = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return hash('sha256', is_string($material) ? $material : (string)$config['app']['session_name']);
}
function signin_csrf_token(): string {
    $payload = time() . '.' . bin2hex(random_bytes(16));
    $signature = hash_hmac('sha256', $payload, signin_csrf_secret());
    return $payload . '.' . $signature;
}
function verify_signin_csrf(): void {
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent)) {
        http_response_code(419);
        exit('Invalid security token. Refresh and try again.');
    }
    $parts = explode('.', $sent);
    if (count($parts) !== 3 || !ctype_digit($parts[0])) {
        http_response_code(419);
        exit('Invalid security token. Refresh and try again.');
    }
    $issuedAt = (int)$parts[0];
    $payload = $parts[0] . '.' . $parts[1];
    $expected = hash_hmac('sha256', $payload, signin_csrf_secret());
    if ($issuedAt > time() || time() - $issuedAt > 7200 || !hash_equals($expected, $parts[2])) {
        http_response_code(419);
        exit('Invalid security token. Refresh and try again.');
    }
}
