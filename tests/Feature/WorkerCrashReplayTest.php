<?php

namespace Tests\Feature;

use App\Jobs\RefreshProfileJob;
use App\Models\Profile;
use App\Models\ProfileRefreshAttempt;
use App\Services\OnlyFans\OnlyFansClient;
use App\Services\OnlyFans\ProfileRefresher;
use App\Services\OnlyFans\RefreshRetryPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOnlyFansClient;
use Tests\TestCase;

class WorkerCrashReplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_replaying_a_job_after_database_write_before_ack_is_idempotent(): void
    {
        Profile::create([
            'username' => 'madison420ivy',
            'name' => 'Madison Ivy',
            'likes' => 120000,
            'revision' => 10,
            'payload' => ['username' => 'madison420ivy', 'likes' => 120000, 'revision' => 10],
            'last_success_at' => now()->subDay(),
        ]);

        $response = [
            'username' => 'madison420ivy',
            'name' => 'Madison Ivy',
            'profile' => ['likes' => 121000],
            'revision' => 11,
        ];

        $this->app->instance(OnlyFansClient::class, new FakeOnlyFansClient([$response]));
        $refresher = $this->app->make(ProfileRefresher::class);

        $job = new RefreshProfileJob('madison420ivy', 'crashed-job-id', now()->timestamp);

        // Worker processes the job and commits the database write...
        $job->handle($refresher, new RefreshRetryPolicy());
        $afterFirst = Profile::where('username', 'madison420ivy')->firstOrFail();

        // ...then dies before acknowledging, so Redis hands the exact same job payload out again.
        $job->handle($refresher, new RefreshRetryPolicy());

        $profile = Profile::where('username', 'madison420ivy')->firstOrFail();
        $this->assertSame(1, Profile::count());
        $this->assertSame(121000, $profile->likes);
        $this->assertSame(11, $profile->revision);
        $this->assertTrue($profile->last_success_at->equalTo($afterFirst->last_success_at));
        $this->assertSame(2, ProfileRefreshAttempt::where('job_id', 'crashed-job-id')->count());
        $this->assertDatabaseHas('profile_refresh_attempts', ['job_id' => 'crashed-job-id', 'outcome' => 'success']);
        $this->assertDatabaseHas('profile_refresh_attempts', ['job_id' => 'crashed-job-id', 'outcome' => 'duplicate']);
    }
}
