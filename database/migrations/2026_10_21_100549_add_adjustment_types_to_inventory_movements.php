<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The stock adjustment endpoint records movements of type `found`, `lost` and
 * `correction`, but the `inventory_movements.type` column only allowed
 * `damaged` from that group. Recording any of the other three failed on a
 * strict database, so adjustments could not be saved.
 */
return new class extends Migration
{
    private const TYPES = [
        'purchase', 'sale', 'return', 'adjustment', 'transfer_in', 'transfer_out',
        'damaged', 'found', 'lost', 'correction', 'opening', 'write_off',
    ];

    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE `inventory_movements` '.
                'MODIFY COLUMN `type` ENUM('.
                "'".implode("','", self::TYPES)."'".
                ') NOT NULL DEFAULT \'adjustment\''
            );

            return;
        }

        // SQLite and other drivers store the enum as a plain string.
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->string('type')->default('adjustment')->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE `inventory_movements` '.
                'MODIFY COLUMN `type` ENUM('.
                "'".implode("','", array_diff(self::TYPES, ['found', 'lost', 'correction']))."'".
                ') NOT NULL DEFAULT \'adjustment\''
            );

            return;
        }

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->string('type')->default('adjustment')->change();
        });
    }
};
