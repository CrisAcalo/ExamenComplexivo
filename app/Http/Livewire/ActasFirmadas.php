<?php

namespace App\Http\Livewire;

use App\Helpers\ContextualAuth;
use App\Models\CarrerasPeriodo;
use App\Models\Periodo;
use App\Models\Tribunale;
use App\Models\TribunalLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class ActasFirmadas extends Component
{
    use WithPagination, WithFileUploads;

    protected $paginationTheme = 'bootstrap';

    public $keyWord = '';
    public $perPage = 10;
    public $actaFirmada;
    public $tribunalSeleccionado;
    
    // Filtros
    public $periodoSeleccionado = '';
    public $carreraPeriodoSeleccionado = '';

    protected $rules = [
        'actaFirmada' => 'required|file|mimes:pdf|max:10240',
    ];

    protected $messages = [
        'actaFirmada.required' => 'Debe seleccionar un archivo PDF',
        'actaFirmada.mimes' => 'El archivo debe ser PDF',
        'actaFirmada.max' => 'El archivo no debe pesar más de 10MB',
    ];

    public function updatedKeyWord()
    {
        $this->resetPage();
    }

    public function updatedPerPage()
    {
        $this->resetPage();
    }
    
    public function updatedPeriodoSeleccionado()
    {
        $this->carreraPeriodoSeleccionado = '';
        $this->resetPage();
    }

    public function updatedCarreraPeriodoSeleccionado()
    {
        $this->resetPage();
    }

    public function render()
    {
        $keyWord = '%' . $this->keyWord . '%';
        $user = Auth::user();

        // 1. Determinar qué Carreras-Periodos tiene el usuario para los filtros
        $isSuperAdmin = ContextualAuth::isSuperAdminOrAdmin($user);
        
        if ($isSuperAdmin) {
            $carrerasPeriodos = CarrerasPeriodo::with(['carrera', 'periodo'])->get();
        } else {
            // Obtener periodos donde el usuario es director, apoyo o miembro de algun tribunal
            $carrerasPeriodos = CarrerasPeriodo::with(['carrera', 'periodo'])
                ->where(function ($query) use ($user) {
                    $query->where('director_id', $user->id)
                          ->orWhere('docente_apoyo_id', $user->id)
                          ->orWhereHas('tribunales.miembrosTribunales', function($subQ) use ($user) {
                              $subQ->where('user_id', $user->id);
                          });
                })
                ->get();
        }

        // Obtener periodos únicos para el filtro
        $periodos = Periodo::whereIn('id', $carrerasPeriodos->pluck('periodo_id')->unique())
            ->orderBy('codigo_periodo', 'desc')
            ->get();

        // 2. Construir la consulta principal
        $query = Tribunale::where('estado', 'CERRADO')
            ->where('es_plantilla', false)
            ->with([
                'estudiante',
                'carrerasPeriodo.carrera',
                'carrerasPeriodo.periodo',
                'usuarioSubioActa',
                'miembrosTribunales.user'
            ]);

        // Aplicar permisos contextuales a la consulta si no es Super Admin
        if (!$isSuperAdmin) {
            $query->where(function ($q) use ($user) {
                // Puede ver si es Director o Apoyo
                $q->whereHas('carrerasPeriodo', function ($subQ) use ($user) {
                    $subQ->where('director_id', $user->id)
                         ->orWhere('docente_apoyo_id', $user->id);
                })
                // O si es miembro del tribunal (Presidente o Vocal)
                ->orWhereHas('miembrosTribunales', function ($subQ) use ($user) {
                    $subQ->where('user_id', $user->id);
                });
            });
        }

        // 3. Aplicar Búsqueda
        if ($this->keyWord) {
            $query->where(function ($q) use ($keyWord) {
                $q->whereHas('estudiante', function ($sq) use ($keyWord) {
                    $sq->where('nombres', 'LIKE', $keyWord)
                       ->orWhere('apellidos', 'LIKE', $keyWord);
                })
                ->orWhere('fecha', 'LIKE', $keyWord);
            });
        }

        // 4. Aplicar Filtros de Selects
        if ($this->periodoSeleccionado) {
            $query->whereHas('carrerasPeriodo', function ($q) {
                $q->where('periodo_id', $this->periodoSeleccionado);
            });
        }

        if ($this->carreraPeriodoSeleccionado) {
            $query->where('carrera_periodo_id', $this->carreraPeriodoSeleccionado);
        }

        $tribunales = $query->orderBy('fecha', 'desc')
            ->orderBy('hora_inicio', 'desc')
            ->paginate($this->perPage);

        // Filtrar las opciones del segundo select
        $carrerasPeriodosFiltradas = $carrerasPeriodos;
        if ($this->periodoSeleccionado) {
            $carrerasPeriodosFiltradas = $carrerasPeriodos->where('periodo_id', $this->periodoSeleccionado);
        }

        return view('livewire.actas-firmadas.view', [
            'tribunales' => $tribunales,
            'periodos' => $periodos,
            'carrerasPeriodos' => $carrerasPeriodosFiltradas,
            'isSuperAdmin' => $isSuperAdmin
        ]);
    }

    public function puedeSubirActa($tribunal)
    {
        $user = Auth::user();
        if (ContextualAuth::isSuperAdminOrAdmin($user)) return true;
        if (ContextualAuth::isPresidentOfTribunal($user, $tribunal->id)) return true;
        if (ContextualAuth::isDirectorOf($user, $tribunal->carrera_periodo_id)) return true;
        if (ContextualAuth::isApoyoOf($user, $tribunal->carrera_periodo_id)) return true;
        return false;
    }

    public function abrirModalSubir($tribunalId)
    {
        $tribunal = Tribunale::find($tribunalId);

        if (!$tribunal) {
            session()->flash('danger', 'Tribunal no encontrado.');
            $this->dispatchBrowserEvent('showFlashMessage');
            return;
        }

        if (!$this->puedeSubirActa($tribunal)) {
            session()->flash('danger', 'No tienes permisos para subir el acta firmada en este tribunal.');
            $this->dispatchBrowserEvent('showFlashMessage');
            return;
        }

        $this->tribunalSeleccionado = $tribunal;
        $this->actaFirmada = null;
        $this->resetValidation();
        $this->dispatchBrowserEvent('openModalByName', ['modalName' => 'subirActaModal']);
    }

    public function subirActa()
    {
        if (!$this->tribunalSeleccionado) {
            session()->flash('danger', 'No se ha seleccionado un tribunal.');
            return;
        }

        if (!$this->puedeSubirActa($this->tribunalSeleccionado)) {
            session()->flash('danger', 'No tienes permisos para subir el acta firmada en este tribunal.');
            return;
        }

        $this->validate();

        try {
            if ($this->tribunalSeleccionado->acta_firmada_path) {
                Storage::disk('private')->delete($this->tribunalSeleccionado->acta_firmada_path);
            }

            $path = $this->actaFirmada->store('actas-firmadas', 'private');

            $this->tribunalSeleccionado->update([
                'acta_firmada_path' => $path,
                'acta_firmada_subida_por' => Auth::id(),
                'acta_firmada_fecha' => now(),
            ]);

            TribunalLog::create([
                'tribunal_id' => $this->tribunalSeleccionado->id,
                'user_id' => Auth::id(),
                'accion' => 'ACTA_FIRMADA_SUBIDA',
                'descripcion' => 'Acta firmada subida por el usuario: ' . Auth::user()->name,
            ]);

            session()->flash('success', 'Acta firmada subida exitosamente.');
            $this->resetInput();
            $this->dispatchBrowserEvent('closeModalByName', ['modalName' => 'subirActaModal']);
            $this->dispatchBrowserEvent('showFlashMessage');

        } catch (\Exception $e) {
            session()->flash('danger', 'Error al subir el acta: ' . $e->getMessage());
            $this->dispatchBrowserEvent('showFlashMessage');
        }
    }

    public function descargarActaFirmada($tribunalId)
    {
        $tribunal = Tribunale::find($tribunalId);

        if (!$tribunal || !$tribunal->acta_firmada_path) {
            session()->flash('danger', 'Acta firmada no encontrada.');
            $this->dispatchBrowserEvent('showFlashMessage');
            return;
        }

        // Puede descargar si es admin, o si tiene acceso al tribunal
        if (!ContextualAuth::isSuperAdminOrAdmin(Auth::user()) && !Gate::allows('ver-detalles-este-tribunal', $tribunal)) {
            session()->flash('danger', 'No tienes permisos para descargar esta acta.');
            $this->dispatchBrowserEvent('showFlashMessage');
            return;
        }

        try {
            if (!Storage::disk('private')->exists($tribunal->acta_firmada_path)) {
                session()->flash('danger', 'El archivo no existe en el servidor.');
                $this->dispatchBrowserEvent('showFlashMessage');
                return;
            }

            $nombreEstudiante = $tribunal->estudiante
                ? str_replace(' ', '_', $tribunal->estudiante->apellidos . '_' . $tribunal->estudiante->nombres)
                : 'tribunal_' . $tribunal->id;

            $nombreArchivo = 'Acta_Firmada_' . $nombreEstudiante . '_' . date('Y-m-d') . '.pdf';

            return Storage::disk('private')->download($tribunal->acta_firmada_path, $nombreArchivo);

        } catch (\Exception $e) {
            session()->flash('danger', 'Error al descargar el acta: ' . $e->getMessage());
            $this->dispatchBrowserEvent('showFlashMessage');
        }
    }

    public function cancelar()
    {
        $this->resetInput();
        $this->dispatchBrowserEvent('closeModalByName', ['modalName' => 'subirActaModal']);
    }

    private function resetInput()
    {
        $this->actaFirmada = null;
        $this->tribunalSeleccionado = null;
        $this->resetValidation();
    }
}
