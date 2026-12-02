@php
    $process = config('office.process');
    $office = config('office.office');
    $featured = collect($featured);
    $news = collect($news);
    $recent = collect($recent);
    $sectorMax = max(collect($sectors)->max('count') ?: 0, 1);
    // Each figure says exactly what it counts (App\Services\PublicRecord).
    $record = [
        [$figures['organizations'], Str::plural('accredited organization', $figures['organizations']), 'Listed in the public directory with an active accreditation.'],
        [$figures['activities'], 'verified '.Str::plural('activity', $figures['activities']), 'Logged by the organizations and checked by the CSO Desk Office against sign-in sheets and photos.'],
        [$figures['lgu_events'], Str::plural('LGU event', $figures['lgu_events']).' attended', 'Recorded by the CSO Desk Office. One event counts once, however many organizations attended.'],
        [$figures['participation'], 'reported participants', 'As reported on each verified activity and added up, so a resident at two activities counts twice.'],
        [$figures['barangays'], 'of 32 barangays', 'Where accredited organizations are based.'],
    ];
@endphp

<x-layouts.public>
    {{-- Hero: the municipality's own loop (public/videos/lingayen_hero.mp4), shown whole like pcnc.com.ph's
         hero. The smaller Lingayen seal and its flip are part of the video itself (pre-final defense
         panel), so nothing is laid over it. It plays on its own, muted and inline, looping with no
         controls (client's choice); heroVideo starts it so that visitors whose device asks for reduced
         motion or data saving get the poster (the video's first frame) and the video never downloads.
         ?v= is the file's date, so a replaced video is never served from an old cache. --}}
    @php $heroVersion = fn (string $file) => asset("videos/$file").'?v='.@filemtime(public_path("videos/$file")); @endphp
    <section x-data="heroVideo" aria-label="Lingayen's civil society organizations" class="relative bg-paper">
        <video x-ref="video" muted loop playsinline preload="none" aria-hidden="true" disablepictureinpicture
               poster="{{ $heroVersion('lingayen_hero-poster.jpg') }}"
               class="block aspect-video max-h-[78vh] w-full object-cover">
            <source src="{{ $heroVersion('lingayen_hero.mp4') }}" type="video/mp4">
            <img src="{{ $heroVersion('lingayen_hero-poster.jpg') }}" alt="" class="block aspect-video w-full object-cover">
        </video>
    </section>

    {{-- Headline and search, in a maroon band directly under the video. --}}
    <section class="bg-brand-800 text-paper">
        <div class="mx-auto grid max-w-7xl items-center gap-8 px-4 py-12 sm:px-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] lg:gap-12 lg:px-8 lg:py-12">
            <div>
                <h1 class="font-serif text-[clamp(1.9rem,3.6vw,2.9rem)] font-bold leading-[1.15]">
                    The public record of Lingayen's civil society organizations
                </h1>
                <p class="mt-4 max-w-[52ch] text-lg leading-relaxed text-brand-100">
                    Check which organizations are accredited, see their verified community work, and apply for accreditation.
                </p>
            </div>
            <div>
                <form action="{{ route('directory') }}" method="GET" class="flex flex-wrap gap-2">
                    <label for="hero-search" class="sr-only">Search the CSO directory by organization name</label>
                    <input type="search" id="hero-search" name="q" placeholder="Search an organization by name"
                           class="min-w-0 basis-full rounded-md border-0 bg-paper px-4 py-3 text-base text-ink placeholder:text-placeholder sm:basis-0 sm:flex-1
                                  focus-visible:outline-accent-400">
                    <button type="submit" class="btn-accent w-full py-3 sm:w-auto">
                        <x-phosphor-magnifying-glass class="h-4 w-4" aria-hidden="true" />
                        Search the directory
                    </button>
                </form>
                <p class="mt-4 text-sm text-brand-100">
                    Representing a CSO?
                    <a href="{{ route('accreditation') }}" class="font-semibold text-paper underline underline-offset-4 hover:text-accent-200">See how to apply</a>
                </p>
            </div>
        </div>
    </section>

    {{-- What the site is for, in plain words, with the three things people come to do. --}}
    <section aria-labelledby="about-title" class="mx-auto max-w-7xl px-4 py-section sm:px-6 lg:px-8">
        <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
            <div class="reveal-section lg:col-span-5">
                <p class="eyebrow">About this site</p>
                <h2 id="about-title" class="section-title mt-3">One place for CSO accreditation in Lingayen</h2>
                <p class="mt-4 max-w-[56ch] text-[1.0625rem] leading-relaxed text-muted">
                    Lingayen CivicLink is run by the CSO Desk Office of the Public Employment Service Office. Organizations
                    apply and renew here, the office reviews each application and verifies reported activities, and the
                    public can see which organizations are accredited and what they have done.
                </p>
            </div>
            <ul class="divide-y divide-line border-y border-line lg:col-span-7 lg:mt-8">
                @foreach ([
                    [route('directory'), 'Browse accredited organizations', 'Search by name, barangay or sector. Each listing shows the accreditation and the activities the office verified.'],
                    [route('accreditation'), 'Apply or renew', 'Fill in the accreditation form online and follow each phase from your account, or file at the office.'],
                    [route('resources'), 'Read announcements and reports', 'Notices from the CSO Desk Office, annual accreditation reports, and answers to common questions.'],
                ] as [$href, $label, $text])
                    <li>
                        <a href="{{ $href }}" class="group grid gap-1 py-6 sm:grid-cols-[minmax(0,15rem)_minmax(0,1fr)_1.5rem] sm:items-baseline sm:gap-6">
                            <span class="font-serif text-lg font-bold text-brand-900 underline-offset-4 group-hover:underline">{{ $label }}</span>
                            <span class="text-muted">{{ $text }}</span>
                            <x-phosphor-arrow-right class="hidden h-5 w-5 text-brand-600 transition-transform duration-fast ease-out-strong group-hover:translate-x-1 sm:block" aria-hidden="true" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- What a CSO is, beside a photo from one of the office's CSO assemblies, and where accredited CSOs take part. --}}
    <section aria-labelledby="cso-title" class="bg-band">
        <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-section sm:px-6 lg:grid-cols-2 lg:px-8">
            <figure class="reveal-image overflow-hidden rounded-sm">
                <img src="{{ asset('images/events/cso2.jpg') }}" loading="lazy" width="1200" height="800"
                     alt="The CSO Desk Office addressing a CSO assembly at the Lingayen municipal covered court"
                     class="aspect-[4/3] h-full w-full object-cover">
            </figure>
            <div>
                <div class="reveal-section">
                    <p class="eyebrow">Lingayen's CSO community</p>
                    <h2 id="cso-title" class="section-title mt-3">What counts as a CSO</h2>
                </div>
                <p class="mt-4 max-w-[58ch] leading-relaxed text-muted">
                    A non-government, non-profit group organized around a shared community interest: people's organizations,
                    cooperatives, neighborhood and sectoral associations, and NGOs. Under the Local Government Code they are the
                    municipality's partners in local governance.
                </p>
                <h3 class="mt-8 font-semibold text-ink">Where accredited CSOs may take part</h3>
                <ul class="mt-3 divide-y divide-line border-y border-line">
                    @foreach ([
                        ['Local Development Council', 'At least one fourth of its members'],
                        ['Local Health Board', 'One seat for a health organization'],
                        ['Local School Board', 'Community and parents-teachers representatives'],
                        ['Local Peace and Order Council', 'Three accredited CSOs'],
                    ] as [$body, $seat])
                        <li class="grid gap-1 py-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] sm:gap-6">
                            <span class="font-semibold text-brand-900">{{ $body }}</span>
                            <span class="text-sm text-muted sm:pt-hair">{{ $seat }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 text-sm text-muted">Accreditation makes an organization eligible to be chosen; it does not guarantee a seat.</p>
                <a href="{{ route('about') }}" class="arrow-link mt-4">About the program <x-phosphor-arrow-right class="h-4 w-4" aria-hidden="true" /></a>
            </div>
        </div>
    </section>

    {{-- The record: real counts over a photo from a CSO assembly, each with what it counts. --}}
    <section aria-labelledby="record-title" class="photo-wash photo-wash-even text-paper">
        <img src="{{ asset('images/events/cso3.jpg') }}" alt="" loading="lazy" width="1600" height="1000">
        <div class="relative z-10 mx-auto max-w-7xl px-4 py-section sm:px-6 lg:px-8">
            <div class="reveal-section max-w-2xl">
                <p class="eyebrow-on-dark">The public record</p>
                <h2 id="record-title" class="mt-3 font-serif text-[clamp(1.625rem,2.4vw,2rem)] font-bold leading-tight">What the record shows today</h2>
                <p class="mt-3 text-brand-100">Counted live from the directory and the activities the CSO Desk Office has verified.</p>
            </div>
            <dl class="mt-12 grid gap-x-8 gap-y-8 border-t border-gold/40 pt-8 sm:grid-cols-2 lg:grid-cols-5">
                @foreach ($record as [$value, $label, $explain])
                    <div>
                        <dt class="sr-only">{{ $label }}</dt>
                        <dd>
                            <span class="block font-serif text-[clamp(2.25rem,3.6vw,2.75rem)] font-bold leading-none tabular-nums text-paper">
                                <span aria-hidden="true" data-count-to="{{ $value }}">{{ number_format($value) }}</span><span class="sr-only">{{ number_format($value) }}</span>
                            </span>
                            <span class="mt-2 block font-semibold text-accent-200">{{ $label }}</span>
                            <span class="mt-1 block text-sm leading-relaxed text-brand-100">{{ $explain }}</span>
                        </dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    {{-- Who is in the directory: by sector, and the organizations accredited most recently. --}}
    <section aria-labelledby="orgs-title" class="mx-auto max-w-7xl px-4 py-section sm:px-6 lg:px-8">
        <div class="reveal-section">
            <p class="eyebrow">The directory</p>
            <h2 id="orgs-title" class="section-title mt-3">Accredited organizations</h2>
        </div>
        <div class="mt-8 grid gap-12 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
            <div>
                <h3 class="font-semibold text-ink">By sector</h3>
                <ul class="mt-3 grid sm:grid-cols-2 sm:gap-x-8">
                    @foreach ($sectors as $sector)
                        <li class="border-b border-line">
                            <a href="{{ route('directory', ['sector' => $sector['name']]) }}"
                               class="group grid min-h-11 grid-cols-[1.25rem_minmax(0,1fr)_4rem_1.5rem] items-center gap-x-3 py-2">
                                <x-sector-icon :sector="$sector['name']" class="h-5 w-5 text-brand-600" />
                                <span class="truncate text-sm text-ink underline-offset-4 group-hover:text-brand-700 group-hover:underline">{{ $sector['name'] }}</span>
                                <span class="h-2 rounded-sm bg-brand-50" aria-hidden="true">
                                    <span class="block h-2 rounded-sm bg-brand-600 transition-colors duration-fast group-hover:bg-accent-500"
                                          style="width: {{ round($sector['count'] / $sectorMax * 100) }}%"></span>
                                </span>
                                <span class="text-right text-sm font-semibold tabular-nums text-brand-800">{{ $sector['count'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
            @if ($featured->isNotEmpty())
                <div>
                    <h3 class="font-semibold text-ink">Recently accredited</h3>
                    <ul class="mt-3 border-t border-line">
                        @foreach ($featured as $org)
                            <li class="border-b border-line">
                                <a href="{{ $org['url'] }}" class="group grid min-h-11 grid-cols-[2.75rem_minmax(0,1fr)_auto] items-center gap-x-4 py-3">
                                    @if ($org['logo'])
                                        <img src="{{ asset('storage/'.$org['logo']) }}" alt="" loading="lazy" width="44" height="44"
                                             class="h-11 w-11 rounded-sm border border-line bg-paper object-contain p-1">
                                    @else
                                        <span class="flex h-11 w-11 items-center justify-center rounded-sm bg-brand-50 text-brand-700" aria-hidden="true">
                                            <x-sector-icon :sector="$org['sector']" class="h-5 w-5" />
                                        </span>
                                    @endif
                                    <span class="min-w-0">
                                        <span class="block truncate font-semibold text-ink underline-offset-4 group-hover:text-brand-700 group-hover:underline">{{ $org['name'] }}</span>
                                        <span class="block text-sm text-muted">{{ $org['sector'] }} · Brgy. {{ $org['barangay'] }}</span>
                                    </span>
                                    @if ($org['accredited_on'])
                                        <span class="text-[0.8125rem] tabular-nums text-muted">{{ \Illuminate\Support\Carbon::parse($org['accredited_on'])->format('M Y') }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <a href="{{ route('directory') }}" class="arrow-link mt-4 text-sm">
                        All {{ number_format($figures['organizations']) }} accredited organizations <x-phosphor-arrow-right class="h-4 w-4" aria-hidden="true" />
                    </a>
                </div>
            @endif
        </div>
    </section>

    {{-- The path to accreditation: what to know before starting, beside the four phases. --}}
    <section aria-labelledby="process-title" class="scroll-mt-24 bg-band">
        <div class="mx-auto grid max-w-7xl gap-12 px-4 py-section sm:px-6 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)] lg:px-8">
            <div class="lg:sticky lg:top-24 lg:self-start">
                <div class="reveal-section">
                    <p class="eyebrow">Accreditation</p>
                    <h2 id="process-title" class="section-title mt-3">How accreditation works</h2>
                </div>
                <p class="mt-4 max-w-[48ch] text-[1.0625rem] leading-relaxed text-muted">
                    Four phases, from the online form to the committee hearing and approval. Each one is tracked on this
                    site, and the organization is notified as it moves.
                </p>
                <dl class="mt-8 grid grid-cols-2 border-y border-line">
                    <div class="py-4 pr-4">
                        <dt class="text-sm text-muted">New application fee</dt>
                        <dd class="mt-1 font-serif text-2xl font-bold tabular-nums text-brand-800">PHP 1,000</dd>
                    </div>
                    <div class="border-l border-line py-4 pl-4">
                        <dt class="text-sm text-muted">Renewal fee</dt>
                        <dd class="mt-1 font-serif text-2xl font-bold tabular-nums text-brand-800">PHP 500</dd>
                    </div>
                </dl>
                <p class="mt-3 text-sm text-muted">
                    Free within a free filing period, which a DILG memorandum opens after each new administration; accreditation then lasts
                    three years. Otherwise paid at the Municipal Treasury after the CSO Desk Office approves your form, and renewed yearly.
                </p>
                <x-fee-period-note class="mt-3" />
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ route('register') }}" class="btn-primary px-6">Start an application</a>
                    <a href="{{ route('accreditation') }}" class="btn-secondary px-6">Requirements in full</a>
                </div>
            </div>
            <x-process-timeline :steps="$process" />
        </div>
    </section>

    {{-- Community activity and announcements, side by side. --}}
    @if ($recent->isNotEmpty() || $news->isNotEmpty())
        <section aria-label="Community activity and announcements" class="mx-auto max-w-7xl px-4 py-section sm:px-6 lg:px-8">
            <div class="grid gap-12 lg:grid-cols-2">
                @if ($recent->isNotEmpty())
                    <div>
                        <div class="reveal-section">
                            <p class="eyebrow">Community activity</p>
                            <h2 class="section-title mt-3">Recently verified</h2>
                        </div>
                        <ul class="mt-6 divide-y divide-line border-y border-line">
                            @foreach ($recent as $item)
                                <li>
                                    <a href="{{ $item['url'] }}" class="group block py-4">
                                        <span class="block font-semibold text-ink underline-offset-4 group-hover:text-brand-700 group-hover:underline">{{ $item['title'] }}</span>
                                        <span class="mt-1 block text-sm text-muted">{{ $item['organization'] }} · Brgy. {{ $item['barangay'] }} · held {{ $item['held'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        <a href="{{ route('directory') }}" class="arrow-link mt-4 text-sm">See each organization's record <x-phosphor-arrow-right class="h-4 w-4" aria-hidden="true" /></a>
                    </div>
                @endif
                @if ($news->isNotEmpty())
                    @php $lead = $news->first(); @endphp
                    <div>
                        <div class="reveal-section">
                            <p class="eyebrow">From the CSO Desk Office</p>
                            <h2 class="section-title mt-3">Announcements and updates</h2>
                        </div>
                        <a href="{{ $lead['url'] }}" class="group mt-6 block border-t-4 border-brand-800 pt-6">
                            <p class="text-[0.8125rem] tabular-nums text-muted">{{ $lead['date'] }}</p>
                            <h3 class="mt-2 font-serif text-2xl font-bold leading-snug text-brand-900 underline-offset-4 group-hover:underline">{{ $lead['title'] }}</h3>
                            <p class="mt-3 leading-relaxed text-muted">{{ $lead['excerpt'] }}</p>
                            @if ($lead['tags'])
                                <p class="mt-3 text-sm text-muted">Featuring {{ implode(', ', $lead['tags']) }}</p>
                            @endif
                        </a>
                        @if ($news->count() > 1)
                            <ul class="mt-6 divide-y divide-line border-y border-line">
                                @foreach ($news->skip(1) as $post)
                                    <li>
                                        <a href="{{ $post['url'] }}" class="group block py-4">
                                            <span class="block text-[0.8125rem] tabular-nums text-muted">{{ $post['date'] }}</span>
                                            <span class="mt-1 block font-semibold text-brand-900 group-hover:underline">{{ $post['title'] }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <a href="{{ route('resources') }}#news" class="arrow-link mt-4 text-sm">All announcements and reports <x-phosphor-arrow-right class="h-4 w-4" aria-hidden="true" /></a>
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- Closing: apply online, or visit the office. --}}
    <section aria-labelledby="cta-title" class="bg-brand-800 text-paper">
        <div class="mx-auto grid max-w-7xl gap-8 px-4 py-section sm:px-6 lg:grid-cols-12 lg:items-center lg:gap-12 lg:px-8">
            <div class="reveal-section lg:col-span-7">
                <h2 id="cta-title" class="font-serif text-[clamp(1.625rem,2.4vw,2rem)] font-bold leading-tight">Apply or renew your organization's accreditation</h2>
                <p class="mt-3 max-w-[54ch] text-brand-100">Register, list your members and fill in the form online. Your progress is saved, so you can finish later.</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="{{ route('register') }}" class="btn-accent">Apply or renew online</a>
                    <a href="{{ route('contact') }}" class="btn-on-dark">Contact the CSO Desk Office</a>
                </div>
            </div>
            <address class="not-italic lg:col-span-5 lg:border-l lg:border-brand-600 lg:pl-8">
                <p class="eyebrow-on-dark">Visit the office</p>
                <p class="mt-3 font-semibold">{{ $office['name'] }}</p>
                <p class="mt-1 text-brand-100">{{ $office['address'] }}</p>
                <p class="mt-1 text-brand-100">{{ $office['hours'] }}</p>
                <p class="mt-3 text-brand-100">{{ $office['phone'] }} · {{ $office['email'] }}</p>
            </address>
        </div>
    </section>
</x-layouts.public>
