<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What VATSIM's member API says about each account, refreshed daily by vatsim:update-members. Blank until the first run. */
return new class extends Migration
{
    private const COLUMNS = [
        'vatsim_rating', 'vatsim_pilot_rating', 'vatsim_military_rating', 'vatsim_region', 'vatsim_division',
        'vatsim_subdivision', 'vatsim_registered_at', 'vatsim_rating_changed_at', 'vatsim_checked_at',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // VATSIM's own numbers. The ATC rating can be below 0.
            $table->smallInteger('vatsim_rating')->nullable();
            $table->smallInteger('vatsim_pilot_rating')->nullable();
            $table->smallInteger('vatsim_military_rating')->nullable();
            $table->string('vatsim_region', 10)->nullable();
            $table->string('vatsim_division', 10)->nullable();
            $table->string('vatsim_subdivision', 10)->nullable();
            $table->dateTime('vatsim_registered_at')->nullable();
            $table->dateTime('vatsim_rating_changed_at')->nullable();
            $table->dateTime('vatsim_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
