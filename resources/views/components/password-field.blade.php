@props([
    'name' => 'password',
    'id' => null,
    'label' => 'Password',
    'autocomplete' => 'current-password',
    'checklist' => false,
    'bag' => 'default',
    'marked' => false,   // red required asterisk, for forms with a "* Required" legend
])

@php
    $id ??= $name;
    $error = $errors->getBag($bag)->first($name);
    $describedBy = trim(($checklist ? "{$id}-rules " : '')."{$id}-caps".($error ? " {$id}-error" : ''));
@endphp

{{--
    Password with a Show / Hide toggle (eye icon and the word, a 44px target), a Caps Lock warning while
    typing, and an optional live checklist mirroring Password::defaults() in AppServiceProvider.
--}}
<div x-data="{ show: false, value: '', caps: false }">
    <label for="{{ $id }}" @class(['field-label', 'field-required' => $marked])>{{ $label }}</label>
    <div class="relative">
        <input id="{{ $id }}" name="{{ $name }}" type="password" :type="show ? 'text' : 'password'"
               x-model="value" required autocomplete="{{ $autocomplete }}"
               @keydown="caps = $event.getModifierState && $event.getModifierState('CapsLock')"
               @keyup="caps = $event.getModifierState && $event.getModifierState('CapsLock')"
               @blur="caps = false"
               aria-describedby="{{ $describedBy }}"
               @if ($error) aria-invalid="true" @endif
               @class(['field-input pr-section', 'field-input-error' => $error])>
        <button type="button" x-cloak @click="show = ! show" :aria-pressed="show.toString()"
                class="absolute inset-y-0 right-0 flex min-h-11 min-w-20 items-center justify-center gap-tight rounded-r-sm px-3 text-sm
                       font-semibold text-primary transition-colors duration-fast ease-out-strong hover:bg-primary-subtle focus-visible:outline-focus">
            <x-phosphor-eye x-show="! show" class="h-4 w-4" aria-hidden="true" />
            <x-phosphor-eye-slash x-show="show" class="h-4 w-4" aria-hidden="true" />
            <span x-text="show ? 'Hide' : 'Show'">Show</span>
            <span class="sr-only"> password</span>
        </button>
    </div>

    <p id="{{ $id }}-caps" x-show="caps" x-cloak class="mt-2 flex items-center gap-tight text-sm text-warning" role="status">
        <x-phosphor-warning class="h-4 w-4 shrink-0" aria-hidden="true" />Caps Lock is on.
    </p>

    @if ($checklist)
        <ul id="{{ $id }}-rules" x-show="value.length" x-cloak class="mt-2 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">
            @foreach ([
                ['At least 12 characters', 'value.length >= 12'],
                ['An uppercase and a lowercase letter', '/[a-z]/.test(value) && /[A-Z]/.test(value)'],
                ['A number', '/[0-9]/.test(value)'],
                ['A symbol, such as - ! or #', '/[^A-Za-z0-9]/.test(value)'],
            ] as [$rule, $test])
                <li class="flex items-center gap-tight text-muted" :class="{ '!text-success': {{ $test }} }">
                    <x-phosphor-check-circle class="h-4 w-4 shrink-0" x-show="{{ $test }}" aria-hidden="true" />
                    <x-phosphor-circle class="h-4 w-4 shrink-0" x-show="! ({{ $test }})" aria-hidden="true" />
                    <span>{{ $rule }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($error)
        <p id="{{ $id }}-error" class="field-error">{{ $error }}</p>
    @endif
</div>
