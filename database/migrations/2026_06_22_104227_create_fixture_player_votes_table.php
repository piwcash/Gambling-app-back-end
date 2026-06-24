<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_player_votes', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('fixture_id');
            $table->unsignedBigInteger('team_id')->nullable();
            $table->unsignedBigInteger('player_id');
            $table->enum('vote_type', ['best', 'worst']);
            $table->boolean('is_public')->default(0);
            $table->integer('tokens_used')->default(1);
            $table->timestamps();

            $table->unique(['user_id', 'fixture_id', 'vote_type'],'user_fixture_vote_type_unique');

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('fixture_id')->references('id')->on('fixtures')->onDelete('cascade');
            $table->foreign('team_id')->references('id')->on('teams')->onDelete('set null');
            $table->foreign('player_id')->references('id')->on('players')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_player_votes');
    }
};