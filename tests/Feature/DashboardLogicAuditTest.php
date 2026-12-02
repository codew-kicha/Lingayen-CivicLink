<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ApplicationModel;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\CommitteeHearingRecorded;
use App\Services\PerformanceScoreCalculator;
use Database\Seeders\DemoRefreshSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * The final dashboard logic audit (Dec 2026): every count opens the list it counts, the CSO's figures
 * use the same definitions as the score and the public pages, a renewal stays visible while the
 * accreditation is active, a hearing is recorded once, and the score's period follows approval.
 */
class DashboardLogicAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_admin_count_opens_the_list_it_counts(): void
    {
        $admin = User::factory()->admin()->create();
        Organization::factory()->accredited()->count(2)->create();
        Organization::factory()->count(3)->create(); // registered, not accredited
        ApplicationModel::factory()->create(['status' => 'submitted']);
        ApplicationModel::factory()->forHearing()->create();
        ApplicationModel::factory()->create(['status' => 'requirements_pending']); // with the organization, not the office

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee(route('admin.applications.index', ['status' => 'review']), false)
            ->assertSee(route('admin.organizations.index', ['status' => 'accredited']), false)
            ->assertSee('Informational only, not used for approval or renewal.');
        $counts = $response->viewData('counts');

        $this->actingAs($admin)->get(route('admin.applications.index', ['status' => 'review']))
            ->assertViewHas('applications', fn ($page) => $page->total() === $counts['awaiting_review'] && $counts['awaiting_review'] === 2);
        $this->actingAs($admin)->get(route('admin.organizations.index', ['status' => 'accredited']))
            ->assertViewHas('organizations', fn ($page) => $page->total() === $counts['active_accreditations'] && $counts['active_accreditations'] === 2);
    }

    public function test_the_cso_counts_verified_partner_activities_like_the_score_does(): void
    {
        $organization = Organization::factory()->accredited()->create();
        $host = Organization::factory()->accredited()->create();
        Activity::factory()->for($organization)->verified()->count(2)->create();
        Activity::factory()->for($organization)->create(); // pending: not counted
        Activity::factory()->for($host)->verified()->create()->partnerOrganizations()->attach($organization);

        $this->actingAs($organization->user)->get(route('cso.dashboard'))->assertOk()
            ->assertViewHas('verifiedActivities', 3)
            ->assertViewHas('verifiedAsPartner', 1)
            ->assertSee('1 as a partner');
    }

    public function test_a_renewal_filed_while_accredited_shows_beside_the_active_accreditation(): void
    {
        $organization = Organization::factory()->accredited()->create();
        ApplicationModel::factory()->for($organization)->create(['type' => 'renewal', 'status' => 'requirements_submitted', 'submitted_at' => now()]);

        $this->actingAs($organization->user)->get(route('cso.dashboard'))->assertOk()
            ->assertSee('Renewal in progress')
            ->assertSee('Requirements being validated')
            ->assertSee('Your current accreditation stays active while the renewal is processed.')
            ->assertSee('renewal filed')
            ->assertDontSee('Expired');
    }

    public function test_the_application_tile_says_the_phase_in_words(): void
    {
        $organization = Organization::factory()->create();
        ApplicationModel::factory()->for($organization)->create(['status' => 'requirements_submitted', 'submitted_at' => now()]);

        $this->actingAs($organization->user)->get(route('cso.dashboard'))->assertOk()
            ->assertSee('Validation')->assertSee('Requirements being validated')
            ->assertDontSee('Requirements_submitted')->assertDontSee('>Requirements submitted</p>', false);
    }

    public function test_a_rejected_activity_shows_the_offices_remarks_and_links_to_it(): void
    {
        $organization = Organization::factory()->accredited()->create();
        $activity = Activity::factory()->for($organization)->rejected()->create(['activity_date' => now()->toDateString()]);
        Activity::factory()->for($organization)->create();

        $this->actingAs($organization->user)->get(route('cso.dashboard'))->assertOk()
            ->assertSee('No supporting photographs or attendance sheet were provided.')
            ->assertSee(route('cso.activities.index', ['status' => 'rejected']).'#activity-'.$activity->id, false)
            ->assertSee('1 awaiting verification');
    }

    public function test_the_score_card_explains_its_four_parts_and_period(): void
    {
        $organization = Organization::factory()->accredited()->create();
        Activity::factory()->for($organization)->verified()->create(['activity_date' => now()->toDateString()]);
        app(PerformanceScoreCalculator::class)->recalculate($organization);

        $this->actingAs($organization->user)->get(route('cso.dashboard'))->assertOk()
            ->assertSee('Verified activities against a target of 12 a year.')
            ->assertSee('People reached by verified activities against 1,000 a year.')
            ->assertSee('Required documents on file and not expired.')
            ->assertSee('It does not affect accreditation or renewal decisions.');
    }

    public function test_the_same_hearing_sent_twice_is_recorded_and_notified_once(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $organization = Organization::factory()->create();
        $application = ApplicationModel::factory()->for($organization)->forHearing()->create();

        $this->recordHearing($application, 'deferred', $admin)->assertSessionHasNoErrors();
        $this->recordHearing($application, 'deferred', $admin)->assertSessionHasErrors('held_on');
        // A different outcome on the same date is a correction, and is kept.
        $this->recordHearing($application, 'favorable', $admin)->assertSessionHasNoErrors();

        $this->assertSame(['deferred', 'favorable'], $application->hearings()->pluck('outcome')->all());
        Notification::assertSentToTimes($organization->user, CommitteeHearingRecorded::class, 2);
    }

    public function test_approval_starts_the_score_for_the_new_term(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $organization = Organization::factory()->create();
        $application = ApplicationModel::factory()->for($organization)->heard()->create();

        $this->actingAs($admin)->post(route('admin.applications.approve', $application))->assertSessionHas('status');

        $score = $organization->performanceScores()->sole();
        $accreditation = $organization->accreditations()->where('status', 'active')->sole();
        $this->assertSame(
            [$accreditation->issued_at->toDateString(), $accreditation->expires_at->toDateString()],
            [$score->period_start->toDateString(), $score->period_end->toDateString()],
        );
    }

    public function test_the_analytics_page_and_excel_agree_for_a_custom_period(): void
    {
        $admin = User::factory()->admin()->create();
        $organization = Organization::factory()->accredited()->create();
        Activity::factory()->for($organization)->verified()->create(['activity_date' => now()->subDays(10)->toDateString(), 'participants_estimate' => 120]);
        Activity::factory()->for($organization)->verified()->create(['activity_date' => now()->subDays(200)->toDateString(), 'participants_estimate' => 80]);
        $period = ['from' => now()->subDays(30)->toDateString(), 'to' => now()->toDateString()];

        $summary = $this->actingAs($admin)->get(route('admin.analytics', $period))->assertOk()->viewData('summary');
        $sheet = IOFactory::load($this->actingAs($admin)->get(route('admin.analytics.excel', $period))->getFile()->getPathname())
            ->getSheetByName('Summary');
        $excel = collect($sheet->toArray())->mapWithKeys(fn ($row) => [$row[0] => $row[1]]);

        $this->assertSame([1, 120], [$summary['verifiedActivities'], $summary['residentsReached']]);
        $this->assertEquals($summary['verifiedActivities'], $excel['Verified activities in period']);
        $this->assertEquals($summary['residentsReached'], $excel['Residents reached in period']);
    }

    public function test_the_ai_checks_say_they_cannot_prove_a_photo_is_genuine(): void
    {
        Activity::factory()->for(Organization::factory()->accredited()->create())->create();

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.activities.index'))->assertOk()
            ->assertSee('they cannot prove a photo is genuine');
    }

    public function test_the_demo_refresh_adds_a_month_of_records_once(): void
    {
        Storage::fake('local');
        User::factory()->admin()->create();
        Organization::factory()->accredited()->count(7)->create();

        $this->seed(DemoRefreshSeeder::class);
        $counts = fn () => [Activity::count(), ApplicationModel::count(), User::count(), DatabaseNotification::count()];
        $after = $counts();
        $this->seed(DemoRefreshSeeder::class);

        $this->assertSame($after, $counts());
        $this->assertSame([6, 1, 2], [
            Activity::where('status', 'verified')->count(),
            Activity::where('status', 'rejected')->count(),
            Activity::where('status', 'pending')->whereNotNull('evidence_path')->count(),
        ]);
        $this->assertSame(['submitted', 'requirements_submitted', 'under_review', 'requirements_submitted'],
            ApplicationModel::whereIn('status', ApplicationModel::OPEN)->orderBy('id')->pluck('status')->all());
        $renewal = ApplicationModel::where('type', 'renewal')->sole();
        $this->assertTrue($renewal->organization->isAccredited());
        $this->actingAs($renewal->organization->user)->get(route('cso.dashboard'))->assertSee('Renewal in progress');
        $this->assertSame(10, Organization::has('performanceScores')->count());
    }
}
