<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_a_working_sign_in_page(): void
    {
        $this->get('/')->assertRedirect(route('filament.admin.auth.login'));
        $this->withoutVite()->get(route('filament.admin.auth.login'))->assertOk()->assertSee('Sign in');
    }

    public function test_signed_in_users_can_open_the_panel(): void
    {
        $user = User::factory()->createQuietly();

        $this->withoutVite()->actingAs($user)->get('/')->assertOk();
    }
}
