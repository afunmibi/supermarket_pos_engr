<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingController extends Controller
{
    public function index(Request $request)
    {
        try {
            $user = $request->user();
            $settings = Setting::where('business_id', $user->business_id)->pluck('value', 'key')->toArray();

            return response()->json([
                'success' => true,
                'message' => 'Settings loaded',
                'data' => $settings,
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to load settings'], 500);
        }
    }

    public function get(Request $request, string $key)
    {
        try {
            $user = $request->user();
            $setting = Setting::where('business_id', $user->business_id)->where('key', $key)->first();

            return response()->json([
                'success' => true,
                'message' => 'Setting loaded',
                'data' => ['key' => $key, 'value' => $setting?->value],
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to load setting'], 500);
        }
    }

    public function update(Request $request)
    {
        try {
            $user = $request->user();
            $validated = $request->validate(['settings' => 'required|array']);

            DB::transaction(function () use ($user, $request) {
                foreach ($request->settings as $key => $value) {
                    Setting::updateOrCreate(
                        ['business_id' => $user->business_id, 'key' => $key],
                        ['value' => $value]
                    );
                }
            });

            return response()->json(['success' => true, 'message' => 'Settings updated successfully']);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to update settings'], 500);
        }
    }

    public function business(Request $request)
    {
        try {
            $user = $request->user();

            $business = Business::with('settings')->findOrFail($user->business_id);

            // Every signed-in user needs the business profile: it carries the
            // currency, tax and receipt details the app renders and prints.
            // The free-form settings map stays admin-only.
            $canViewSettings = $user->hasPermissionTo('settings.view');

            $settings = $canViewSettings
                ? $business->settings->pluck('value', 'key')->toArray()
                : [];

            return response()->json([
                'success' => true,
                'message' => 'Business settings loaded',
                'data' => [
                    'business' => $business->only([
                        'id', 'name', 'logo', 'favicon', 'address', 'phone', 'email',
                        'currency', 'currency_symbol', 'tax_name', 'tax_rate',
                        'tax_enabled', 'receipt_footer', 'invoice_prefix',
                        'receipt_prefix', 'low_stock_threshold',
                        'allow_negative_stock', 'default_price_mode',
                    ]),
                    'settings' => $settings,
                ],
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to load business settings'], 500);
        }
    }

    public function publicBusiness()
    {
        $business = Business::with('settings')->first();

        if (! $business) {
            return response()->json([
                'success' => true,
                'data' => [
                    'business' => null,
                    'settings' => [],
                ],
            ]);
        }

        $settings = $business->settings->pluck('value', 'key')->toArray();

        return response()->json([
            'success' => true,
            'message' => 'Business settings loaded',
            'data' => [
                'business' => $business->only([
                    'id', 'name', 'logo', 'favicon', 'address', 'phone', 'email',
                    'currency', 'currency_symbol', 'tax_name', 'tax_rate',
                    'tax_enabled', 'receipt_footer', 'invoice_prefix',
                    'receipt_prefix', 'low_stock_threshold',
                    'allow_negative_stock', 'default_price_mode',
                ]),
                'settings' => $settings,
            ],
        ]);
    }

    public function businessUpdate(Request $request)
    {
        try {
            $user = $request->user();
            $business = Business::findOrFail($user->business_id);

            $validated = $request->validate([
                'name' => 'sometimes|required|string|max:255',
                // JSON saves send the current storage path back, uploads send a file.
                'logo' => $request->hasFile('logo')
                    ? 'nullable|file|image|max:2048'
                    : 'nullable|string|max:2048',
                'favicon' => $request->hasFile('favicon')
                    ? 'nullable|file|image|max:512'
                    : 'nullable|string|max:512',
                'address' => 'nullable|string|max:500',
                'phone' => 'nullable|string|max:30',
                'email' => 'nullable|email|max:255',
                'currency' => 'nullable|string|max:10',
                'currency_symbol' => 'nullable|string|max:10',
                'tax_name' => 'nullable|string|max:255',
                'tax_rate' => 'nullable|numeric|min:0|max:100',
                'tax_enabled' => 'boolean',
                'receipt_footer' => 'nullable|string|max:500',
                'invoice_prefix' => 'nullable|string|max:20',
                'receipt_prefix' => 'nullable|string|max:20',
                'low_stock_threshold' => 'nullable|integer|min:0',
                'allow_negative_stock' => 'boolean',
                'default_price_mode' => 'nullable|in:selling,wholesale,cost',
                'settings' => 'nullable|array',
            ]);

            $businessData = collect($validated)->except(['settings', 'logo', 'favicon'])->toArray();

            if ($request->hasFile('logo')) {
                $business->logo = $request->file('logo')->store('logos', 'public');
            }
            if ($request->hasFile('favicon')) {
                $business->favicon = $request->file('favicon')->store('favicons', 'public');
            }

            $business->update($businessData);

            if (! empty($validated['settings']) && is_array($validated['settings'])) {
                DB::transaction(function () use ($user, $validated) {
                    foreach ($validated['settings'] as $key => $value) {
                        Setting::updateOrCreate(
                            ['business_id' => $user->business_id, 'key' => $key],
                            ['value' => is_array($value) ? json_encode($value) : $value]
                        );
                    }
                });
            }

            $business->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Business settings saved successfully.',
                'data' => $business->only([
                    'id', 'name', 'logo', 'favicon', 'address', 'phone', 'email',
                    'currency', 'currency_symbol', 'tax_name', 'tax_rate',
                    'tax_enabled', 'receipt_footer', 'invoice_prefix',
                    'receipt_prefix', 'low_stock_threshold',
                    'allow_negative_stock', 'default_price_mode',
                ]),
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to save business settings'], 500);
        }
    }

    /**
     * Stream a full SQL dump of the application database for administrator
     * backup. Built in pure PHP/PDO so it works reliably on shared hosting
     * (cPanel) where shell `mysqldump` is disabled, as well as MySQL & SQLite.
     */
    public function downloadDatabaseBackup(Request $request): StreamedResponse|\Illuminate\Http\JsonResponse
    {
        $user = $request->user();

        if (! $user->canManageBranches()) {
            return response()->json([
                'success' => false,
                'message' => 'Only administrators can download a database backup.',
            ], 403);
        }

        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $pdo = $connection->getPdo();
        $dbName = $connection->getDatabaseName() ?: 'database';
        $filename = 'pos-database-backup-'.now()->format('Ymd-His').'.sql';

        return response()->streamDownload(function () use ($connection, $driver, $pdo, $dbName): void {
            echo "-- POS Database Backup\n";
            echo '-- Database: '.$dbName."\n";
            echo '-- Driver: '.$driver."\n";
            echo '-- Generated at: '.now()->toDateTimeString()."\n\n";

            if ($driver === 'mysql' || $driver === 'mariadb') {
                echo "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
                echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

                $tables = collect($connection->select('SHOW TABLES'))
                    ->map(fn ($row) => array_values((array) $row)[0])
                    ->filter()
                    ->values();

                foreach ($tables as $table) {
                    $createRow = (array) ($connection->selectOne("SHOW CREATE TABLE `{$table}`") ?? []);
                    $createSql = $createRow['Create Table'] ?? $createRow['Create View'] ?? null;

                    if (! $createSql) {
                        continue;
                    }

                    echo "-- --------------------------------------------------------\n";
                    echo "-- Table structure for `{$table}`\n";
                    echo "-- --------------------------------------------------------\n";
                    echo "DROP TABLE IF EXISTS `{$table}`;\n";
                    echo $createSql.";\n\n";

                    // Skip views when dumping data
                    if (isset($createRow['Create View'])) {
                        continue;
                    }

                    $this->streamTableRows($connection, $pdo, $table, '`');
                }

                echo "SET FOREIGN_KEY_CHECKS = 1;\n";

                return;
            }

            if ($driver === 'sqlite') {
                echo "PRAGMA foreign_keys = OFF;\n\n";

                $tables = $connection->select(
                    "SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
                );

                foreach ($tables as $tableObj) {
                    $table = $tableObj->name;
                    echo "-- Table structure for \"{$table}\"\n";
                    echo "DROP TABLE IF EXISTS \"{$table}\";\n";
                    echo $tableObj->sql.";\n\n";

                    $this->streamTableRows($connection, $pdo, $table, '"');
                }

                echo "PRAGMA foreign_keys = ON;\n";
            }
        }, $filename, [
            'Content-Type' => 'application/sql; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Stream INSERT statements for a table in chunks so large tables do not
     * exhaust PHP memory.
     */
    private function streamTableRows(\Illuminate\Database\Connection $connection, \PDO $pdo, string $table, string $quoteChar): void
    {
        $quotedTable = $quoteChar.$table.$quoteChar;
        $offset = 0;
        $chunkSize = 200;

        while (true) {
            $rows = $connection->table($table)->offset($offset)->limit($chunkSize)->get();

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                $data = (array) $row;
                $columns = array_map(fn ($col) => $quoteChar.$col.$quoteChar, array_keys($data));
                $values = array_map(function ($val) use ($pdo) {
                    if ($val === null) {
                        return 'NULL';
                    }
                    if (is_bool($val)) {
                        return $val ? '1' : '0';
                    }
                    if (is_int($val) || is_float($val)) {
                        return (string) $val;
                    }

                    return $pdo->quote((string) $val);
                }, array_values($data));

                echo "INSERT INTO {$quotedTable} (".implode(', ', $columns).') VALUES ('.implode(', ', $values).");\n";
            }

            if ($rows->count() < $chunkSize) {
                break;
            }

            $offset += $chunkSize;
        }

        echo "\n";
    }
}
