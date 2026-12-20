<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Order used by every report: grouped by branch (A–Z, rows without a branch
 * last), and inside each branch the oldest row first.
 */
class ReportOrder
{
    /**
     * @param iterable $rows   arrays or objects
     * @param string   $branch key holding the branch name
     * @param string|array $time key (or keys, first non-empty wins) holding the row's time
     */
    public static function sort(iterable $rows, string $branch = 'branch', string|array $time = 'created_at'): Collection
    {
        $timeKeys = (array) $time;
        $get = fn ($row, $key) => is_array($row) ? ($row[$key] ?? null) : ($row->{$key} ?? null);
        $branchKey = function ($row) use ($get, $branch) {
            $name = trim((string) $get($row, $branch));
            $missing = $name === '' || $name === 'Belum diketahui';
            return [$missing ? 1 : 0, mb_strtolower($name)];
        };
        $timeKey = function ($row) use ($get, $timeKeys) {
            foreach ($timeKeys as $key) {
                $value = $get($row, $key);
                if ($value !== null && $value !== '') {
                    return $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : (string) $value;
                }
            }
            return '9999';
        };

        return collect($rows)->sort(function ($a, $b) use ($branchKey, $timeKey, $get) {
            return ($branchKey($a) <=> $branchKey($b))
                ?: ($timeKey($a) <=> $timeKey($b))
                ?: (string) $get($a, 'id') <=> (string) $get($b, 'id');
        })->values();
    }
}
