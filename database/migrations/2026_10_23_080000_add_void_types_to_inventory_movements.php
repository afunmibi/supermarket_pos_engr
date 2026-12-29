<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Voiding a sale or a purchase writes a `sale_void` / `purchase_void`
 * movement, but the `inventory_movements.type` enum never allowed those two
 * values. On MySQL the insert was truncated and the whole void transaction
 * rolled back, so stock could not be restored.
 */
return new class extends Migration
{
    private const TYPES = [
        'purchase', 'purchase_void', 'sale', 'sale_void', 'return', 'adjustment',
        'transfer_in', 'transfer_out', 'damaged', 'found', 'lost', 'correction',
        'opening', 'write_off',
    ];

    public function up(): void
    {
        $this->setTypes(self::TYPES);
    }

    public function down(): void
    {
        $this->setTypes(array_values(array_diff(self::TYPES, ['sale_void', 'purchase_void'])));
    }

    /**
     * @param  array<int, string>  $types
     */
    private function setTypes(array $types): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE `inventory_movements` '.
                'MODIFY COLUMN `type` ENUM('.
                "'".implode("','", $types)."'".
                ') NOT NULL DEFAULT \'adjustment\''
            );

            return;
        }

        // SQLite and other drivers store the enum as a plain string.
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->string('type')->default('adjustment')->change();
        });
    }
};
