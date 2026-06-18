<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('fixtures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sportmonks_id')->unique();
            $table->foreignId('league_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_team_id')->constrained('teams');
            $table->foreignId('away_team_id')->constrained('teams');
            $table->unsignedBigInteger('season_id')->nullable();
            $table->unsignedBigInteger('state_id')->nullable();
            $table->string('venue_name')->nullable();
            $table->string('venue_city_name')->nullable();
            $table->text('venue_address')->nullable();
            $table->string('referee_name')->nullable()->after('venue_address');
            $table->integer('attendance')->nullable()->after('referee_name');
            $table->string('weather_report')->nullable()->after('attendance');
            $table->timestamp('starting_at');
            $table->integer('home_score')->default(0);
            $table->integer('away_score')->default(0);
            $table->string('result_info')->nullable();
            $table->json('home_statistics')->nullable();
            $table->json('away_statistics')->nullable();
            $table->timestamps();
            $table->index('starting_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fixtures');
    }
};
