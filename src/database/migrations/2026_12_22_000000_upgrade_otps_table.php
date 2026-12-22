<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Codes from 1.0 were stored as plain text and can no longer be verified, so none are worth keeping.
        DB::table('otps')->delete();

        Schema::table('otps', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->index();
            $table->unique(['identifier', 'otp_type']);
        });

        Schema::table('otps', function (Blueprint $table) {
            $table->dropIndex(['id']);
            $table->dropIndex(['identifier']);
            $table->dropIndex(['otp_type']);
            $table->dropIndex(['identifier', 'otp_type']);
            $table->dropIndex(['identifier', 'otp_type', 'token']);
        });
    }

    public function down(): void
    {
        Schema::table('otps', function (Blueprint $table) {
            $table->index(['id']);
            $table->index(['identifier']);
            $table->index(['otp_type']);
            $table->index(['identifier', 'otp_type']);
            $table->index(['identifier', 'otp_type', 'token']);
        });

        Schema::table('otps', function (Blueprint $table) {
            $table->dropUnique(['identifier', 'otp_type']);
            $table->dropIndex(['expires_at']);
        });

        Schema::table('otps', function (Blueprint $table) {
            $table->dropColumn('expires_at');
        });
    }
};
