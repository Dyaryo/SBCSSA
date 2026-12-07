<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tills')) {
            Schema::create('tills', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->decimal('balance', 12, 2)->default(0);
                $table->timestamps();
            });
        }

        Schema::table('wallet_transactions', function (Blueprint $table) {
            if (!Schema::hasColumn('wallet_transactions', 'till_id')) {
                $table->foreignId('till_id')->nullable()->constrained('tills')->nullOnDelete();
            }
            if (!Schema::hasColumn('wallet_transactions', 'reference')) {
                $table->string('reference', 64)->nullable();
            }
            if (!Schema::hasColumn('wallet_transactions', 'amount')) {
                $table->decimal('amount', 12, 2)->nullable();
            }
            if (!Schema::hasColumn('wallet_transactions', 'balance_before')) {
                $table->decimal('balance_before', 12, 2)->nullable();
            }
            if (!Schema::hasColumn('wallet_transactions', 'balance_after')) {
                // already exists in legacy schema; ensure decimal
            }
            if (!Schema::hasColumn('wallet_transactions', 'notes')) {
                $table->string('notes', 255)->nullable();
            }
            if (!Schema::hasColumn('wallet_transactions', 'redeemed_at')) {
                $table->timestamp('redeemed_at')->nullable();
            }
            if (!Schema::hasColumn('wallet_transactions', 'redeemed_by_user_id')) {
                $table->foreignId('redeemed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('wallet_transactions', 'updated_at')) {
                $table->timestamp('updated_at')->nullable();
            }
        });

        // unique index
        $sm = Schema::getConnection()->getSchemaBuilder();
        // add index if not exists (best-effort)
        try {
            Schema::table('wallet_transactions', function (Blueprint $table) {
                $table->unique(['till_id', 'idempotency_key'], 'wallet_transactions_till_idempotency_unique');
            });
        } catch (\Throwable $e) {
            // ignore if already exists
        }
        try {
            Schema::table('wallet_transactions', function (Blueprint $table) {
                $table->index(['till_id', 'created_at'], 'wallet_transactions_till_created_index');
            });
        } catch (\Throwable $e) {
            // ignore if already exists
        }
    }

    public function down(): void
    {
        // no-op for safety
    }
};
