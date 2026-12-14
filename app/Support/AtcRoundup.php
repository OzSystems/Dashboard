<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The weekly ATC roundup the bot sends (discord:atc-roundup): a division's coverage over the week, its
 * top controllers, sessions and positions, and a few highlights, from the OzServer API's
 * /stats/{code}/roundup. Written as Discord markdown, to be pasted into a channel as it is.
 *
 * Controllers are named "Name - CID", as each member has chosen to show their name here; anyone without
 * an account is named as VATSIM gave it, or by CID alone. Nobody is tagged.
 */
class AtcRoundup
{
    private const PLACES = ['1️⃣', '2️⃣', '3️⃣', '4️⃣', '5️⃣'];

    private const TYPES = ['ADC' => 'Aerodrome', 'TCU' => 'Approach', 'ENR' => 'Enroute'];

    /**
     * @param  array<string, mixed>  $data  the API's answer
     * @param  array<int, string|null>  $names  OzSystems' name for each CID that has an account (null: CID only)
     */
    public static function message(array $data, array $names, CarbonInterface $from, CarbonInterface $to, int $top = 3): string
    {
        $division = (string) ($data['division']['name'] ?? 'VATPAC');
        $total = $data['total'] ?? [];
        $sessions = (int) ($total['sessions'] ?? 0);

        $lines = ['## 📡 ATC Weekly Roundup', '-# '.self::span($from, $to).' · '.$division, ''];

        if ($sessions === 0) {
            $lines[] = "No ATC coverage in {$division} this week.";

            return implode("\n", $lines);
        }

        $controllers = (int) ($total['controllers'] ?? 0);
        $lines[] = '**'.self::duration((int) $total['minutes']).'** of ATC across **'.self::count($sessions, 'session').'**'
            .($controllers ? ' by **'.self::count($controllers, 'controller').'**' : '');
        $average = 'Average session **'.self::duration((int) $total['average_minutes']).'**';
        if (! empty($data['busiest_day'])) {
            $day = CarbonImmutable::parse($data['busiest_day']['date'], 'Australia/Sydney');
            $average .= ' · Busiest day **'.$day->format('D j M').'** ('.self::duration((int) $data['busiest_day']['minutes']).')';
        }
        $lines[] = $average;
        if (! empty($data['types'])) {
            $lines[] = implode(' · ', array_map(fn ($type, $label) => "{$label} **".self::duration((int) ($data['types'][$type] ?? 0)).'**',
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

        $section('🏆 Top controllers', $data['top_controllers'] ?? [], fn (array $c) => '**'.self::who($c, $names).'** — '
            .self::duration((int) $c['minutes']).' · '.self::count((int) $c['sessions'], 'session'));
        $section('⏱️ Longest sessions', $data['top_sessions'] ?? [], fn (array $s) => '**'.self::who($s, $names).'** — '
            .self::duration((int) $s['minutes']).' on '.self::plain((string) $s['callsign'])
            .(! empty($s['record']) ? ' 👑 **new record**' : ''));
        $section('📍 Busiest positions', $data['top_positions'] ?? [], fn (array $p) => '**'.self::plain((string) $p['callsign']).'** — '
            .self::duration((int) $p['minutes']).' · '.self::count((int) $p['sessions'], 'session'));

        $highlights = array_filter([
            ! empty($data['most_tags']) ? '🏷️ Most tags in one session: **'.$data['most_tags']['count'].'** by '
                .self::who($data['most_tags'], $names).' on '.self::plain((string) $data['most_tags']['callsign']) : null,
            ! empty($data['peak_tags']) ? '📈 Most tags at once: **'.$data['peak_tags']['count'].'** by '
                .self::who($data['peak_tags'], $names).' on '.self::plain((string) $data['peak_tags']['callsign']) : null,
            ! empty($data['tags_controlled']) ? '✈️ **'.number_format((int) $data['tags_controlled']).'** tags controlled and **'
                .number_format((int) ($data['handoffs'] ?? 0)).'** handoffs' : null,
            ! empty($data['plugin_minutes']) && (int) $total['minutes'] > 0 ? '🧩 OzServer plugin used for **'
                .round(100 * (int) $data['plugin_minutes'] / (int) $total['minutes']).'%** of hours' : null,
        ]);
        if ($highlights !== []) {
            $lines[] = '';
            $lines[] = '### ✨ Highlights';
            array_push($lines, ...$highlights);
        }

        return implode("\n", $lines);
    }

    /** "42h 58m"; "1h 05m"; "35m". Hours, never days, so the rows compare at a glance. */
    public static function duration(int $minutes): string
    {
        $minutes = max(0, $minutes);

        return $minutes < 60
            ? $minutes.'m'
            : number_format(intdiv($minutes, 60)).'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
    }

    private static function count(int $n, string $word): string
    {
        return number_format($n).' '.$word.($n === 1 ? '' : 's');
    }

    /** "Joshua M - 1342084", or the CID alone. */
    private static function who(array $row, array $names): string
    {
        $cid = (int) $row['cid'];
        $name = trim((string) (array_key_exists($cid, $names) ? $names[$cid] : ($row['name'] ?? null)));

        return $name === '' || $name === (string) $cid ? (string) $cid : self::plain($name).' - '.$cid;
    }

    /** Text from VATSIM or a member, kept from turning into markdown or a mention. */
    private static function plain(string $text): string
    {
        return str_replace('@', '@'."\u{200B}", preg_replace('/([\\\\*_~`|>#\[\]()])/', '\\\\$1', $text));
    }

    /** "Sun 7 – Sun 14 December 2026", in Sydney's time, as the week is. */
    private static function span(CarbonInterface $from, CarbonInterface $to): string
    {
        $from = $from->copy()->setTimezone('Australia/Sydney');
        $to = $to->copy()->setTimezone('Australia/Sydney');

        return match (true) {
            $from->year !== $to->year => $from->format('D j F Y').' – '.$to->format('D j F Y'),
            $from->month !== $to->month => $from->format('D j F').' – '.$to->format('D j F Y'),
            default => $from->format('D j').' – '.$to->format('D j F Y'),
        };
    }
}
