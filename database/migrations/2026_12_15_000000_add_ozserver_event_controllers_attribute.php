<?php

use App\Support\Attributes;
use Illuminate\Database\Migrations\Migration;

/**
 * The OzServer console's All controllers tab: everyone who controlled during an event or a stretch of
 * time, by name and CID. Kept apart from "view console" because it lists people, not positions.
 * Sent to OzServer only, as attributes of the "OzServer" group are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Attributes::add('view all event controllers', 'OzServer', 'See every controller connected during an event, by name, with their connection times, on the OzServer event records', ['Lead Developer', 'Developer']);
    }

    public function down(): void
    {
        Attributes::remove('view all event controllers');
    }
};
