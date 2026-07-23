<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 30);
            $table->string('status', 30)->default('pending');
            $table->unsignedBigInteger('amount_in_cents');
            $table->char('currency', 3)->default('usd');
            $table->unsignedBigInteger('token_amount')->default(0);
            $table->unsignedBigInteger('balance_before')->nullable();
            $table->unsignedBigInteger('balance_after')->nullable();
            $table->string('provider', 30)->default('stripe');
            $table->string('provider_transaction_id')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider','provider_transaction_id',]);
            $table->index(['user_id','type','status',]);
            $table->index(['user_id','created_at',]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};