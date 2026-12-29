<?php

namespace Tests\Feature;

use App\Jobs\RefreshProfileJob;
use App\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CadenceAndSchedulingTest extends TestCase
{
    use RefreshDatabase;

    public function test_cadence_boundary_exactly_100000_belongs_to_72h_group(): void
    {
        $this->assertSame(24, Profile::intervalHours(100001));
        $this->assertSame(24, Profile::intervalHours(120000));
        $this->assertSame(72, Profile::intervalHours(100000));
        $this->assertSame(72, Profile::intervalHours(99999));
        $this->assertSame(72, Profile::intervalHours(0));
        $this->assertSame(72, Profile::intervalHours(null));
    }

    public function test_scheduler_dispatches_due_profiles_once_and_skips_pending_duplicates(): void
    {
        Queue::fake();

        Profile::create([
            'username' => 'due_user',
            'likes' => 50000,
            'revision' => 1,
            'next_refresh_at' => now()->subMinute(),
        ]);
        Profile::create([
            'username' => 'future_user',
            'likes' => 50000,
            'revision' => 1,
            'next_refresh_at' => now()->addHour(),
        ]);

        $this->artisan('profiles:dispatch-due')->assertSuccessful();
        $this->artisan('profiles:dispatch-due')->assertSuccessful();

        Queue::assertPushed(RefreshProfileJob::class, 1);
        Queue::assertPushed(RefreshProfileJob::class, fn (RefreshProfileJob $job) => $job->username === 'due_user');
    }

    public function test_scout_database_search_returns_matching_profiles(): void
    {
        Profile::create([
            'username' => 'madison420ivy',
            'name' => 'Madison Ivy',
            'display_name' => 'Madison Ivy',
            'likes' => 120000,
            'revision' => 10,
        ]);
        Profile::create([
            'username' => 'luna_art',
            'name' => 'Luna Art',
            'likes' => 50000,
            'revision' => 20,
        ]);

        $results = Profile::search('Madison')->get();

        $this->assertCount(1, $results);
        $this->assertSame('madison420ivy', $results->first()->username);
    }
}
