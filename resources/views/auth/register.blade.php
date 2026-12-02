{{--
    Step 1 of the application (App\Services\ApplicationSteps, "Register your organization"), in two
    parts on one form: the organization profile, then the representative's account. The hidden part
    stays in the page, so a single POST sends everything. After a validation error the page reopens on
    the part that holds the first problem. Without JavaScript both parts show.

    Two indicators, each saying what it measures: the whole application (step 1 of the seven in
    ApplicationSteps::STEPS) and the two parts of this step.
--}}
@php
    use App\Services\ApplicationSteps;

    $orgFields = ['organization_name', 'barangay', 'sector'];
    $startStep = $errors->hasAny($orgFields) || ! $errors->any() ? 1 : 2;
    $steps = array_values(ApplicationSteps::STEPS);
    $total = count($steps);
    $here = ApplicationSteps::number('account');
    $parts = ['Organization profile', 'Representative account'];
@endphp

<x-guest-layout>
    <x-slot:title>Register your organization</x-slot:title>
    <x-slot:eyebrow>Step {{ $here }} of {{ $total }} · Accreditation application</x-slot:eyebrow>
    <x-slot:heading>Register your organization</x-slot:heading>
    <x-slot:intro>Your progress is saved after this step, so you can finish the application later.</x-slot:intro>
    <x-slot:aside>Apply for accreditation online: register, list your members, and fill in the form. The Desk Office follows up with you at each step.</x-slot:aside>

    {{-- The whole application: seven steps, this one current. --}}
    <nav aria-label="Application steps" class="mb-6">
        <ol class="grid grid-cols-7 gap-1" aria-hidden="true">
            @foreach ($steps as $i => $label)
                <li @class(['h-1.5 rounded-full', 'bg-brand-800' => $i + 1 === $here, 'bg-line' => $i + 1 !== $here])></li>
            @endforeach
        </ol>
        <p class="mt-2 text-sm text-muted">
            <span class="sr-only">Step {{ $here }} of {{ $total }}: {{ $steps[$here - 1] }}. </span>
            After this: confirm your email with a 6-digit code (step {{ $here + 1 }}), then list your members (step {{ $here + 2 }}).
        </p>
        <details class="mt-1 text-sm">
            <summary class="inline-flex min-h-11 cursor-pointer items-center font-semibold text-brand-700 hover:underline">See all {{ $total }} steps</summary>
            <ol class="mt-2 space-y-1 border-l-2 border-line pl-4 text-muted">
                @foreach ($steps as $i => $label)
                    <li @class(['font-semibold text-ink' => $i + 1 === $here])>
                        {{ $i + 1 }}. {{ $label }}@if ($i + 1 === $here) <span class="font-normal text-muted">(you are here)</span>@endif
                    </li>
                @endforeach
            </ol>
        </details>
    </nav>

    <form method="POST" action="{{ route('register') }}" novalidate
          x-data="{
              step: {{ $startStep }},
              submitting: false,
              errors: {},
              barangays: @js(array_values(config('barangays'))),
              messages: {
                  organization_name: 'Enter your organization\'s name.',
                  barangay: 'Choose the barangay from the list.',
                  sector: 'Choose a sector.',
              },
              checkOrganization() {
                  this.errors = {};
                  const name = document.getElementById('organization_name');
                  const barangay = document.getElementById('barangay');
                  const sector = document.getElementById('sector');
                  if (! name.value.trim()) this.errors.organization_name = this.messages.organization_name;
                  if (! this.barangays.includes(barangay.value.trim())) this.errors.barangay = this.messages.barangay;
                  if (! sector.value) this.errors.sector = this.messages.sector;
                  const first = Object.keys(this.errors)[0];
                  if (first) document.getElementById(first).focus();
                  return ! first;
              },
              next() {
                  if (! this.checkOrganization()) return;
                  this.step = 2;
                  this.$nextTick(() => document.getElementById('last_name').focus());
              },
              back() {
                  this.step = 1;
                  this.$nextTick(() => document.getElementById('organization_name').focus());
              },
              submit(event) {
                  if (this.step === 1) { event.preventDefault(); this.next(); return; }
                  if (! event.target.checkValidity()) { event.preventDefault(); event.target.reportValidity(); return; }
                  if (this.submitting) { event.preventDefault(); return; }
                  this.submitting = true;
              },
          }"
          x-init="window.addEventListener('pageshow', () => { submitting = false })"
          @submit="submit($event)">
        @csrf

        {{-- This step's two parts. --}}
        <div class="mb-6 border-b border-line pb-4" x-cloak>
            <p class="text-sm font-semibold text-ink" aria-live="polite">
                <span x-text="step === 1 ? 'Part 1 of 2: {{ $parts[0] }}' : 'Part 2 of 2: {{ $parts[1] }}'">Part {{ $startStep }} of 2: {{ $parts[$startStep - 1] }}</span>
            </p>
            <div class="mt-2 grid grid-cols-2 gap-2" aria-hidden="true">
                @foreach ($parts as $i => $part)
                    <span class="flex flex-col gap-1">
                        <span class="h-1 rounded-full transition-colors duration-nav ease-out-strong" :class="step >= {{ $i + 1 }} ? 'bg-brand-600' : 'bg-line'"></span>
                        <span class="text-xs" :class="step === {{ $i + 1 }} ? 'font-semibold text-brand-800' : 'text-muted'">{{ $part }}</span>
                    </span>
                @endforeach
            </div>
        </div>

        @if ($errors->any())
            <div role="alert" class="mb-6 flex items-start gap-3 rounded-sm border border-danger/40 bg-danger-subtle px-4 py-3 text-sm text-danger">
                <x-phosphor-warning-circle class="mt-hair h-5 w-5 shrink-0" aria-hidden="true" />
                <div>
                    <p class="font-semibold">Please check {{ $errors->count() === 1 ? 'one detail' : $errors->count().' details' }} below.</p>
                    <ul class="mt-1 list-disc pl-4">
                        @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
                    </ul>
                </div>
            </div>
        @endif

        <fieldset x-ref="organization" x-show="step === 1" @if ($startStep !== 1) x-cloak @endif class="space-y-6"
                  x-transition:enter="transition duration-base ease-out-strong" x-transition:enter-start="translate-x-2 opacity-0">
            <legend class="sr-only">{{ $parts[0] }}</legend>

            <div>
                <label for="organization_name" class="field-label">Organization name</label>
                <p id="organization_name-hint" class="-mt-1 mb-2 text-sm text-muted">As written on your constitution or registration.</p>
                <input id="organization_name" name="organization_name" value="{{ old('organization_name') }}" required maxlength="255"
                       @if ($startStep === 1) autofocus @endif placeholder="e.g. Libsong Senior Citizens Association"
                       aria-describedby="organization_name-hint @error('organization_name') organization_name-error @enderror organization_name-check"
                       @error('organization_name') aria-invalid="true" @enderror
                       :aria-invalid="errors.organization_name ? 'true' : null"
                       @input="delete errors.organization_name"
                       class="field-input @error('organization_name') field-input-error @enderror" :class="errors.organization_name && 'field-input-error'">
                @error('organization_name')<p id="organization_name-error" class="field-error">{{ $message }}</p>@enderror
                <p id="organization_name-check" x-show="errors.organization_name" x-cloak class="field-error" x-text="errors.organization_name"></p>
            </div>

            <div @input="delete errors.barangay" @focusout="if (barangays.includes($event.target.value.trim())) delete errors.barangay"
                 x-effect="const input = $el.querySelector('#barangay'); input.classList.toggle('field-input-error', !! errors.barangay || {{ $errors->has('barangay') ? 'true' : 'false' }}); errors.barangay ? input.setAttribute('aria-invalid', 'true') : null">
                <x-barangay-combobox :value="old('barangay')" :error="$errors->first('barangay') ?: null" :marked="false"
                                     hint="Where the organization is based. Start typing, then choose from the list of {{ count(config('barangays')) }}." />
                <p id="barangay-check" x-show="errors.barangay" x-cloak class="field-error" x-text="errors.barangay"></p>
            </div>

            <div>
                <label for="sector" class="field-label">Sector</label>
                <p id="sector-hint" class="-mt-1 mb-2 text-sm text-muted">The CSO Desk Office's classification of organizations.</p>
                <select id="sector" name="sector" required
                        aria-describedby="sector-hint @error('sector') sector-error @enderror sector-check"
                        @error('sector') aria-invalid="true" @enderror
                        :aria-invalid="errors.sector ? 'true' : null"
                        @change="delete errors.sector"
                        class="field-input @error('sector') field-input-error @enderror" :class="errors.sector && 'field-input-error'">
                    <option value="" disabled @selected(! old('sector'))>Choose a sector</option>
                    @foreach ($sectors as $sector)
                        <option @selected(old('sector') === $sector)>{{ $sector }}</option>
                    @endforeach
                </select>
                @error('sector')<p id="sector-error" class="field-error">{{ $message }}</p>@enderror
                <p id="sector-check" x-show="errors.sector" x-cloak class="field-error" x-text="errors.sector"></p>
            </div>

            <button type="button" class="btn-primary w-full" x-cloak @click="next()">
                Next: {{ $parts[1] }} <x-phosphor-arrow-right class="h-4 w-4" aria-hidden="true" />
            </button>
        </fieldset>

        <fieldset x-show="step === 2" @if ($startStep !== 2) x-cloak @endif class="space-y-6"
                  x-transition:enter="transition duration-base ease-out-strong" x-transition:enter-start="translate-x-2 opacity-0">
            <legend class="sr-only">{{ $parts[1] }}: you, as the organization's representative</legend>
            <p class="text-sm text-muted">You will sign in with this email and password, and the Desk Office will reach you through them.</p>

            <x-name-fields :autofocus="$startStep === 2" />

            <x-email-field hint="We send a 6-digit code to it. Gmail is filled in as you type; any other address works too." />

            <div>
                <label for="phone" class="field-label">Mobile number</label>
                <p id="phone-hint" class="-mt-1 mb-2 text-sm text-muted">For the Desk Office to reach you about the application.</p>
                <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required autocomplete="tel" placeholder="0917 123 4567"
                       aria-describedby="phone-hint @error('phone') phone-error @enderror"
                       @error('phone') aria-invalid="true" @enderror
                       class="field-input @error('phone') field-input-error @enderror">
                @error('phone')<p id="phone-error" class="field-error">{{ $message }}</p>@enderror
            </div>

            <x-password-field autocomplete="new-password" checklist />

            <div>
                <label for="privacy_consent" class="flex cursor-pointer items-start gap-3 text-sm text-ink">
                    <input id="privacy_consent" name="privacy_consent" type="checkbox" value="1" required @checked(old('privacy_consent'))
                           class="mt-hair h-5 w-5 shrink-0 rounded-sm border-line-strong text-primary"
                           @error('privacy_consent') aria-invalid="true" aria-describedby="privacy_consent-error" @enderror>
                    <span>I have read the <a href="{{ route('privacy') }}" target="_blank" rel="noopener" class="font-semibold text-primary underline underline-offset-2">privacy notice</a>
                        and agree to the Desk Office processing my and my organization's information for accreditation.</span>
                </label>
                @error('privacy_consent')<p id="privacy_consent-error" class="field-error">{{ $message }}</p>@enderror
            </div>

            <div class="flex flex-wrap gap-3">
                <button type="button" class="btn-secondary" x-cloak @click="back()">
                    <x-phosphor-arrow-left class="h-4 w-4" aria-hidden="true" />Back
                </button>
                <button type="submit" class="btn-primary flex-1" :disabled="submitting">
                    <span x-show="submitting" x-cloak class="h-4 w-4 animate-spin rounded-full border-2 border-on-primary/40 border-t-on-primary motion-reduce:hidden" aria-hidden="true"></span>
                    <span x-text="submitting ? 'Registering…' : 'Register organization'">Register organization</span>
                </button>
            </div>
        </fieldset>
    </form>

    <x-slot:footer>
        Already registered?
        <a href="{{ route('login') }}" class="font-semibold text-brand-700 underline-offset-4 hover:underline">Sign in</a>
    </x-slot:footer>
</x-guest-layout>
