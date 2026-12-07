<?php

namespace App\Livewire;

use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ValidateAccount extends Component implements HasForms
{
    use InteractsWithForms;

    #[Locked]
    public User $user;

    #[Locked]
    public string $token;

    public array $data = [];

    public function mount()
    {
        $this->form->fill();
    }

    public function render(): View
    {
        return view('livewire.validate-account');
    }

    public function getFormSchema(): array
    {
        return [
            TextInput::make('password')
                ->password()
                ->required()
                ->confirmed()
                ->rule(Password::min(12))
                ->rule(fn () => function (string $attribute, string $value, \Closure $fail): void {
                    if (strlen($value) > 72) {
                        $fail(__('The password must be no more than 72 bytes.'));
                    }
                })
                ->label(__('Account password'))
                ->placeholder(__('Choose your account password')),

            TextInput::make('password_confirmation')
                ->password()
                ->required()
                ->label(__('Password confirmation'))
                ->placeholder(__('Confirm your chosen password')),
        ];
    }

    protected function getFormStatePath(): string
    {
        return 'data';
    }

    public function validateAccount(): void
    {
        abort_if(auth()->check(), 403);
        $data = $this->form->getState();
        $updated = User::whereKey($this->user->getKey())
            ->where('type', 'db')
            ->where('creation_token', $this->token)
            ->whereNull('email_verified_at')
            ->update([
                'creation_token' => null,
                'password' => Hash::make($data['password']),
                'email_verified_at' => now(),
            ]);
        abort_unless($updated === 1, 404);
        auth()->login($this->user->refresh());
        Notification::make()
            ->success()
            ->title(__('Account verified'))
            ->send();
        redirect()->to(route('filament.admin.pages.dashboard'));
    }
}
