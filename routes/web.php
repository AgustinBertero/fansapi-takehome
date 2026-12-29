<?php

use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    $q = trim((string) $request->query('q', ''));
    $profiles = $q !== ''
        ? Profile::search($q)->get()
        : Profile::query()->orderBy('username')->limit(20)->get();

    return view('profiles.index', ['profiles' => $profiles, 'q' => $q]);
})->name('profiles.index');

Route::get('/profiles/{profile:username}', function (Profile $profile) {
    return view('profiles.show', ['profile' => $profile, 'attempts' => $profile->refreshAttempts()->latest('id')->limit(20)->get()]);
})->name('profiles.show');
