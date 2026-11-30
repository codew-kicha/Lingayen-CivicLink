<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Activity;
use App\Models\LguEvent;
use App\Models\Organization;
use App\Models\User;
use App\Services\ReportData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dates without a time of day (App\Casts\DateOnly): stored as "2026-11-22" on every database, so a
 * query bounded by a plain date includes that day. The tests run on SQLite, where Laravel's `date`
 * cast used to store "2026-11-22 00:00:00" and such queries left the day out.
 */
class DateHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_dates_are_stored_without_a_time(): void
    {
        $activity = Activity::factory()->create(['activity_date' => now()->toDateString()]);
        $event = LguEvent::create(['title' => 'Assembly', 'description' => 'x', 'held_on' => now(), 'created_by' => null]);

        $this->assertSame(now()->toDateString(), DB::table('activities')->where('id', $activity->id)->value('activity_date'));
        $this->assertSame(now()->toDateString(), DB::table('lgu_events')->where('id', $event->id)->value('held_on'));
        // Read back as a Carbon at the start of the day, and a copy changed elsewhere never changes the model.
        $this->assertTrue($activity->fresh()->activity_date->isToday());
        $activity->activity_date->addDays(5);
        $this->assertTrue($activity->activity_date->isToday());
    }

    public function test_the_last_day_of_a_period_counts_in_the_analytics(): void
    {
        Activity::factory()->verified()->create(['activity_date' => now()->toDateString(), 'activity_source' => 'independent']);

        $summary = (new ReportData(now()->subMonth(), now()))->summary();

        $this->assertSame(1, $summary['independent']);
    }

    public function test_the_app_runs_on_philippine_time_and_old_times_move_forward_eight_hours(): void
    {
        $this->assertSame('Asia/Manila', config('app.timezone'));

        $activity = Activity::factory()->create(['activity_date' => '2026-11-20']);
        DB::table('activities')->where('id', $activity->id)->update(['created_at' => '2026-11-20 01:30:00']);

        (include database_path('migrations/2026_11_30_120000_store_times_in_philippine_time.php'))->up();

        $row = DB::table('activities')->where('id', $activity->id)->first(['created_at', 'activity_date']);
        $this->assertSame(['2026-11-20 09:30:00', '2026-11-20'], [$row->created_at, $row->activity_date]);
    }

    public function test_times_move_only_once_when_the_server_holds_other_databases_with_the_same_tables(): void
    {
        // A MySQL server with other apps' databases (each with a users table) is modelled by an
        // SQLite connection with a second database attached that has the same table.
        config(['database.connections.shared_server' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('shared_server');
        try {
            DB::statement('create table users (id integer primary key, created_at datetime)');
            DB::statement("attach database ':memory:' as other_app");
            DB::statement('create table other_app.users (id integer primary key, created_at datetime)');
            DB::table('users')->insert(['id' => 1, 'created_at' => '2026-11-20 01:30:00']);
            DB::statement("insert into other_app.users (id, created_at) values (1, '2026-11-20 01:30:00')");

            (include database_path('migrations/2026_11_30_120000_store_times_in_philippine_time.php'))->up();

            $this->assertSame('2026-11-20 09:30:00', DB::table('users')->value('created_at'));
            $this->assertSame('2026-11-20 01:30:00', DB::selectOne('select created_at from other_app.users')->created_at, 'Another database is never changed.');
        } finally {
            DB::setDefaultConnection($default);
            DB::purge('shared_server');
        }
    }

    public function test_an_accreditation_expiring_today_counts_as_expiring(): void
    {
        $organization = Organization::factory()->accredited()->create(['name' => 'Ends Today Circle']);
        $organization->accreditations()->update(['expires_at' => today()->toDateString()]);

        $this->assertSame(1, Accreditation::expiringWithin(90)->count());
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.dashboard'))->assertSee('Ends Today Circle');
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.organizations.index', ['status' => 'expiring']))->assertSee('Ends Today Circle');
    }
}
