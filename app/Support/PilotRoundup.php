<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The weekly pilot roundup the bot sends (discord:pilot-roundup): the flights OzPAX recorded in VATPAC
 * over the week - its busiest pilots, longest flights, routes, aircraft and airports, and a few
 * highlights - from OzPAX's /api/v1/roundup. Written as Discord markdown, to be pasted into a channel
 * as it is.
 *
 * Flights only: OzPAX's passenger figures are left out until its boarding work is sound.
 *
 * Pilots are named "Name - CID" as each member has chosen to show their name here, or by CID alone
 * (OzPAX keeps no names). Nobody is tagged.
 */
class PilotRoundup
{
    private const PLACES = ['1️⃣', '2️⃣', '3️⃣', '4️⃣', '5️⃣'];

    /** Domestic: both ends in VATPAC. Inbound and outbound: one end outside it. */
    private const TYPES = ['domestic' => 'Domestic', 'inbound' => 'Inbound', 'outbound' => 'Outbound'];

    /**
     * @param  array<string, mixed>  $data  OzPAX's answer
     * @param  array<int, string|null>  $names  OzSystems' name for each CID that has an account (null: CID only)
     */
    public static function message(array $data, array $names, CarbonInterface $from, CarbonInterface $to, int $top = 4): string
    {
        $network = (string) ($data['network'] ?? 'VATPAC');
        $lines = ['## ✈️ Pilot Weekly Roundup', '-# '.AtcRoundup::span($from, $to).' · '.$network];

        $total = $data['total'] ?? [];
        $flights = (int) ($total['flights'] ?? 0);
        $lines[] = '';

        if ($flights === 0) {
            $lines[] = "No flights recorded in {$network} this week.";

            return implode("\n", $lines);
        }

        // As the ATC roundup opens: the week in three lines
        $pilots = (int) ($total['pilots'] ?? 0);
        $lines[] = '**'.AtcRoundup::duration((int) ($total['minutes'] ?? 0)).'** in the air across **'.AtcRoundup::count($flights, 'flight').'**'
            .($pilots ? ' by **'.AtcRoundup::count($pilots, 'pilot').'**' : '');
        $average = 'Average flight **'.AtcRoundup::duration((int) ($total['average_minutes'] ?? 0)).'**';
        if (! empty($data['busiest_day'])) {
            $average .= ' · Busiest day **'.CarbonImmutable::parse($data['busiest_day']['date'], 'Australia/Sydney')->format('D j M').'** ('
                .AtcRoundup::count((int) $data['busiest_day']['flights'], 'flight').')';
        }
        $lines[] = $average;
        if (! empty($data['types'])) {
            $lines[] = implode(' · ', array_map(fn ($type, $label) => "{$label} **".AtcRoundup::duration((int) ($data['types'][$type]['minutes'] ?? 0)).'**',
                array_keys(self::TYPES), self::TYPES));
        }

        $section = function (string $title, array $rows, callable $line) use (&$lines, $top) {
            $rows = array_values(array_slice($rows, 0, $top));
            if ($rows === []) {
                return;
            }
            $lines[] = '';
            $lines[] = "### {$title}";
            foreach ($rows as $i => $row) {
                $lines[] = (self::PLACES[$i] ?? ($i + 1).'.').' '.$line($row);
            }
        };

        $section('🏆 Most flights', $data['most_flights'] ?? [], fn (array $p) => '**'.AtcRoundup::who($p, $names).'** — '
            .AtcRoundup::count((int) $p['flights'], 'flight').' · '.AtcRoundup::duration((int) $p['minutes']));
        $airport = fn (array $a) => '**'.AtcRoundup::plain((string) $a['icao']).'**'
            .(! empty($a['name']) && $a['name'] !== $a['icao'] ? ' '.AtcRoundup::plain((string) $a['name']) : '')
            .' — '.AtcRoundup::count((int) $a['movements'], 'movement')
            .(isset($a['departures'], $a['arrivals']) ? ' ('.self::n((int) $a['departures']).' dep · '.self::n((int) $a['arrivals']).' arr)' : '');
        $section('🏙️ Busiest major airports', $data['major_airports'] ?? [], $airport);
        $section('🏘️ Busiest regional airports', $data['regional_airports'] ?? [], $airport);
        $section('🔁 Busiest route pairs', $data['top_route_pairs'] ?? [], fn (array $r) => '**'.AtcRoundup::plain((string) $r['a']).' ↔ '
            .AtcRoundup::plain((string) $r['b']).'** — '.AtcRoundup::count((int) $r['flights'], 'flight')
            .(isset($r['pilots']) ? ' · '.AtcRoundup::count((int) $r['pilots'], 'pilot') : ''));
        $section('🛩️ Most flown aircraft', $data['top_aircraft'] ?? [], fn (array $a) => '**'.AtcRoundup::plain((string) $a['type']).'**'
            .(! empty($a['name']) ? ' '.AtcRoundup::plain((string) $a['name']) : '')
            .' — '.AtcRoundup::count((int) $a['flights'], 'flight')
            .(isset($a['minutes']) ? ' · '.AtcRoundup::duration((int) $a['minutes']) : ''));

        $longest = $data['longest_flights'][0] ?? null;
        $aloft = $data['longest_time'][0] ?? null;
        $airline = $data['top_airlines'][0] ?? null;
        $explorer = $data['most_airports'] ?? null;
        $highlights = array_filter([
            $longest ? '🛫 Longest flight: **'.self::n((int) $longest['distance_nm']).' nm** on '.AtcRoundup::plain((string) $longest['callsign'])
                .' '.self::route($longest).' by '.AtcRoundup::who($longest, $names) : null,
            $aloft ? '⏱️ Longest time aloft: **'.AtcRoundup::duration((int) $aloft['minutes']).'** on '.AtcRoundup::plain((string) $aloft['callsign'])
                .' '.self::route($aloft).' by '.AtcRoundup::who($aloft, $names) : null,
            $airline ? '🏢 Most flown airline: **'.AtcRoundup::plain((string) $airline['code']).'** — '.AtcRoundup::count((int) $airline['flights'], 'flight')
                .' by '.AtcRoundup::count((int) $airline['pilots'], 'pilot') : null,
            $explorer && (int) $explorer['airports'] > 2 ? '🧭 Most airports visited: **'.AtcRoundup::who($explorer, $names).'** — '
                .self::n((int) $explorer['airports']).' airports' : null,
            ! empty($total['aircraft_types']) && ! empty($total['airports']) ? '🌐 **'.self::n((int) ($total['distance_nm'] ?? 0)).' nm** flown in **'
                .AtcRoundup::count((int) $total['aircraft_types'], 'aircraft type').'** between **'.AtcRoundup::count((int) $total['airports'], 'airport').'**' : null,
        ]);
        $lines[] = '';
        $lines[] = '### ✨ Highlights';
        array_push($lines, ...$highlights);

        return implode("\n", $lines);
    }

    private static function n(int $n): string
    {
        return number_format($n);
    }

    private static function route(array $row): string
    {
        return AtcRoundup::plain((string) $row['dep']).' → '.AtcRoundup::plain((string) $row['arr']);
    }
}
