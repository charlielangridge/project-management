<?php

use App\Models\User;
use App\Models\Ticket;
use Illuminate\Support\Facades\Route;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Http\Controllers\RoadMap\DataController;
use Illuminate\Support\Facades\Gate;
use App\Http\Controllers\TicketAttachmentController;

// Share ticket
Route::get('/tickets/share/{ticket:code}', function (Ticket $ticket) {
    Gate::authorize('view', $ticket);
    return redirect()->to(route('filament.admin.resources.tickets.view', $ticket));
})->middleware('auth')->name('filament.admin.resources.tickets.share');

Route::get('/tickets/{ticket}/attachments/{media}', TicketAttachmentController::class)
    ->middleware('auth')->name('tickets.attachments.download');

// Validate an account
Route::get('/validate-account/{user:creation_token}', function (User $user) {
    abort_unless($user->type === 'db' && ! $user->hasVerifiedEmail(), 404);
    return view('validate-account', ['user' => $user, 'token' => $user->creation_token]);
})
    ->name('validate-account')
    ->middleware([
        'guest',
        DispatchServingFilamentEvent::class
    ]);

// Login default redirection
Route::redirect('/login-redirect', '/login')->name('login');

// Road map JSON data
Route::get('road-map/data/{project}', [DataController::class, 'data'])
    ->middleware(['auth', 'verified'])
    ->name('road-map.data');
