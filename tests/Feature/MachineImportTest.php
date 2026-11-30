<?php

namespace Tests\Feature;

use App\Entities\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class MachineImportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_legacy_xls_title_row_and_subgroup_filter(): void
    {
        $admin = $this->user('SUPER_ADMIN');
        $code = 'XLS-'.Str::random(8);
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray([
            ['REKAP MUTASI STOK'],
            ['NO.', 'KodeBrg', 'NamaBrg', 'NamaKategori', 'NamaSubGrup', 'variant'],
            [null, $code, 'Mesin contoh', 'MESIN UV', 'MESIN', 'VAR1'],
            [null, 'SP-'.Str::random(8), 'Suku cadang', 'SPAREPART', 'SPAREPART', 'VAR2'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'xls-import');
        (new Xls($book))->save($path);
        $book->disconnectWorksheets();
        try {
            $file = fn () => new UploadedFile($path, 'barang.xls', 'application/vnd.ms-excel', null, true);
            $headers = ['Authorization' => 'Bearer '.JWTAuth::fromUser($admin)];
            $body = ['file' => $file(), 'use_code_as_barcode' => 1, 'commit' => 0, 'subgroups' => ['MESIN']];
            $this->postJson('/api/v1/admin/master-machine/import', $body, $headers)->assertOk()
                ->assertJsonPath('data_body.header_row', 2)->assertJsonPath('data_body.total', 1)
                ->assertJsonPath('data_body.skipped', 1)->assertJsonPath('data_body.available_groups.MESIN', 1)
                ->assertJsonPath('data_body.rows.0.row', 3)->assertJsonPath('data_body.valid', 1);
            $this->assertDatabaseMissing('mst_machines', ['code' => $code]);
            $body['file'] = $file(); $body['commit'] = 1;
            $this->postJson('/api/v1/admin/master-machine/import', $body, $headers)->assertOk()->assertJsonPath('data_body.imported', 1);
            $this->assertDatabaseHas('mst_machines', ['code' => $code, 'barcode_code' => $code]);
        } finally { @unlink($path); }
    }

    public function test_preview_import_duplicate_and_authorization(): void
    {
        $admin = $this->user('SUPER_ADMIN');
        $customer = $this->user('CUSTOMER');
        $code = 'TEST-' . Str::random(10);
        $sheet = new Spreadsheet();
        $sheet->getActiveSheet()->fromArray([
            ['KodeBrg', 'NamaBrg', 'NamaKategori'],
            [$code, 'Mesin uji', 'Kategori uji'],
            [$code, 'Duplikat', 'Kategori uji'],
            ['TEST-MISSING', '', 'Kategori uji'],
        ]);
        $filePath = tempnam(sys_get_temp_dir(), 'machine-test');
        (new Xlsx($sheet))->save($filePath);
        $sheet->disconnectWorksheets();

        try {
            $upload = fn () => new UploadedFile($filePath, 'mesin.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $url = '/api/v1/admin/master-machine/import';
            $auth = fn ($user) => ['Authorization' => 'Bearer ' . JWTAuth::fromUser($user)];
            $template = $this->get('/api/v1/admin/master-machine/import-template', $auth($admin));
            $template->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertStringStartsWith('PK', $template->streamedContent());
            $this->postJson($url, ['file' => $upload(), 'use_code_as_barcode' => 1, 'commit' => 0], $auth($customer))->assertStatus(403);
            $this->postJson($url, ['file' => $upload(), 'use_code_as_barcode' => 0, 'commit' => 0], $auth($admin))
                ->assertOk()->assertJsonPath('data_body.valid', 0);
            $this->postJson($url, ['file' => $upload(), 'use_code_as_barcode' => 1, 'commit' => 0], $auth($admin))
                ->assertOk()->assertJsonPath('data_body.valid', 1)->assertJsonPath('data_body.failed', 2);
            $this->assertDatabaseMissing('mst_machines', ['code' => $code]);
            $this->postJson($url, ['file' => $upload(), 'use_code_as_barcode' => 1, 'commit' => 1], $auth($admin))
                ->assertOk()->assertJsonPath('data_body.imported', 1)->assertJsonPath('data_body.failed', 2);
            $this->assertDatabaseHas('mst_machines', ['code' => $code, 'barcode_code' => $code]);
            $this->assertDatabaseHas('machine_categories', ['name' => 'Kategori uji']);
            $this->postJson($url, ['file' => $upload(), 'use_code_as_barcode' => 1, 'commit' => 0], $auth($admin))
                ->assertOk()->assertJsonPath('data_body.valid', 0);
        } finally {
            @unlink($filePath);
        }
    }

    public function test_supplied_workbook_preview(): void
    {
        $paths = glob(base_path('../DATA MESIN GADING MURNI*.xlsx'));
        if (!$paths) $this->markTestSkipped('Workbook contoh tidak tersedia.');
        $admin = $this->user('SUPER_ADMIN');
        $file = new UploadedFile($paths[0], 'mesin.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->postJson('/api/v1/admin/master-machine/import', ['file' => $file, 'use_code_as_barcode' => 1, 'commit' => 0], [
            'Authorization' => 'Bearer ' . JWTAuth::fromUser($admin),
        ])->assertOk()->assertJsonPath('data_body.sheet', 'SORT RESULT')->assertJsonPath('data_body.total', 201)
            ->assertJsonPath('data_body.valid', 201)->assertJsonPath('data_body.imported', 0);
        $this->postJson('/api/v1/admin/master-machine/import', [
            'file' => new UploadedFile($paths[0], 'mesin.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'use_code_as_barcode' => 1, 'commit' => 1,
        ], ['Authorization' => 'Bearer ' . JWTAuth::fromUser($admin)])
            ->assertOk()->assertJsonPath('data_body.imported', 201)->assertJsonPath('data_body.failed', 0);
    }

    private function user(string $type): User
    {
        $id = (string) Str::uuid();
        return User::create(['id' => $id, 'name' => 'Import test', 'email' => $id . '@example.test',
            'password' => bcrypt('password'), 'mobile_number' => '08123456789', 'type' => $type, 'is_active' => true]);
    }
}
