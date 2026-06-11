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
        Schema::create('fixture_statistics', function (Blueprint $table) {
        
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('participant_id');
            $table->integer('type_id');
            $table->string('location')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fixture_statistics');
    }
};
