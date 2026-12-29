<?php

namespace Tests\Feature;

use Tests\TestCase;

class IncidentReproductionCommandTest extends TestCase
{
    public function test_incident_reproduce_command_shows_legacy_handler_behavior(): void
    {
        $this->artisan('incident:reproduce')
            ->expectsOutputToContain('INCIDENT REPRODUCTION')
            ->expectsOutputToContain('likes=120000')
            ->expectsOutputToContain('likes=0')
            ->assertSuccessful();
    }
}
