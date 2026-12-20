<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin note written when a booking is accepted (shown to everyone, never
 * edited afterwards) and the quick suggestions admins pick it from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->text('admin_note')->nullable();
            $table->uuid('admin_note_by')->nullable();
            $table->string('admin_note_by_name')->nullable();
            $table->timestamp('admin_note_at')->nullable();
        });

        Schema::create('note_suggestions', function (Blueprint $table) {
            $table->id();
            $table->string('label', 100);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        foreach (['Teknisi dalam antrian', 'Menunggu sparepart', 'Hubungi customer dulu', 'Bawa unit pengganti', 'Lain-lain'] as $i => $label) {
            DB::table('note_suggestions')->insert(['label' => $label, 'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('note_suggestions');
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['admin_note', 'admin_note_by', 'admin_note_by_name', 'admin_note_at']);
        });
    }
};
