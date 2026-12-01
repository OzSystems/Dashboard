<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Users, keyed by VATSIM CID. This is the OzBays users table (after all of its migrations) consolidated into one,
 * so OzBays data can be imported as-is with `php artisan ozsystems:import-ozbays`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary(); // VATSIM CID - never auto-increments
            $table->string('fname')->nullable();
            $table->string('lname')->nullable();
            $table->string('email')->nullable();
            $table->integer('gdpr_subscribed_emails')->default(0);
            $table->boolean('deleted')->default(false);
            $table->integer('init')->default(0);
            $table->boolean('display_cid_only')->default(false);
            $table->string('discord_user_id')->nullable()->index();
            $table->string('discord_username')->nullable();
            $table->boolean('discord_member')->default(false);
            $table->string('discord_avatar')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->timestamp('last_seen')->nullable();
        });

        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->integer('name_format')->default(2);
            $table->integer('hoppie_usage')->default(1);
            $table->integer('email_feedback')->default(1);
            $table->integer('news_notifications')->default(1);
            $table->integer('news_general')->default(1);
            $table->integer('ozbays_updates')->default(1);
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('user_preferences');
        Schema::dropIfExists('users');
    }
};
