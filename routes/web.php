<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Named login route. The app is a single-page app, so this only serves the
// SPA shell; it exists because Laravel redirects guests to `route('login')`.
Route::get('/login', function () {
    return view('welcome');
})->name('login');

// SPA fallback: serve the React app for any client-side route.
// This lets direct URLs like /login, /dashboard and page refreshes work.
Route::get('/{any}', function () {
    return view('welcome');
})->where('any', '^(?!api(?:/|$)).*$');
