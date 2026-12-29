<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();

use App\Models\Branch;
use App\Models\Supplier;

foreach (Branch::all() as $b) {
    echo "Branch {$b->id} ({$b->name}):\n";
    $suppliers = Supplier::where('branch_id', $b->id)->get(['id', 'name']);
    foreach ($suppliers as $s) {
        echo "  - Supplier [{$s->id}]: {$s->name}\n";
    }
}
