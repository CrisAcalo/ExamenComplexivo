<?php

namespace App\Http\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use App\Models\PlantillaActaWord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\CarrerasPeriodo;

class PlantillasActaWord extends Component
{
    use WithPagination, WithFileUploads;

    protected $paginationTheme = 'bootstrap';

    public $nombre;
    public $descripcion;
    public $archivoWord;
    public $plantillaAEliminarId;

    public $keyWord = '';
    
    public $variablesPorPlan = [];

    // Variables disponibles comunes para mostrar al usuario
    public $variablesDisponibles = [
        '${tribunal_id}' => 'ID del tribunal',
        '${estudiante_nombre}' => 'Nombre del estudiante',
        '${estudiante_apellidos}' => 'Apellidos del estudiante',
        '${estudiante_cedula}' => 'Cédula del estudiante',
        '${carrera_nombre}' => 'Nombre de la carrera',
        '${carrera_modalidad}' => 'Modalidad de la carrera',
        '${periodo_codigo}' => 'Código del período',
        '${fecha_examen}' => 'Fecha del examen',
        '${presidente_nombre}' => 'Nombre del presidente',
        '${presidente_cedula}' => 'Cédula del presidente',
        '${integrante1_nombre}' => 'Nombre del integrante 1',
        '${integrante1_cedula}' => 'Cédula del integrante 1',
        '${integrante2_nombre}' => 'Nombre del integrante 2',
        '${integrante2_cedula}' => 'Cédula del integrante 2',
        '${director_nombre}' => 'Nombre del director',
        '${director_cedula}' => 'Cédula del director',
        '${nota_final}' => 'Nota final total (sobre 20)',
        '${nota_final_letras}' => 'Nota final en letras',
        '${aprobado}' => 'SÍ o NO (texto)',
        '${aprobado_si}' => 'X si aprobó (para casilla Sí)',
        '${aprobado_no}' => 'X si no aprobó (para casilla No)',
        '${fecha_actual}' => 'Fecha actual',

        '${estudiante_id}' => 'ID del estudiante',
        '${estudiante_nombre_completo}' => 'Nombre completo del estudiante (apellidos + nombres)',
        '${carrera_nombre_procesado}' => 'Nombre de carrera sin las últimas dos palabras',
        '${fecha_examen_formato_completo}' => 'Fecha en formato dd/mm/yyyy',
        
        // Variables para fechas
        '${fecha_formato_barra}' => 'Fecha en formato dd/mm/yyyy',
        '${fecha_formato_mes_dia_ano}' => 'Fecha en formato mm/dd/yyyy',
    ];

    protected $rules = [
        'nombre' => 'required|string|max:100',
        'descripcion' => 'nullable|string',
        'archivoWord' => 'required|file|mimes:docx,doc|max:10240',
    ];

    protected $messages = [
        'nombre.required' => 'El nombre de la plantilla es obligatorio',
        'archivoWord.required' => 'Debes seleccionar un archivo Word',
        'archivoWord.mimes' => 'El archivo debe ser Word (.docx o .doc)',
        'archivoWord.max' => 'El archivo no debe pesar más de 10MB',
    ];

    public function mount()
    {
        $this->verificarAcceso();
        $this->cargarVariablesPorPlan();
    }
    
    protected function cargarVariablesPorPlan()
    {
        $planes = \App\Models\PlanEvaluacion::with('carreraPeriodo.carrera', 'carreraPeriodo.periodo', 'itemsPlanEvaluacion')->get();
        
        foreach ($planes as $plan) {
            $carrera = $plan->carreraPeriodo->carrera->nombre ?? 'Carrera Desconocida';
            $periodo = $plan->carreraPeriodo->periodo->codigo_periodo ?? 'Período Desconocido';
            $key = "$carrera (Período: $periodo)";
            
            $variables = [];
            $index = 1;
            foreach ($plan->itemsPlanEvaluacion as $item) {
                $variables['${item' . $index . '_nombre}'] = 'Ítem ' . $index . ': ' . $item->nombre_item;
                $variables['${item' . $index . '_nota_sobre_20}'] = 'Nota sobre 20 del ítem ' . $index;
                $variables['${item' . $index . '_ponderacion}'] = 'Ponderación (%) del ítem ' . $index;
                $variables['${item' . $index . '_calificacion_ponderada}'] = 'Calificación ponderada del ítem ' . $index;
                $index++;
            }
            $this->variablesPorPlan[$key] = $variables;
        }
    }

    protected function verificarAcceso()
    {
        $user = auth()->user();

        if (!$user || !\App\Helpers\ContextualAuth::isSuperAdminOrAdmin($user)) {
            session()->flash('error', 'No tienes permisos para acceder a esta sección.');
            abort(403);
        }
    }

    public function render()
    {
        $keyWord = '%' . $this->keyWord . '%';

        $plantillas = PlantillaActaWord::with(['usuarioCreador', 'usuarioActualizador'])
            ->latest()
            ->where(function($query) use ($keyWord) {
                $query->where('nombre', 'LIKE', $keyWord)
                    ->orWhere('descripcion', 'LIKE', $keyWord);
            })
            ->paginate(10);

        return view('livewire.plantillas-acta-word.view', [
            'plantillas' => $plantillas,
        ]);
    }

    public function testLivewire()
    {
        \Log::info('TEST LIVEWIRE FUNCIONANDO!');
        session()->flash('success', 'Livewire funciona correctamente!');
    }

    public function updatedArchivoWord()
    {
        \Log::info('ARCHIVO DETECTADO!');
        \Log::info('Nombre archivo: ' . ($this->archivoWord ? $this->archivoWord->getClientOriginalName() : 'NULL'));
        session()->flash('info', 'Archivo detectado: ' . ($this->archivoWord ? $this->archivoWord->getClientOriginalName() : 'NULL'));
    }

    public function subirPlantilla()
    {
        $this->validate([
            'nombre' => 'required|string|max:100',
            'archivoWord' => 'required|file|mimes:docx,doc|max:10240',
        ], [
            'nombre.required' => 'El nombre de la plantilla es obligatorio.',
            'archivoWord.required' => 'Debe seleccionar un archivo Word.',
            'archivoWord.mimes' => 'El archivo debe ser Word (.docx o .doc).',
            'archivoWord.max' => 'El archivo no debe pesar más de 10MB.',
        ]);

        try {
            // Generar nombre amigable: Nombre_Plantilla_2024_10_23_14_30.docx
            $extension = $this->archivoWord->getClientOriginalExtension();
            $safeName = Str::slug($this->nombre) . '_' . now()->format('Y_m_d_H_i_s') . '.' . $extension;
            
            // Guardar archivo en storage/plantillas-word con el nuevo nombre
            $path = $this->archivoWord->storeAs('plantillas-word', $safeName, 'public');

            // Crear registro en BD
            PlantillaActaWord::create([
                'nombre' => $this->nombre,
                'archivo_path' => $path,
                'descripcion' => $this->descripcion,
                'activa' => false,
                'creado_por' => Auth::id(),
                'actualizado_por' => Auth::id(),
            ]);

            $this->resetInput();
            session()->flash('success', 'Plantilla subida exitosamente.');
            $this->dispatchBrowserEvent('closeModal');

        } catch (\Exception $e) {
            session()->flash('danger', 'Error al subir la plantilla: ' . $e->getMessage());
        }
    }

    public function activar($id)
    {
        $plantilla = PlantillaActaWord::findOrFail($id);
        $plantilla->activar();

        session()->flash('success', "Plantilla '{$plantilla->nombre}' activada exitosamente.");
    }

    public function desactivar($id)
    {
        $plantilla = PlantillaActaWord::findOrFail($id);
        $plantilla->update(['activa' => false]);

        session()->flash('info', "Plantilla '{$plantilla->nombre}' desactivada.");
    }

    public function confirmDelete($id)
    {
        $this->plantillaAEliminarId = $id;
        $this->dispatchBrowserEvent('openDeleteModal');
    }

    public function delete()
    {
        if (!$this->plantillaAEliminarId) {
            return;
        }

        $plantilla = PlantillaActaWord::findOrFail($this->plantillaAEliminarId);

        if ($plantilla->activa) {
            session()->flash('warning', 'No puedes eliminar una plantilla activa. Desactívala primero.');
            return;
        }

        // Verificar si la plantilla está siendo usada por alguna carrera/período
        $enUso = CarrerasPeriodo::where('plantilla_acta_word_id', $plantilla->id)->exists();
        if ($enUso) {
            session()->flash('danger', 'No puedes eliminar esta plantilla porque está siendo usada por una o más Carreras/Períodos.');
            return;
        }

        // Eliminar archivo del storage
        if (Storage::disk('public')->exists($plantilla->archivo_path)) {
            Storage::disk('public')->delete($plantilla->archivo_path);
        }

        $nombrePlantilla = $plantilla->nombre;
        $plantilla->delete();

        session()->flash('success', "Plantilla '{$nombrePlantilla}' eliminada exitosamente.");
        $this->plantillaAEliminarId = null;
        $this->dispatchBrowserEvent('closeDeleteModal');
    }

    private function resetInput()
    {
        $this->nombre = null;
        $this->descripcion = null;
        $this->archivoWord = null;
        $this->resetValidation();
    }

    public function descargarWord($id)
    {
        $plantilla = PlantillaActaWord::findOrFail($id);
        
        if (!Storage::disk('public')->exists($plantilla->archivo_path)) {
            session()->flash('danger', 'El archivo no se encuentra en el servidor.');
            return;
        }

        return Storage::disk('public')->download($plantilla->archivo_path);
    }
}
