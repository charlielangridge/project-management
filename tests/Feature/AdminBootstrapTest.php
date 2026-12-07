<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AdminBootstrapTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_admin_can_sign_in_with_database_sessions_and_cannot_be_bootstrapped_twice(): void
    {
        $this->withoutVite();
        config(['session.driver' => 'database']);
        $this->seed();
        $this->assertDatabaseEmpty('users');

        $password = 'a local bootstrap test password';
        $this->artisan('app:bootstrap-admin')
            ->expectsQuestion('Full name', 'First Admin')
            ->expectsQuestion('Email address', 'admin@example.test')
            ->expectsQuestion('New password (at least 16 characters)', $password)
            ->expectsQuestion('Confirm password', $password)
            ->assertSuccessful();
        $admin = User::sole();
        $this->assertTrue($admin->can('Create user'));
        $this->assertTrue($admin->hasVerifiedEmail());
        $this->assertNull($admin->creation_token);
        $this->artisan('app:bootstrap-admin')->assertFailed();

        $login = $this->get('/login')->assertOk();
        $this->assertDatabaseCount('sessions', 1);
        $html = new DOMDocument;
        $html->loadHTML($login->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($html);
        $snapshot = $xpath->query('//*[@*[name()="wire:snapshot"]]')->item(0)->getAttribute('wire:snapshot');

        $cookie = config('session.cookie');
        $authenticated = $this->withCookie($cookie, $login->getCookie($cookie)->getValue())
            ->withHeader('X-Livewire', 'true')
            ->postJson(route('default-livewire.update'), ['components' => [[
                'snapshot' => $snapshot,
                'updates' => ['data.email' => $admin->email, 'data.password' => $password],
                'calls' => [['path' => '', 'method' => 'authenticate', 'params' => []]],
            ]]])->assertOk();
        $this->assertDatabaseHas('sessions', ['user_id' => $admin->id]);

        Auth::forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->withCookie($cookie, $authenticated->getCookie($cookie)->getValue())->get('/')->assertOk();
        $this->assertAuthenticatedAs($admin);
    }
}
