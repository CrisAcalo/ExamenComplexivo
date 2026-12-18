<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonateController extends Controller
{
    /**
     * Iniciar suplantación de identidad
     */
    public function impersonate(User $user)
    {
        // Solo Super Admin puede iniciar suplantación
        if (!\App\Helpers\ContextualAuth::isSuperAdminOrAdmin(Auth::user())) {
            abort(403, 'No tienes permisos para realizar esta acción.');
        }

        // No puedes suplantarte a ti mismo
        if (Auth::id() === $user->id) {
            return redirect()->back()->with('warning', 'No puedes suplantarte a ti mismo.');
        }

        // Guardar el ID del admin actual en sesión
        session()->put('impersonate_by', Auth::id());

        // Iniciar sesión silenciosa como el nuevo usuario
        Auth::login($user);

        return redirect()->route('home')->with('success', 'Has iniciado sesión como ' . $user->name);
    }

    /**
     * Abandonar suplantación y volver a la cuenta original
     */
    public function leave()
    {
        if (session()->has('impersonate_by')) {
            $adminId = session()->pull('impersonate_by');

            // Revertir a la cuenta del admin
            Auth::loginUsingId($adminId);

            return redirect('/users')->with('success', 'Has vuelto a tu cuenta administrativa.');
        }

        return redirect()->route('home');
    }
}
