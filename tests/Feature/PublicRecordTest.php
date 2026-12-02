<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\LguEvent;
use App\Models\Organization;
use App\Services\PublicRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The public figures (App\Services\PublicRecord) count one way everywhere: the home page agrees with
 * the directory, an LGU event counts once, a partner-tagged activity counts once, and participation
 * is labeled as added up per activity.
 */
class PublicRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_hidden_organizations_are_left_out_and_the_home_total_matches_the_directory(): void
    {
        Organization::factory()->accredited()->count(3)->create(['sector' => 'Youth']);
        Organization::factory()->accredited()->create(['sector' => 'Senior Citizens']);
        Organization::factory()->hidden()->accredited()->create(['sector' => 'Youth']);
        Organization::factory()->create();   // not accredited

        $figures = PublicRecord::figures();

        $this->assertSame(4, $figures['organizations']);
        $this->assertSame(4, array_sum(array_column(PublicRecord::sectors(), 'count')));
        $this->get(route('directory'))->assertViewHas('organizations', fn ($page) => $page->total() === $figures['organizations']);
        $this->get(route('home'))->assertSee('All 4 accredited organizations');
    }

    public function test_an_lgu_event_counts_once_and_not_as_logged_activities(): void
    {
        $organizations = Organization::factory()->accredited()->count(3)->create();
        $event = LguEvent::create(['title' => 'Coastal clean-up', 'description' => 'x', 'held_on' => now()->subDay(), 'created_by' => null]);
        foreach ($organizations as $organization) {
            Activity::factory()->verified()->for($organization)->create([
                'lgu_event_id' => $event->id, 'activity_source' => 'lgu_organized', 'participants_estimate' => null,
            ]);
        }

        $figures = PublicRecord::figures();

        $this->assertSame(1, $figures['lgu_events']);
        $this->assertSame(0, $figures['activities']);
        $this->assertSame(0, $figures['participation']);
    }

    public function test_a_partner_tagged_activity_counts_once_and_pending_ones_not_at_all(): void
    {
        [$lead, $partner] = Organization::factory()->accredited()->count(2)->create()->all();
        $activity = Activity::factory()->verified()->for($lead)->create(['participants_estimate' => 120, 'lgu_event_id' => null]);
        $activity->partnerOrganizations()->attach($partner->id);
        Activity::factory()->for($lead)->create(['status' => 'pending', 'participants_estimate' => 500]);

        $figures = PublicRecord::figures();

        $this->assertSame(1, $figures['activities']);
        $this->assertSame(120, $figures['participation']);
    }

    public function test_the_home_page_explains_what_each_figure_counts(): void
    {
        Organization::factory()->accredited()->create();

        $this->get(route('home'))->assertOk()
            ->assertSee('One event counts once, however many organizations attended.')
            ->assertSee('so a resident at two activities counts twice')
            ->assertSee('Where accredited organizations are based.');
    }
}
