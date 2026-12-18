<?php

namespace App\Http\Middleware;

use App\Models\Tribunale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CheckTribunalAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @param  string  $gateName El nombre del gate a verificar
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next, string $gateName = null)
    {
        $user = auth()->user();

        // Extraer tribunal ID de la ruta
        $tribunalId = $request->route('tribunalId') ?? $request->route('id');

        if (!$tribunalId) {
            abort(404, 'Tribunal no especificado');
        }

        $tribunal = Tribunale::with('carrerasPeriodo')->find($tribunalId);

        if (!$tribunal) {
            abort(404, 'Tribunal no encontrado');
        }

        // Verificar acceso usando el gate especificado
        if ($gateName && Gate::allows($gateName, $tribunal)) {
            return $next($request);
        }

        // Verificación de acceso genérica si no se especifica gate
        if (!$gateName) {
            // Super Admin, Administrador, Director o Apoyo
            if ($tribunal->carrerasPeriodo) {
                if (\App\Helpers\ContextualAuth::canAccessCarreraPeriodo($user, $tribunal->carrera_periodo_id)) {
                    return $next($request);
                }
            }

            // Verificar si es miembro del tribunal
            if ($tribunal->miembrosTribunales()->where('user_id', $user->id)->exists()) {
                return $next($request);
            }
        }

        abort(403, 'No tienes permisos para acceder a este tribunal');
    }
}
