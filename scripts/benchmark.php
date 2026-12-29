<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$user = App\Models\User::first();

// 1. Measure /api/auth/user
$start = microtime(true);
$req = Illuminate\Http\Request::create('/api/auth/user', 'GET');
$req->setUserResolver(fn() => $user);
$res = app()->make(App\Http\Controllers\Api\Auth\AuthController::class)->user($req);
$timeUser = round((microtime(true) - $start) * 1000, 2);

// 2. Measure /api/settings/business
$start = microtime(true);
$req = Illuminate\Http\Request::create('/api/settings/business', 'GET');
$req->setUserResolver(fn() => $user);
$res = app()->make(App\Http\Controllers\Api\SettingController::class)->business($req);
$timeSettings = round((microtime(true) - $start) * 1000, 2);

// 3. Measure /api/dashboard
$start = microtime(true);
$req = Illuminate\Http\Request::create('/api/dashboard', 'GET');
$req->setUserResolver(fn() => $user);
$res = app()->make(App\Http\Controllers\Api\DashboardController::class)->index($req);
$timeDashboard = round((microtime(true) - $start) * 1000, 2);

// 4. Measure /api/products (200)
$start = microtime(true);
$req = Illuminate\Http\Request::create('/api/products?per_page=200', 'GET');
$req->setUserResolver(fn() => $user);
$res = app()->make(App\Http\Controllers\Api\ProductController::class)->index($req);
$timeProducts = round((microtime(true) - $start) * 1000, 2);

echo "Endpoint timings (backend processing only):\n";
echo "  /api/auth/user:          {$timeUser}ms\n";
echo "  /api/settings/business:  {$timeSettings}ms\n";
echo "  /api/dashboard:          {$timeDashboard}ms\n";
echo "  /api/products (200):     {$timeProducts}ms\n";
