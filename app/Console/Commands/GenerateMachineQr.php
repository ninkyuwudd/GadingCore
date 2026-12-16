<?php

namespace App\Console\Commands;

use App\Entities\Machine;
use Illuminate\Console\Command;

/**
 * Give every existing machine its QR content ("<kode barang>|<SN>").
 *   php artisan machines:generate-qr            (preview)
 *   php artisan machines:generate-qr --force    (save)
 * Machines without SN or without a master machine are listed and skipped;
 * a SN that already belongs to another unit of the same code is reported.
 */
class GenerateMachineQr extends Command
{
    protected $signature = 'machines:generate-qr {--force : Save (without it nothing changes)}';

    protected $description = 'Buat kode QR untuk semua mesin yang sudah terdaftar';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        $made = 0; $missing = []; $duplicates = [];
        $taken = Machine::query()->whereNotNull('qr_code')->pluck('id', 'qr_code')->all();

        Machine::query()->with('masterMachine:id,code,name', 'user:id,name')->whereNull('qr_code')
            ->orderBy('created_at')
            ->each(function (Machine $m) use (&$made, &$missing, &$duplicates, &$taken, $force) {
                $qr = Machine::buildQrCode($m->masterMachine?->code, $m->serial_number);
                if (!$qr) {
                    $missing[] = [$m->user?->name, $m->masterMachine?->name ?? '-', $m->serial_number ?: '(kosong)'];
                    return;
                }
                if (isset($taken[$qr])) {
                    $duplicates[] = [$m->user?->name, $m->masterMachine?->name, $m->serial_number];
                    return;
                }
                $taken[$qr] = $m->id;
                $made++;
                if ($force) {
                    $m->forceFill(['qr_code' => $qr])->saveQuietly();
                }
            });

        $this->info(($force ? 'QR dibuat: ' : 'Akan dibuat: ') . $made);
        if ($missing) {
            $this->warn('Dilewati, SN atau jenis mesin kosong (' . count($missing) . '):');
            $this->table(['Customer', 'Mesin', 'SN'], $missing);
        }
        if ($duplicates) {
            $this->warn('Dilewati, SN sama dengan unit lain (' . count($duplicates) . '):');
            $this->table(['Customer', 'Mesin', 'SN'], $duplicates);
        }
        if (!$force) {
            $this->warn('PRATINJAU saja. Jalankan dengan --force untuk menyimpan.');
        }
        return self::SUCCESS;
    }
}
