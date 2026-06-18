<?php
/**
 * ConvertKit - Server Environment Checker
 * 
 * Self-contained installer script that checks PHP version, extensions,
 * system tools, configuration, directories, and database setup.
 * Run this before using ConvertKit for the first time.
 * 
 * Usage: php -S 0.0.0.0:8080 -t . then visit /installer.php
 */

// ─── Run Checks ───────────────────────────────────────────────────
$checks = [];
$allPassed = true;
$hasWarnings = false;

// 1. PHP Version
$phpVersion = PHP_VERSION;
$phpOK = version_compare($phpVersion, '8.0.0', '>=');
$checks['php_version'] = [
    'label' => 'PHP Version',
    'status' => $phpOK ? 'pass' : 'fail',
    'value' => $phpVersion,
    'required' => '8.0+',
    'tip' => $phpOK ? '' : 'Upgrade PHP to 8.0 or higher.'
];
if (!$phpOK) $allPassed = false;

// 2. Required PHP Extensions
$requiredExts = [
    'sqlite3' => 'php-sqlite3',
    'gd' => 'php-gd',
    'mbstring' => 'php-mbstring',
    'zip' => 'php-zip',
];
foreach ($requiredExts as $ext => $pkg) {
    $loaded = extension_loaded($ext);
    $checks['ext_' . $ext] = [
        'label' => 'PHP Extension: ' . $ext,
        'status' => $loaded ? 'pass' : 'fail',
        'value' => $loaded ? '✓ Loaded' : '✗ Missing',
        'install' => $loaded ? '' : "sudo apt-get install {$pkg}",
        'tip' => $loaded ? '' : "Install with: sudo apt-get install {$pkg}",
    ];
    if (!$loaded) $allPassed = false;
}

// Check simplexml separately (usually built-in)
$simplexmlLoaded = extension_loaded('simplexml');
$checks['ext_simplexml'] = [
    'label' => 'PHP Extension: simplexml',
    'status' => $simplexmlLoaded ? 'pass' : 'fail',
    'value' => $simplexmlLoaded ? '✓ Loaded' : '✗ Missing',
    'install' => $simplexmlLoaded ? '' : 'sudo apt-get install php-xml',
    'tip' => $simplexmlLoaded ? '' : 'Needed for .xlsx file parsing.',
];
if (!$simplexmlLoaded) $allPassed = false;

// 3. Optional PHP Extensions
$optionalExts = [
    'imagick' => 'php-imagick',
    'curl' => 'php-curl',
];
foreach ($optionalExts as $ext => $pkg) {
    $loaded = extension_loaded($ext);
    $checks['opt_' . $ext] = [
        'label' => 'PHP Extension: ' . $ext . ' (optional)',
        'status' => $loaded ? 'pass' : 'warn',
        'value' => $loaded ? '✓ Loaded' : '○ Not installed',
        'install' => $loaded ? '' : "sudo apt-get install {$pkg}",
        'tip' => $loaded ? '' : ($ext === 'imagick' ? 'Enables better PDF→Image conversion.' : 'Enables remote URL fetching if needed.'),
    ];
    if (!$loaded) $hasWarnings = true;
}

// 4. System Tools
$systemTools = [
    'pdftotext' => ['label' => 'pdftotext', 'pkg' => 'poppler-utils', 'desc' => 'PDF → Text conversion'],
    'gs' => ['label' => 'Ghostscript (gs)', 'pkg' => 'ghostscript', 'desc' => 'PDF Merge/Split/Compress, PDF→Image fallback'],
    'wkhtmltopdf' => ['label' => 'wkhtmltopdf', 'pkg' => 'wkhtmltopdf', 'desc' => 'Document Editor PDF export'],
];

// Check libreoffice
$libreOffice = null;
if (self_canExecute('libreoffice')) $libreOffice = 'libreoffice';
elseif (self_canExecute('soffice')) $libreOffice = 'soffice';

$checks['tool_libreoffice'] = [
    'label' => 'LibreOffice (optional)',
    'status' => $libreOffice ? 'pass' : 'warn',
    'value' => $libreOffice ? "✓ Found ({$libreOffice})" : '○ Not installed',
    'install' => $libreOffice ? '' : 'sudo apt-get install libreoffice',
    'tip' => $libreOffice ? '' : 'Needed for PDF↔DOC/DOCX and .xls file parsing.',
];
if (!$libreOffice) $hasWarnings = true;

foreach ($systemTools as $tool => $info) {
    $found = self_canExecute($tool);
    $checks['tool_' . $tool] = [
        'label' => $info['label'] . ' (optional)',
        'status' => $found ? 'pass' : 'warn',
        'value' => $found ? '✓ Found' : '○ Not installed',
        'install' => $found ? '' : "sudo apt-get install {$info['pkg']}",
        'tip' => $found ? '' : "{$info['desc']}. Install: sudo apt-get install {$info['pkg']}",
    ];
    if (!$found) $hasWarnings = true;
}

// 5. PHP Configuration
$iniChecks = [
    'upload_max_filesize' => ['recommended' => '50M', 'min' => 2 * 1024 * 1024],
    'post_max_size' => ['recommended' => '50M', 'min' => 2 * 1024 * 1024],
    'max_execution_time' => ['recommended' => '300', 'min' => 30],
    'memory_limit' => ['recommended' => '128M', 'min' => 32 * 1024 * 1024],
];

foreach ($iniChecks as $key => $cfg) {
    $current = ini_get($key);
    $currentBytes = self_returnBytes($current);
    $minBytes = $cfg['min'];
    
    $ok = $currentBytes >= $minBytes;
    $checks['ini_' . $key] = [
        'label' => 'PHP Setting: ' . $key,
        'status' => $ok ? 'pass' : 'warn',
        'value' => $current,
        'recommended' => $cfg['recommended'],
        'tip' => $ok ? '' : "Recommended: {$cfg['recommended']}. Currently: {$current}",
    ];
    if (!$ok) $hasWarnings = true;
}

// 6. Directory Setup
$baseDir = __DIR__;
$dirsToCheck = [
    'uploads' => 'Upload directory',
    'output' => 'Output directory',
    'config' => 'Config directory',
];

foreach ($dirsToCheck as $dir => $desc) {
    $path = $baseDir . '/' . $dir;
    $exists = is_dir($path);
    $writable = $exists && is_writable($path);
    
    if (!$exists) {
        $created = @mkdir($path, 0755, true);
    } else {
        $created = true;
    }
    
    $checks['dir_' . $dir] = [
        'label' => $desc . ' (' . $dir . '/)',
        'status' => ($exists || $created) && $writable ? 'pass' : ($exists ? 'warn' : 'fail'),
        'value' => ($exists || $created) ? ($writable ? '✓ Ready' : '⚠ Not writable') : '✗ Missing',
        'tip' => ($exists || $created) ? ($writable ? '' : "Run: chmod 755 {$path}") : "Run: mkdir -p {$path}",
    ];
    if (!$exists && !$created) $allPassed = false;
}

// HTACCESS files
foreach (['uploads', 'output'] as $dir) {
    $htPath = $baseDir . '/' . $dir . '/.htaccess';
    $htExists = file_exists($htPath);
    $checks['ht_' . $dir] = [
        'label' => '.htaccess protection (' . $dir . '/)',
        'status' => $htExists ? 'pass' : 'warn',
        'value' => $htExists ? '✓ Present' : '○ Missing (optional)',
        'tip' => $htExists ? '' : 'Create .htaccess with "Deny from all" for extra security.',
    ];
    if (!$htExists) $hasWarnings = true;
}

// Schema file check
$schemaPath = $baseDir . '/schema.sql';
$schemaExists = file_exists($schemaPath);
$checks['schema'] = [
    'label' => 'Database schema (schema.sql)',
    'status' => $schemaExists ? 'pass' : 'fail',
    'value' => $schemaExists ? '✓ Found' : '✗ Missing',
    'tip' => $schemaExists ? '' : 'schema.sql is required for database initialization.',
];
if (!$schemaExists) $allPassed = false;

// 7. Database Initialization
$dbPath = $baseDir . '/convertkit.db';
$dbInitialized = false;
$dbError = '';

if ($schemaExists && extension_loaded('sqlite3')) {
    try {
        $db = new SQLite3($dbPath);
        $db->exec('PRAGMA journal_mode=WAL');
        $db->exec('PRAGMA foreign_keys=ON');
        
        $schema = file_get_contents($schemaPath);
        if ($schema !== false) {
            $db->exec($schema);
        }
        
        // Verify table exists
        $result = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='conversions'");
        if ($result && $result->fetchArray()) {
            $dbInitialized = true;
        }
        $db->close();
    } catch (\Exception $e) {
        $dbError = $e->getMessage();
    }
}

$checks['database'] = [
    'label' => 'SQLite Database',
    'status' => $dbInitialized ? 'pass' : 'fail',
    'value' => $dbInitialized ? '✓ Initialized' : '✗ Error: ' . ($dbError ? htmlspecialchars($dbError) : 'Check SQLite3 extension'),
    'tip' => $dbInitialized ? '' : 'Ensure SQLite3 extension is installed and schema.sql exists.',
];
if (!$dbInitialized) $allPassed = false;

// Config file check
$configPath = $baseDir . '/config/donate.php';
$configExists = file_exists($configPath);
$checks['config'] = [
    'label' => 'Donate config (config/donate.php)',
    'status' => $configExists ? 'pass' : 'info',
    'value' => $configExists ? '✓ Found' : '○ Default (will be created)',
    'tip' => $configExists ? '' : 'config/donate.php can be customized with your payment details.',
];

// 8. Overall Status
$overall = 'pass';
if (!$allPassed) {
    $overall = 'fail';
} elseif ($hasWarnings) {
    $overall = 'warn';
}

$statusMessages = [
    'pass' => '✅ All systems ready! ConvertKit is fully operational.',
    'warn' => '⚠️ Some optional features have limited functionality. See details below.',
    'fail' => '❌ Setup incomplete. Please resolve the critical issues below before using ConvertKit.',
];

// ─── Helper Functions ─────────────────────────────────────────────
function self_canExecute(string $command): bool {
    $result = shell_exec("which {$command} 2>/dev/null");
    return !empty($result);
}

function self_returnBytes(string $val): int {
    $val = trim($val);
    if (empty($val)) return 0;
    $last = strtolower($val[strlen($val) - 1]);
    $num = (int)$val;
    return match($last) {
        'g' => $num * 1073741824,
        'm' => $num * 1048576,
        'k' => $num * 1024,
        default => $num,
    };
}

// ─── Render UI ────────────────────────────────────────────────────
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ConvertKit — Server Environment Check</title>
    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --primary-light: #dbeafe;
            --success: #16a34a;
            --success-light: #dcfce7;
            --error: #dc2626;
            --error-light: #fee2e2;
            --warning: #d97706;
            --warning-light: #fef3c7;
            --info: #2563eb;
            --info-light: #dbeafe;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --radius: 8px;
            --shadow: 0 1px 3px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: var(--gray-50);
            color: var(--gray-800);
            line-height: 1.6;
        }
        .header {
            background: linear-gradient(135deg, var(--primary) 0%, #7c3aed 100%);
            color: white; padding: 2rem 1rem; text-align: center;
        }
        .header h1 { font-size: 1.75rem; font-weight: 700; margin-bottom: 0.25rem; }
        .header p { opacity: 0.9; font-size: 0.95rem; }
        .container { max-width: 800px; margin: 0 auto; padding: 1.5rem 1rem; }
        
        /* Status badges */
        .badge {
            display: inline-flex; align-items: center; gap: 0.25rem;
            padding: 0.5rem 1rem; border-radius: 9999px; font-weight: 700; font-size: 1rem;
        }
        .badge.pass { background: var(--success-light); color: #15803d; }
        .badge.warn { background: var(--warning-light); color: #92400e; }
        .badge.fail { background: var(--error-light); color: var(--error); }
        
        .status-banner {
            text-align: center; padding: 1.5rem; border-radius: var(--radius);
            margin-bottom: 1.5rem;
        }
        .status-banner.pass { background: var(--success-light); border: 1px solid #bbf7d0; }
        .status-banner.warn { background: var(--warning-light); border: 1px solid #fde68a; }
        .status-banner.fail { background: var(--error-light); border: 1px solid #fecaca; }
        .status-banner p { font-size: 0.9rem; margin-top: 0.5rem; }
        
        /* Check items */
        .check-group { margin-bottom: 1.5rem; }
        .check-group h3 {
            font-size: 1rem; font-weight: 700; color: var(--gray-700);
            padding-bottom: 0.5rem; border-bottom: 1px solid var(--gray-200); margin-bottom: 0.75rem;
        }
        .check-item {
            display: flex; align-items: flex-start; gap: 0.75rem;
            padding: 0.6rem 0.75rem; border-radius: 6px; margin-bottom: 4px;
            background: white; border: 1px solid var(--gray-100);
        }
        .check-item .icon { flex-shrink: 0; font-size: 1.1rem; margin-top: 1px; }
        .check-item .info { flex: 1; min-width: 0; }
        .check-item .info .label { font-weight: 600; font-size: 0.85rem; }
        .check-item .info .detail { font-size: 0.78rem; color: var(--gray-500); margin-top: 1px; }
        .check-item .info .install { font-size: 0.75rem; margin-top: 3px; }
        .check-item .info .install code {
            background: var(--gray-100); padding: 1px 5px; border-radius: 3px;
            font-size: 0.75rem; color: var(--gray-700);
        }
        .check-item .value {
            flex-shrink: 0; font-size: 0.78rem; font-weight: 600;
            padding: 2px 8px; border-radius: 4px; text-align: right;
        }
        .check-item.pass { border-left: 3px solid var(--success); }
        .check-item.pass .value { color: var(--success); }
        .check-item.warn { border-left: 3px solid var(--warning); }
        .check-item.warn .value { color: #92400e; }
        .check-item.fail { border-left: 3px solid var(--error); background: var(--error-light); }
        .check-item.fail .value { color: var(--error); }
        .check-item.info { border-left: 3px solid var(--info); }
        .check-item.info .value { color: var(--info); }

        .nav-link {
            display: inline-block; padding: 0.75rem 1.5rem; background: var(--primary);
            color: white; border-radius: 6px; text-decoration: none; font-weight: 600;
            margin-top: 0.5rem;
        }
        .nav-link:hover { background: var(--primary-dark); }
        .footer {
            text-align: center; padding: 2rem; color: var(--gray-400); font-size: 0.8rem;
        }
        .footer .warning {
            background: var(--warning-light); color: #92400e; padding: 0.75rem 1rem;
            border-radius: 6px; margin-top: 1rem; font-size: 0.9rem;
            border: 1px solid #fde68a;
        }
        .meta { font-size: 0.75rem; color: var(--gray-400); margin-top: 0.25rem; }
        
        @media (max-width: 640px) {
            .check-item { flex-wrap: wrap; }
            .check-item .value { width: 100%; text-align: left; margin-top: 4px; }
            .header h1 { font-size: 1.35rem; }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>🔧 ConvertKit — Server Check</h1>
        <p>Verifying your server environment for ConvertKit</p>
    </div>

    <div class="container">
        <!-- Overall Status -->
        <div class="status-banner <?= $overall ?>">
            <span class="badge <?= $overall ?>">
                <?= $overall === 'pass' ? '✅' : ($overall === 'warn' ? '⚠️' : '❌') ?>
                <?= $overall === 'pass' ? 'All Systems Ready' : ($overall === 'warn' ? 'Some Features Limited' : 'Setup Incomplete') ?>
            </span>
            <p><?= $statusMessages[$overall] ?></p>
        </div>

        <!-- PHP Version -->
        <div class="check-group">
            <h3>🐘 PHP</h3>
            <?php renderCheck($checks['php_version']); ?>
        </div>

        <!-- Required Extensions -->
        <div class="check-group">
            <h3>🔌 Required PHP Extensions</h3>
            <?php
            foreach ($checks as $key => $check) {
                if (str_starts_with($key, 'ext_')) renderCheck($check);
            }
            ?>
        </div>

        <!-- Optional Extensions -->
        <div class="check-group">
            <h3>🔌 Optional PHP Extensions</h3>
            <?php
            foreach ($checks as $key => $check) {
                if (str_starts_with($key, 'opt_')) renderCheck($check);
            }
            ?>
        </div>

        <!-- System Tools -->
        <div class="check-group">
            <h3>🛠️ System Tools</h3>
            <?php
            foreach ($checks as $key => $check) {
                if (str_starts_with($key, 'tool_')) renderCheck($check);
            }
            ?>
        </div>

        <!-- PHP Configuration -->
        <div class="check-group">
            <h3>⚙️ PHP Configuration</h3>
            <?php
            foreach ($checks as $key => $check) {
                if (str_starts_with($key, 'ini_')) renderCheck($check);
            }
            ?>
            <p style="font-size:0.75rem;color:var(--gray-400);margin-top:6px;">
                For large files, edit <code>php.ini</code> or add to <code>.user.ini</code>:
                <code>upload_max_filesize = 100M</code>, <code>post_max_size = 100M</code>,
                <code>max_execution_time = 300</code>
            </p>
        </div>

        <!-- Directory Setup -->
        <div class="check-group">
            <h3>📁 Directories &amp; Files</h3>
            <?php
            foreach ($checks as $key => $check) {
                if (str_starts_with($key, 'dir_') || str_starts_with($key, 'ht_') || $key === 'schema' || $key === 'config') {
                    renderCheck($check);
                }
            }
            ?>
        </div>

        <!-- Database -->
        <div class="check-group">
            <h3>🗄️ Database</h3>
            <?php renderCheck($checks['database']); ?>
        </div>

        <!-- Navigation -->
        <div style="text-align:center;margin-top:1.5rem;">
            <a href="index.php" class="nav-link">🚀 Go to ConvertKit</a>
        </div>

        <div class="footer">
            <p>ConvertKit — Self-hosted file converter</p>
            <div class="warning">
                ⚠️ <strong>Security warning:</strong> For production use, delete this <code>installer.php</code> file
                after setup to prevent unauthorized access.
                <br><code style="font-size:0.8rem;">rm <?= htmlspecialchars(__FILE__) ?></code>
            </div>
            <p class="meta">Server: <?= php_uname('s') ?> | PHP: <?= PHP_VERSION ?> | Checked: <?= date('Y-m-d H:i:s') ?></p>
        </div>
    </div>
</body>
</html>
<?php

// ─── Render Helper ────────────────────────────────────────────────
function renderCheck(array $check): void {
    $status = $check['status'];
    $icons = ['pass' => '✅', 'fail' => '❌', 'warn' => '⚠️', 'info' => 'ℹ️'];
    $icon = $icons[$status] ?? '❓';
    ?>
    <div class="check-item <?= $status ?>">
        <div class="icon"><?= $icon ?></div>
        <div class="info">
            <div class="label"><?= htmlspecialchars($check['label']) ?></div>
            <div class="detail">
                <?php if (isset($check['recommended'])): ?>
                    Current: <?= htmlspecialchars($check['value']) ?> | Recommended: <?= htmlspecialchars($check['recommended']) ?>
                <?php else: ?>
                    <?= htmlspecialchars($check['value']) ?>
                <?php endif; ?>
            </div>
            <?php if (!empty($check['tip']) && $status !== 'pass'): ?>
                <div class="install">💡 <?= $check['tip'] ?></div>
            <?php endif; ?>
            <?php if (!empty($check['install'])): ?>
                <div class="install">📦 <code><?= htmlspecialchars($check['install']) ?></code></div>
            <?php endif; ?>
        </div>
        <div class="value">
            <?= $status === 'pass' ? '✓ OK' : ($status === 'warn' ? 'Optional' : ($status === 'fail' ? 'Required' : '')) ?>
        </div>
    </div>
    <?php
}