<?php

namespace App\Console\Commands;

use App\Exceptions\Upstream\RateLimitedException;
use App\Exceptions\Upstream\TransientUpstreamException;
use Illuminate\Console\Command;

/**
 * Demo-only reproduction of the pre-fix handler behavior described in the incident.
 * The production path never calls this class; it exists so the failure can be shown
 * live during the walkthrough without reverting the fix.
 */
class ReproduceIncident extends Command
{
    protected $signature = 'incident:reproduce';

    protected $description = 'Reproduce and print the legacy broken handler behavior for each incident case (demo only, no DB writes)';

    public function handle(): int
    {
        $cases = [
            'Legacy format (rev 10)' => ['username' => 'madison420ivy', 'likes' => 120000, 'revision' => 10],
            'Changed nested format (rev 11)' => ['username' => 'madison420ivy', 'profile' => ['likes' => 121000], 'revision' => 11],
            'Missing likes (rev 11)' => ['username' => 'madison420ivy', 'name' => 'Madison Ivy', 'revision' => 11],
            'HTTP 429 without Retry-After' => new RateLimitedException('HTTP 429 rate limited', null),
            'HTTP 500 empty body' => new TransientUpstreamException('HTTP 500 empty body', 500),
        ];

        $rows = [];
        foreach ($cases as $label => $input) {
            $payload = $input instanceof \Throwable ? [] : $input;

            // Exactly the incident logic: top-level likes ?? 0, revision ?? 0, any failure -> empty success.
            $likes = is_numeric($payload['likes'] ?? null) ? (int) $payload['likes'] : 0;
            $revision = is_numeric($payload['revision'] ?? null) ? (int) $payload['revision'] : 0;

            $rows[] = [$label, 'likes='.$likes, 'revision='.$revision, 'status=success'];
        }

        $this->line('INCIDENT REPRODUCTION — legacy broken handler (pre-fix behavior, no writes)');
        $this->table(['Upstream case', 'Stored likes', 'Stored revision', 'Recorded result'], $rows);
        $this->line('All five cases were marked successful; nested/missing/failed responses erased the last valid 120000 likes.');

        return self::SUCCESS;
    }
}
