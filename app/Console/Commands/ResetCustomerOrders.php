<?php

namespace App\Console\Commands;

use App\Constants\Role;
use App\Entities\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Delete every order (service) of one customer, with all rows that point to
 * those orders (details, photos, logs, locations, invoices, complaints, ...)
 * and the notifications about them. The customer account, profile and
 * machines stay.
 *
 *   php artisan customer:reset-orders email@example.com          (preview only)
 *   php artisan customer:reset-orders email@example.com --force  (delete)
 */
class ResetCustomerOrders extends Command
{
    protected $signature = 'customer:reset-orders {email} {--force : Really delete (without it nothing changes)}';

    protected $description = 'Hapus semua pesanan milik satu customer (akun, profil dan mesin tetap ada)';

    private array $counts = [];

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        if (!$user) {
            $this->error('Akun tidak ditemukan.');
            return self::FAILURE;
        }
        if ($user->type !== Role::TYPE_CUSTOMER) {
            $this->error("Akun ini bertipe {$user->type}, bukan CUSTOMER. Dibatalkan.");
            return self::FAILURE;
        }

        $serviceIds = DB::table('services')->where('user_customer_id', $user->id)->pluck('id')->all();
        $this->info("Customer: {$user->name} ({$user->email})");
        $this->info('Jumlah pesanan: ' . count($serviceIds));
        if (!$serviceIds) {
            $this->info('Tidak ada pesanan. Tidak ada yang dihapus.');
            return self::SUCCESS;
        }
        DB::table('services')->whereIn('id', $serviceIds)->orderBy('created_at')
            ->get(['booking_code', 'status', 'created_at'])
            ->each(fn ($s) => $this->line("  - {$s->booking_code} (status {$s->status}, {$s->created_at})"));

        $force = (bool) $this->option('force');
        try {
            DB::transaction(function () use ($serviceIds, $force) {
                // Notifications about these orders (data is JSON text with the order id).
                $inbox = DB::table('inboxes')->where(function ($q) use ($serviceIds) {
                    foreach ($serviceIds as $id) $q->orWhere('data', 'like', '%' . $id . '%');
                });
                $this->counts['inboxes'] = $inbox->count();
                $inbox->delete();

                $this->deleteWithChildren('services', 'id', $serviceIds, 0);

                if (!$force) {
                    // Preview: undo everything above.
                    throw new \RuntimeException('__preview__');
                }
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== '__preview__') throw $e;
        }

        $this->newLine();
        $this->table(['Tabel', 'Baris'], collect($this->counts)->filter()->map(fn ($n, $t) => [$t, $n])->values()->all());

        if ($force) {
            $this->info('Selesai: pesanan di atas sudah dihapus permanen.');
        } else {
            $this->warn('PRATINJAU saja, belum ada yang dihapus. Jalankan lagi dengan --force untuk menghapus.');
        }
        return self::SUCCESS;
    }

    /**
     * Delete rows of $table whose $column is in $values, after first deleting
     * every row in other tables that references them (found from the
     * database's own foreign keys, so new tables are covered too).
     */
    private function deleteWithChildren(string $table, string $column, array $values, int $depth): void
    {
        if (!$values) return;
        if ($depth > 6) throw new \LogicException("Relasi terlalu dalam di tabel {$table}");

        foreach ($this->foreignKeysTo($table) as $fk) {
            $childRows = DB::table($fk->child_table)->whereIn($fk->child_column, $this->valuesFor($table, $column, $values, $fk->parent_column));
            // Keys of the child rows that grandchildren may point to.
            foreach ($this->foreignKeysTo($fk->child_table)->pluck('parent_column')->unique() as $childKey) {
                $childValues = (clone $childRows)->pluck($childKey)->filter()->unique()->values()->all();
                $this->deleteWithChildren($fk->child_table, $childKey, $childValues, $depth + 1);
            }
        }

        foreach ($this->foreignKeysTo($table) as $fk) {
            $rows = DB::table($fk->child_table)->whereIn($fk->child_column, $this->valuesFor($table, $column, $values, $fk->parent_column));
            $this->counts[$fk->child_table] = ($this->counts[$fk->child_table] ?? 0) + $rows->count();
            $rows->delete();
        }

        $rows = DB::table($table)->whereIn($column, $values);
        $this->counts[$table] = ($this->counts[$table] ?? 0) + $rows->count();
        $rows->delete();
    }

    /** Values of $wanted for the rows of $table where $column is in $values. */
    private function valuesFor(string $table, string $column, array $values, string $wanted): array
    {
        if ($wanted === $column) return $values;
        return DB::table($table)->whereIn($column, $values)->pluck($wanted)->all();
    }

    private function foreignKeysTo(string $table)
    {
        return collect(DB::select(<<<'SQL'
            SELECT kcu.table_name AS child_table, kcu.column_name AS child_column, ccu.column_name AS parent_column
            FROM information_schema.table_constraints tc
            JOIN information_schema.key_column_usage kcu
              ON tc.constraint_name = kcu.constraint_name AND tc.table_schema = kcu.table_schema
            JOIN information_schema.constraint_column_usage ccu
              ON tc.constraint_name = ccu.constraint_name AND tc.table_schema = ccu.table_schema
            WHERE tc.constraint_type = 'FOREIGN KEY' AND ccu.table_name = ? AND tc.table_schema = current_schema()
        SQL, [$table]))->filter(fn ($fk) => $fk->child_table !== $table);
    }
}
