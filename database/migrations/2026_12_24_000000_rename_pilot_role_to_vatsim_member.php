<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The role every account starts with is now "VATSIM Member", not "Pilot": it is for everyone, controllers too.
 * Renamed in place, so members, its attributes and its Discord role stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('Pilot', 'VATSIM Member');
    }

    public function down(): void
    {
        $this->rename('VATSIM Member', 'Pilot');
    }

    private function rename(string $from, string $to): void
    {
        if (DB::table('roles')->where('name', $to)->exists()) {
            return;
        }

        DB::table('roles')->where('name', $from)->update(['name' => $to, 'updated_at' => now()]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
