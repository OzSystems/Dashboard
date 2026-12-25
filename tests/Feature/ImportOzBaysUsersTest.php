<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportOzBaysUsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A stand-in OzBays database with its own schema (including a column OzSystems does not have)
        config(['database.connections.ozbays' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $schema = Schema::connection('ozbays');

        $schema->create('users', function (Blueprint $table) {
            $table->unsignedInteger('id')->unique();
            $table->string('fname');
            $table->string('lname');
            $table->string('email');
            $table->integer('gdpr_subscribed_emails')->default(0);
            $table->string('discord_user_id')->nullable();
            $table->boolean('discord_member')->default(false);
            $table->string('ozbays_only_column')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->timestamp('last_seen')->nullable();
        });
        $schema->create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->integer('name_format')->default(2);
            $table->integer('hoppie_usage')->default(1);
            $table->timestamps();
        });
        $schema->create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        $schema->create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        $schema->create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
        foreach (['model_has_roles' => 'role_id', 'model_has_permissions' => 'permission_id'] as $tableName => $key) {
            $schema->create($tableName, function (Blueprint $table) use ($key) {
                $table->unsignedBigInteger($key);
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
            });
        }

        $ozbays = DB::connection('ozbays');
        $ozbays->table('users')->insert([
            ['id' => 1111111, 'fname' => 'Jane', 'lname' => 'Pilot', 'email' => 'jane@example.com', 'gdpr_subscribed_emails' => 1, 'discord_user_id' => '555', 'discord_member' => 1, 'ozbays_only_column' => 'x', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'],
            ['id' => 2222222, 'fname' => 'Sam', 'lname' => 'Controller', 'email' => 'sam@example.com', 'gdpr_subscribed_emails' => 0, 'discord_user_id' => null, 'discord_member' => 0, 'ozbays_only_column' => null, 'created_at' => '2026-02-01 00:00:00', 'updated_at' => '2026-02-01 00:00:00'],
        ]);
        $ozbays->table('user_preferences')->insert([
            ['user_id' => 1111111, 'name_format' => 3, 'hoppie_usage' => 0],
            ['user_id' => 2222222, 'name_format' => 0, 'hoppie_usage' => 1],
            ['user_id' => 0, 'name_format' => 2, 'hoppie_usage' => 1], // orphan left by an old OzBays bug
        ]);
        // Ids deliberately differ from OzSystems' - roles/permissions must be matched by name
        $ozbays->table('roles')->insert([
            ['id' => 50, 'name' => 'Lead Developer', 'guard_name' => 'web'],
            ['id' => 51, 'name' => 'Pilot', 'guard_name' => 'web'],
            ['id' => 52, 'name' => 'Event Staff', 'guard_name' => 'web'],
            ['id' => 53, 'name' => 'Maintainer', 'guard_name' => 'web'],
        ]);
        $ozbays->table('permissions')->insert([['id' => 70, 'name' => 'manage events', 'guard_name' => 'web']]);
        $ozbays->table('role_has_permissions')->insert([['permission_id' => 70, 'role_id' => 52]]);
        $ozbays->table('model_has_roles')->insert([
            ['role_id' => 50, 'model_type' => 'App\\Models\\User', 'model_id' => 1111111],
            ['role_id' => 52, 'model_type' => 'App\\Models\\User', 'model_id' => 1111111],
            ['role_id' => 51, 'model_type' => 'App\\Models\\User', 'model_id' => 2222222],
            ['role_id' => 53, 'model_type' => 'App\\Models\\User', 'model_id' => 2222222],
        ]);
    }

    public function test_it_imports_users_preferences_and_roles(): void
    {
        $this->artisan('ozsystems:import-ozbays')->assertSuccessful();

        $jane = User::find(1111111);
        $this->assertSame('Jane', $jane->fname);
        $this->assertTrue($jane->gdpr_subscribed_emails);
        $this->assertTrue($jane->discord_member);
        $this->assertSame(3, $jane->userPreferences->name_format);
        $this->assertSame(0, $jane->userPreferences->hoppie_usage);
        $this->assertTrue($jane->hasRole('Lead Developer'));
        $this->assertTrue($jane->hasRole('Event Staff'));
        $this->assertTrue($jane->can('manage events'));
        $this->assertSame('Lead Developer', $jane->highestRole()->name);

        $this->assertTrue(User::find(2222222)->hasRole('VATSIM Member'));
        $this->assertTrue(User::find(2222222)->hasRole('OzBays: PAC Maintainer'));
        $this->assertFalse(Role::where('name', 'Maintainer')->exists());
        $this->assertSame(2, User::count());
        $this->assertSame(2, DB::table('user_preferences')->count());
    }

    public function test_it_can_be_run_again_without_duplicating(): void
    {
        $this->artisan('ozsystems:import-ozbays')->assertSuccessful();
        DB::connection('ozbays')->table('users')->where('id', 1111111)->update(['fname' => 'Janet']);
        $this->artisan('ozsystems:import-ozbays')->assertSuccessful();

        $this->assertSame('Janet', User::find(1111111)->fname);
        $this->assertSame(2, User::count());
        $this->assertSame(2, DB::table('user_preferences')->count());
        $this->assertSame(4, DB::table('model_has_roles')->count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->artisan('ozsystems:import-ozbays', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, User::count());
    }
}
