<?php

namespace App\Support;

use App\Entities\Branch;
use Illuminate\Support\Facades\DB;

/**
 * Order numbers: <branch code>-<YYMM><4 digits>, numbered per branch per
 * month, e.g. 001-26120001, 001-26120002, 002-26120001.
 */
class BookingCode
{
    /** Next free number for the branch. Call inside a DB transaction. */
    public static function next(Branch $branch): string
    {
        // Locks the branch row so two orders at once never get the same number.
        $code = DB::table('branches')->where('id', $branch->id)->lockForUpdate()->value('code')
            ?: self::assignCode($branch);
        $prefix = $code . '-' . now()->format('ym');
        $last = DB::table('services')->where('booking_code', 'like', $prefix . '%')
            ->orderByDesc('booking_code')->value('booking_code');
        $number = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /** The order's number for another branch (when it moves). */
    public static function forBranch(string $currentCode, Branch $branch): string
    {
        $branchCode = DB::table('branches')->where('id', $branch->id)->value('code');
        if ($branchCode && str_starts_with($currentCode, $branchCode . '-')) {
            return $currentCode;
        }
        // Old numbers (before branch codes) are left as they are.
        if (!str_contains($currentCode, '-')) {
            return $currentCode;
        }

        return self::next($branch);
    }

    /** Next free 3-digit branch code (001, 002, …). */
    public static function nextBranchCode(): string
    {
        $max = (int) DB::table('branches')->whereRaw("code ~ '^[0-9]{3}$'")->max(DB::raw('CAST(code AS INTEGER)'));

        return str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    private static function assignCode(Branch $branch): string
    {
        $code = self::nextBranchCode();
        DB::table('branches')->where('id', $branch->id)->update(['code' => $code]);

        return $code;
    }
}
