<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->enum('vote_type', ['best', 'worst']);
            $table->boolean('is_public')->default(0);
            $table->unsignedInteger('tokens_used')->default(1);
            $table->timestamps();

            $table->unique(
                ['user_id', 'fixture_id', 'vote_type'],
                'user_fixture_team_vote_type_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_votes');
    }
};