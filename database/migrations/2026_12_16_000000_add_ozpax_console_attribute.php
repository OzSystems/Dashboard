<?php

use App\Support\Attributes;
use Illuminate\Database\Migrations\Migration;

/**
 * The OzPAX passenger decision console: why each passenger did or didn't board each flight, from OzPAX's records.
 * Named apart from OzServer's "view console", since attribute names are shared by every site. Sent to OzPAX only, as
 * attributes of the "OzPAX" group are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Attributes::add('view passenger console', 'OzPAX', "Open the OzPAX console: every passenger's boarding decisions, and the reasons for them", ['Lead Developer', 'Developer']);
    }

    public function down(): void
    {
        Attributes::remove('view passenger console');
    }
};
