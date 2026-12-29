<?php

namespace App\Console\Commands;

use App\Jobs\RefreshProfileJob;
use App\Models\Profile;
use App\Models\ProfileRefreshAttempt;
use App\Services\OnlyFans\SimulatedOnlyFansClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class RunWorkload extends Command
{
    protected $signature = 'workload:run
        {--burst=8 : Duplicate refresh requests to dispatch per account}
        {--timeout=90 : Maximum seconds to wait for queue to drain}';

    protected $description = 'Reset local demo data and run a repeatable two-account refresh workload (destructive, local only)';

    public function handle(SimulatedOnlyFansClient $simulator): int
    {
        if (! app()->environment(['local', 'testing']) || config('services.onlyfans.driver') !== 'simulator') {
            $this->error('workload:run only runs locally with ONLYFANS_DRIVER=simulator.');

            return self::FAILURE;
        }

        $burst = max(1, (int) $this->option('burst'));
        $timeout = max(5, (int) $this->option('timeout'));

        // Destructive local reset: profiles/attempts/failed jobs, Redis queue, simulator counters and locks.
        ProfileRefreshAttempt::query()->delete();
        Profile::query()->delete();
        DB::table('failed_jobs')->delete();
        Queue::connection('redis')->clear('default');
        Cache::flush();
        $simulator->resetState();

        Profile::create([
            'username' => 'madison420ivy',
            'upstream_id' => 48201934,
            'name' => 'Madison Ivy',
            'display_name' => 'Madison Ivy',
            'likes' => 120000,
            'revision' => 10,
            'payload' => ['username' => 'madison420ivy', 'likes' => 120000, 'revision' => 10],
            'last_success_at' => now()->subHours(25),
            'failure_count' => 0,
            'next_refresh_at' => now()->subHour(),
        ]);

        Profile::create([
            'username' => 'luna_art',
            'upstream_id' => 71930452,
            'name' => 'Luna Art',
            'display_name' => 'Luna Art Studio',
            'likes' => 50000,
            'revision' => 20,
            'payload' => ['username' => 'luna_art', 'likes' => 50000, 'revision' => 20],
            'last_success_at' => now()->subHours(73),
            'failure_count' => 0,
            'next_refresh_at' => now()->subHour(),
        ]);

        $rateLimitFirst = (int) config('services.onlyfans.simulator.profiles.madison420ivy.rate_limit_first', 0);
        $this->line("Workload: burst={$burst} duplicate requests per account; retry delays from config; timeout={$timeout}s.");
        $this->line("Simulator: madison420ivy returns HTTP 429 (no Retry-After) for the first {$rateLimitFirst} calls, then valid nested format; luna_art returns valid nested format.");

        $startedAt = now()->startOfSecond();
        $requested = 0;
        for ($i = 0; $i < $burst; $i++) {
            RefreshProfileJob::dispatch('madison420ivy');
            RefreshProfileJob::dispatch('luna_art');
            $requested += 2;
        }

        $queuedAfterBurst = (int) Queue::connection('redis')->size('default');

        $completed = false;
        while (now()->diffInSeconds($startedAt, true) < $timeout) {
            $madison = Profile::where('username', 'madison420ivy')->first();
            $luna = Profile::where('username', 'luna_art')->first();
            $pending = (int) Queue::connection('redis')->size('default');

            $bothFinishedAfterStart = $madison && $luna
                && $madison->last_attempt_at && $madison->last_attempt_at->greaterThanOrEqualTo($startedAt)
                && $luna->last_attempt_at && $luna->last_attempt_at->greaterThanOrEqualTo($startedAt)
                && $madison->last_attempt_status === 'success'
                && $luna->last_attempt_status === 'success';

            if ($pending === 0 && $bothFinishedAfterStart) {
                $completed = true;
                break;
            }

            usleep(250_000);
        }

        $pendingAtEnd = (int) Queue::connection('redis')->size('default');
        $profiles = Profile::whereIn('username', ['madison420ivy', 'luna_art'])->orderBy('username')->get();
        $attempts = ProfileRefreshAttempt::query()->orderBy('id')->get();
        $successful = $attempts->where('outcome', 'success')->count();
        $totalAttempts = $attempts->count();
        $oldestWaitingAge = (int) ($attempts->max('wait_seconds') ?? 0);

        $summary = [
            'completed' => $completed,
            'requested_job_dispatches' => $requested,
            'queued_jobs_after_burst' => $queuedAfterBurst,
            'total_attempts' => $totalAttempts,
            'successful_refreshes' => $successful,
            'attempts_per_successful_refresh' => $successful > 0 ? round($totalAttempts / $successful, 2) : null,
            'oldest_waiting_job_age_seconds' => $oldestWaitingAge,
            'pending_jobs_at_end' => $pendingAtEnd,
            'elapsed_seconds' => (int) now()->diffInSeconds($startedAt, true),
            'stored_profiles' => $profiles->map(fn (Profile $profile) => [
                'username' => $profile->username,
                'likes' => $profile->likes,
                'revision' => $profile->revision,
                'last_attempt_status' => $profile->last_attempt_status,
                'last_attempt_error' => $profile->last_attempt_error,
                'last_success_at' => $profile->last_success_at?->toDateTimeString(),
                'next_refresh_at' => $profile->next_refresh_at?->toDateTimeString(),
            ])->all(),
            'attempts' => $attempts->map(fn (ProfileRefreshAttempt $a) => [
                'username' => $a->username,
                'job_id' => $a->job_id,
                'attempt' => $a->attempt,
                'outcome' => $a->outcome,
                'http_status' => $a->http_status,
                'incoming_revision' => $a->incoming_revision,
                'incoming_likes' => $a->incoming_likes,
                'wait_seconds' => $a->wait_seconds,
                'duration_ms' => $a->duration_ms,
            ])->all(),
        ];

        $this->newLine();
        $this->table(['Metric', 'Value'], [
            ['completed', $summary['completed'] ? 'yes' : 'no (timeout)'],
            ['requested_job_dispatches', $summary['requested_job_dispatches']],
            ['queued_jobs_after_burst', $summary['queued_jobs_after_burst']],
            ['successful_refreshes', $summary['successful_refreshes']],
            ['total_attempts', $summary['total_attempts']],
            ['attempts_per_successful_refresh', $summary['attempts_per_successful_refresh'] ?? 'n/a'],
            ['oldest_waiting_job_age_seconds', $summary['oldest_waiting_job_age_seconds']],
            ['pending_jobs_at_end', $summary['pending_jobs_at_end']],
            ['elapsed_seconds', $summary['elapsed_seconds']],
        ]);

        $this->line('Stored profiles:');
        $this->table(
            ['username', 'likes', 'revision', 'last_attempt_status', 'last_attempt_error', 'last_success_at', 'next_refresh_at'],
            $profiles->map(fn (Profile $p) => [
                $p->username,
                $p->likes ?? 'null',
                $p->revision ?? 'null',
                $p->last_attempt_status ?? 'null',
                $p->last_attempt_error ?? 'null',
                $p->last_success_at?->toDateTimeString() ?? 'null',
                $p->next_refresh_at?->toDateTimeString() ?? 'null',
            ])->all()
        );

        $this->line('Attempts:');
        $this->table(
            ['username', 'job_id', 'attempt', 'outcome', 'http_status', 'incoming_revision', 'incoming_likes', 'wait_seconds', 'duration_ms'],
            $attempts->map(fn (ProfileRefreshAttempt $a) => [
                $a->username, $a->job_id, $a->attempt, $a->outcome, $a->http_status ?? 'null',
                $a->incoming_revision ?? 'null', $a->incoming_likes ?? 'null', $a->wait_seconds ?? 'null', $a->duration_ms ?? 'null',
            ])->all()
        );

        $this->line('JSON_SUMMARY='.json_encode($summary));

        return $summary['completed'] && $pendingAtEnd === 0 ? self::SUCCESS : self::FAILURE;
    }
}
