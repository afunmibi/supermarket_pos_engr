<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make("Illuminate\Contracts\Console\Kernel")->bootstrap();

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Supplier;
use App\Models\User;

echo "Branches:\n";
foreach (Branch::all() as $b) {
    echo " - ID: {$b->id}, Name: {$b->name}\n";
}

echo "\nCategories:\n";
foreach (Category::take(5)->get() as $c) {
    echo " - ID: {$c->id}, Name: {$c->name}\n";
}

echo "\nBrands:\n";
foreach (Brand::take(5)->get() as $br) {
    echo " - ID: {$br->id}, Name: {$br->name}\n";
}

echo "\nSuppliers:\n";
foreach (Supplier::take(5)->get() as $s) {
    echo " - ID: {$s->id}, Name: {$s->name}\n";
}

echo "\nUsers:\n";
foreach (User::take(5)->get() as $u) {
    echo " - ID: {$u->id}, Name: {$u->name}, Branch ID: {$u->branch_id}\n";
}
