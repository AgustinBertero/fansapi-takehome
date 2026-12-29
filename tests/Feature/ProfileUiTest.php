<?php

namespace Tests\Feature;

use App\Models\Profile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_list_uses_scout_search_and_shows_stored_data(): void
    {
        Profile::create([
            'username' => 'madison420ivy',
            'name' => 'Madison Ivy',
            'likes' => 121000,
            'revision' => 11,
            'last_attempt_status' => 'success',
            'last_success_at' => now(),
        ]);
        Profile::create([
            'username' => 'luna_art',
            'name' => 'Luna Art',
            'likes' => 50500,
            'revision' => 21,
            'last_attempt_status' => 'success',
            'last_success_at' => now(),
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('madison420ivy')
            ->assertSee('121000');

        $this->get('/?q=Luna')
            ->assertOk()
            ->assertSee('luna_art')
            ->assertDontSee('madison420ivy');

        $this->get('/profiles/madison420ivy')
            ->assertOk()
            ->assertSee('121000')
            ->assertSee('Last successful refresh');
    }
}
