<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\ApplicationModel;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Notifications\ActivityVerified;
use App\Notifications\ApplicationStatusChanged;
use App\Services\PerformanceScoreCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * A month's worth of fresh demo records, ADDED to what the live site already holds (nothing is
 * deleted, no existing record is changed), dated relative to the day it runs:
 *
 *   - verified activities from the last four weeks for six accredited organizations, one with a
 *     partner organization tagged, each with its "verified" notification (in the app only, no email);
 *   - one activity rejected with the office's remarks, and two waiting with sign-in sheets;
 *   - three new applicants, one at each office stage: form to validate, requirements to validate,
 *     and waiting for the committee hearing;
 *   - a renewal filed by an organization whose accreditation is still active;
 *   - performance scores recalculated for everyone.
 *
 * Run with: php artisan db:seed --class=DemoRefreshSeeder --force
 * On a live server it needs ALLOW_DEMO_DATA=true and DEMO_PASSWORD (for the three new accounts).
 * Running it twice adds nothing the second time.
 */
class DemoRefreshSeeder extends Seeder
{
    private const MARKER = 'demo.data_refreshed';

    public function run(): void
    {
        if (app()->isProduction() && ! config('app.allow_demo_data')) {
            throw new \RuntimeException('Refusing to add demo data in production. Set ALLOW_DEMO_DATA=true in .env for a demo site.');
        }
        if (AuditLog::where('action', self::MARKER)->exists()) {
            $this->command?->info('The demo refresh is already on this site. Nothing added.');

            return;
        }

        $admin = User::where('role', 'admin')->orderBy('id')->first();
        $organizations = Organization::whereNotNull('user_id')
            ->whereHas('accreditations', fn ($q) => $q->where('status', 'active'))
            ->whereDoesntHave('applications', fn ($q) => $q->whereIn('status', ApplicationModel::OPEN))
            ->orderBy('id')->get();
        if (! $admin || $organizations->count() < 7) {
            $this->command?->warn('Needs an admin and at least seven accredited organizations with accounts. Nothing added.');

            return;
        }

        DB::transaction(function () use ($admin, $organizations) {
            $this->recentActivities($admin, $organizations->take(6)->values());
            $this->newApplicants();
            $this->renewalWhileActive($organizations->last());
            AuditLog::record(self::MARKER, null, ['date' => now()->toDateString()], $admin);
        });

        $calculator = app(PerformanceScoreCalculator::class);
        Organization::each(fn (Organization $organization) => $calculator->recalculate($organization));

        $this->command?->info('Demo refresh added: recent activities, three applicants at each office stage, a renewal in progress. Scores recalculated.');
    }

    /** Six verified, one rejected with remarks, two waiting, all within the last four weeks. */
    private function recentActivities(User $admin, $organizations): void
    {
        $verified = [
            ['Coastal clean-up and mangrove check', 'Lingayen Baywalk', 3, 140],
            ['Free blood pressure screening', 'Barangay health station', 6, 85],
            ['Christmas gift-giving for day care children', 'Day care center', 9, 60],
            ['Disaster kit packing for flood-prone households', 'Covered court', 13, 210],
            ['Organic fertilizer demonstration', 'Communal farm', 18, 45],
            ['Road safety talk for tricycle drivers', 'TODA terminal', 24, 70],
        ];

        foreach ($verified as $i => [$title, $venue, $daysAgo, $reached]) {
            $organization = $organizations[$i];
            $activity = $this->activity($organization, $title, $venue, $daysAgo, $reached, [
                'status' => 'verified', 'verified_by' => $admin->id, 'verified_at' => now()->subDays(max($daysAgo - 2, 1)),
            ]);
            if ($i === 0) {
                // A joint activity: the partner is credited too once it is verified.
                $activity->partnerOrganizations()->attach($organizations[1]->id);
            }
            $organization->user?->notifyNow(new ActivityVerified($activity, ['database']), ['database']);
        }

        $rejected = $this->activity($organizations[2], 'Basketball league opening', 'Barangay court', 11, 300, [
            'status' => 'rejected', 'verified_by' => $admin->id, 'verified_at' => now()->subDays(8),
            'rejection_reason' => 'The sign-in sheet is from a different date (October), and the photos show a private event. Please log the activity again with the sign-in sheet from the day itself.',
        ]);
        $organizations[2]->user?->notifyNow(new ActivityVerified($rejected, ['database']), ['database']);

        foreach ([[3, 'Feeding program for senior citizens', 'Barangay hall', 2, 75], [4, 'Tree planting along the Agno dike', 'Agno River dike', 4, 50]] as [$index, $title, $venue, $daysAgo, $reached]) {
            $organization = $organizations[$index];
            $activity = $this->activity($organization, $title, $venue, $daysAgo, $reached, ['status' => 'pending']);
            $date = $activity->activity_date;
            $pdf = self::pdf($organization, 'Attendance / sign-in sheet',
                "ATTENDANCE / SIGN-IN SHEET. {$organization->name}. Activity: {$title}. Date: {$date->format('F j, Y')}. Venue: {$venue}.");
            $path = "activity-evidence/{$organization->id}/demo-refresh-{$activity->id}.pdf";
            Storage::disk('local')->put($path, $pdf);
            $activity->update(['evidence_path' => $path, 'evidence_filename' => 'sign-in-sheet.pdf', 'evidence_mime' => 'application/pdf', 'evidence_hash' => hash('sha256', $pdf)]);
        }
    }

    private function activity(Organization $organization, string $title, string $venue, int $daysAgo, int $reached, array $state): Activity
    {
        return $organization->activities()->create([
            'title' => $title, 'venue' => $venue, 'participants_estimate' => $reached,
            'activity_date' => now()->subDays($daysAgo)->toDateString(),
            'description' => "Organized by the members of {$organization->name} for residents of Barangay {$organization->barangay}.",
            'activity_source' => 'independent', 'logged_by' => $organization->user_id,
        ] + $state);
    }

    /** One new applicant at each stage that waits on the office. */
    private function newApplicants(): void
    {
        $password = Hash::make(DatabaseSeeder::password());
        // [email, last, first, middle, organization, sector, barangay, advocacy, status, days since filing]
        $applicants = [
            ['applicant.dec1@example.ph', 'Soriano', 'Kristine', 'Ferrer', 'Pangapisan Youth Volunteers', 'Independent Organizations', 'Pangapisan North',
                'Young volunteers who run reading sessions for children and join coastal clean-ups.', 'submitted', 2],
            ['applicant.dec2@example.ph', 'Mamaril', 'Edna', 'Rosario', "Domalandan Mothers' Club", "KALIPI (Women's)", 'Domalandan Center',
                'Mothers organizing nutrition classes, a savings group and livelihood training in Domalandan.', 'requirements_submitted', 12],
            ['applicant.dec3@example.ph', 'Biagtan', 'Ramon', 'Quinto', 'Sabangan Fisherfolk Association', 'Farmers and Fisherfolks', 'Sabangan',
                'Small-scale fishers in Sabangan working together on fair prices and protecting the fishing grounds.', 'under_review', 20],
        ];

        foreach ($applicants as [$email, $last, $first, $middle, $name, $sector, $barangay, $advocacy, $status, $days]) {
            if (User::where('email', $email)->exists()) {
                continue;
            }
            $user = User::create([
                'name' => "{$first} {$last}", 'last_name' => $last, 'first_name' => $first, 'middle_name' => $middle,
                'email' => $email, 'phone' => '+639171234'.substr((string) crc32($email), -3), 'password' => $password, 'role' => 'cso_rep',
            ]);
            $user->forceFill(['email_verified_at' => now()->subDays($days + 1)])->save();

            $organization = Organization::create([
                'user_id' => $user->id, 'name' => $name, 'sector' => $sector, 'barangay' => $barangay, 'advocacy' => $advocacy,
                'org_chart' => "President\nVice President\nSecretary\nTreasurer", 'public_visibility' => true,
            ]);
            $organization->members()->create([
                'last_name' => $last, 'first_name' => $first, 'middle_name' => $middle, 'position' => OrganizationMember::REPRESENTATIVE,
                'contact_number' => '0917 123 4'.substr((string) crc32($email), -3), 'email' => $email,
            ]);
            foreach ([['Dela Cruz', 'Maria', 'President'], ['Santos', 'Jerome', 'Secretary'], ['Reyes', 'Liza', 'Treasurer'], ['Garcia', 'Noel', 'Auditor']] as [$l, $f, $position]) {
                $organization->members()->create(['last_name' => $l, 'first_name' => $f, 'position' => $position, 'contact_number' => '0918 555 0'.rand(100, 999)]);
            }

            $filed = now()->subDays($days);
            $application = $organization->applications()->create([
                'type' => 'new', 'status' => $status, 'submission_channel' => 'online', 'submitted_by' => $user->id, 'submitted_at' => $filed,
                'form_approved_at' => $status === 'submitted' ? null : $filed->copy()->addDays(3),
                'requirements_submitted_at' => $status === 'submitted' ? null : $filed->copy()->addDays(6),
            ]);
            // Before the form is approved only the two documents made online exist.
            DatabaseSeeder::documents($organization, $application, only: $status === 'submitted' ? ['accreditation_form', 'officers_members_list'] : null);

            if ($status === 'under_review') {
                $user->notifyNow(new ApplicationStatusChanged($application), ['database']);
            }
        }
    }

    /** An accredited organization files its renewal early; its accreditation stays active meanwhile. */
    private function renewalWhileActive(Organization $organization): void
    {
        $filed = now()->subDays(5);
        $application = $organization->applications()->create([
            'type' => 'renewal', 'status' => 'requirements_submitted', 'submission_channel' => 'online',
            'submitted_by' => $organization->user_id, 'submitted_at' => $filed,
            'form_approved_at' => $filed->copy()->addDay(), 'requirements_submitted_at' => $filed->copy()->addDays(2),
        ]);
        DatabaseSeeder::documents($organization, $application);
    }

    private static function pdf(Organization $organization, string $label, string $text): string
    {
        return Pdf::setOption(['isFontSubsettingEnabled' => true])
            ->loadView('pdf.sample-document', ['organization' => $organization, 'label' => $label, 'text' => $text])->output();
    }
}
