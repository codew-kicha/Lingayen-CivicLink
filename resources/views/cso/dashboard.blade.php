{{--
    The representative's home. Same building blocks as the admin dashboard: a row of summary tiles,
    then cards with a header row (title, optional link). The title bar and its actions stay pinned
    on desktop (layout `sticky`).
--}}
<x-layouts.app header="Dashboard" :subheader="$organization?->name" :sticky="(bool) $organization" :woven="true">
    @if (! $organization)
        <section class="card">
            <x-empty-state title="Set up your organization first" icon="user-circle">
                Before you can apply for accreditation, tell us about your organization: its name,
                sector, barangay, advocacy, and officers.
                <x-slot:action>
                    <a href="{{ route('cso.profile.edit') }}" class="btn-primary">Set up organization profile</a>
                </x-slot:action>
            </x-empty-state>
        </section>
    @else
        @php
            $daysLeft = $accreditation ? (int) now()->diffInDays($accreditation->expires_at, false) : null;
            // Lapsed with no renewal filed since (a renewal in progress shows as the latest application instead).
            $showLapsed = $lapsed && (! $latestApplication || $latestApplication->status === 'approved');
            $draftStep = $draft ? \App\Services\ApplicationSteps::current($draft) : null;
            $draftNumber = $draftStep ? \App\Services\ApplicationSteps::number($draftStep) : null;
            $totalSteps = count(\App\Services\ApplicationSteps::STEPS);
            $waiting = collect();
            if ($pendingActivities) {
                $waiting->push(['hourglass', $pendingActivities.' '.Str::plural('activity', $pendingActivities).' awaiting verification', false]);
            }
            foreach ($expiringDocuments as $document) {
                $waiting->push(['calendar-x', \App\Models\Document::label($document->document_type).' expires '.$document->expires_at->format('d M Y'), true]);
            }
            $tiles = [
                ! $accreditation && $draft
                    ? ['Accreditation', 'Application in progress', "Step {$draftNumber} of {$totalSteps} · continue", 'clipboard-text', route('cso.application'), false]
                    : ($accreditation
                    ? ['Accreditation', 'Active', "Until {$accreditation->expires_at->format('d M Y')} · {$daysLeft} days left".($openRenewal ? ' · renewal filed' : ''), 'seal-check', null, $daysLeft <= 60 && ! $openRenewal]
                    : ($showLapsed
                        ? ['Accreditation', 'Expired', "Ended {$lapsed->expires_at->format('d M Y')} · file a renewal", 'calendar-x', route('cso.application'), true]
                        : ($latestApplication
                        ? ['Accreditation', $latestApplication->status === 'rejected' ? 'Not approved' : (\App\Models\ApplicationModel::PHASES[$latestApplication->phase()] ?? 'Application'), $latestApplication->phaseNote(), 'clipboard-text', route('cso.applications.show', $latestApplication), $latestApplication->status === 'requirements_pending']
                        : ['Accreditation', 'Not accredited', 'Apply when you are ready', 'seal-check', route('cso.application'), false]))),
                ['Performance score', $score ? number_format($score->total_score * 100, 0).'%' : 'Not yet', 'Informational only', 'chart-line-up', null, false],
                ['Verified activities', $verifiedActivities, $verifiedAsPartner ? "All time · {$verifiedAsPartner} as a partner" : 'All time, including as a partner', 'check-circle', route('cso.activities.index', ['status' => 'verified']), false],
                ['Awaiting verification', $pendingActivities, 'Logged, not yet checked by the office', 'hourglass', route('cso.activities.index', ['status' => 'pending']), false],
            ];
        @endphp

        {{-- The application's next step (upload requirements, continue, renew, apply) is offered once,
             in the card that explains it below, not again up here. --}}
        <x-slot:actions>
            @if ($accreditation)
                <a href="{{ route('cso.activities.index', ['log' => 1]) }}" class="btn-primary">
                    <x-phosphor-plus class="h-4 w-4" aria-hidden="true" />Log an activity
                </a>
            @endif
        </x-slot:actions>

        @if ($draft)
            {{-- Where the application stands, with a way straight back in. --}}
            <section class="card mb-6 flex flex-wrap items-center gap-4 border-primary/40 p-6" aria-labelledby="draft-title">
                <x-phosphor-clipboard-text class="h-8 w-8 shrink-0 text-primary" aria-hidden="true" />
                <div class="min-w-0 flex-1 basis-64">
                    <h2 id="draft-title" class="card-title">Your {{ $draft->type === 'renewal' ? 'renewal' : 'application' }} is in progress</h2>
                    @php $donePercent = (int) round(($draftNumber - 1) / $totalSteps * 100); @endphp
                    <p class="mt-1 text-sm text-ink">
                        Step {{ $draftNumber }} of {{ $totalSteps }} · <span class="tabular-nums">{{ $donePercent }}%</span> done
                        <span class="ml-1 inline-flex items-center gap-1 text-success"><x-phosphor-check-circle class="h-4 w-4" aria-hidden="true" />Saved</span>
                    </p>
                    <div class="mt-2 h-1.5 max-w-md overflow-hidden rounded-full bg-canvas" role="progressbar" aria-label="Application progress"
                         aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $donePercent }}">
                        <div class="h-full rounded-full bg-primary" style="width: {{ $donePercent }}%"></div>
                    </div>
                    <p class="mt-2 text-sm text-muted">Next: {{ \App\Services\ApplicationSteps::STEPS[$draftStep] }}.</p>
                </div>
                <a href="{{ route('cso.application') }}" class="btn-primary">Continue: {{ Str::lower(\App\Services\ApplicationSteps::STEPS[$draftStep]) }} <x-phosphor-arrow-right class="h-4 w-4" aria-hidden="true" /></a>
            </section>
        @endif

        @if ($awaitingRequirements)
            {{-- The form was approved: the requirements are what the office now waits for. --}}
            <section class="card mb-6 flex flex-wrap items-center gap-4 border-warning/40 bg-warning-subtle p-6" aria-labelledby="requirements-title">
                <x-phosphor-upload-simple class="h-8 w-8 shrink-0 text-warning" aria-hidden="true" />
                <div class="min-w-0 flex-1 basis-64">
                    <h2 id="requirements-title" class="card-title">
                        {{ $awaitingRequirements->requirements_note ? 'Your requirements were returned for correction' : 'Your application form was approved' }}
                    </h2>
                    <p class="mt-1 text-sm text-ink">
                        {{ $awaitingRequirements->requirements_note ?: ($awaitingRequirements->fee_waived ? 'Upload the other requirements; there is no fee for your application.' : 'Upload the official receipt and the other requirements.').' Once they are validated, your application goes to the committee hearing.' }}
                    </p>
                </div>
                <a href="{{ route('cso.application.requirements.show') }}" class="btn-primary">Upload requirements <x-phosphor-arrow-right class="h-4 w-4" aria-hidden="true" /></a>
            </section>
        @endif

        <section aria-label="Summary" class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            @foreach ($tiles as [$label, $value, $note, $icon, $url, $alert])
                <{{ $url ? 'a' : 'div' }} @if ($url) href="{{ $url }}" @endif
                    @class([
                        'card group flex items-start gap-3 p-3 sm:gap-4 sm:p-4',
                        'border-warning/40 bg-warning-subtle' => $alert,
                        'transition duration-base ease-out-strong hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-overlay focus-visible:outline-focus' => $url,
                    ])>
                    <x-dynamic-component :component="'phosphor-'.$icon" @class(['h-5 w-5 shrink-0 sm:h-6 sm:w-6', 'text-warning' => $alert, 'text-muted' => ! $alert]) aria-hidden="true" />
                    <div class="min-w-0 flex-1">
                        <p class="flex items-center gap-1 text-sm text-muted">
                            {{ $label }}
                            @if ($url)<x-phosphor-arrow-right class="ml-auto h-4 w-4 text-primary transition-transform duration-fast ease-out-strong group-hover:translate-x-0.5" aria-hidden="true" />@endif
                        </p>
                        <p @class(['text-card-title font-semibold tabular-nums', 'text-warning' => $alert, 'text-ink' => ! $alert])>{{ $value }}</p>
                        <p class="mt-1 text-xs text-muted">{{ $note }}</p>
                    </div>
                </{{ $url ? 'a' : 'div' }}>
            @endforeach
        </section>

        <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <div class="space-y-6">
                <section class="card" aria-labelledby="status-title">
                    <div class="border-b border-line px-6 py-4">
                        <h2 id="status-title" class="card-title">Accreditation status</h2>
                    </div>
                    <div class="p-6">
                        @if ($accreditation)
                            <div class="flex flex-wrap items-center gap-3">
                                <x-status-badge status="active" />
                                <p class="text-sm text-muted">
                                    Valid until
                                    <span class="tabular-nums text-ink">{{ $accreditation->expires_at->format('d F Y') }}</span>
                                    ({{ $daysLeft }} days remaining)
                                </p>
                            </div>
                            <p class="mt-3 text-sm text-muted">
                                Reference code
                                <span class="font-mono text-ink">{{ $accreditation->verification_code }}</span>
                            </p>
                            @if ($openRenewal)
                                <div class="mt-6 border-t border-line pt-4">
                                    <div class="flex flex-wrap items-center gap-3">
                                        <p class="text-sm font-semibold text-ink">Renewal in progress</p>
                                        <a href="{{ route('cso.applications.show', $openRenewal) }}" class="ml-auto text-sm font-semibold text-primary hover:underline">View renewal</a>
                                    </div>
                                    <p class="mt-1 text-xs text-muted">Your current accreditation stays active while the renewal is processed.</p>
                                    <x-phase-stepper :application="$openRenewal" class="mt-3" />
                                </div>
                            @endif
                        @elseif ($showLapsed)
                            <div class="flex flex-wrap items-center gap-3">
                                <x-status-badge status="expired" />
                                <p class="text-sm text-muted">
                                    Ended on <span class="tabular-nums text-ink">{{ $lapsed->expires_at->format('d F Y') }}</span>
                                </p>
                            </div>
                            <p class="mt-3 max-w-[60ch] text-sm text-muted">
                                File a renewal to return to the public directory and log activities again.
                                Your profile, officers and activity history carry over.
                            </p>
                            <x-fee-period-note class="mt-3" />
                            <a href="{{ route('cso.application') }}" class="btn-primary mt-4">File a renewal</a>
                        @elseif ($latestApplication)
                            <div class="flex flex-wrap items-center gap-3">
                                <x-status-badge :status="$latestApplication->status" />
                                <span class="text-sm text-muted">{{ $latestApplication->phaseNote() }}</span>
                                <a href="{{ route('cso.applications.show', $latestApplication) }}"
                                   class="ml-auto text-sm font-semibold text-primary hover:underline">View application</a>
                            </div>
                            @if ($latestApplication->status === 'rejected' && $latestApplication->rejection_reason)
                                <p class="mt-3 rounded-sm border border-danger/40 bg-danger-subtle px-3 py-2 text-sm text-danger">
                                    <span class="font-semibold">Office's remarks:</span> {{ $latestApplication->rejection_reason }}
                                </p>
                            @endif
                            @if ($latestApplication->status !== 'rejected')
                                <p class="mt-6 text-sm font-semibold text-ink">Where it stands</p>
                                <x-phase-stepper :application="$latestApplication" class="mt-2" />
                            @endif
                        @else
                            <p class="text-sm text-muted">Your organization is not yet accredited and has no application on file.</p>
                            <a href="{{ route('cso.application') }}" class="btn-primary mt-4">Apply for accreditation</a>
                        @endif
                    </div>
                </section>

                <section class="card" aria-labelledby="recent-title">
                    <div class="flex items-center gap-3 border-b border-line px-6 py-4">
                        <h2 id="recent-title" class="card-title">Recent activities</h2>
                        @if ($pendingActivities)
                            <a href="{{ route('cso.activities.index', ['status' => 'pending']) }}" class="ml-auto whitespace-nowrap text-sm font-semibold text-warning hover:underline">
                                {{ $pendingActivities }} awaiting verification
                            </a>
                        @endif
                        <a href="{{ route('cso.activities.index') }}" @class(['whitespace-nowrap text-sm font-semibold text-primary hover:underline', 'ml-auto' => ! $pendingActivities])>View all</a>
                    </div>
                    @if ($recentActivities->isEmpty())
                        <x-empty-state title="No activities logged yet." icon="check-square">
                            Log your projects and events so the office can verify them.
                        </x-empty-state>
                    @else
                        <div class="table-wrap">
                            <table class="table-stack w-full">
                                <caption class="sr-only">Your most recent activities</caption>
                                <thead>
                                    <tr>
                                        <th scope="col" class="table-head pl-6">Activity</th>
                                        <th scope="col" class="table-head">Status</th>
                                        <th scope="col" class="table-head w-32 pr-6">Held</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($recentActivities as $activity)
                                        <tr>
                                            <td class="table-cell pl-6">
                                                <a href="{{ route('cso.activities.index', ['status' => $activity->status]) }}#activity-{{ $activity->id }}" class="entity-link">{{ $activity->title }}</a>
                                                @if ($activity->status === 'rejected' && $activity->rejection_reason)
                                                    <span class="mt-1 block text-xs text-danger"><span class="font-semibold">Office's remarks:</span> {{ $activity->rejection_reason }}</span>
                                                @endif
                                            </td>
                                            <td class="table-cell"><x-status-badge :status="$activity->status" /></td>
                                            <td class="table-date pr-6" data-label="Held">{{ $activity->activity_date->format('d M Y') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>

            <div class="space-y-6">
                <section class="card" aria-labelledby="waiting-title">
                    <div class="border-b border-line px-6 py-4">
                        <h2 id="waiting-title" class="card-title">What the office is waiting on</h2>
                    </div>
                    @if ($waiting->isEmpty())
                        <p class="flex items-center gap-2 p-6 text-sm text-muted">
                            <x-phosphor-check-circle class="h-5 w-5 shrink-0 text-success" aria-hidden="true" />
                            Nothing outstanding. Your records are up to date.
                        </p>
                    @else
                        <ul class="divide-y divide-line px-6">
                            @foreach ($waiting as [$icon, $text, $warn])
                                <li class="flex items-start gap-3 py-3 text-sm text-ink">
                                    <x-dynamic-component :component="'phosphor-'.$icon" @class(['mt-px h-5 w-5 shrink-0', 'text-warning' => $warn, 'text-muted' => ! $warn]) aria-hidden="true" />
                                    {{ $text }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section class="card" aria-labelledby="score-title">
                    <div class="flex items-baseline gap-3 border-b border-line px-6 py-4">
                        <h2 id="score-title" class="card-title">Performance score</h2>
                        @if ($score)
                            <span class="ml-auto text-card-title font-semibold tabular-nums text-ink">{{ number_format($score->total_score * 100, 0) }}%</span>
                        @endif
                    </div>
                    <div class="p-6">
                        @if ($score)
                            <dl class="space-y-4 text-sm">
                                @foreach ([
                                    'Activity frequency' => [$score->activity_frequency, 'Verified activities against a target of 12 a year.'],
                                    'Community reach' => [$score->community_reach, 'People reached by verified activities against 1,000 a year.'],
                                    'Compliance timeliness' => [$score->compliance_timeliness, 'How early the last renewal was filed; 50% until you have renewed once.'],
                                    'Document currency' => [$score->document_currency, 'Required documents on file and not expired.'],
                                ] as $label => [$value, $explain])
                                    <div>
                                        <div class="flex gap-3">
                                            <dt class="text-ink">{{ $label }} <span class="text-xs text-muted">· 25%</span></dt>
                                            <dd class="ml-auto tabular-nums text-ink">{{ number_format($value * 100, 0) }}%</dd>
                                        </div>
                                        <p class="text-xs text-muted">{{ $explain }}</p>
                                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-canvas" aria-hidden="true">
                                            <div class="h-full rounded-full bg-primary" style="width: {{ round($value * 100) }}%"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </dl>
                        @else
                            <p class="text-sm text-muted">
                                No score computed yet. Your score appears once the office verifies your first logged activity.
                            </p>
                        @endif
                        <p class="mt-6 border-t border-line pt-3 text-xs text-muted">
                            @if ($score)
                                Period {{ $score->period_start->format('d M Y') }} to {{ $score->period_end->format('d M Y') }}, updated {{ $score->computed_at->diffForHumans() }}.
                                Only activities the office verified count, including those where you were tagged as a partner.
                            @endif
                            This score is informational only. It does not affect accreditation or renewal decisions.
                        </p>
                    </div>
                </section>

                @if ($notifications->isNotEmpty())
                    <section class="card" aria-labelledby="updates-title">
                        <div class="flex items-center gap-3 border-b border-line px-6 py-4">
                            <h2 id="updates-title" class="card-title">Recent updates</h2>
                            <a href="{{ route('cso.notifications.index') }}" class="ml-auto whitespace-nowrap text-sm font-semibold text-primary hover:underline">All notifications</a>
                        </div>
                        <ul class="divide-y divide-line px-6">
                            @foreach ($notifications as $notification)
                                <li class="py-3">
                                    <p class="flex items-center gap-2 text-sm font-semibold text-ink">
                                        {{ $notification->data['headline'] ?? 'Update' }}
                                        @unless ($notification->read_at)<span class="badge-info">New</span>@endunless
                                        <span class="ml-auto text-xs font-normal text-muted">{{ $notification->created_at->diffForHumans() }}</span>
                                    </p>
                                    <p class="mt-1 text-sm text-muted">{{ $notification->data['body'] ?? '' }}</p>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </div>
    @endif
</x-layouts.app>
