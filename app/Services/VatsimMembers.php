<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * VATSIM's member API. Used without a key, so it has no names or emails: those still come from VATSIM Connect at sign in.
 */
class VatsimMembers
{
    private const URL = 'https://api.vatsim.net/v2/members/';

    /**
     * @return array<string, mixed>|null as VATSIM sends it, or null if it has no such member
     *
     * @throws RuntimeException if VATSIM could not be asked; the code is the HTTP status, or 0 if there was no answer
     */
    public function find(int $cid): ?array
    {
        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(15)->get(self::URL.$cid);
        } catch (Throwable $e) {
            throw new RuntimeException("No answer from VATSIM: {$e->getMessage()}", previous: $e);
        }

        if ($response->notFound()) {
            return null;
        }

        if ($response->failed()) {
            throw new RuntimeException("VATSIM answered HTTP {$response->status()}", $response->status());
        }

        $member = $response->json();

        if (! is_array($member) || ($member['id'] ?? null) != $cid || ! isset($member['rating'])) {
            throw new RuntimeException("VATSIM's answer was not member {$cid}");
        }

        return $member;
    }

    /**
     * Saves what find() gave. Straight to the table, so updated_at still means the member changed something. When VATSIM
     * has no such member, what we had is kept.
     *
     * @param  array<string, mixed>|null  $member
     */
    public function save(int $cid, ?array $member): void
    {
        User::whereKey($cid)->toBase()->update(
            ($member === null ? [] : $this->columns($member)) + ['vatsim_checked_at' => now()->toDateTimeString()]
        );
    }

    /**
     * @param  array<string, mixed>  $member  from find()
     * @return array<string, mixed> the users columns it fills
     */
    private function columns(array $member): array
    {
        $date = fn (string $key) => empty($member[$key]) ? null : Carbon::parse($member[$key])->utc()->toDateTimeString();

        $code = fn (string $key) => trim((string) ($member[$key] ?? '')) ?: null; // VATSIM sends a space for some with none

        return [
            'vatsim_rating' => $member['rating'],
            'vatsim_pilot_rating' => $member['pilotrating'] ?? null,
            'vatsim_military_rating' => $member['militaryrating'] ?? null,
            'vatsim_region' => $code('region_id'),
            'vatsim_division' => $code('division_id'),
            'vatsim_subdivision' => $code('subdivision_id'),
            'vatsim_registered_at' => $date('reg_date'),
            'vatsim_rating_changed_at' => $date('lastratingchange'),
        ];
    }
}
