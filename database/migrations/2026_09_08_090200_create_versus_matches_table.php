<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('versus_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenger_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('opponent_id')->constrained('users')->cascadeOnDelete();
            // Chosen by the opponent, once they accept the challenge.
            $table->foreignId('fixture_id')->nullable()->constrained()->nullOnDelete();
            // Chosen by the challenger, once the fixture is set.
            $table->foreignId('challenger_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('opponent_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->unsignedInteger('bet_amount');
            $table->enum('status', [
                'pending',           // waiting on opponent to accept/decline
                'awaiting_team_pick', // opponent accepted + chose fixture, waiting on challenger's team pick
                'active',            // both stakes collected, waiting on the fixture result
                'declined',
                'cancelled',
                'completed',
            ])->default('pending');
            $table->foreignId('winner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('versus_matches');
    }
};