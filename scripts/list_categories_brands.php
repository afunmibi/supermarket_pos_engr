<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();

use App\Models\Brand;
use App\Models\Category;

echo "All Categories:\n";
foreach (Category::all() as $c) {
    echo "  [{$c->id}] {$c->name}\n";
}

echo "\nAll Brands:\n";
foreach (Brand::all() as $b) {
    echo "  [{$b->id}] {$b->name}\n";
}
