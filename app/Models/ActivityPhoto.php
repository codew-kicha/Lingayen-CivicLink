<?php

namespace App\Models;

use App\Services\ImageForensics;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * A photo of a logged activity (up to three, optional). Kept privately like the sign-in sheet; the
 * fingerprint and camera data are read once, at upload, for the checks (SheetChecks). The on-device
 * AI result (`vision`) is added when the office analyzes it (resources/js/vision.js); a photo taken
 * with the camera during a live check-in is `captured_live`.
 */
class ActivityPhoto extends Model
{
    public const MAX = 3;

    /**
     * What the on-device AI (CLIP) compares each photo with. "activity" is "a photo of {the activity's
     * title}"; the others are what a photo that isn't of the activity tends to be. The browser gets
     * these from here, and the server accepts only these keys back.
     */
    public const VISION_PROMPTS = [
        'activity' => null,
        'community' => 'a photo of people at a community activity',
        'screenshot' => 'a screenshot of a phone or computer screen',
        'poster' => 'a poster or graphic with text',
        'document' => 'a photo of a document or paper',
        'selfie' => 'a selfie of one person',
        'empty' => 'an empty room or place with no people',
    ];

    /**
     * A photo matching the activity at least this strongly (0 to 1) counts as showing it. Real activity
     * photos score about 0.9 and up; screenshots and posters, even ones containing a photo of people,
     * about 0.4 to 0.6.
     */
    public const MATCH_FROM = 0.6;

    /** How a photo that isn't of the activity is described in a finding. */
    public const NOT_ACTIVITY = [
        'screenshot' => 'a screenshot',
        'poster' => 'a poster or graphic',
        'document' => 'a photo of a document',
        'selfie' => 'a selfie',
        'empty' => 'an empty place',
    ];

    protected $fillable = ['activity_id', 'path', 'filename', 'mime', 'hash', 'phash', 'metadata', 'vision', 'vision_at', 'captured_live'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'vision' => 'array',
            'vision_at' => 'datetime',
            'captured_live' => 'boolean',
        ];
    }

    /** Stores an uploaded photo for the activity with its fingerprint and camera data. */
    public static function store(Activity $activity, UploadedFile $file, bool $live = false): self
    {
        $real = $file->getRealPath();

        return $activity->photos()->create([
            'path' => $file->store("activity-photos/{$activity->organization_id}"),
            'filename' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime' => (string) $file->getMimeType(),
            'hash' => hash_file('sha256', $real),
            'phash' => ImageForensics::fingerprint($real),
            'metadata' => ImageForensics::metadata($real) ?: null,
            'captured_live' => $live,
        ]);
    }

    /** Whether the AI found the photo shows the activity (null before it has looked). */
    public function showsActivity(): ?bool
    {
        return $this->vision ? ($this->vision['match'] ?? 0) >= self::MATCH_FROM : null;
    }

    /** What a weak match looks most like ("a screenshot"), or null when it isn't known. */
    public function resembles(): ?string
    {
        $other = $this->vision['other'] ?? $this->vision['label'] ?? null;

        return self::NOT_ACTIVITY[$other] ?? null;
    }

    /** "matches the activity (94%), about 12 people" or "may not show the activity (43%; most like a screenshot)". */
    public function visionSummary(): ?string
    {
        if (! $this->vision) {
            return null;
        }
        $people = (int) ($this->vision['people'] ?? 0);
        $percent = round(($this->vision['match'] ?? 0) * 100).'%';
        $what = $this->showsActivity()
            ? "matches the activity ({$percent})"
            : "may not show the activity ({$percent}".($this->resembles() ? '; most like '.$this->resembles() : '').')';

        return "{$what}, ".($people ? "about {$people} ".str('person')->plural($people) : 'no people');
    }

    public function takenAt(): ?Carbon
    {
        return isset($this->metadata['taken_at']) ? Carbon::parse($this->metadata['taken_at']) : null;
    }

    /** "Taken 12 Oct 2026 · Samsung SM-A155F · 2 km from Lingayen" for the reviewer. */
    public function summary(): string
    {
        $meta = $this->metadata ?? [];
        $parts = array_filter([
            $this->takenAt() ? 'Taken '.$this->takenAt()->format('d M Y, g:i A') : null,
            $meta['camera'] ?? null,
            isset($meta['lat'], $meta['lng']) ? round(ImageForensics::kmFromLingayen($meta['lat'], $meta['lng'])).' km from Lingayen' : null,
            ($editor = ImageForensics::editor($meta['software'] ?? null)) ? "edited in {$editor}" : null,
        ]);

        $summary = $parts ? implode(' · ', $parts) : 'No camera data';

        return ($this->captured_live ? 'Taken live at check-in · ' : '').$summary
            .($this->visionSummary() ? ' · AI: '.$this->visionSummary() : '');
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }
}
