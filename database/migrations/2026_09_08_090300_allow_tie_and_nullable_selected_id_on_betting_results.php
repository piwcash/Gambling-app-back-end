<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A 'tie' bet in the team win/lose/tie market has no team_id, so
 * betting_results.selected_id must be nullable for it, and vote_type
 * needs to allow 'tie'. Table rebuild for the same reason as the
 * team_votes migration (no doctrine/dbal installed).
 *
 * The rebuilt unique index is named with a "_v2" suffix because
 * SQLite index names are global, so it can't reuse the original
 * name while the old table (and its index) still exist mid-migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('betting_results_new', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('bet_type', ['player', 'team']);
            $table->unsignedBigInteger('vote_id');
            $table->enum('vote_type', ['best', 'worst', 'tie']);
            $table->unsignedBigInteger('selected_id')->nullable();
            $table->unsignedBigInteger('tokens_used');
            $table->unsignedBigInteger('tokens_won')->default(0);
            $table->enum('result', ['winner', 'loser']);
            $table->timestamps();

            $table->unique(
                ['bet_type', 'vote_id'],
                'bet_type_vote_unique_v2'
            );

            $table->index([
                'fixture_id',
                'bet_type',
                'vote_type',
            ]);
        });

        DB::statement('
            INSERT INTO betting_results_new (
                id, fixture_id, user_id, bet_type, vote_id, vote_type,
                selected_id, tokens_used, tokens_won, result,
                created_at, updated_at
            )
            SELECT
                id, fixture_id, user_id, bet_type, vote_id, vote_type,
                selected_id, tokens_used, tokens_won, result,
                created_at, updated_at
            FROM betting_results
        ');

        Schema::drop('betting_results');
        Schema::rename('betting_results_new', 'betting_results');
    }

    public function down(): void
    {
        Schema::create('betting_results_old', function (Blueprint $table) {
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

        DB::statement("
            INSERT INTO betting_results_old (
                id, fixture_id, user_id, bet_type, vote_id, vote_type,
                selected_id, tokens_used, tokens_won, result,
                created_at, updated_at
            )
            SELECT
                id, fixture_id, user_id, bet_type, vote_id, vote_type,
                selected_id, tokens_used, tokens_won, result,
                created_at, updated_at
            FROM betting_results
            WHERE vote_type IN ('best', 'worst') AND selected_id IS NOT NULL
        ");

        Schema::drop('betting_results');
        Schema::rename('betting_results_old', 'betting_results');
    }
};