<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Soft-deleted rows must not keep their unique code/serial. A plain unique
 * index still counts deleted rows, so re-registering the same machine serial,
 * machine code, or branch code after a delete caused a DB error (shown as
 * "Sedang Offline"). These partial unique indexes only apply to rows that are
 * not deleted, so a deleted row frees its code for reuse.
 */
return new class extends Migration
{
    private array $targets = [
        ['machines', 'qr_code', 'machines_qr_code_unique'],
        ['mst_machines', 'barcode_code', 'mst_machines_barcode_code_unique'],
        ['branches', 'code', 'branches_code_unique'],
    ];

    public function up(): void
    {
        foreach ($this->targets as [$table, $column, $index]) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
            DB::statement("CREATE UNIQUE INDEX {$index} ON {$table} ({$column}) WHERE deleted_at IS NULL");
        }
    }

    public function down(): void
    {
        foreach ($this->targets as [$table, $column, $index]) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
            DB::statement("CREATE UNIQUE INDEX {$index} ON {$table} ({$column})");
        }
    }
};
