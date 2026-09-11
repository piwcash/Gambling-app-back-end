<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The old team_votes table ran two separate pools per fixture
 * ("best" team and "worst" team), each split proportionally among
 * winners. This is repurposed into a single three-way match-outcome
 * market per fixture (team-to-win / team-to-lose / tie), settled with
 * the odds-based payout formula in BettingResultService.
 *
 * SQLite has no ALTER COLUMN support without doctrine/dbal, so the
 * table is rebuilt: create the new shape, copy existing rows across,
 * then swap the table in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_votes_new', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->cascadeOnDelete();
            $table->enum('vote_type', ['best', 'worst', 'tie']);
            $table->boolean('is_public')->default(0);
            $table->unsignedInteger('tokens_used')->default(1);
            $table->timestamps();
        });

        DB::statement('
            INSERT INTO team_votes_new (
                id, user_id, fixture_id, team_id, vote_type,
                is_public, tokens_used, created_at, updated_at
            )
            SELECT
                id, user_id, fixture_id, team_id, vote_type,
                is_public, tokens_used, created_at, updated_at
            FROM team_votes
        ');

        Schema::drop('team_votes');
        Schema::rename('team_votes_new', 'team_votes');
    }

    public function down(): void
    {
        Schema::create('team_votes_old', function (Blueprint $table) {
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

        DB::statement("
            INSERT INTO team_votes_old (
                id, user_id, fixture_id, team_id, vote_type,
                is_public, tokens_used, created_at, updated_at
            )
            SELECT
                id, user_id, fixture_id, team_id, vote_type,
                is_public, tokens_used, created_at, updated_at
            FROM team_votes
            WHERE vote_type IN ('best', 'worst') AND team_id IS NOT NULL
        ");

        Schema::drop('team_votes');
        Schema::rename('team_votes_old', 'team_votes');
    }
};