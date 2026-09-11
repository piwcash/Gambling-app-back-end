<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jackpot_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('predicted_home_score');
            $table->unsignedInteger('predicted_away_score');
            // [{ "player_id": 1, "minute": 23 }, ...]
            $table->json('predicted_scorers')->nullable();
            $table->unsignedInteger('tokens_used')->default(1000);
            $table->enum('result', ['pending', 'winner', 'loser'])->default('pending');
            $table->unsignedInteger('tokens_won')->default(0);
            $table->timestamps();

            $table->unique(
                ['user_id', 'fixture_id'],
                'user_fixture_jackpot_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jackpot_entries');
    }
};