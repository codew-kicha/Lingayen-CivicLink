<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;

/**
 * The figures the public pages show about the record, counted one way so the home page and the
 * directory always agree:
 *
 * - organizations: publicly listed and actively accredited (the directory's own rule);
 * - activities: verified activities those organizations logged themselves (everything except the
 *   LGU-event attendance the Desk Office records), each counted once however many partners were tagged;
 * - LGU events: distinct LGU events those organizations attended, recorded by the Desk Office (one
 *   event attended by ten organizations is one event, not ten activities);
 * - participation: participants reported on those activities, added up per activity, so a resident
 *   who joined two activities is counted twice (not a count of unique residents);
 * - barangays: barangays where those organizations are based (not where activities took place).
 */
class PublicRecord
{
    /** Organizations the public directory lists: visible and actively accredited. */
    public static function listed(): Builder
    {
        return Organization::query()
            ->where('public_visibility', true)
            ->whereHas('accreditations', fn ($q) => $q->where('status', 'active'));
    }

    /** @return array{organizations: int, activities: int, lgu_events: int, participation: int, barangays: int} */
    public static function figures(): array
    {
        $listed = self::listed()->select('id');
        $selfRun = Activity::where('status', 'verified')
            ->whereNull('lgu_event_id')
            ->whereIn('organization_id', $listed);

        return [
            'organizations' => self::listed()->count(),
            'activities' => (clone $selfRun)->count(),
            'lgu_events' => Activity::where('status', 'verified')
                ->whereNotNull('lgu_event_id')
                ->whereIn('organization_id', self::listed()->select('id'))
                ->distinct()
                ->count('lgu_event_id'),
            'participation' => (int) (clone $selfRun)->sum('participants_estimate'),
            'barangays' => self::listed()->distinct()->count('barangay'),
        ];
    }

    /** Listed organizations per sector, largest first; the counts add up to `organizations`. */
    public static function sectors(): array
    {
        return self::listed()
            ->selectRaw('sector as name, count(*) as count')
            ->groupBy('sector')
            ->orderByDesc('count')
            ->orderBy('sector')
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'count' => (int) $row->count])
            ->all();
    }
}
