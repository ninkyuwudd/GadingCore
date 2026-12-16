<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * QR flow:
 * - A customer can be pre-registered by an admin without e-mail / phone; the
 *   customer activates the account on site with a one-time activation code.
 * - Every machine unit gets its own QR content: "<kode barang>|<serial number>".
 */
return new class extends Migration
{
    public function up(): void
    {
        // Pre-registered customers have no e-mail yet (unique still applies to real values).
        DB::statement('ALTER TABLE users ALTER COLUMN email DROP NOT NULL');

        Schema::table('users', function (Blueprint $table) {
            // false = pre-registered by admin, waiting for activation.
            $table->boolean('is_activated')->default(true);
        });

        Schema::create('customer_activations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('code', 16)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index('user_id');
        });

        Schema::table('machines', function (Blueprint $table) {
            $table->string('qr_code', 120)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropUnique(['qr_code']);
            $table->dropColumn('qr_code');
        });
        Schema::dropIfExists('customer_activations');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_activated');
        });
    }
};
