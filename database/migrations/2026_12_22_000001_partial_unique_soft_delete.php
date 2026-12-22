<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Soft-deleted rows must not keep their unique code/serial. A plain unique
 * constraint still counts deleted rows, so re-registering the same machine
 * serial, machine code, or branch code after a delete caused a DB error
 * (shown as "Sedang Offline"). These partial unique indexes only apply to
 * rows that are not deleted, so a deleted row frees its code for reuse.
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
        foreach ($this->targets as [$table, $column, $name]) {
            // On Postgres ->unique() is a constraint; drop that (it owns the
            // backing index). The DROP INDEX covers plain-index cases too.
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
            DB::statement("DROP INDEX IF EXISTS {$name}");
            DB::statement("CREATE UNIQUE INDEX {$name} ON {$table} ({$column}) WHERE deleted_at IS NULL");
        }
    }

    public function down(): void
    {
        foreach ($this->targets as [$table, $column, $name]) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} UNIQUE ({$column})");
        }
    }
};
