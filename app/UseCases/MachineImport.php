<?php

namespace App\UseCases;

use App\Entities\MachineCategory;
use App\Entities\MstMachine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

class MachineImport
{
    private function insertBatch(array $items, array &$categoryIds): void
    {
        $resolved = $categoryIds;
        DB::transaction(function () use ($items, &$resolved) {
            $records = [];
            $now = now();
            foreach ($items as $item) {
                $category = $item['category'];
                if (!isset($resolved[$category])) {
                    $existing = MachineCategory::where('name', $category)->first();
                    $resolved[$category] = $existing?->id ?? MachineCategory::create([
                        'id' => (string) Str::uuid(), 'name' => $category, 'is_active' => true,
                    ])->id;
                }
                $records[] = ['id' => (string) Str::uuid(), 'code' => $item['code'], 'name' => $item['name'],
                    'machine_category_id' => $resolved[$category], 'barcode_code' => $item['barcode'], 'is_active' => true,
                    'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('mst_machines')->insert($records);
        });
        $categoryIds = $resolved;
    }

    public function run(string $path, bool $useCodeAsBarcode, bool $commit, array $subgroups = []): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLS, IOFactory::READER_XLSX]);
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('File Excel tidak dapat dibaca. Pastikan formatnya .xls atau .xlsx.');
        }

        try {
            $sheet = null;
            $headers = [];
            $headerRow = null;
            $sheets = $book->getAllSheets();
            $preferred = $book->getSheetByName('SORT RESULT');
            if ($preferred) $sheets = array_merge([$preferred], array_filter($sheets, fn ($candidate) => $candidate !== $preferred));
            foreach ($sheets as $candidate) {
                for ($number = 1; $number <= min(20, $candidate->getHighestDataRow()); $number++) {
                    $found = [];
                    $cells = $candidate->getRowIterator($number, $number)->current()->getCellIterator();
                    $cells->setIterateOnlyExistingCells(true);
                    foreach ($cells as $cell) {
                        $value = mb_strtolower(trim((string) $cell->getValue()));
                        $value = preg_replace('/[\s_]+/u', '', $value);
                        if ($value !== '') $found[$value] = $cell->getColumn();
                    }
                    if (isset($found['kodebrg'], $found['namabrg'], $found['namakategori'])) {
                        $sheet = $candidate; $headers = $found; $headerRow = $number;
                        break 2;
                    }
                }
            }
            if (!$sheet) throw new \InvalidArgumentException('Kolom wajib KodeBrg, NamaBrg, dan NamaKategori tidak ditemukan pada 20 baris pertama.');
            $lastRow = $sheet->getHighestDataRow();
            if ($lastRow - $headerRow > 10000) {
                throw new \InvalidArgumentException('Maksimal 10.000 baris data dalam satu file.');
            }
            if ($subgroups && !isset($headers['namasubgrup'])) throw new \InvalidArgumentException('Filter grup tidak dapat digunakan karena kolom NamaSubGrup tidak tersedia.');

            $existingCodes = MstMachine::query()->pluck('code')->mapWithKeys(fn ($code) => [mb_strtolower(trim($code)) => true])->all();
            $categoryIds = MachineCategory::query()->pluck('id', 'name')->all();
            $seenCodes = [];
            $rows = [];
            $validCount = 0;
            $importedCount = 0;
            $ready = [];
            $availableGroups = [];
            $skippedCount = 0;
            for ($number = $headerRow + 1; $number <= $lastRow; $number++) {
                $errors = [];
                $values = [];
                foreach (['kodebrg', 'namabrg', 'namakategori', 'barcode', 'namasubgrup'] as $key) {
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

                $subgroup = $values['namasubgrup'];
                if ($subgroup !== '') $availableGroups[$subgroup] = ($availableGroups[$subgroup] ?? 0) + 1;
                if ($subgroups && !in_array($subgroup, $subgroups, true)) { $skippedCount++; continue; }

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
                    if ($commit) $ready[] = ['index' => count($rows), 'code' => $code, 'name' => $name, 'category' => $category, 'barcode' => $barcode];
                }
                $rows[] = ['row' => $number, 'code' => $code, 'name' => $name, 'category' => $category, 'subgroup' => $subgroup, 'status' => $status, 'errors' => $errors];
            }
            if (!$rows) throw new \InvalidArgumentException('File tidak berisi data mesin.');

            foreach (array_chunk($ready, 100) as $batch) {
                // Recheck codes at write time, including case differences, without replacing existing data.
                $codes = array_map(fn ($item) => mb_strtolower($item['code']), $batch);
                $taken = MstMachine::query()->whereIn(DB::raw('LOWER(code)'), $codes)->pluck('code')
                    ->mapWithKeys(fn ($code) => [mb_strtolower($code) => true])->all();
                $pending = [];
                foreach ($batch as $item) {
                    if (isset($taken[mb_strtolower($item['code'])])) {
                        $rows[$item['index']]['status'] = 'gagal';
                        $rows[$item['index']]['errors'][] = 'Kode barang sudah ada di database.';
                    } else $pending[] = $item;
                }
                if (!$pending) continue;
                try {
                    $this->insertBatch($pending, $categoryIds);
                    foreach ($pending as $item) $rows[$item['index']]['status'] = 'berhasil';
                    $importedCount += count($pending);
                } catch (\Throwable $batchError) {
                    // Isolate an invalid row without losing other valid rows.
                    foreach ($pending as $item) {
                        try {
                            $this->insertBatch([$item], $categoryIds);
                            $rows[$item['index']]['status'] = 'berhasil';
                            $importedCount++;
                        } catch (\Throwable $e) {
                            report($e);
                            $rows[$item['index']]['status'] = 'gagal';
                            $rows[$item['index']]['errors'][] = 'Gagal menyimpan baris ini. Periksa kode barang dan coba lagi.';
                        }
                    }
                }
            }

            return [
                'sheet' => $sheet->getTitle(), 'header_row' => $headerRow, 'available_groups' => $availableGroups,
                'has_barcode_column' => isset($headers['barcode']), 'skipped' => $skippedCount, 'total' => count($rows), 'valid' => $validCount,
                'imported' => $importedCount, 'failed' => count(array_filter($rows, fn ($row) => $row['status'] === 'gagal')),
                'committed' => $commit, 'rows' => $rows,
            ];
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
