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
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('full_name')->nullable();
            $table->string('email')->unique()->nullable();
            $table->string('social_id')->nullable();
            $table->string('social_type')->nullable();
            $table->string('profile_photo')->nullable();
            $table->string('country')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('tokens')->nullable();
            $table->string('stripe_customer_id')->nullable()->unique()->after('tokens');
            $table->string('otp')->nullable();
            $table->string('otp_expire_at')->nullable();
            $table->string('role')->default('user')->index();
            $table->date('date_of_birth')->nullable();
            $table->string('ssn')->nullable();
            $table->string('house_flat_number')->nullable();
            $table->string('street_area_locality')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('document_type')->nullable();
            $table->string('document_front')->nullable();
            $table->integer('is_notification')->default(1);
            $table->string('device_type')->nullable();
            $table->string('device_token')->nullable();
            $table->string('step')->default(0);
            $table->string('status')->default('1');
            $table->timestamp('email_verified_at')->nullable();
            $table->integer('is_term_condition_accepted')->default(0);
            $table->string('is_otp_accepted')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
