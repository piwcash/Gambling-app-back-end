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
        Schema::create('fixture_odds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained('fixtures')->cascadeOnDelete();
            $table->bigInteger('sportmonks_odd_id')->nullable();
            $table->bigInteger('sportmonks_fixture_id')->nullable();
            $table->bigInteger('market_id')->nullable();
            $table->string('market_name')->nullable();
            $table->bigInteger('bookmaker_id')->nullable();
            $table->string('bookmaker_name')->nullable();
            $table->string('name')->nullable(); 
            $table->string('label')->nullable();
            $table->string('value')->nullable();
            $table->decimal('probability', 8, 2)->nullable();
            $table->boolean('is_live')->default(false);
            $table->boolean('stopped')->default(false);
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->index(['fixture_id', 'market_id', 'is_live']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fixture_odds');
    }
};
