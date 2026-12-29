<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\ProfileRefreshAttempt;
use App\Services\OnlyFans\OnlyFansClient;
use App\Services\OnlyFans\ProfileRefresher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOnlyFansClient;
use Tests\TestCase;

class ResponseFormatRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function seedProfile(array $overrides = []): Profile
    {
        return Profile::create(array_merge([
            'username' => 'madison420ivy',
            'upstream_id' => 48201934,
            'name' => 'Madison Ivy',
            'likes' => 120000,
            'revision' => 10,
            'payload' => ['username' => 'madison420ivy', 'likes' => 120000, 'revision' => 10],
            'last_success_at' => now()->subDay(),
            'failure_count' => 0,
        ], $overrides));
    }

    private function refreshWith(array $response, string $jobId = 'job-1'): \App\Services\OnlyFans\RefreshAttemptResult
    {
        $fake = new FakeOnlyFansClient([$response]);
        $this->app->instance(OnlyFansClient::class, $fake);

        return $this->app->make(ProfileRefresher::class)->refresh('madison420ivy', $jobId, 1, now()->timestamp);
    }

    public function test_legacy_top_level_likes_format_is_accepted(): void
    {
        $this->seedProfile([
            'likes' => 110000,
            'revision' => 9,
            'payload' => ['username' => 'madison420ivy', 'likes' => 110000, 'revision' => 9],
        ]);

        $result = $this->refreshWith([
            'username' => 'madison420ivy',
            'likes' => 120000,
            'revision' => 10,
            'name' => 'Madison Ivy',
        ]);

        $profile = Profile::where('username', 'madison420ivy')->firstOrFail();
        $this->assertSame('success', $result->outcome);
        $this->assertTrue($result->accepted);
        $this->assertSame(120000, $profile->likes);
        $this->assertSame(10, $profile->revision);
    }

    public function test_nested_profile_likes_format_is_accepted_and_stored(): void
    {
        $this->seedProfile();

        $result = $this->refreshWith([
            'username' => 'madison420ivy',
            'name' => 'Madison Ivy',
            'profile' => ['likes' => 121000],
            'revision' => 11,
        ]);

        $profile = Profile::where('username', 'madison420ivy')->firstOrFail();
        $this->assertSame('success', $result->outcome, 'Incident bug: nested profile.likes was read as missing and defaulted to 0.');
        $this->assertSame(121000, $profile->likes);
        $this->assertSame(11, $profile->revision);
        $this->assertSame('Madison Ivy', $profile->name);
    }

    public function test_missing_likes_is_invalid_and_preserves_last_valid_profile(): void
    {
        $oldSuccess = now()->subDay()->startOfSecond();
        $this->seedProfile(['last_success_at' => $oldSuccess]);

        $result = $this->refreshWith([
            'username' => 'madison420ivy',
            'name' => 'Changed Name',
            'revision' => 11,
        ]);

        $profile = Profile::where('username', 'madison420ivy')->firstOrFail();
        $this->assertSame('invalid_response', $result->outcome);
        $this->assertFalse($result->accepted);
        $this->assertSame(120000, $profile->likes);
        $this->assertSame(10, $profile->revision);
        $this->assertSame('Madison Ivy', $profile->name);
        $this->assertTrue($profile->last_success_at->equalTo($oldSuccess));
        $this->assertSame('invalid_response', $profile->last_attempt_status);
        $this->assertNotNull($profile->last_attempt_error);
        $this->assertSame(1, ProfileRefreshAttempt::where('outcome', 'invalid_response')->count());
    }

    public function test_explicit_zero_likes_is_valid(): void
    {
        $this->seedProfile();

        $result = $this->refreshWith([
            'username' => 'madison420ivy',
            'profile' => ['likes' => 0],
            'revision' => 11,
        ]);

        $profile = Profile::where('username', 'madison420ivy')->firstOrFail();
        $this->assertSame('success', $result->outcome);
        $this->assertSame(0, $profile->likes);
        $this->assertSame(11, $profile->revision);
    }

    public function test_negative_and_non_numeric_likes_are_rejected(): void
    {
        foreach ([-1, '120000', 'many', 12.5, null, true, ['x']] as $invalidLikes) {
            $this->seedProfile([
                'likes' => 120000,
                'revision' => 10,
                'last_success_at' => now()->subDay(),
            ]);

            $result = $this->refreshWith([
                'username' => 'madison420ivy',
                'likes' => $invalidLikes,
                'revision' => 11,
            ], 'job-'.md5(json_encode($invalidLikes)));

            $profile = Profile::where('username', 'madison420ivy')->firstOrFail();
            $this->assertSame('invalid_response', $result->outcome, 'Rejected invalid likes: '.var_export($invalidLikes, true));
            $this->assertSame(120000, $profile->likes);
            $this->assertSame(10, $profile->revision);

            ProfileRefreshAttempt::query()->delete();
            Profile::query()->delete();
        }
    }
}
