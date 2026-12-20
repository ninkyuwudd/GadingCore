<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each branch gets a 3-digit code (001, 002, …) used in front of its order
 * numbers: <branch code>-<YYMM><4-digit number per branch per month>,
 * e.g. 001-26120001. Existing branches are numbered A–Z by name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('code', 3)->nullable()->unique();
        });

        $number = 0;
        foreach (DB::table('branches')->orderBy('name')->orderBy('created_at')->pluck('id') as $id) {
            DB::table('branches')->where('id', $id)->update(['code' => str_pad((string) ++$number, 3, '0', STR_PAD_LEFT)]);
        }
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
