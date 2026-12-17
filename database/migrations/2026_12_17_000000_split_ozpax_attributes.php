<?php

use App\Support\Attributes;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

/**
 * OzPAX's access, one attribute per thing it opens, in place of "view passenger console" and OzPAX checking the
 * Developer and Lead Developer roles itself. Sent to OzPAX only, as attributes of the "OzPAX" group are. Lead
 * Developer has them all, as ever.
 *
 * Nobody loses access: every role with "view passenger console" gets both console views it used to open, and
 * Developer keeps the live map's passenger tools and the reports it had through its role. Admin stays with Lead
 * Developer, as before.
 */
return new class extends Migration
{
    private const EXPLORE = 'OzPAX Live Map: Explore Passengers';

    private const DECISIONS = 'OzPAX Console: View Passenger Decisions';

    private const REPORTS = 'OzPAX Console: View Reports';

    private const ADMIN = 'OzPAX Console: Admin';

    public function up(): void
    {
        $consoleRoles = $this->rolesWith('view passenger console');

        Attributes::add(self::EXPLORE, 'OzPAX', 'On the OzPAX live map: open a random passenger from an airport, and visualise every option a waiting passenger has', ['Developer']);
        Attributes::add(self::DECISIONS, 'OzPAX', "Open the OzPAX console's passenger decisions: the boarding-lock list, each passenger's page and each boarding decision, and the console link on the live map's passenger panel", $consoleRoles);
        Attributes::add(self::REPORTS, 'OzPAX', "Open the OzPAX console's reports: itinerary viability, page visits, airport changes, aircraft types and international airports (view only)", [...$consoleRoles, 'Developer']);
        Attributes::add(self::ADMIN, 'OzPAX', 'Use the OzPAX console buttons that change data for everyone: generate, clear and purge itineraries, reclassify VATPAC airports, recalculate airport changes and add international airports');

        Attributes::remove('view passenger console');
    }

    public function down(): void
    {
        Attributes::add('view passenger console', 'OzPAX', "Open the OzPAX console: every passenger's boarding decisions, and the reasons for them", $this->rolesWith(self::DECISIONS));

        foreach ([self::EXPLORE, self::DECISIONS, self::REPORTS, self::ADMIN] as $attribute) {
            Attributes::remove($attribute);
        }
    }

    /** @return array<int, string> names of the roles that have this attribute */
    private function rolesWith(string $attribute): array
    {
        return Permission::where('name', $attribute)->first()?->roles->pluck('name')->all() ?? [];
    }
};
