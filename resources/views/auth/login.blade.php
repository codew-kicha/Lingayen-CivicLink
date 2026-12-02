<x-guest-layout>
    <x-slot:title>Sign in</x-slot:title>
    <x-slot:heading>Sign in</x-slot:heading>
    <x-slot:intro>For CSO representatives and Civil Society Desk Office staff.</x-slot:intro>
    <x-slot:aside>Follow your organization's accreditation and activities, or review them as the Desk Office.</x-slot:aside>

    {{-- A failed sign-in is said once, at the top, and focused so screen readers announce it. --}}
    @if ($errors->any())
        <div role="alert" tabindex="-1" x-data x-init="$el.focus()"
             class="mb-6 flex items-start gap-3 rounded-sm border border-danger/40 bg-danger-subtle px-4 py-3 text-sm text-danger focus:outline-none">
            <x-phosphor-warning-circle class="mt-hair h-5 w-5 shrink-0" aria-hidden="true" />
            <div>
                <p class="font-semibold">You weren't signed in.</p>
                <p class="mt-1">Check the email and password below, then try again.</p>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="space-y-6" x-data="authForm" @submit="submit($event)">
        @csrf

        <x-email-field autocomplete="username" :autofocus="! $errors->any()" />

        <div>
            <x-password-field />
            <a href="{{ route('password.request') }}"
               class="mt-1 inline-flex min-h-11 items-center text-sm font-semibold text-brand-700 underline-offset-4 hover:underline focus-visible:outline-focus">
                Forgot your password?
            </a>

            <label for="remember_me" class="flex min-h-11 cursor-pointer items-center gap-3 text-ink">
                <input id="remember_me" name="remember" type="checkbox" aria-describedby="remember_me-hint"
                       class="h-5 w-5 shrink-0 rounded-sm border-line-strong text-primary">
                Keep me signed in on this device
            </label>
            <p id="remember_me-hint" class="-mt-2 pl-8 text-sm text-muted">Leave this unticked on a shared or office computer.</p>
        </div>

        <button type="submit" class="btn-primary w-full" :disabled="submitting">
            <span x-show="submitting" x-cloak class="h-4 w-4 animate-spin rounded-full border-2 border-on-primary/40 border-t-on-primary motion-reduce:hidden" aria-hidden="true"></span>
            <span x-text="submitting ? 'Signing in…' : 'Sign in'">Sign in</span>
        </button>
    </form>

    <x-slot:footer>
        New organization?
        <a href="{{ route('register') }}" class="font-semibold text-brand-700 underline-offset-4 hover:underline">Register your organization</a>
    </x-slot:footer>
</x-guest-layout>
