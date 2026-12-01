<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->unsignedInteger('position')->default(9999); // 1 is the most senior
        });

        // Start in the order roles were shown until now, with the role everyone has last
        $roles = DB::table('roles')->orderBy('id')->get(['id', 'name']);
        $ordered = $roles->where('name', '!=', 'Pilot')->concat($roles->where('name', 'Pilot'))->values();

        foreach ($ordered as $index => $role) {
            DB::table('roles')->where('id', $role->id)->update(['position' => $index + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('position'));
    }
};
