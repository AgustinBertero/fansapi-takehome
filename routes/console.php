<?php

use App\Models\Profile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('profiles:dispatch-due', function () {
    $due = Profile::query()
        ->where(function ($query) {
            $query->whereNull('next_refresh_at')->orWhere('next_refresh_at', '<=', now());
        })
        ->orderBy('id')
        ->get();

    $dispatched = 0;
    foreach ($due as $profile) {
        \App\Jobs\RefreshProfileJob::dispatch($profile->username);
        $dispatched++;
    }

    $this->info("Requested refresh jobs for {$dispatched} due profile(s); pending duplicates are prevented by the job's unique lock.");
})->purpose('Dispatch refresh jobs for profiles whose next_refresh_at is due');

Schedule::command('profiles:dispatch-due')->everyMinute()->withoutOverlapping();
