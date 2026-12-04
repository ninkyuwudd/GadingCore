<?php

namespace App\UseCases;

use App\Constants\Role as RoleType;
use App\Entities\Branch;
use App\Entities\Role;
use App\Entities\User;
use App\Mail\UserCreatedMail;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Bulk create users (all types) from an Excel file that mirrors the
 * "Tambah Pengguna" form on the web. The template uses dropdowns for every
 * field that is a select (or switch) in the form.
 */
class UserImport
{
    public const SHEET = 'Pengguna';
    private const LIST_SHEET = 'Pilihan';
    private const TEMPLATE_ROWS = 1000;
    private const MAX_ROWS = 2000;

    private const TYPES = [
        'super admin' => RoleType::TYPE_SUPER_ADMIN,
        'admin' => RoleType::TYPE_ADMIN,
        'kepala teknisi' => RoleType::TYPE_HEAD_TECH,
        'teknisi' => RoleType::TYPE_TECH,
    ];

    private const TYPE_LABELS = [
        RoleType::TYPE_SUPER_ADMIN => 'Super Admin',
        RoleType::TYPE_ADMIN => 'Admin',
        RoleType::TYPE_HEAD_TECH => 'Kepala Teknisi',
        RoleType::TYPE_TECH => 'Teknisi',
    ];

    private const HEADERS = [
        'Nama Pengguna', 'Email', 'No Telp', 'Cabang 1', 'Cabang 2', 'Cabang 3',
        'Akses', 'Tipe Pengguna', 'Status', 'Password (opsional)',
    ];

    public function __construct(private UserRepository $userRepo)
    {
    }

    private function roles()
    {
        return Role::query()->where('name', '!=', 'customer')->orderBy('name_alias')->get(['id', 'name', 'name_alias']);
    }

    public function template(): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(self::SHEET);
        $sheet->fromArray([self::HEADERS]);
        $sheet->getStyle('A1:J1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        foreach (range('A', 'J') as $column) {
            $sheet->getColumnDimension($column)->setWidth($column === 'A' || $column === 'B' ? 30 : 22);
        }
        $last = self::TEMPLATE_ROWS + 1;
        // Keep leading zeros of phone numbers and avoid numeric passwords turning into numbers.
        $sheet->getStyle("C2:C{$last}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle("J2:J{$last}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);

        // Hidden sheet with the dropdown options.
        $lists = $book->createSheet();
        $lists->setTitle(self::LIST_SHEET);
        $branches = Branch::query()->where('is_active', true)->orderBy('name')->pluck('name')->all();
        $roles = $this->roles()->pluck('name_alias')->filter()->values()->all();
        $columns = [
            'A' => ['Cabang', $branches],
            'B' => ['Akses', $roles],
            'C' => ['Tipe Pengguna', array_values(self::TYPE_LABELS)],
            'D' => ['Status', ['Aktif', 'Nonaktif']],
        ];
        $ranges = [];
        foreach ($columns as $column => [$title, $values]) {
            $lists->setCellValue("{$column}1", $title);
            foreach (array_values($values) as $index => $value) {
                $lists->setCellValueExplicit($column . ($index + 2), $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $end = max(2, count($values) + 1);
            $ranges[$column] = "'" . self::LIST_SHEET . "'!\${$column}\$2:\${$column}\${$end}";
        }
        $lists->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        $dropdowns = [
            'D' => ['A', 'Cabang'], 'E' => ['A', 'Cabang'], 'F' => ['A', 'Cabang'],
            'G' => ['B', 'Akses'], 'H' => ['C', 'Tipe Pengguna'], 'I' => ['D', 'Status'],
        ];
        foreach ($dropdowns as $target => [$source, $title]) {
            $validation = new DataValidation();
            $validation->setType(DataValidation::TYPE_LIST);
            $validation->setErrorStyle(DataValidation::STYLE_STOP);
            $validation->setAllowBlank(true);
            $validation->setShowDropDown(true);
            $validation->setShowErrorMessage(true);
            $validation->setErrorTitle($title . ' tidak valid');
            $validation->setError('Pilih ' . strtolower($title) . ' dari daftar.');
            $validation->setFormula1($ranges[$source]);
            $sheet->setDataValidation("{$target}2:{$target}{$last}", $validation);
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function key(string $value): string
    {
        return preg_replace('/[^a-z0-9]/u', '', mb_strtolower(trim($value)));
    }

    private function cellText($value): string
    {
        if ($value === null) return '';
        if (is_float($value) && floor($value) == $value) $value = number_format($value, 0, '', '');
        return trim((string) $value);
    }

    private function normalizePhone(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value);
        // Excel may drop the leading zero of Indonesian mobile numbers.
        if ($digits !== '' && str_starts_with($digits, '8')) $digits = '0' . $digits;
        return $digits;
    }

    public function run(string $path, bool $commit, User $admin): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLS, IOFactory::READER_XLSX]);
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('File Excel tidak dapat dibaca. Pastikan formatnya .xls atau .xlsx.');
        }

        try {
            $sheet = $book->getSheetByName(self::SHEET) ?? $book->getSheet(0);
            $aliases = [
                'name' => ['namapengguna', 'nama'],
                'email' => ['email'],
                'phone' => ['notelp', 'nohp', 'notelepon', 'nomortelepon', 'nomorhp'],
                'branch1' => ['cabang1', 'cabang'],
                'branch2' => ['cabang2'],
                'branch3' => ['cabang3'],
                'role' => ['akses', 'role', 'hakakses'],
                'type' => ['tipepengguna', 'tipe'],
                'status' => ['status'],
                'password' => ['passwordopsional', 'password'],
            ];
            $headerRow = null;
            $columns = [];
            for ($number = 1; $number <= min(10, $sheet->getHighestDataRow()); $number++) {
                $found = [];
                foreach ($sheet->getRowIterator($number, $number)->current()->getCellIterator() as $cell) {
                    $text = $this->key($this->cellText($cell->getValue()));
                    if ($text !== '') $found[$text] = $cell->getColumn();
                }
                $mapped = [];
                foreach ($aliases as $field => $names) {
                    foreach ($names as $name) {
                        if (isset($found[$name])) { $mapped[$field] = $found[$name]; break; }
                    }
                }
                if (isset($mapped['name'], $mapped['email'])) {
                    $headerRow = $number;
                    $columns = $mapped;
                    break;
                }
            }
            $required = ['name' => 'Nama Pengguna', 'email' => 'Email', 'phone' => 'No Telp', 'branch1' => 'Cabang 1', 'role' => 'Akses', 'type' => 'Tipe Pengguna'];
            $missing = array_values(array_diff_key($required, $columns));
            if (!$headerRow || $missing) {
                throw new \InvalidArgumentException('Kolom wajib tidak ditemukan: ' . implode(', ', $missing ?: array_values($required)) . '. Gunakan template dari tombol Unduh Template.');
            }
            $lastRow = $sheet->getHighestDataRow();
            if ($lastRow - $headerRow > self::MAX_ROWS) {
                throw new \InvalidArgumentException('Maksimal ' . self::MAX_ROWS . ' baris data dalam satu file.');
            }

            $branchIds = [];
            foreach (Branch::query()->get(['id', 'name']) as $branch) {
                $branchIds[$this->key($branch->name)] = ['id' => $branch->id, 'name' => $branch->name];
            }
            $roleIds = [];
            foreach ($this->roles() as $role) {
                if ($role->name_alias) $roleIds[$this->key($role->name_alias)] = $role->id;
                $roleIds[$this->key($role->name)] = $roleIds[$this->key($role->name)] ?? $role->id;
            }
            $types = [];
            foreach (self::TYPES as $label => $code) {
                $types[$this->key($label)] = $code;
                $types[$this->key($code)] = $code;
            }
            $existingEmails = User::query()->pluck('email')->mapWithKeys(fn ($email) => [mb_strtolower(trim($email)) => true])->all();
            $seenEmails = [];

            $rows = [];
            $valid = 0;
            $imported = 0;
            $failed = 0;
            $mailFailed = 0;
            for ($number = $headerRow + 1; $number <= $lastRow; $number++) {
                $get = fn (string $field) => isset($columns[$field])
                    ? $this->cellText($sheet->getCell($columns[$field] . $number)->getValue()) : '';
                $values = [];
                foreach (array_keys($aliases) as $field) $values[$field] = $get($field);
                if (implode('', $values) === '') continue;

                $errors = [];
                $name = $values['name'];
                $email = mb_strtolower($values['email']);
                $phone = $this->normalizePhone($values['phone']);
                if ($name === '') $errors[] = 'Nama wajib diisi.';
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Email tidak valid.';
                } elseif (isset($existingEmails[$email])) {
                    $errors[] = 'Email sudah terdaftar.';
                } elseif (isset($seenEmails[$email])) {
                    $errors[] = 'Email ganda di file (baris ' . $seenEmails[$email] . ').';
                }
                if ($phone === '' || strlen($phone) < 9 || strlen($phone) > 15) $errors[] = 'No Telp tidak valid.';

                $branches = [];
                foreach (['branch1', 'branch2', 'branch3'] as $field) {
                    if ($values[$field] === '') continue;
                    $branch = $branchIds[$this->key($values[$field])] ?? null;
                    if (!$branch) {
                        $errors[] = 'Cabang "' . $values[$field] . '" tidak ditemukan.';
                    } else {
                        $branches[$branch['id']] = $branch['name'];
                    }
                }
                if (!$branches && !preg_grep('/^Cabang "/', $errors)) $errors[] = 'Minimal satu cabang wajib diisi.';

                $roleId = $values['role'] !== '' ? ($roleIds[$this->key($values['role'])] ?? null) : null;
                if (!$roleId) $errors[] = $values['role'] === '' ? 'Akses wajib diisi.' : 'Akses "' . $values['role'] . '" tidak ditemukan.';

                $type = $values['type'] !== '' ? ($types[$this->key($values['type'])] ?? null) : null;
                if (!$type) $errors[] = $values['type'] === '' ? 'Tipe Pengguna wajib diisi.' : 'Tipe Pengguna "' . $values['type'] . '" tidak dikenal.';

                $statusKey = $this->key($values['status']);
                $isActive = !in_array($statusKey, ['nonaktif', 'tidakaktif', 'tidak', 'no', 'false', '0'], true);
                if ($statusKey !== '' && $isActive && !in_array($statusKey, ['aktif', 'ya', 'yes', 'true', '1'], true)) {
                    $errors[] = 'Status harus Aktif atau Nonaktif.';
                }

                $password = $values['password'];
                if ($password !== '' && mb_strlen($password) < 6) $errors[] = 'Password minimal 6 karakter.';

                if ($email !== '') $seenEmails[$email] = $seenEmails[$email] ?? $number;

                $row = [
                    'row' => $number,
                    'name' => $name,
                    'email' => $email,
                    'mobile_number' => $phone,
                    'branches' => implode(', ', $branches),
                    'type' => $type ? self::TYPE_LABELS[$type] : $values['type'],
                    'role' => $values['role'],
                    'is_active' => $isActive,
                    'errors' => $errors,
                    'status' => $errors ? 'Gagal' : 'Siap',
                ];

                if (!$errors) {
                    $valid++;
                    if ($commit) {
                        $generated = $password === '';
                        $plainPassword = $generated ? Str::random(8) : $password;
                        try {
                            $user = $this->userRepo->createFromAdmin([
                                'full_name' => $name,
                                'email' => $email,
                                'password' => $plainPassword,
                                'type' => $type,
                                'mobile_number' => $phone,
                                'role_id' => $roleId,
                                'branch_ids' => array_keys($branches),
                            ]);
                            if (!$isActive) {
                                $user->is_active = false;
                                $user->save();
                            }
                            $existingEmails[$email] = true;
                            $imported++;
                            $row['status'] = 'Berhasil dibuat';
                            try {
                                Mail::to($email)->send(new UserCreatedMail([
                                    'user_name' => $name,
                                    'company_name' => config('app.name'),
                                    'created_by_name' => $admin->name,
                                    'user_email' => $email,
                                    'user_password' => $plainPassword,
                                ]));
                            } catch (\Throwable $mailError) {
                                $mailFailed++;
                                Log::warning('Email akun baru gagal terkirim', ['user_id' => $user->id]);
                                $row['status'] = $generated
                                    ? 'Berhasil dibuat, tetapi email password gagal terkirim (gunakan Lupa Password setelah email aktif).'
                                    : 'Berhasil dibuat (email info akun gagal terkirim).';
                            }
                        } catch (\Throwable $e) {
                            report($e);
                            $failed++;
                            $row['errors'][] = 'Gagal disimpan.';
                            $row['status'] = 'Gagal';
                        }
                    }
                } else {
                    $failed++;
                }
                $rows[] = $row;
            }

            return [
                'committed' => $commit,
                'sheet' => $sheet->getTitle(),
                'header_row' => $headerRow,
                'total' => count($rows),
                'valid' => $valid,
                'imported' => $imported,
                'failed' => $failed,
                'mail_failed' => $mailFailed,
                'rows' => $rows,
            ];
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
