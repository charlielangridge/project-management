<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Livewire\ValidateAccount;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class ProductionOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_invites_can_activate_and_activation_is_single_use(): void
    {
        $this->withoutVite();
        $this->seed();
        $admin = User::factory()->createQuietly();
        $admin->givePermissionTo(['List users', 'Create user']);
        $role = Role::create(['name' => 'Contributor']);
        $this->actingAs($admin);
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Invited user', 'email' => 'invited@example.test', 'roles' => [$role->id]])
            ->call('create')->assertHasNoFormErrors();

        $invitee = User::where('email', 'invited@example.test')->sole();
        $this->assertSame('db', $invitee->type);
        $this->assertFalse($invitee->hasVerifiedEmail());
        $this->assertTrue($invitee->hasRole($role));
        $token = $invitee->creation_token;
        $url = route('validate-account', $token);
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $mail = $transport->messages()->sole()->getOriginalMessage();
        $this->assertSame('invited@example.test', $mail->getTo()[0]->getAddress());
        $this->assertSame('Validate your account', $mail->getSubject());
        $this->assertStringContainsString($url, $mail->getHtmlBody());

        Auth::logout();
        $this->get($url)->assertOk()->assertSee('Verify my account');
        $claim = Livewire::test(ValidateAccount::class, ['user' => $invitee, 'token' => $token]);
        $staleClaim = Livewire::test(ValidateAccount::class, ['user' => $invitee, 'token' => $token]);
        $tooLong = str_repeat('é', 36) . '!';
        $claim->fillForm(['password' => $tooLong, 'password_confirmation' => $tooLong])
            ->call('validateAccount')->assertHasFormErrors(['password']);
        $this->assertSame($token, $invitee->fresh()->creation_token);

        $password = 'an invited user test password';
        $claim->fillForm(['password' => $password, 'password_confirmation' => $password])
            ->call('validateAccount')->assertRedirect('/');
        $this->assertAuthenticatedAs($invitee);
        $this->assertTrue($invitee->fresh()->hasVerifiedEmail());
        Auth::logout();
        $this->get($url)->assertNotFound();
        $staleClaim->fillForm(['password' => 'a different stale password', 'password_confirmation' => 'a different stale password'])
            ->call('validateAccount')->assertStatus(404);
        $this->assertTrue(Hash::check($password, $invitee->fresh()->password));
    }

    public function test_form_social_and_oidc_registration_are_not_routable(): void
    {
        foreach (['/register', '/auth/register', '/oauth/github', '/oauth/callback/github', '/oidc/redirect', '/oidc/callback'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->post('/register', ['email' => 'public@example.test'])->assertNotFound();
        $this->post('/oauth/callback/github')->assertNotFound();
        $this->assertFalse(filament()->getDefaultPanel()->hasRegistration());
        $this->assertFalse(config('filament-socialite.registration'));
        $this->assertDatabaseEmpty('users');
    }
}
