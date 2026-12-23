<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventMediaController;
use App\Http\Controllers\GoogleDriveController;
use App\Http\Controllers\GuestListController;
use App\Http\Controllers\InvitationController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect('/dashboard') : view('welcome'))->name('home');

// Static PWA assets: routes keep them reachable even without a web-server static handler
// (php artisan serve and Apache/Nginx serve public/ directly; routes cover tests + odd hosts).

Route::get('/manifest.webmanifest', fn () =>
    response(file_get_contents(public_path('manifest.webmanifest')), 200, ['Content-Type' => 'application/manifest+json']));
Route::get('/sw.js', fn () =>
    response(file_get_contents(public_path('sw.js')), 200, ['Content-Type' => 'application/javascript']));
Route::get('/css/app.css', fn () =>
    response(file_get_contents(public_path('css/app.css')), 200, ['Content-Type' => 'text/css']));
Route::get('/js/checkin.js', fn () =>
    response(file_get_contents(public_path('js/checkin.js')), 200, ['Content-Type' => 'application/javascript']));
Route::get('/icons/{file}', fn (string $file) =>
    response(file_get_contents(public_path('icons/'.$file)), 200, ['Content-Type' => 'image/png']))->where('file', 'icon-(192|512)\.png');

// Public — login form only
Route::middleware(['guest'])->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

// Protected — owner dashboard shell + event CRUD (scoped to the owning user)
Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/templates', fn () => view('templates.index'))->name('templates.index');

    Route::get('/auth/google', [GoogleDriveController::class, 'redirect'])->name('google.drive.redirect');
    Route::get('/auth/google/callback', [GoogleDriveController::class, 'callback'])->name('google.drive.callback');
    Route::post('/auth/google/test-upload', [GoogleDriveController::class, 'testUpload'])->name('google.drive.test-upload');
    Route::post('/auth/google/disconnect', [GoogleDriveController::class, 'disconnect'])->name('google.drive.disconnect');
    Route::get('/events/{event}/storage', [EventController::class, 'storage'])->name('events.storage');
    Route::patch('/events/{event}/storage', [EventController::class, 'updateStorage'])->name('events.storage.update');
    Route::resource('events', EventController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);

    // MVP-5: guest list + RSVP dashboard, scoped to the owning user's event.
    Route::get('/events/{event}/guests', [GuestListController::class, 'index'])->name('guests.index');
    Route::post('/events/{event}/guests', [GuestListController::class, 'store'])
        ->middleware('throttle:30,1')->name('guests.store');
    Route::delete('/events/{event}/guests/{guest}', [GuestListController::class, 'destroy'])->name('guests.destroy');
    Route::patch('/events/{event}/guests/{guest}', [GuestListController::class, 'update'])->name('guests.update');
    Route::get('/events/{event}/export.csv', [GuestListController::class, 'export'])->name('guests.export');

    // MVP-6: owner/operator QR check-in, scoped to the owning user's event.
    Route::get('/events/{event}/checkin', [CheckInController::class, 'show'])->name('checkin.show');
    Route::post('/events/{event}/checkin', [CheckInController::class, 'store'])
        ->middleware('throttle:120,1')->name('checkin.store');
    Route::get('/events/{event}/checkin/status', [CheckInController::class, 'status'])->name('checkin.status');

    // Owner photo management (existing event media), scoped to the owning user's event.
    Route::get('/events/{event}/media', [EventMediaController::class, 'index'])->name('media.index');
    Route::get('/events/{event}/media/{media}', [EventMediaController::class, 'show'])->name('media.show');
    Route::patch('/events/{event}/media/{media}/approve', [EventMediaController::class, 'approve'])->name('media.approve');
    Route::patch('/events/{event}/media/{media}/reject', [EventMediaController::class, 'reject'])->name('media.reject');
    Route::delete('/events/{event}/media/{media}', [EventMediaController::class, 'destroy'])->name('media.destroy');
});

// Public — invitation pages reached via the unguessable token; invalid token -> 404.
// MVP-3 named limiters kept (invitation 120/m, checkin 60/m, rsvp 10/m, upload 20/m per IP).
Route::get('/privasi', fn () => view('pages.privacy'))->name('privacy');

Route::get('/u/{token}', [InvitationController::class, 'show'])
    ->name('invitation.show')
    ->middleware('throttle:invitation');
Route::get('/u/{token}/checkin', [InvitationController::class, 'checkin'])
    ->name('invitation.checkin')
    ->middleware('throttle:checkin');
Route::post('/u/{token}/rsvp', [InvitationController::class, 'rsvp'])
    ->name('invitation.rsvp')
    ->middleware('throttle:rsvp');
Route::post('/u/{token}/photos', [InvitationController::class, 'photos'])
    ->name('invitation.photos')
    ->middleware('throttle:upload');
