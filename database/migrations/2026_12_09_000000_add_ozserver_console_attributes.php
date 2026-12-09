<?php

use App\Support\Attributes;
use Illuminate\Database\Migrations\Migration;

/**
 * What can be done in the OzServer console. Sent to OzServer only, as attributes of the "OzServer" group are.
 * Developers keep the access they had when the console was opened to the Developer role.
 */
return new class extends Migration
{
    public function up(): void
    {
        Attributes::add('view console', 'OzServer', 'Open the OzServer console: connected controllers, logs, page visits, sent messages and division codes', ['Lead Developer', 'Developer']);
        Attributes::add('send console messages', 'OzServer', "Send messages to controllers' vatSys from the console, and withdraw them", ['Lead Developer', 'Developer']);
        Attributes::add('edit division info', 'OzServer', "Change each division's public stats code in the console", ['Lead Developer', 'Developer']);
    }

    public function down(): void
    {
        foreach (['view console', 'send console messages', 'edit division info'] as $attribute) {
            Attributes::remove($attribute);
        }
    }
};
