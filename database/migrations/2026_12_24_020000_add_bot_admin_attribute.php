<?php

use App\Support\Attributes;
use Illuminate\Database\Migrations\Migration;

/**
 * The OzSystems Discord bot's admin commands (/restart, /status). The bot reads attributes straight from this
 * database: only members with it see those commands in Discord, and only they can use them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Attributes::add('bot admin', 'Bot', 'See and use the OzSystems Discord bot\'s admin commands: restart it and change its status');
    }

    public function down(): void
    {
        Attributes::remove('bot admin');
    }
};
