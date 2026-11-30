{{--
    "Check in now" (free emerging-tech verification): during the activity, the representative's phone
    sends its location and a photo taken with the camera, and the server stamps its own time. That is
    proof the organization was on site on the day. It starts the activity as pending; the sign-in
    sheet and the details are added afterwards with Edit. After a validation error the page comes back
    with it open (the photo has to be taken again).
--}}
@php
    $reopen = $errors->any() && old('_dialog') === 'check-in';
@endphp

<x-dialog name="check-in" title="Check in at an activity" width="md" :open="$reopen"
          subtitle="Use this on your phone while the activity is happening. Your location and a photo taken now are recorded with the time.">
    <form method="POST" action="{{ route('cso.activities.check-in') }}" enctype="multipart/form-data" class="flex min-h-0 flex-1 flex-col"
          x-data="checkIn" @if ($reopen) x-init="locate()" @endif
          @open-dialog.window="if ($event.detail === 'check-in' && status === 'idle') locate()">
        @csrf
        <input type="hidden" name="_dialog" value="check-in">
        <input type="hidden" name="lat" :value="lat">
        <input type="hidden" name="lng" :value="lng">
        <input type="hidden" name="accuracy" :value="accuracy">

        <div class="dialog-body space-y-6">
            {{-- Where the phone is: asked for as the dialog opens. --}}
            <div class="rounded-md border px-4 py-3 text-sm" aria-live="polite"
                 :class="status === 'located' ? 'border-success/40 bg-success-subtle' : (status === 'denied' || status === 'unavailable' ? 'border-warning/40 bg-warning-subtle' : 'border-line bg-canvas')">
                <p class="flex items-start gap-2">
                    <x-phosphor-map-pin class="mt-hair h-4 w-4 shrink-0" aria-hidden="true" />
                    <span>
                        <span x-show="status === 'idle'">Your location is needed to check in.</span>
                        <span x-show="status === 'locating'" x-cloak>Finding your location…</span>
                        <span x-show="status === 'located'" x-cloak class="text-ink">Location found <span class="text-muted" x-text="'(within ' + accuracy + ' m)'"></span>.</span>
                        <span x-show="status === 'denied'" x-cloak class="text-ink">Location was not shared. You can still check in; the Desk Office will see that it's missing.</span>
                        <span x-show="status === 'unavailable'" x-cloak class="text-ink">Your location couldn't be found. Move to an open area and try again, or check in without it.</span>
                    </span>
                </p>
                <button type="button" class="btn-ghost btn-sm mt-2" x-show="status !== 'located' && status !== 'locating'" x-cloak @click="locate()">Try again</button>
            </div>

            <div>
                <label for="check-in-title" class="field-label">Activity</label>
                <input id="check-in-title" name="title" value="{{ old('title') }}" required maxlength="255" placeholder="e.g. Coastal clean-up"
                       class="field-input @error('title') field-input-error @enderror">
                @error('title')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="check-in-venue" class="field-label">Venue <span class="font-normal text-muted">(optional)</span></label>
                <input id="check-in-venue" name="venue" value="{{ old('venue') }}" maxlength="150" placeholder="e.g. Barangay Hall"
                       class="field-input @error('venue') field-input-error @enderror">
                @error('venue')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="check-in-photo" class="field-label">Photo of the activity, taken now</label>
                {{-- capture opens the phone's camera instead of the gallery. --}}
                <input type="file" id="check-in-photo" name="photo" accept="image/*" capture="environment" required
                       class="field-file @error('photo') field-input-error @enderror">
                <p class="field-hint">Take it with your phone's camera while the activity is going on.</p>
                @error('photo')<p class="field-error">{{ $message }}</p>@enderror
                @error('lat')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            <p class="text-sm text-muted">After the activity, open it in your list and add the sign-in sheet, what took place and the residents reached.</p>
        </div>

        <div class="dialog-footer">
            <button type="button" class="btn-ghost" @click="close()">Cancel</button>
            <button type="submit" class="btn-primary" :disabled="status === 'locating'">
                <x-phosphor-map-pin class="h-4 w-4" aria-hidden="true" />Check in
            </button>
        </div>
    </form>
</x-dialog>
