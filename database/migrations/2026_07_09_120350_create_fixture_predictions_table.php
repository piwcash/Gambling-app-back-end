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
        Schema::create('fixture_predictions', function (Blueprint $table) {
            $table->id();
        
            $table->foreignId('fixture_id')->constrained('fixtures')->cascadeOnDelete();
            $table->decimal('home_probability', 8, 2)->nullable();
            $table->decimal('draw_probability', 8, 2)->nullable();
            $table->decimal('away_probability', 8, 2)->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->unique('fixture_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fixture_predictions');
    }
};
