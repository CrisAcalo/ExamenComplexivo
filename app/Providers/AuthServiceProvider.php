<?php

namespace App\Providers;

use App\Helpers\ContextualAuth;
use App\Models\CalificadorGeneralCarreraPeriodo;
use App\Models\PlanEvaluacion;
use App\Models\User;
use App\Models\CarrerasPeriodo;
use App\Models\Tribunale;
use App\Models\MiembrosTribunal; // Ajustado nombre del modelo si era diferente
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        // Model::class => ModelPolicy::class,
    ];

    public function boot()
    {
        $this->registerPolicies();

        Gate::before(function ($user, $ability) {
            return $user->hasRole('Super Admin') ? true : null;
        });

        // Gate para 'configurar plan evaluacion' (contextual)
        Gate::define('configurar-plan-para-carrera-periodo', function (User $user, CarrerasPeriodo $carreraPeriodo) {
            return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
        });

        // Gate para CRUD de tribunales (contextual)
        Gate::define('gestionar-tribunales-en-carrera-periodo', function (User $user, CarrerasPeriodo $carreraPeriodo) {
            return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
        });

        // Gate para ver los detalles de un tribunal específico donde el usuario es miembro o gestor
        Gate::define('ver-detalles-este-tribunal', function (User $user, Tribunale $tribunal) {
            return ContextualAuth::canCalifyInTribunal($user, $tribunal) || 
                   ContextualAuth::canAccessCarreraPeriodo($user, $tribunal->carrera_periodo_id);
        });

        // Gate para calificar (ingresar/editar propias calificaciones)
        Gate::define('calificar-este-tribunal', function (User $user, Tribunale $tribunal) {
            return ContextualAuth::canCalifyInTribunal($user, $tribunal);
        });

        // Gate para que el Presidente edite datos básicos de SU tribunal
        Gate::define('editar-datos-basicos-este-tribunal-como-presidente', function (User $user, Tribunale $tribunal) {
            return ContextualAuth::isPresidentOfTribunal($user, $tribunal->id);
        });

        // Gate para que el Presidente exporte el acta de SU tribunal
        Gate::define('exportar-acta-este-tribunal-como-presidente', function (User $user, Tribunale $tribunal) {
            return ContextualAuth::isPresidentOfTribunal($user, $tribunal->id);
        });

        // Gate para que cualquier miembro habilitado exporte el acta
        Gate::define('puede-exportar-acta-de-este-tribunal', function (User $user, Tribunale $tribunal) {
            $miembroEnTribunal = $tribunal->miembrosTribunales()->where('user_id', $user->id)->first();
            if ($miembroEnTribunal && $miembroEnTribunal->status === 'PRESIDENTE') { 
                return true;
            }

            $planEvaluacion = PlanEvaluacion::where('carrera_periodo_id', $tribunal->carrera_periodo_id)
                ->with(['itemsPlanEvaluacion.asignacionesCalificadorComponentes'])
                ->first();

            if (!$planEvaluacion) {
                return false;
            }

            $esDirectorActual = $tribunal->carrerasPeriodo && $tribunal->carrerasPeriodo->director_id === $user->id;
            $esApoyoActual = $tribunal->carrerasPeriodo && $tribunal->carrerasPeriodo->docente_apoyo_id === $user->id;
            $esCalificadorGeneral = CalificadorGeneralCarreraPeriodo::where('carrera_periodo_id', $tribunal->carrera_periodo_id)
                ->where('user_id', $user->id)->exists();

            foreach ($planEvaluacion->itemsPlanEvaluacion as $itemPlan) {
                if ($itemPlan->tipo_item === 'NOTA_DIRECTA') {
                    if (($itemPlan->calificado_por_nota_directa === 'DIRECTOR_CARRERA' && $esDirectorActual) ||
                        ($itemPlan->calificado_por_nota_directa === 'DOCENTE_APOYO' && $esApoyoActual)
                    ) {
                        return true; 
                    }
                } elseif ($itemPlan->tipo_item === 'RUBRICA_TABULAR') {
                    if ($itemPlan->rubricaPlantilla) {
                        foreach ($itemPlan->rubricaPlantilla->componentesRubrica as $componenteR) {
                            $asignacion = $itemPlan->asignacionesCalificadorComponentes
                                ->firstWhere('componente_rubrica_id', $componenteR->id);
                            if ($asignacion) {
                                if (($asignacion->calificado_por === 'MIEMBROS_TRIBUNAL' && $miembroEnTribunal) || 
                                    ($asignacion->calificado_por === 'CALIFICADORES_GENERALES' && $esCalificadorGeneral) ||
                                    ($asignacion->calificado_por === 'DIRECTOR_CARRERA' && $esDirectorActual) ||
                                    ($asignacion->calificado_por === 'DOCENTE_APOYO' && $esApoyoActual)
                                ) {
                                    return true; 
                                }
                            }
                        }
                    }
                }
            }
            return false;
        });

        // Gate para ver todas las calificaciones de un tribunal (Director/Apoyo de ESA carrera-periodo)
        Gate::define('ver-todas-calificaciones-de-este-tribunal', function (User $user, Tribunale $tribunal) {
            $carreraPeriodo = $tribunal->carreraPeriodo;
            if ($carreraPeriodo) {
                return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
            }
            return false;
        });

        Gate::define('gestionar-calificadores-generales', function (User $user, CarrerasPeriodo $carreraPeriodo) {
            return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
        });

        // === GATES PARA GESTIÓN DE ESTUDIANTES ===
        Gate::define('gestionar-estudiantes-en-carrera-periodo', function (User $user, CarrerasPeriodo $carreraPeriodo) {
            return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
        });

        Gate::define('importar-estudiantes-en-carrera-periodo', function (User $user, CarrerasPeriodo $carreraPeriodo) {
            return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
        });

        // === GATES PARA GESTIÓN DE RÚBRICAS ===
        Gate::define('gestionar-rubricas-en-carrera-periodo', function (User $user, CarrerasPeriodo $carreraPeriodo) {
            return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
        });

        Gate::define('asignar-rubricas-en-carrera-periodo', function (User $user, CarrerasPeriodo $carreraPeriodo) {
            return ContextualAuth::isDirectorOf($user, $carreraPeriodo->id);
        });

        // === GATES PARA OPERACIONES ESPECÍFICAS DE TRIBUNALES ===
        Gate::define('crear-tribunal-en-carrera-periodo', function (User $user, CarrerasPeriodo $carreraPeriodo) {
            return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
        });

        Gate::define('editar-tribunal-en-carrera-periodo', function (User $user, Tribunale $tribunal) {
            $carreraPeriodo = $tribunal->carrerasPeriodo;
            if ($carreraPeriodo) {
                return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
            }
            return false;
        });

        Gate::define('eliminar-tribunal-en-carrera-periodo', function (User $user, Tribunale $tribunal) {
            $carreraPeriodo = $tribunal->carrerasPeriodo;
            if ($carreraPeriodo) {
                return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
            }
            return false;
        });

        Gate::define('gestionar-estado-tribunal', function (User $user, Tribunale $tribunal) {
            $carreraPeriodo = $tribunal->carrerasPeriodo;
            if ($carreraPeriodo) {
                return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
            }
            return false;
        });

        Gate::define('asignar-miembros-tribunal', function (User $user, Tribunale $tribunal) {
            $carreraPeriodo = $tribunal->carrerasPeriodo;
            if ($carreraPeriodo) {
                return ContextualAuth::canAccessCarreraPeriodo($user, $carreraPeriodo->id);
            }
            return false;
        });
    }
}
