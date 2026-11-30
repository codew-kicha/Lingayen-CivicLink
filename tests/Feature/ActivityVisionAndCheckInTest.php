<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\Support\DemoPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Free emerging-tech verification: the office's browser runs on-device AI on activity photos and
 * sends back what it found (the server turns it into findings), and a representative can check in
 * live during an activity (the phone's location and a camera photo, on the server's clock).
 */
class ActivityVisionAndCheckInTest extends TestCase
{
    use RefreshDatabase;

    private const LINGAYEN = ['lat' => '16.030100', 'lng' => '120.225400', 'accuracy' => '12'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function rep(): User
    {
        return Organization::factory()->accredited()->create()->user;
    }

    private function photo(int $seed = 1): UploadedFile
    {
        return UploadedFile::fake()->createWithContent("photo-{$seed}.jpg", DemoPhoto::jpeg(null, [], seed: $seed));
    }

    private function checkIn(User $rep, array $overrides = [])
    {
        return $this->actingAs($rep)->post(route('cso.activities.check-in'), $overrides + [
            'title' => 'Coastal clean-up', 'venue' => 'Baywalk', 'photo' => $this->photo(),
        ] + self::LINGAYEN);
    }

    // Live on-site check-in

    public function test_a_live_check_in_starts_the_activity_with_the_server_time_place_and_photo(): void
    {
        $this->travelTo(now()->setTime(9, 41));
        $rep = $this->rep();

        $this->checkIn($rep)->assertRedirect(route('cso.activities.index'))->assertSessionHas('status');

        $activity = Activity::sole();
        $this->assertSame(['pending', 'independent', now()->toDateString(), 16.0301, 12],
            [$activity->status, $activity->activity_source, $activity->activity_date->toDateString(), $activity->check_in_lat, $activity->check_in_accuracy]);
        $this->assertTrue($activity->checked_in_at->equalTo(now()));
        $this->assertTrue($activity->photos()->sole()->captured_live);
        $this->assertContains('Checked in on site at 9:41 AM on the activity date, with a live photo (server clock).', $activity->checkConfirmations());
        $this->assertContains('Check-in location is in Lingayen (±12 m).', $activity->checkConfirmations());
        $this->assertDatabaseHas('audit_logs', ['action' => 'activity.checked_in']);

        // It's in the list as checked in, and the office sees the place and time.
        $this->actingAs($rep)->get(route('cso.activities.index'))->assertSee('Checked in on site');
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.activities.index'))
            ->assertSee('Checked in on site '.now()->format('d M Y').', 9:41 AM', false)->assertSee('Taken live at check-in', false);
    }

    public function test_check_in_findings_far_away_without_location_or_on_another_day(): void
    {
        $rep = $this->rep();

        $this->checkIn($rep, ['lat' => '14.599500', 'lng' => '120.984200']);
        $this->assertCount(1, preg_grep('/^Checked in 1\d\d km from Lingayen\.$/', Activity::latest('id')->first()->checkFindings()));

        $this->checkIn($rep, ['lat' => '', 'lng' => '', 'accuracy' => '', 'photo' => $this->photo(2)]);
        $this->assertContains('Checked in without sharing the location.', Activity::latest('id')->first()->checkFindings());

        // Editing it later keeps the check-in; moving the date away from the check-in day is noticed.
        $activity = Activity::latest('id')->first();
        $this->actingAs($rep)->put(route('cso.activities.update', $activity), [
            'title' => 'Coastal clean-up', 'description' => 'Members cleared the shoreline.', 'activity_date' => now()->subDays(5)->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($activity->fresh()->checked_in_at);
        $this->assertContains('Checked in on site on '.now()->format('d M Y').', not on the activity date.', $activity->fresh()->checkFindings());
    }

    public function test_check_in_needs_an_accredited_organization_a_photo_and_a_place_in_the_philippines(): void
    {
        $unaccredited = Organization::factory()->create()->user;
        $this->checkIn($unaccredited)->assertForbidden();

        $rep = $this->rep();
        $this->checkIn($rep, ['photo' => null])->assertSessionHasErrors('photo');
        $this->checkIn($rep, ['lat' => '35.6762', 'lng' => '139.6503'])->assertSessionHasErrors(['lat', 'lng']);
        $this->assertSame(0, Activity::count());
    }

    // On-device AI

    private function loggedWithPhotos(User $rep, array $extra = []): Activity
    {
        $this->actingAs($rep)->post(route('cso.activities.store'), $extra + [
            'title' => 'Coastal clean-up', 'description' => 'Members cleared the shoreline.', 'activity_date' => now()->subDays(2)->toDateString(),
            'participants_estimate' => 30, 'evidence' => UploadedFile::fake()->createWithContent('sheet.pdf', 'sheet-'.uniqid()),
            'photos' => [$this->photo(1), $this->photo(2)],
        ])->assertSessionHasNoErrors();

        return Activity::latest('id')->firstOrFail();
    }

    public function test_the_ai_results_become_findings_and_keep_the_sheet_checks(): void
    {
        $admin = User::factory()->admin()->create();
        $activity = $this->loggedWithPhotos($this->rep(), [
            'participants_estimate' => 400,
            'evidence_text' => 'ATTENDANCE SHEET. Coastal clean-up. '.now()->subDays(2)->format('F j, Y').'. Names: Juan, Maria, Pedro.',
        ]);
        [$first, $second] = $activity->photos()->get()->all();

        $answer = $this->actingAs($admin)->postJson(route('admin.activities.vision', $activity), ['photos' => [
            ['id' => $first->id, 'match' => 0.81, 'label' => 'activity', 'other' => 'poster', 'people' => 12],
            // A screenshot containing a photo of people still scores about 0.4-0.6; below 0.6 it is flagged.
            ['id' => $second->id, 'match' => 0.43, 'label' => 'community', 'other' => 'screenshot', 'people' => 0],
        ]])->assertOk()->json();

        $this->assertContains('Photo 1 matches “Coastal clean-up” (on-device AI, 81%).', $answer['confirmations']);
        $this->assertContains('Photo 2 may not show the activity; it looks most like a screenshot (on-device AI, 43% match).', $answer['findings']);
        $this->assertContains('The photos show about 12 people; the activity reports 400 residents reached.', $answer['findings']);
        // The sheet-text check from upload is still there.
        $this->assertContains("The sheet shows the activity's date or title.", $answer['confirmations']);
        // 100 - 2 × 5 (no camera data) - 20 (screenshot) - 10 (people versus reach) = 60: Needs review.
        $this->assertSame([60, 'review'], [$answer['score'], $answer['check']]);
    }

    public function test_only_the_office_sends_ai_results_for_the_activitys_own_photos(): void
    {
        $rep = $this->rep();
        $activity = $this->loggedWithPhotos($rep);
        $other = $this->loggedWithPhotos($rep);
        $result = fn ($photo) => ['id' => $photo->id, 'match' => 0.9, 'label' => 'activity', 'other' => 'poster', 'people' => 20];

        $this->actingAs($rep)->postJson(route('admin.activities.vision', $activity), ['photos' => [$result($activity->photos()->first())]])->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->postJson(route('admin.activities.vision', $activity), ['photos' => [$result($other->photos()->first())]])
            ->assertUnprocessable()->assertJsonValidationErrors('photos.0.id');
        $this->actingAs($admin)->postJson(route('admin.activities.vision', $activity), ['photos' => [['id' => $activity->photos()->first()->id, 'match' => 2, 'label' => 'robot', 'other' => 'activity', 'people' => -1]]])
            ->assertJsonValidationErrors(['photos.0.match', 'photos.0.label', 'photos.0.other', 'photos.0.people']);
        $this->assertNull($activity->photos()->first()->vision);
    }

    public function test_the_queue_lists_waiting_photos_not_yet_analyzed(): void
    {
        $admin = User::factory()->admin()->create();
        $rep = $this->rep();
        $waiting = $this->loggedWithPhotos($rep, ['title' => 'Tree planting']);
        $analyzed = $this->loggedWithPhotos($rep, ['title' => 'Feeding program']);
        $analyzed->photos()->update(['vision' => json_encode(['match' => 0.9, 'label' => 'activity', 'people' => 9]), 'vision_at' => now()]);

        $queue = $this->actingAs($admin)->getJson(route('admin.activities.vision-queue'))->assertOk()->json();

        $this->assertSame(['Tree planting'], array_column($queue['activities'], 'title'));
        $this->assertCount(2, $queue['activities'][0]['photos']);
        $this->assertSame('a screenshot of a phone or computer screen', $queue['prompts']['screenshot']);
        $this->actingAs($admin)->get(route('admin.activities.index'))->assertSee('Analyze photos on this computer (1)');
        $this->actingAs($rep)->getJson(route('admin.activities.vision-queue'))->assertForbidden();
    }
}
