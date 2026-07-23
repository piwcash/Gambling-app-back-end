<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('stripe_payment_method_id')->nullable();
            $table->char('payment_method_hash', 64)->nullable();
            $table->text('cardholder_name')->nullable();
            $table->text('brand')->nullable();
            $table->text('last_four')->nullable();
            $table->text('expiry_month')->nullable();
            $table->text('expiry_year')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['user_id','payment_method_hash',]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_cards');
    }
};