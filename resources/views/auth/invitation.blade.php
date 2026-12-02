<x-guest-layout>
    <x-slot:title>Set your password</x-slot:title>

    @if ($usable)
        <x-slot:heading>Set your password</x-slot:heading>
        <x-slot:intro>
            The Civil Society Desk Office created this account
            {{ $user->organization ? 'for '.$user->organization->name : 'for you' }}.
            Choose a password only you know.
        </x-slot:intro>

        <form method="POST" action="{{ request()->fullUrl() }}" class="space-y-6" x-data="authForm" @submit="submit($event)">
            @csrf

            <div>
                <label for="email" class="field-label">Email</label>
                <input id="email" type="email" value="{{ $user->email }}" readonly autocomplete="username"
                       class="field-input bg-canvas text-muted">
            </div>

            <x-password-field autocomplete="new-password" checklist />
            <x-password-field name="password_confirmation" label="Type the password again" autocomplete="new-password" />

            <button type="submit" class="btn-primary w-full" :disabled="submitting">
            <span x-text="submitting ? 'Saving…' : 'Set password and sign in'">Set password and sign in</span>
        </button>
        </form>
    @else
        <x-slot:heading>This link no longer works</x-slot:heading>
        <x-slot:intro>
            The password has already been set, the account's email was changed since this link was sent, or the
            account is no longer active. Ask the Civil Society Desk Office for a new invitation if you still need one.
        </x-slot:intro>

        <div class="space-y-3">
            <a href="{{ route('login') }}" class="btn-primary w-full">Sign in</a>
            <a href="{{ route('password.request') }}" class="btn-ghost w-full">Forgot your password?</a>
        </div>
    @endif
</x-guest-layout>
