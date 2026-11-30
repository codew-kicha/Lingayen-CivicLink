<?php

namespace App\Http\Controllers\Cso;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreActivityRequest;
use App\Models\Activity;
use App\Models\ActivityPhoto;
use App\Models\AuditLog;
use App\Models\LguEvent;
use App\Models\Organization;
use App\Support\ListPagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Activity::class);

        $organization = auth()->user()->organization;

        return view('cso.activities.index', [
            'organization' => $organization,
            'activities' => $organization ? ListPagination::paginate($organization->activities()
                ->with(['verifiedBy', 'partnerOrganizations:id,name'])
                ->when(in_array($request->input('status'), ['pending', 'verified', 'rejected'], true), fn ($q) => $q->where('status', $request->input('status')))
                ->latest('activity_date'),
                $request) : collect(),
            'partnerOptions' => $organization ? Organization::partnerOptions($organization) : [],
            // Activities other organizations logged that credit this one as a partner.
            'taggedIn' => $organization
                ?->partneredActivities()
                ->with('organization:id,name')
                ->latest('activity_date')
                ->limit(10)
                ->get() ?? collect(),
            'taggedInTotal' => $organization?->partneredActivities()->count() ?? 0,
            'canLog' => (bool) $organization?->isAccredited(),
            'upcomingEvents' => $this->upcomingEvents($request),
        ]);
    }

    /** LGU events still to come whose announcement reached this representative. */
    private function upcomingEvents(Request $request)
    {
        $organization = $request->user()->organization;
        if (! $organization) {
            return collect();
        }
        $accredited = $organization->isAccredited();

        return LguEvent::with('announcement')->whereNotNull('notice_id')->whereDate('held_on', '>=', today())
            ->orderBy('held_on')->get()
            ->filter(fn (LguEvent $event) => $event->announcement?->reaches($organization, $accredited))
            ->take(10)->values();
    }

    /**
     * Live on-site check-in (free emerging-tech verification): during the activity, the phone sends its
     * location and a photo taken with its camera; the time is the server's own. It starts the activity
     * as pending; the representative adds the sign-in sheet and the details afterwards with Edit.
     */
    public function checkIn(Request $request): RedirectResponse
    {
        $this->authorize('create', Activity::class);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'venue' => ['nullable', 'string', 'max:150'],
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            // Within the Philippines; both or neither.
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:4,22'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:116,127'],
            'accuracy' => ['nullable', 'integer', 'between:0,65000'],
        ], [
            'photo.required' => 'Take a photo of the activity with the camera.',
            'lat.between' => 'That location is outside the Philippines.',
            'lng.between' => 'That location is outside the Philippines.',
        ]);

        $organization = $request->user()->organization;
        $activity = $organization->activities()->create([
            'title' => $data['title'],
            'venue' => $data['venue'] ?? null,
            'description' => 'Checked in on site; details to follow.',
            'activity_date' => today()->toDateString(),
            'activity_source' => 'independent',
            'status' => 'pending',
            'logged_by' => $request->user()->id,
            'checked_in_at' => now(),
            'check_in_lat' => $data['lat'] ?? null,
            'check_in_lng' => $data['lng'] ?? null,
            'check_in_accuracy' => isset($data['accuracy']) ? (int) $data['accuracy'] : null,
        ]);
        ActivityPhoto::store($activity, $request->file('photo'), live: true);
        $activity->checkSheet();
        AuditLog::record('activity.checked_in', $organization, ['activity_id' => $activity->id, 'located' => isset($data['lat'])]);

        return redirect()->route('cso.activities.index')
            ->with('status', "Checked in at “{$activity->title}”. After the activity, open it below and add the sign-in sheet and details.");
    }

    public function store(StoreActivityRequest $request): RedirectResponse
    {
        $request->organization()->logActivity($request->validated(), $request->user());

        return redirect()
            ->route('cso.activities.index')
            ->with('status', 'Activity logged. It will count toward your score once the Desk Office verifies it.');
    }

    // Editable (and withdrawable) only while pending: once PESO has decided, the record stands.
    public function edit(Activity $activity): View
    {
        $this->authorize('update', $activity);

        return view('cso.activities.edit', [
            'activity' => $activity->load('partnerOrganizations:id'),
            'partnerOptions' => Organization::partnerOptions($activity->organization),
        ]);
    }

    public function update(StoreActivityRequest $request, Activity $activity): RedirectResponse
    {
        $activity->revise($request->validated());

        return redirect()->route('cso.activities.index')->with('status', "“{$activity->title}” was updated.");
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        $this->authorize('withdraw', $activity);

        $activity->withdraw();

        return redirect()->route('cso.activities.index')->with('status', "“{$activity->title}” was withdrawn.");
    }
}
