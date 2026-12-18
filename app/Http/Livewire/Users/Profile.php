<?php

namespace App\Http\Livewire\Users;

use Spatie\Permission\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Profile extends Component
{
    public $user, $name, $email, $password, $password_confirmation, $userId, $roles = [], $selectedRoles = array();
    public $departamento_id; // Departamento al que pertenece el docente
    public $departamentosDisponibles = []; // Para poblar el selector

    protected function rules()
    {
        return [
            'name' => 'nullable|min:6',
            'email' => 'nullable|email',
            'password' => ['nullable', 'confirmed', 'min:6'],
        ];
    }

    protected $messages = [
        'email.email' => 'Ingrese un email válido.',
        'email.unique' => 'El email ya está en uso.',
        'password.confirmed' => 'Las contraseñas no coinciden.',
        'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
    ];

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }

    public function render()
    {
        return view('livewire.users.profile');
    }
    public function mount()
    {
        $this->verificarAccesoProfile();
        $this->cargarDepartamentosDisponibles();

        // Cargar departamento_id actual del usuario
        if ($this->user && $this->user->departamento_id) {
            $this->departamento_id = $this->user->departamento_id;
        }
    }

    /**
     * Cargar departamentos disponibles para el selector
     */
    private function cargarDepartamentosDisponibles()
    {
        $this->departamentosDisponibles = \App\Models\Departamento::orderBy('nombre')->get();
    }

    /**
     * Verificar acceso al perfil del usuario
     */
    private function verificarAccesoProfile()
    {
        // Puede acceder si es su propio perfil O si puede gestionar usuarios
        if (auth()->id() !== $this->userId && !\App\Helpers\ContextualAuth::isSuperAdminOrAdmin(auth()->user())) {
            abort(403, 'No tienes permisos para acceder a este perfil.');
        }
    }

    public function update()
    {
        // Verificar permisos para actualizar perfil
        $this->verificarAccesoProfile();

        $user = User::find($this->userId);

        if ($user->email === $this->email) {
            $this->validate([
                'name' => 'required|min:6',
                'email' => 'required|email',
                'password' => 'nullable|confirmed|min:6',
            ]);
        } else {
            $this->validate([
                'name' => 'required|min:6',
                'email' => 'required|email|unique:users,email,',
                'password' => 'nullable|confirmed|min:6',
            ]);
        }

        try {
            $user->name = $this->name;
            $user->email = $this->email;
            if ($this->password) {
                $user->password = bcrypt($this->password);
            }
            // Actualizar departamento si el usuario tiene permisos para gestionar usuarios
            if (\App\Helpers\ContextualAuth::isSuperAdminOrAdmin(auth()->user())) {
                $user->departamento_id = $this->departamento_id;
            }
            $user->save();
            session()->flash('success', 'Perfil actualizado correctamente.');
        } catch (\Exception $e) {
            session()->flash('error', 'Error al actualizar el perfil: ' . $e->getMessage());
        }
    }
}
