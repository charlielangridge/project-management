<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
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

        $password = 'Test123!';
        $this->artisan('app:bootstrap-admin')
            ->expectsQuestion('Full name', 'First Admin')
            ->expectsQuestion('Email address', 'admin@example.test')
            ->expectsQuestion('New password (at least 8 characters, at most 72 bytes)', $password)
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

    #[DataProvider('invalidPasswordLengths')]
    public function test_bootstrap_rejects_passwords_outside_length_limits(string $password): void
    {
        $this->artisan('app:bootstrap-admin')
            ->expectsQuestion('Full name', 'First Admin')
            ->expectsQuestion('Email address', 'admin@example.test')
            ->expectsQuestion('New password (at least 8 characters, at most 72 bytes)', $password)
            ->expectsOutput('Passwords must match, contain at least 8 characters, and be no more than 72 bytes.')
            ->assertFailed();

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('roles');
    }

    public static function invalidPasswordLengths(): array
    {
        return [
            'seven ASCII characters' => ['Test12!'],
            'seven multibyte characters' => [str_repeat('é', 7)],
            'seventy-three bytes' => [str_repeat('é', 36) . '!'],
        ];
    }
}
