<?php

use App\Support\Attributes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('members')->default('signed_in'); // App\Models\Site::MEMBERS_*
            $table->boolean('enabled')->default(true);
            $table->uuid('client_id')->unique();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('site_user', function (Blueprint $table) {
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->timestamp('first_signed_in_at')->nullable();
            $table->timestamp('last_signed_in_at')->nullable();

            $table->primary(['site_id', 'user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('sessions_valid_from')->nullable(); // sign-ins before this no longer count
        });

        // Which site an attribute is for - a site is only ever sent its own
        Schema::table('permissions', function (Blueprint $table) {
            $table->string('site')->nullable()->index();
        });
        DB::table('permissions')->whereNotNull('group')->update(['site' => DB::raw('lower(`group`)')]);

        Attributes::add('suspend users', 'OzSystems', 'Suspend users from every site');
        Attributes::add('manage sites', 'OzSystems', 'Connect sites to OzSystems and manage their keys');
    }

    public function down(): void
    {
        Attributes::remove('suspend users');
        Attributes::remove('manage sites');

        Schema::table('permissions', function (Blueprint $table) {
            $table->dropIndex(['site']);
            $table->dropColumn('site');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['suspended_at', 'sessions_valid_from']));
        Schema::dropIfExists('site_user');
        Schema::dropIfExists('sites');
    }
};
