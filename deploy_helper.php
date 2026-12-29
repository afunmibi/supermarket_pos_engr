<?php
/**
 * T-O Glamour POS - Web Deployment & Maintenance Tool
 * Designed for cPanel shared hosting without SSH/CLI access.
 * Delete this file after deployment completes!
 */

ini_set('display_errors', 1);
error_reporting(E_ALL);

define('SECRET_PIN', 'toglamour2026'); // Change or use this PIN to access

session_start();
$authenticated = isset($_SESSION['deploy_auth']) && $_SESSION['deploy_auth'] === true;

// Handle Login
if (isset($_POST['pin'])) {
    if ($_POST['pin'] === SECRET_PIN) {
        $_SESSION['deploy_auth'] = true;
        $authenticated = true;
    } else {
        $error = "Invalid Security PIN.";
    }
}

// Handle Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}

// Self Destruct
if ($authenticated && isset($_POST['action']) && $_POST['action'] === 'self_destruct') {
    @unlink(__FILE__);
    session_destroy();
    die('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Deleted</title><style>body{font-family:sans-serif;padding:40px;background:#09090b;color:#22c55e;text-align:center;}</style></head><body><h2>deploy_helper.php has been permanently deleted!</h2><p style="color:#a1a1aa">Your production server is secure.</p><p><a href="/" style="color:#38bdf8">Go to POS Homepage</a></p></body></html>');
}

// Resolve App Directory
$appPath = __DIR__ . '/supermarket_pos_engr';
if (!is_dir($appPath)) {
    $appPath = dirname(__DIR__) . '/supermarket_pos_engr';
}
if (!is_dir($appPath)) {
    $appPath = __DIR__;
}

$envPath = $appPath . '/.env';
$hasApp = is_dir($appPath) && file_exists($appPath . '/vendor/autoload.php');
$output = '';
$actionStatus = '';

// Bootstrap Laravel if authenticated and app exists
if ($authenticated && $hasApp) {
    require_once $appPath . '/vendor/autoload.php';
    $app = require_once $appPath . '/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        $action = $_POST['action'];
        try {
            switch ($action) {
                case 'key_generate':
                    Illuminate\Support\Facades\Artisan::call('key:generate', ['--force' => true]);
                    $output = Illuminate\Support\Facades\Artisan::output();
                    $actionStatus = 'success';
                    break;

                case 'migrate':
                    Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                    $output = Illuminate\Support\Facades\Artisan::output();
                    $actionStatus = 'success';
                    break;

                case 'optimize_clear':
                    Illuminate\Support\Facades\Artisan::call('optimize:clear');
                    $output = Illuminate\Support\Facades\Artisan::output();
                    $actionStatus = 'success';
                    break;

                case 'optimize_cache':
                    Illuminate\Support\Facades\Artisan::call('config:cache');
                    $out1 = Illuminate\Support\Facades\Artisan::output();
                    Illuminate\Support\Facades\Artisan::call('route:cache');
                    $out2 = Illuminate\Support\Facades\Artisan::output();
                    Illuminate\Support\Facades\Artisan::call('view:cache');
                    $out3 = Illuminate\Support\Facades\Artisan::output();
                    $output = $out1 . "\n" . $out2 . "\n" . $out3;
                    $actionStatus = 'success';
                    break;

                case 'storage_link':
                    Illuminate\Support\Facades\Artisan::call('storage:link');
                    $output = Illuminate\Support\Facades\Artisan::output();
                    $actionStatus = 'success';
                    break;

                case 'test_db':
                    $pdo = Illuminate\Support\Facades\DB::connection()->getPdo();
                    $tables = Illuminate\Support\Facades\DB::select('SHOW TABLES');
                    $output = "Database connection SUCCESSFUL!\nConnected Database: " . Illuminate\Support\Facades\DB::getDatabaseName() . "\nTotal Tables Found: " . count($tables);
                    $actionStatus = 'success';
                    break;
            }
        } catch (\Throwable $e) {
            $output = "ERROR:\n" . $e->getMessage() . "\n\nFile: " . $e->getFile() . " (Line " . $e->getLine() . ")\n" . $e->getTraceAsString();
            $actionStatus = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>T-O Glamour POS - Deployment Helper</title>
    <style>
        :root {
            --bg: #09090b;
            --card: #18181b;
            --border: #27272a;
            --text: #f4f4f5;
            --muted: #a1a1aa;
            --primary: #3b82f6;
            --primary-hover: #2563eb;
            --success: #22c55e;
            --danger: #ef4444;
            --warning: #f59e0b;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: var(--bg); color: var(--text); padding: 24px; min-height: 100vh; }
        .container { max-width: 800px; margin: 0 auto; }
        .card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 24px; margin-bottom: 20px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.2); }
        h1 { font-size: 1.5rem; font-weight: 700; margin-bottom: 6px; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 6px; font-size: 12px; font-weight: 600; margin-left: 8px; }
        .badge-success { background: #052e16; color: #4ade80; border: 1px solid #166534; }
        .badge-danger { background: #450a0a; color: #f87171; border: 1px solid #991b1b; }
        .badge-warning { background: #451a03; color: #fbbf24; border: 1px solid #92400e; }
        p { color: var(--muted); font-size: 0.9rem; line-height: 1.5; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-top: 16px; }
        button, .btn { background: #27272a; border: 1px solid #3f3f46; color: var(--text); padding: 10px 16px; border-radius: 8px; font-size: 0.875rem; font-weight: 500; cursor: pointer; text-align: center; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.15s; }
        button:hover, .btn:hover { background: #3f3f46; }
        button.btn-primary { background: var(--primary); border-color: var(--primary); color: white; }
        button.btn-primary:hover { background: var(--primary-hover); }
        button.btn-danger { background: #7f1d1d; border-color: #991b1b; color: white; }
        button.btn-danger:hover { background: #991b1b; }
        .terminal { background: #000; border: 1px solid #27272a; border-radius: 8px; padding: 16px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.85rem; color: #22c55e; white-space: pre-wrap; word-break: break-all; max-height: 350px; overflow-y: auto; margin-top: 16px; }
        .input-group { display: flex; gap: 8px; margin-top: 16px; }
        input[type="password"], input[type="text"] { background: #09090b; border: 1px solid #3f3f46; border-radius: 8px; padding: 10px 14px; color: var(--text); font-size: 0.9rem; flex: 1; }
        .info-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #27272a; font-size: 0.875rem; }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: var(--muted); }
        .info-val { font-family: monospace; }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h1>T-O Glamour Deploy Helper</h1>
                <p>Execute Laravel maintenance and database migrations directly via web.</p>
            </div>
            <?php if ($authenticated): ?>
                <a href="?logout=1" class="btn" style="padding: 6px 12px; font-size: 12px;">Logout</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$authenticated): ?>
        <div class="card" style="max-width: 400px; margin: 40px auto;">
            <h2 style="font-size: 1.1rem; margin-bottom: 12px;">Enter Security PIN</h2>
            <p style="margin-bottom: 12px;">Default PIN is: <code style="color:#38bdf8">toglamour2026</code></p>
            <?php if (isset($error)): ?>
                <div style="color: #f87171; margin-bottom: 12px; font-size: 0.85rem;"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <form method="POST">
                <div class="input-group">
                    <input type="password" name="pin" placeholder="Enter PIN" autofocus required>
                    <button type="submit" class="btn-primary">Unlock</button>
                </div>
            </form>
        </div>
    <?php else: ?>

        <div class="card">
            <h2 style="font-size: 1.1rem; margin-bottom: 12px;">Environment Status</h2>
            <div class="info-row">
                <span class="info-label">PHP Version</span>
                <span class="info-val"><?= PHP_VERSION ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">App Directory</span>
                <span class="info-val"><?= htmlspecialchars($appPath) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">.env File</span>
                <span class="info-val"><?= file_exists($envPath) ? '<span class="badge badge-success">Found</span>' : '<span class="badge badge-danger">Missing</span>' ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Vendor Directory</span>
                <span class="info-val"><?= is_dir($appPath . '/vendor') ? '<span class="badge badge-success">Found</span>' : '<span class="badge badge-danger">Missing</span>' ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">APP_KEY Configured</span>
                <span class="info-val">
                    <?php
                        $key = config('app.key');
                        if (!empty($key)) {
                            echo '<span class="badge badge-success">Configured (' . substr($key, 0, 15) . '...)</span>';
                        } else {
                            echo '<span class="badge badge-danger">Missing / Empty</span>';
                        }
                    ?>
                </span>
            </div>
        </div>

        <div class="card">
            <h2 style="font-size: 1.1rem; margin-bottom: 8px;">Artisan Actions (No CLI Required)</h2>
            <p>Click any button below to trigger the command on your server.</p>

            <div class="grid">
                <form method="POST"><input type="hidden" name="action" value="test_db"><button type="submit" style="width:100%">1. Test Database Connection</button></form>
                <form method="POST"><input type="hidden" name="action" value="key_generate"><button type="submit" style="width:100%">2. Generate APP_KEY</button></form>
                <form method="POST"><input type="hidden" name="action" value="migrate"><button type="submit" class="btn-primary" style="width:100%">3. Run Migrations (--force)</button></form>
                <form method="POST"><input type="hidden" name="action" value="optimize_clear"><button type="submit" style="width:100%">4. Clear All Caches</button></form>
                <form method="POST"><input type="hidden" name="action" value="optimize_cache"><button type="submit" style="width:100%">5. Build Cache (Config/Route)</button></form>
                <form method="POST"><input type="hidden" name="action" value="storage_link"><button type="submit" style="width:100%">6. Link Storage</button></form>
            </div>

            <?php if (!empty($output)): ?>
                <div style="margin-top: 20px;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 0.85rem; font-weight: 600; text-transform: uppercase; color: var(--muted);">Output Result</span>
                        <span class="badge <?= $actionStatus === 'success' ? 'badge-success' : 'badge-danger' ?>"><?= $actionStatus ?></span>
                    </div>
                    <div class="terminal"><?= htmlspecialchars($output) ?></div>
                </div>
            <?php endif; ?>
        </div>

        <div class="card" style="border-color: #991b1b; background: #1c1012;">
            <h2 style="font-size: 1.1rem; color: #f87171; margin-bottom: 8px;">Security & Cleanup</h2>
            <p style="color: #fca5a5; margin-bottom: 16px;">Once you have verified that the database migrated and the site is running, delete this file so it cannot be accessed again.</p>
            <form method="POST" onsubmit="return confirm('Permanently delete deploy_helper.php from server?');">
                <input type="hidden" name="action" value="self_destruct">
                <button type="submit" class="btn-danger">Permanently Delete deploy_helper.php</button>
            </form>
        </div>

    <?php endif; ?>
</div>
</body>
</html>
