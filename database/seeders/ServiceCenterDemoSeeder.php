<?php

namespace Database\Seeders;

use App\Constants\Status;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/** Local-only, repeatable demonstration data. Never invoked by DatabaseSeeder. */
class ServiceCenterDemoSeeder extends Seeder
{
    private function id(string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'gading-service-demo-v1/' . $key)->toString();
    }

    private function insertOnce(string $table, array $key, array $values): void
    {
        if (!DB::table($table)->where($key)->exists()) DB::table($table)->insert(array_merge($key, $values));
    }

    public function run(): void
    {
        $connection = config('database.default');
        $host = config("database.connections.$connection.host");
        if (!app()->environment(['local', 'testing']) || ($connection !== 'sqlite' && !in_array($host, ['127.0.0.1', 'localhost', '::1'], true))) {
            throw new RuntimeException('Seeder DEMO hanya boleh dijalankan di database lokal atau pengujian.');
        }
        foreach (['service_branch_history', 'service_export_audits', 'service_reviews'] as $table) {
            if (!Schema::hasTable($table)) throw new RuntimeException("Tabel $table belum tersedia. Jalankan migrasi terlebih dahulu.");
        }
        if (!Schema::hasColumn('services', 'branch_id') || !Schema::hasColumn('service_logs', 'actor_role') || !Schema::hasColumn('location_tracking_logs', 'recorded_at')) {
            throw new RuntimeException('Migrasi cabang, riwayat dan lokasi harus dijalankan terlebih dahulu.');
        }

        DB::transaction(function () {
            $now = now();
            $registered = $now->copy()->subMonths(5)->startOfDay();
            $unusablePassword = Hash::make(Str::random(64));
            $adminId = $this->id('admin');
            $this->insertOnce('users', ['id' => $adminId], ['name' => '[DEMO] Admin Service', 'email' => 'admin.service.demo@example.test',
                'password' => $unusablePassword, 'type' => 'ADMIN', 'is_active' => 1, 'created_at' => $registered, 'updated_at' => $registered]);
            $this->insertOnce('user_admins', ['user_id' => $adminId], ['position' => 'Admin Demo', 'created_at' => $registered, 'updated_at' => $registered]);

            $this->insertOnce('machine_categories', ['id' => $this->id('category')], ['name' => '[DEMO] Mesin Kantor', 'is_active' => 1, 'created_at' => $registered, 'updated_at' => $registered]);
            $machineNames = ['Printer Laser', 'Mesin Fotokopi', 'Printer Warna'];
            foreach ($machineNames as $i => $name) {
                $code = 'DEMO-M' . ($i + 1);
                $this->insertOnce('mst_machines', ['id' => $this->id('model-' . $i)], ['name' => '[DEMO] ' . $name, 'code' => $code, 'barcode_code' => $code,
                    'machine_category_id' => $this->id('category'), 'created_at' => $registered, 'updated_at' => $registered]);
            }

            $cities = ['Surabaya', 'Sidoarjo', 'Malang'];
            $coordinates = [[-7.2575, 112.7521], [-7.4478, 112.7183], [-7.9666, 112.6326]];
            foreach ($cities as $branchIndex => $city) {
                $branchId = $this->id('branch-' . $branchIndex);
                $this->insertOnce('branches', ['id' => $branchId], ['name' => '[DEMO] Cabang ' . $city, 'description' => 'Cabang contoh untuk pengujian', 'is_active' => 1, 'created_at' => $registered, 'updated_at' => $registered]);
                $this->insertOnce('users_branches', ['user_id' => $adminId, 'branch_id' => $branchId], ['created_at' => $registered, 'updated_at' => $registered]);
                for ($j = 0; $j < 2; $j++) {
                    $techId = $this->id("technician-$branchIndex-$j");
                    $this->insertOnce('users', ['id' => $techId], ['name' => '[DEMO] Teknisi ' . $city . ' ' . ($j + 1), 'email' => "teknisi.$branchIndex.$j.demo@example.test",
                        'password' => $unusablePassword, 'type' => 'TECH', 'is_active' => 1, 'created_at' => $registered, 'updated_at' => $registered]);
                    $this->insertOnce('user_technicians', ['user_id' => $techId], ['avg_rating' => 4.5, 'created_at' => $registered, 'updated_at' => $registered]);
                    $this->insertOnce('users_branches', ['user_id' => $techId, 'branch_id' => $branchId], ['created_at' => $registered, 'updated_at' => $registered]);
                }
            }

            for ($i = 0; $i < 12; $i++) {
                $customerId = $this->id('customer-' . $i);
                $branchIndex = $i % 3;
                $city = $cities[$branchIndex];
                $this->insertOnce('users', ['id' => $customerId], ['name' => '[DEMO] Pelanggan ' . sprintf('%02d', $i + 1), 'email' => 'pelanggan.' . ($i + 1) . '.demo@example.test',
                    'mobile_number' => '080000' . str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT), 'password' => $unusablePassword,
                    'type' => 'CUSTOMER', 'is_active' => 1, 'created_at' => $registered, 'updated_at' => $registered]);
                $this->insertOnce('user_customers', ['user_id' => $customerId], ['company_name' => '[DEMO] Perusahaan ' . sprintf('%02d', $i + 1), 'is_completed' => 1, 'created_at' => $registered, 'updated_at' => $registered]);
                $this->insertOnce('user_profiles', ['user_id' => $customerId], ['full_name' => '[DEMO] Pelanggan ' . sprintf('%02d', $i + 1),
                    'address_detail' => 'Alamat contoh ' . ($i + 1), 'address_city' => $city, 'address_province' => 'Jawa Timur', 'address_postal_code' => '60000', 'created_at' => $registered, 'updated_at' => $registered]);
                $this->insertOnce('users_branches', ['user_id' => $customerId, 'branch_id' => $this->id('branch-' . $branchIndex)], ['created_at' => $registered, 'updated_at' => $registered]);
                if ($i === 0) $this->insertOnce('users_branches', ['user_id' => $customerId, 'branch_id' => $this->id('branch-1')], ['created_at' => $registered, 'updated_at' => $registered]);
                for ($j = 0; $j < 2; $j++) {
                    $this->insertOnce('machines', ['id' => $this->id("machine-$i-$j")], ['user_id' => $customerId, 'master_machine_id' => $this->id('model-' . (($i + $j) % 3)),
                        'name' => '[DEMO] Unit ' . ($i + 1) . '-' . ($j + 1), 'type' => 'Mesin kantor', 'serial_number' => sprintf('DEMO-%02d-%02d', $i + 1, $j + 1),
                        'purchased_date' => $now->copy()->subMonths(6 + $i)->toDateString(), 'created_at' => $registered, 'updated_at' => $registered]);
                }
            }

            $statuses = [Status::FINISHED, Status::PROCESSING, Status::ONGOING, Status::ACCEPTED, Status::VALIDATING, Status::FINISHED, Status::CANCELED, Status::REJECTED, Status::PENDING];
            $issues = ['Hasil cetak bergaris', 'Kertas sering macet', 'Mesin tidak menyala', 'Warna cetak tidak merata'];
            for ($i = 0; $i < 37; $i++) {
                $customerIndex = $i % 12;
                $branchIndex = ($customerIndex === 0 && $i >= 24) ? 1 : $customerIndex % 3;
                $status = $i < 3 ? Status::PENDING : $statuses[$i % count($statuses)];
                $created = $i < 3
                    ? $now->copy()->subMinutes(5 + $i)->max($now->copy()->startOfMonth())
                    : $now->copy()->startOfMonth()->addDays(($i * 3) % max(1, min($now->day, 21)))->setTime(8, ($i % 4) * 10)->min($now->copy()->subHours(8));
                if ($i >= 30) $created = $now->copy()->startOfMonth()->subDays(3 + ($i - 30))->setTime(8, 0);
                $accepted = $created->copy()->addMinutes(30);
                $assigned = $created->copy()->addHour();
                $arrived = $created->copy()->addHours(2);
                $repairDone = $created->copy()->addHours(4);
                $closed = $created->copy()->addHours(5);
                $customerId = $this->id('customer-' . $customerIndex);
                $machineId = $this->id('machine-' . $customerIndex . '-' . (intdiv($i, 12) % 2));
                $serviceId = $this->id('service-' . $i);
                $technicianId = $this->id('technician-' . $branchIndex . '-' . ($i % 2));
                $branchId = $this->id('branch-' . $branchIndex);
                $isAccepted = in_array($status, [Status::ACCEPTED, Status::ONGOING, Status::PROCESSING, Status::VALIDATING, Status::FINISHED], true);
                $isAssigned = in_array($status, [Status::ONGOING, Status::PROCESSING, Status::VALIDATING, Status::FINISHED], true);
                $isVisited = in_array($status, [Status::PROCESSING, Status::VALIDATING, Status::FINISHED], true);
                $isRepaired = in_array($status, [Status::VALIDATING, Status::FINISHED], true);
                $this->insertOnce('services', ['id' => $serviceId], ['booking_code' => sprintf('DEMO%04d', $i + 1), 'user_customer_id' => $customerId,
                    'machine_id' => $machineId, 'branch_id' => $isAccepted ? $branchId : null, 'user_technician_id' => $isAssigned ? $technicianId : null,
                    'user_admin_id' => $isAccepted ? $adminId : null, 'approved_by' => $isAccepted ? $adminId : null, 'assigned_by' => $isAssigned ? $adminId : null,
                    'booking_datetime' => $created, 'service_type' => $i % 5 === 0 ? 'NEW_INSTALL' : 'SERVICES', 'status' => $status,
                    'created_at' => $created, 'updated_at' => $status === Status::FINISHED ? $closed : $created]);
                $this->insertOnce('service_details', ['id' => $this->id('detail-' . $i), 'service_id' => $serviceId], [
                    'location' => '[DEMO] ' . $cities[$branchIndex], 'problem' => '[DEMO] ' . $issues[$i % count($issues)],
                    'schedule_datetime' => $isAccepted ? $arrived : null, 'assign_datetime' => $isAssigned ? $assigned : null,
                    'tech_departure_datetime' => $isVisited ? $created->copy()->addMinutes(90) : null,
                    'tech_arrive_datetime' => $isVisited ? $arrived : null, 'start_datetime' => $isVisited ? $arrived : null,
                    'finish_datetime' => $isRepaired ? $repairDone : null, 'cust_finish_approval_datetime' => $status === Status::FINISHED ? $closed : null,
                    'description' => $isRepaired ? '[DEMO] Pemeriksaan dan perbaikan unit selesai.' : null,
                    'feedback' => $isRepaired ? '[DEMO] Unit diuji dan berfungsi.' : null, 'created_by' => $customerId, 'created_at' => $created, 'updated_at' => $created]);
                $events = [[Status::PENDING, $created, $customerId, 'CUSTOMER']];
                if ($isAccepted) $events[] = [Status::ACCEPTED, $accepted, $adminId, 'ADMIN'];
                if ($isAssigned) $events[] = [Status::ONGOING, $assigned, $adminId, 'ADMIN'];
                if ($isVisited) $events[] = [Status::PROCESSING, $arrived, $technicianId, 'TECH'];
                if ($isRepaired) $events[] = [Status::VALIDATING, $repairDone, $technicianId, 'TECH'];
                if ($status === Status::FINISHED) $events[] = [Status::FINISHED, $closed, $customerId, 'CUSTOMER'];
                if (in_array($status, [Status::CANCELED, Status::REJECTED], true)) $events[] = [$status, $created->copy()->addMinutes(40), $status === Status::CANCELED ? $customerId : $adminId, $status === Status::CANCELED ? 'CUSTOMER' : 'ADMIN'];
                foreach ($events as $eventIndex => [$eventStatus, $time, $actor, $role]) {
                    $this->insertOnce('service_logs', ['id' => $this->id("log-$i-$eventIndex"), 'service_id' => $serviceId, 'user_id' => $actor],
                        ['service_status' => $eventStatus, 'timestamp' => $time, 'actor_role' => $role, 'created_at' => $time, 'updated_at' => $time]);
                }
                if ($isAccepted) $this->insertOnce('service_branch_history', ['service_id' => $serviceId, 'to_branch_id' => $branchId, 'user_id' => $adminId, 'reason' => '[DEMO] Penerimaan booking'], ['from_branch_id' => null, 'created_at' => $accepted, 'updated_at' => $accepted]);
                if ($isVisited) $this->insertOnce('location_tracking_logs', ['id' => $this->id('location-' . $i)], ['service_id' => $serviceId, 'user_id' => $technicianId,
                    'service_status' => $status, 'location' => '[DEMO] Lokasi simulasi ' . $cities[$branchIndex], 'geo_latitude' => $coordinates[$branchIndex][0], 'geo_longitude' => $coordinates[$branchIndex][1],
                    'accuracy_meters' => 25, 'recorded_at' => $arrived, 'created_at' => $arrived, 'updated_at' => $arrived]);
                if ($isRepaired) $this->insertOnce('service_lists', ['id' => $this->id('item-' . $i), 'service_id' => $serviceId], ['sparepart_name' => '[DEMO] Jasa pemeriksaan', 'type' => 2, 'cost' => 150000, 'amount' => 1, 'total_cost' => 150000, 'note' => 'Data simulasi', 'created_at' => $repairDone, 'updated_at' => $repairDone]);
                if ($status === Status::FINISHED) $this->insertOnce('service_reviews', ['id' => $this->id('review-' . $i), 'service_id' => $serviceId, 'user_id' => $customerId], ['rating' => 4 + ($i % 2), 'review' => '[DEMO] Pelayanan baik.', 'created_at' => $closed, 'updated_at' => $closed]);
            }
        });
        $this->command?->info('Data [DEMO] siap: 3 cabang, 6 teknisi, 12 pelanggan, 24 mesin dan 37 work order.');
    }
}
