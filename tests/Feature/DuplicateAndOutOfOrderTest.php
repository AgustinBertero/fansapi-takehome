<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Services\OnlyFans\OnlyFansClient;
use App\Services\OnlyFans\ProfileRefresher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOnlyFansClient;
use Tests\TestCase;

class DuplicateAndOutOfOrderTest extends TestCase
{
    use RefreshDatabase;

    private function refresher(array $responses): ProfileRefresher
    {
        $this->app->instance(OnlyFansClient::class, new FakeOnlyFansClient($responses));

        return $this->app->make(ProfileRefresher::class);
    }

    public function test_duplicate_execution_does_not_create_duplicate_profiles_or_refresh_twice(): void
    {
        $response = [
            'username' => 'madison420ivy',
            'name' => 'Madison Ivy',
            'profile' => ['likes' => 121000],
            'revision' => 11,
        ];

        $first = $this->refresher([$response])->refresh('madison420ivy', 'job-1', 1, now()->timestamp);
        $this->assertSame('success', $first->outcome);
        $profileAfterFirst = Profile::where('username', 'madison420ivy')->firstOrFail();
        $firstSuccessAt = $profileAfterFirst->last_success_at->copy();

        $second = $this->refresher([$response])->refresh('madison420ivy', 'job-1', 2, now()->timestamp);

        $this->assertSame(1, Profile::where('username', 'madison420ivy')->count(), 'Duplicate execution must not create another profile row.');
        $this->assertSame('duplicate', $second->outcome);
        $this->assertFalse($second->accepted);
        $this->assertSame(121000, $profileAfterFirst->fresh()->likes);
        $this->assertSame(11, $profileAfterFirst->fresh()->revision);
        $this->assertTrue($profileAfterFirst->fresh()->last_success_at->equalTo($firstSuccessAt));
    }

    public function test_late_response_with_older_revision_does_not_overwrite_newer_data(): void
    {
        $profile = Profile::create([
            'username' => 'madison420ivy',
            'name' => 'Madison Ivy',
            'likes' => 121000,
            'revision' => 11,
            'payload' => ['username' => 'madison420ivy', 'profile' => ['likes' => 121000], 'revision' => 11],
            'last_success_at' => now()->subHour(),
        ]);

        $result = $this->refresher([[
            'username' => 'madison420ivy',
            'name' => 'Old Name',
            'likes' => 120000,
            'revision' => 10,
        ]])->refresh('madison420ivy', 'job-late', 1, now()->timestamp);

        $fresh = $profile->fresh();
        $this->assertSame('stale', $result->outcome);
        $this->assertFalse($result->accepted);
        $this->assertSame(121000, $fresh->likes);
        $this->assertSame(11, $fresh->revision);
        $this->assertSame('Madison Ivy', $fresh->name);
        $this->assertSame('stale', $fresh->last_attempt_status);
    }

    public function test_two_different_profiles_are_stored_independently(): void
    {
        $this->app->instance(OnlyFansClient::class, new FakeOnlyFansClient([
            ['username' => 'madison420ivy', 'profile' => ['likes' => 121000], 'revision' => 11],
            ['username' => 'luna_art', 'profile' => ['likes' => 50500], 'revision' => 21],
        ]));

        $refresher = $this->app->make(ProfileRefresher::class);
        $refresher->refresh('madison420ivy', 'job-a', 1, now()->timestamp);
        $refresher->refresh('luna_art', 'job-b', 1, now()->timestamp);

        $this->assertSame(2, Profile::count());
        $this->assertDatabaseHas('profiles', ['username' => 'madison420ivy', 'likes' => 121000, 'revision' => 11]);
        $this->assertDatabaseHas('profiles', ['username' => 'luna_art', 'likes' => 50500, 'revision' => 21]);
    }
}
