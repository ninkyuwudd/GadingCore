<?php

namespace App\UseCases;

use App\Entities\MachineCategory;
use App\Entities\MstMachine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

class MachineImport
{
    public function run(string $path, bool $useCodeAsBarcode, bool $commit): array
    {
        try {
            $reader = new Xlsx();
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('File Excel tidak dapat dibaca. Pastikan formatnya .xlsx.');
        }

        try {
            $sheet = $book->getSheetByName('SORT RESULT') ?? $book->getSheet(0);
            $lastRow = $sheet->getHighestDataRow();
            if ($lastRow > 5001) {
                throw new \InvalidArgumentException('Maksimal 5.000 baris data dalam satu file.');
            }

            $headers = [];
            foreach ($sheet->getRowIterator(1, 1)->current()->getCellIterator() as $cell) {
                $value = trim((string) $cell->getValue());
                if ($value !== '') {
                    $headers[mb_strtolower($value)] = $cell->getColumn();
                }
            }
            foreach (['kodebrg', 'namabrg', 'namakategori'] as $required) {
                if (!isset($headers[$required])) {
                    throw new \InvalidArgumentException('Kolom wajib: KodeBrg, NamaBrg, dan NamaKategori.');
                }
            }

            $existingCodes = MstMachine::query()->pluck('code')->mapWithKeys(fn ($code) => [mb_strtolower(trim($code)) => true])->all();
            $seenCodes = [];
            $rows = [];
            $validCount = 0;
            $importedCount = 0;
            for ($number = 2; $number <= $lastRow; $number++) {
                $errors = [];
                $values = [];
                foreach (['kodebrg', 'namabrg', 'namakategori', 'barcode'] as $key) {
                    $values[$key] = '';
                    if (!isset($headers[$key])) continue;
                    $cell = $sheet->getCell($headers[$key] . $number);
                    if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                        $errors[] = "Kolom {$key} tidak boleh berisi rumus.";
                    } else {
                        $value = $cell->getValue();
                        $values[$key] = is_scalar($value) ? trim((string) $value) : '';
                    }
                }
                if (!array_filter($values, fn ($value) => $value !== '') && !$errors) continue;

                $code = $values['kodebrg'];
                $name = $values['namabrg'];
                $category = $values['namakategori'];
                $barcode = $values['barcode'] ?: ($useCodeAsBarcode ? $code : '');
                foreach (['KodeBrg' => $code, 'NamaBrg' => $name, 'NamaKategori' => $category, 'Barcode' => $barcode] as $label => $value) {
                    if ($value === '') $errors[] = "{$label} wajib diisi.";
                    elseif (mb_strlen($value) > 255) $errors[] = "{$label} maksimal 255 karakter.";
                }
                $key = mb_strtolower($code);
                if ($code !== '') {
                    if (isset($seenCodes[$key])) $errors[] = 'Kode barang duplikat dalam file.';
                    if (isset($existingCodes[$key])) $errors[] = 'Kode barang sudah ada di database.';
                    $seenCodes[$key] = true;
                }

                $status = 'gagal';
                if (!$errors) {
                    $validCount++;
                    $status = 'siap';
                    if ($commit) {
                        try {
                            DB::transaction(function () use ($code, $name, $category, $barcode) {
                                // Recheck immediately before insertion; do not overwrite existing machines.
                                if (MstMachine::where('code', $code)->exists()) {
                                    throw new \RuntimeException('Kode barang sudah ada di database.');
                                }
                                $categoryModel = MachineCategory::where('name', $category)->first();
                                if (!$categoryModel) {
                                    $categoryModel = MachineCategory::create(['id' => (string) Str::uuid(), 'name' => $category, 'is_active' => true]);
                                }
                                MstMachine::create([
                                    'id' => (string) Str::uuid(), 'code' => $code, 'name' => $name,
                                    'machine_category_id' => $categoryModel->id, 'barcode_code' => $barcode, 'is_active' => true,
                                ]);
                            });
                            $status = 'berhasil';
                            $importedCount++;
                        } catch (\Throwable $e) {
                            report($e);
                            $errors[] = 'Gagal menyimpan baris ini. Periksa kode barang dan coba lagi.';
                            $status = 'gagal';
                        }
                    }
                }
                $rows[] = ['row' => $number, 'code' => $code, 'name' => $name, 'category' => $category, 'status' => $status, 'errors' => $errors];
            }
            if (!$rows) throw new \InvalidArgumentException('File tidak berisi data mesin.');

            return [
                'sheet' => $sheet->getTitle(), 'total' => count($rows), 'valid' => $validCount,
                'imported' => $importedCount, 'failed' => count(array_filter($rows, fn ($row) => $row['status'] === 'gagal')),
                'committed' => $commit, 'rows' => $rows,
            ];
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
