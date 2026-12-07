<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('prev_hash', 64)->nullable()->after('workstation_id');
            $table->string('row_hash', 64)->nullable()->after('prev_hash');

            $table->index('row_hash');
        });

        // Backfill hash-chain columns for rows created before chaining existed.
        app(\App\Services\AuditService::class)->backfillHashes();
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['row_hash']);
            $table->dropColumn(['prev_hash', 'row_hash']);
        });
    }
};
