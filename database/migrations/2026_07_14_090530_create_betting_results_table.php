<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('betting_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('bet_type', ['player', 'team']);
            $table->unsignedBigInteger('vote_id');
            $table->enum('vote_type', ['best', 'worst']);
            $table->unsignedBigInteger('selected_id');
            $table->unsignedBigInteger('tokens_used');
            $table->unsignedBigInteger('tokens_won')->default(0);
            $table->enum('result', ['winner', 'loser']);
            $table->timestamps();
            $table->unique(
                ['bet_type', 'vote_id'],
                'bet_type_vote_unique'
            );

            $table->index([
                'fixture_id',
                'bet_type',
                'vote_type',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('betting_results');
    }
};
