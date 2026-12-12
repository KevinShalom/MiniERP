<?php

namespace App\Livewire\Users;

use App\Livewire\Concerns\HasFlashMessages;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Role;

#[Layout('components.layouts.app')]
#[Title('Usuarios y roles')]
class Index extends Component
{
    use HasFlashMessages;

    public bool $showForm = false;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = 'vendedor';

    public function mount(): void
    {
        $this->authorize('usuarios.gestionar');
    }

    public function create(): void
    {
        $this->authorize('usuarios.gestionar');
        $this->resetValidation();
        $this->reset(['name', 'email', 'password', 'role']);
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('usuarios.gestionar');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
            'role' => ['required', Rule::exists('roles', 'name')],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole($data['role']);

        $this->success("Usuario {$user->name} creado.");
        $this->showForm = false;
    }

    public function changeRole(int $userId, string $role): void
    {
        $this->authorize('usuarios.gestionar');
        $user = User::findOrFail($userId);

        if ($user->isDemoAccount()) {
            $this->failure('Los roles de las cuentas demo no se pueden cambiar.');

            return;
        }

        if ($user->is(auth()->user())) {
            $this->failure('No puedes cambiar tu propio rol.');

            return;
        }

        abort_unless(Role::where('name', $role)->exists(), 422);

        $user->syncRoles([$role]);
        $this->success("Ahora {$user->name} es {$role}.");
    }

    public function render()
    {
        return view('livewire.users.index', [
            'users' => User::with('roles')->orderBy('name')->get(),
            'roles' => Role::with('permissions')->orderBy('name')->get(),
        ]);
    }
}
