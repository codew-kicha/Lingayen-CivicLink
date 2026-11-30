<?php

namespace Database\Seeders;

use App\Models\ActivityPhoto;
use App\Models\ApplicationModel;
use App\Models\FeeFreePeriod;
use App\Models\LguEvent;
use App\Models\Organization;
use App\Models\User;
use App\Services\ImageForensics;
use App\Services\NoticeSender;
use App\Services\SheetChecks;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\Support\DemoPhoto;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo data for the features added after the live site was first seeded, ADDED to what is already
 * there (nothing is deleted, accounts are untouched): a free filing period, LGU events with attendance
 * and one announced to come, a committee hearing, and waiting activities whose photos test the
 * on-device AI on Verify activities ("Analyze photos on this computer"):
 *
 *   Coastal clean-up            phone photos taken on the day in Lingayen, and a live check-in: Verified
 *   Livelihood skills training  a photo edited in Canva, taken weeks before: Needs review
 *   Tree planting               a phone screenshot as its photo: the AI should flag it
 *   Feeding program             a photo of a paper list, no people: the AI should flag it
 *   Barangay assembly           a re-saved copy of the clean-up's photo: Flagged (reused picture)
 *
 * Run with: php artisan db:seed --class=FeatureDemoSeeder --force
 * On a live server it needs ALLOW_DEMO_DATA=true. Running it twice adds nothing the second time.
 */
class FeatureDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() && ! config('app.allow_demo_data')) {
            throw new \RuntimeException('Refusing to add demo data in production. Set ALLOW_DEMO_DATA=true in .env for a demo site.');
        }

        $admin = User::where('role', 'admin')->orderBy('id')->first();
        $organizations = Organization::whereNotNull('user_id')
            ->whereHas('accreditations', fn ($q) => $q->where('status', 'active'))->orderBy('id')->get();
        if (! $admin || $organizations->count() < 5) {
            $this->command?->warn('Needs an admin and at least five accredited organizations with accounts. Nothing added.');

            return;
        }

        $this->freeFilingPeriod($admin);
        $this->lguEvents($admin, $organizations);
        $this->hearing($admin);
        $this->aiTestActivities($admin, $organizations);
    }

    private function freeFilingPeriod(User $admin): void
    {
        if (FeeFreePeriod::exists()) {
            return;
        }
        FeeFreePeriod::create(['memorandum' => 'DILG MC No. 2025-060', 'starts_on' => '2025-07-01', 'ends_on' => '2025-09-30', 'created_by' => $admin->id]);
        $this->command?->info('Free filing period added (DILG MC No. 2025-060, placeholder dates).');
    }

    /** Three held LGU events with attendance (TODA groups attend most), and one announced to come. */
    private function lguEvents(User $admin, $organizations): void
    {
        if (LguEvent::where('title', 'Municipal road safety seminar')->exists()) {
            return;
        }

        $toda = $organizations->where('sector', 'TODA');
        $held = [
            ['Municipal road safety seminar', 'Municipal Gymnasium', 'The Municipal Traffic Management Office briefs transport groups on road safety and the new traffic scheme.', 12, $toda->concat($organizations->take(2))],
            ['Coastal clean-up drive', 'Lingayen Baywalk', 'The Municipal Environment and Natural Resources Office leads a shoreline clean-up with volunteer organizations.', 26, $organizations->take(6)],
            ['Disaster preparedness orientation', 'Municipal Hall, Session Hall', 'The MDRRMO trains community volunteers on evacuation and first response.', 40, $toda->concat($organizations->slice(3, 4))],
        ];
        foreach ($held as [$title, $venue, $description, $daysAgo, $attendees]) {
            $event = LguEvent::create([
                'title' => $title, 'venue' => $venue, 'description' => $description,
                'held_on' => now()->subDays($daysAgo)->toDateString(), 'created_by' => $admin->id,
            ]);
            $event->recordAttendance($attendees->pluck('id')->unique()->all(), $admin);
        }

        $upcoming = LguEvent::create([
            'title' => 'Barangay assembly on waste segregation', 'venue' => 'Municipal Hall grounds',
            'description' => 'The MENRO explains the new waste segregation ordinance to community organizations.',
            'held_on' => now()->addDays(6)->toDateString(), 'created_by' => $admin->id,
        ]);
        $notice = NoticeSender::send($admin, "LGU event: {$upcoming->title}",
            "The LGU is holding {$upcoming->title} on {$upcoming->held_on->format('l, j F Y')} at {$upcoming->venue}.\n\n{$upcoming->description}\n\n"
            .'Attendance is recorded by the Desk Office, so you do not need to log this event as an activity.', 'accredited', null, false);
        $upcoming->update(['notice_id' => $notice?->id]);

        $this->command?->info('LGU events added: 3 held (attendance recorded), 1 announced.');
    }

    /** One application at the committee hearing gets a deferred hearing with remarks. */
    private function hearing(User $admin): void
    {
        $application = ApplicationModel::where('status', 'under_review')->whereDoesntHave('hearings')->orderBy('id')->first();
        if (! $application) {
            return;
        }
        $application->hearings()->create([
            'held_on' => now()->subDays(8)->toDateString(), 'committee' => 'Committee on Social Services', 'outcome' => 'deferred',
            'remarks' => 'Not reached on the agenda because of the budget hearing. To be heard at the next regular sitting.', 'recorded_by' => $admin->id,
        ]);
        $application->update(['hearing_outcome' => 'deferred']);
        $this->command?->info("Committee hearing (deferred) added to {$application->organization->name}'s application.");
    }

    /** Waiting activities whose photos test the on-device AI and the other checks. */
    private function aiTestActivities(User $admin, $organizations): void
    {
        if (ActivityPhoto::where('filename', 'like', 'demo-ai-%')->exists()) {
            return;
        }

        // Event photos 4-6: the full demo seed (DatabaseSeeder) uses 1-3, so these are new to the site.
        $event = fn (int $n) => public_path("images/events/cso{$n}.jpg");
        $lingayen = ['lat' => 16.0301, 'lng' => 120.2254];
        $phone = fn (string $date, string $time) => ['taken_at' => "{$date} {$time}", 'make' => 'samsung', 'model' => 'SM-A155F'] + $lingayen;
        $day = fn (int $daysAgo) => now()->subDays($daysAgo)->toDateString();

        $plans = [
            ['Coastal clean-up', 'Baywalk, Brgy. Pangapisan North', 2, 120, [
                ['jpg', DemoPhoto::jpeg($event(4), $phone($day(2), '08:40:12'))],
                ['jpg', DemoPhoto::jpeg($event(5), $phone($day(2), '09:15:48'))],
            ], true],
            ['Livelihood skills training', 'Barangay Hall', 3, 40, [
                ['jpg', DemoPhoto::jpeg($event(6), ['software' => 'Canva', 'taken_at' => now()->subDays(30)->format('Y-m-d').' 15:20:00'])],
            ], false],
            ['Tree planting', 'Agno River easement', 4, 80, [
                ['png', DemoPhoto::screenshot('Tree planting team')],
            ], false],
            ['Feeding program', 'Day care center', 4, 250, [
                ['jpg', DemoPhoto::documentPhoto()],
            ], false],
            ['Barangay assembly', 'Covered court', 1, 150, [
                ['jpg', DemoPhoto::jpeg($event(4), [], width: 520, quality: 55)],   // the clean-up's photo, re-saved
            ], false],
        ];

        foreach ($plans as $i => [$title, $venue, $daysAgo, $reached, $photos, $checkedIn]) {
            $organization = $organizations[$i % $organizations->count()];
            $date = now()->subDays($daysAgo);
            $activity = $organization->activities()->create([
                'title' => $title, 'venue' => $venue, 'activity_date' => $date->toDateString(), 'participants_estimate' => $reached,
                'description' => 'Organized by members for residents of Barangay '.$organization->barangay.'. (Demo data for testing the automated checks.)',
                'activity_source' => 'independent', 'status' => 'pending', 'logged_by' => $organization->user_id,
            ] + ($checkedIn ? ['checked_in_at' => $date->copy()->setTime(8, 45), 'check_in_accuracy' => 14, 'check_in_lat' => $lingayen['lat'], 'check_in_lng' => $lingayen['lng']] : []));

            // The sign-in sheet, with the date and title typed on it.
            $text = "ATTENDANCE / SIGN-IN SHEET. {$organization->name}. Activity: {$title}. Date: {$date->format('F j, Y')}. Venue: {$venue}.";
            $pdf = Pdf::setOption(['isFontSubsettingEnabled' => true])->loadView('pdf.sample-document', [
                'organization' => $organization, 'label' => 'Attendance / sign-in sheet', 'text' => $text,
            ])->output();
            $sheet = "activity-evidence/{$organization->id}/demo-ai-{$activity->id}.pdf";
            Storage::disk('local')->put($sheet, $pdf);
            $activity->update(['evidence_path' => $sheet, 'evidence_filename' => 'sign-in-sheet.pdf', 'evidence_mime' => 'application/pdf', 'evidence_hash' => hash('sha256', $pdf)]);

            foreach ($photos as $n => [$extension, $bytes]) {
                $path = "activity-photos/{$organization->id}/demo-ai-{$activity->id}-{$n}.{$extension}";
                Storage::disk('local')->put($path, $bytes);
                $real = Storage::disk('local')->path($path);
                $activity->photos()->create([
                    'path' => $path, 'filename' => "demo-ai-{$activity->id}-{$n}.{$extension}", 'mime' => $extension === 'png' ? 'image/png' : 'image/jpeg',
                    'hash' => hash('sha256', $bytes), 'phash' => ImageForensics::fingerprint($real),
                    'metadata' => ImageForensics::metadata($real) ?: null, 'captured_live' => $checkedIn && $n === 0,
                ]);
            }
            SheetChecks::run($activity->fresh(), $text);
        }

        $this->command?->info('Five waiting activities with test photos added. Open Verify activities and click "Analyze photos on this computer".');
    }
}
