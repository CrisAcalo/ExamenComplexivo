<?php

namespace App\Http\Livewire;

use App\Helpers\ContextualAuth;
use App\Models\MiembrosTribunal;
use App\Models\PlanEvaluacion;
use App\Models\MiembroCalificacion;
use App\Models\CalificadorGeneralCarreraPeriodo;
use App\Models\Tribunale;
use App\Models\CarrerasPeriodo;
use App\Models\User;
use App\Models\CalificacionCriterio;
use App\Models\ComponenteRubrica;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;
use Dompdf\Dompdf;
use Dompdf\Options;

class TribunalesPrincipal extends Component
{
    use WithPagination;
    use \App\Http\Livewire\Traits\TemplateEvaluatorTrait;
    protected $paginationTheme = 'bootstrap';

    public $searchTerm = '';
    public $filtroEstado = 'TODOS';
    public $tribunalesActuales;

    public function mount() {}

    public function exportarActaTribunal($tribunalId)
    {
        try {
            $user = Auth::user();
            if (!$user) {
                session()->flash('danger', 'Usuario no autenticado.');
                $this->dispatchBrowserEvent('showFlashMessage');
                return;
            }

            $tribunal = Tribunale::with([
                'estudiante',
                'carrerasPeriodo.carrera',
                'carrerasPeriodo.periodo',
                'carrerasPeriodo.director',
                'carrerasPeriodo.docenteApoyo',
                'miembrosTribunales.user',
                'logs.user'
            ])->find($tribunalId);

            if (!$tribunal) {
                session()->flash('danger', 'Tribunal no encontrado.');
                $this->dispatchBrowserEvent('showFlashMessage');
                return;
            }

            if (!ContextualAuth::canCalifyInTribunal($user, $tribunal)) {
                session()->flash('danger', 'No tienes permisos para exportar el acta de este tribunal.');
                $this->dispatchBrowserEvent('showFlashMessage');
                return;
            }

            if ($tribunal->estado !== 'CERRADO') {
                session()->flash('warning', 'Solo se puede exportar el acta de tribunales cerrados.');
                $this->dispatchBrowserEvent('showFlashMessage');
                return;
            }

            // Obtener plantilla activa
            $plantillaActiva = $tribunal->carrerasPeriodo->plantillaActaWord;

            if (!$plantillaActiva) {
                session()->flash('danger', 'Falta configurar una plantilla de acta para esta carrera en el período actual. Por favor, configure el Plan de Evaluación.');
                $this->dispatchBrowserEvent('showFlashMessage');
                return;
            }

            // Verificar que el archivo exista
            $archivoPath = storage_path('app/public/' . $plantillaActiva->archivo_path);
            if (!file_exists($archivoPath)) {
                session()->flash('danger', 'El archivo de plantilla no existe en el servidor.');
                $this->dispatchBrowserEvent('showFlashMessage');
                return;
            }

            $planEvaluacionActivo = null;
            if ($tribunal->carrerasPeriodo) {
                $planEvaluacionActivo = PlanEvaluacion::with([
                    'itemsPlanEvaluacion.rubricaPlantilla.componentesRubrica.criteriosComponente.calificacionesCriterio',
                    'itemsPlanEvaluacion.asignacionesCalificadorComponentes'
                ])
                    ->where('carrera_periodo_id', $tribunal->carrera_periodo_id)
                    ->first();
            }

            $resumenNotasCalculadas = [];
            $todasLasCalificacionesDelTribunal = [];
            $notaFinalCalculadaDelTribunal = 0;

            if ($planEvaluacionActivo) {
                $datosCalculados = $this->calcularCalificacionesParaPDF($tribunal, $planEvaluacionActivo);
                $resumenNotasCalculadas = $datosCalculados['resumen'];
                $todasLasCalificacionesDelTribunal = $datosCalculados['detalle'];
                $notaFinalCalculadaDelTribunal = $datosCalculados['notaFinal'];
            }

            // Cargar plantilla con TemplateProcessor
            $templateProcessor = new \PhpOffice\PhpWord\TemplateProcessor($archivoPath);

            // Preparar datos del tribunal
            $estudiante = $tribunal->estudiante;
            $carrera = $tribunal->carrerasPeriodo->carrera ?? null;
            $periodo = $tribunal->carrerasPeriodo->periodo ?? null;
            $presidente = $tribunal->miembrosTribunales->where('status', 'PRESIDENTE')->first();
            $integrante1 = $tribunal->miembrosTribunales->where('status', 'INTEGRANTE1')->first();
            $integrante2 = $tribunal->miembrosTribunales->where('status', 'INTEGRANTE2')->first();
            $director = $tribunal->carrerasPeriodo->director ?? null;

            // Procesar nombre de carrera
            $nombreCarrera = $carrera->nombre ?? 'N/A';
            $nombreCarreraMayus = mb_strtoupper($nombreCarrera, 'UTF-8');
            $partes = explode(' ', $nombreCarreraMayus);
            if (count($partes) > 2) {
                array_splice($partes, -2);
            }
            $nombreCarreraFinal = implode(' ', $partes);

            // Variables Dinámicas por Ítem del Plan de Evaluación
            $index = 1;

            // Para mantener compatibilidad con actas antiguas (fallback)
            $notaTeoricoSobre20 = 0;
            $ponderacionTeorico = 0;
            $calificacionTeoricoPonderada = 0;
            $notaPracticoSobre20 = 0;
            $ponderacionPractico = 0;
            $calificacionPracticoPonderada = 0;

            if (!empty($resumenNotasCalculadas)) {
                foreach ($resumenNotasCalculadas as $itemResumen) {
                    $itemNombre = $itemResumen['nombre_item'] ?? 'Ítem ' . $index;
                    $itemNota = $itemResumen['nota_tribunal_sobre_20'] ?? 0;
                    $itemPonderacion = $itemResumen['ponderacion_global'] ?? 0;
                    $itemCalificacionPonderada = $itemResumen['puntaje_ponderado_item'] ?? 0;

                    // Retrocompatibilidad para las dos primeras iteraciones según su tipo
                    if ($itemResumen['tipo_item'] === 'NOTA_DIRECTA' && $ponderacionTeorico == 0) {
                        $notaTeoricoSobre20 = $itemNota;
                        $ponderacionTeorico = $itemPonderacion;
                        $calificacionTeoricoPonderada = round($itemCalificacionPonderada, 2);
                    } elseif ($itemResumen['tipo_item'] === 'RUBRICA_TABULAR' && $ponderacionPractico == 0) {
                        $notaPracticoSobre20 = $itemNota;
                        $ponderacionPractico = $itemPonderacion;
                        $calificacionPracticoPonderada = round($itemCalificacionPonderada, 2);
                    } elseif ($itemResumen['tipo_item'] === 'RUBRICA_COMPONENTE') {
                        $ponderacionPractico += $itemPonderacion;
                        $calificacionPracticoPonderada += round($itemCalificacionPonderada, 2);
                    }

                    $index++;
                }
            }

            $notaComponenteTeorico = $calificacionTeoricoPonderada;
            $notaComponentePractico = $calificacionPracticoPonderada;
            $notaFinalVisual = array_sum(array_column($resumenNotasCalculadas ?? [], 'puntaje_ponderado_item'));

            // Reemplazar variables usando el arreglo de datos planos para evaluación dinámica
            $datosPlanos = [];
            $datosPlanos['tribunal_id'] = $tribunal->id ?? 'N/A';
            $datosPlanos['estudiante_nombre'] = $estudiante->nombres ?? 'N/A';
            $datosPlanos['estudiante_apellidos'] = $estudiante->apellidos ?? 'N/A';
            $datosPlanos['estudiante_cedula'] = $estudiante->cedula ?? 'N/A';
            $datosPlanos['carrera_nombre'] = $nombreCarreraFinal;
            $datosPlanos['carrera_modalidad'] = $carrera->modalidad ?? 'N/A';
            $datosPlanos['periodo_codigo'] = $periodo->codigo_periodo ?? 'N/A';

            $fechaExamen = $tribunal->fecha ? \Carbon\Carbon::parse($tribunal->fecha) : \Carbon\Carbon::now();
            $datosPlanos['fecha_examen'] = $fechaExamen->format('d/m/Y');

            $datosPlanos['presidente_nombre'] = $presidente ? $this->formatearNombreCompleto($presidente->user->name ?? '', $presidente->user->lastname ?? '') : 'N/A';
            $datosPlanos['presidente_cedula'] = $presidente ? str_pad($presidente->user->cedula ?? '', 10, '0', STR_PAD_LEFT) : 'N/A';
            $datosPlanos['integrante1_nombre'] = $integrante1 ? $this->formatearNombreCompleto($integrante1->user->name ?? '', $integrante1->user->lastname ?? '') : 'N/A';
            $datosPlanos['integrante1_cedula'] = $integrante1 ? str_pad($integrante1->user->cedula ?? '', 10, '0', STR_PAD_LEFT) : 'N/A';
            $datosPlanos['integrante2_nombre'] = $integrante2 ? $this->formatearNombreCompleto($integrante2->user->name ?? '', $integrante2->user->lastname ?? '') : 'N/A';
            $datosPlanos['integrante2_cedula'] = $integrante2 ? str_pad($integrante2->user->cedula ?? '', 10, '0', STR_PAD_LEFT) : 'N/A';
            $datosPlanos['director_nombre'] = $director ? $this->formatearNombreCompleto($director->name ?? '', $director->lastname ?? '') : 'N/A';
            $datosPlanos['director_cedula'] = $director ? str_pad($director->cedula ?? '', 10, '0', STR_PAD_LEFT) : 'N/A';

            $datosPlanos['nota_componente_teorico'] = number_format((float)$notaComponenteTeorico, 2, '.', '');
            $datosPlanos['nota_componente_practico'] = number_format((float)$notaComponentePractico, 2, '.', '');
            $notaExactaParaCalculo = round((float) $notaFinalVisual, 2);
            $datosPlanos['nota_final'] = number_format((float)$notaFinalVisual, 2, '.', '');
            $datosPlanos['nota_final_letras'] = $this->numeroALetrasConPunto($notaFinalVisual);
            $datosPlanos['aprobado'] = $notaExactaParaCalculo >= 14 ? 'SÍ' : 'NO';
            $datosPlanos['aprobado_si'] = $notaExactaParaCalculo >= 14 ? 'X' : '';
            $datosPlanos['aprobado_no'] = $notaExactaParaCalculo < 14 ? 'X' : '';
            \Illuminate\Support\Facades\Log::info('ACTA_DEBUG:', [
                'notaFinalVisual' => $notaFinalVisual,
                'notaExactaParaCalculo' => $notaExactaParaCalculo,
                'aprobado_si' => $datosPlanos['aprobado_si'],
                'aprobado_no' => $datosPlanos['aprobado_no']
            ]);
            $datosPlanos['fecha_actual'] = \Carbon\Carbon::now()->format('d/m/Y');

            // Datos del estudiante
            $datosPlanos['estudiante_id'] = $estudiante->ID_estudiante ?? 'N/A';
            $datosPlanos['estudiante_nombre_completo'] = ($estudiante->apellidos ?? '') . ' ' . ($estudiante->nombres ?? '');

            // Procesar nombre de carrera (eliminar últimas dos palabras como en la vista)
            $datosPlanos['carrera_nombre_procesado'] = $nombreCarreraFinal;

            // Fechas en diferentes formatos
            $datosPlanos['fecha_examen_formato_completo'] = $fechaExamen->format('d/m/Y');
            $datosPlanos['fecha_formato_barra'] = $fechaExamen->format('d/m/Y');
            $datosPlanos['fecha_formato_mes_dia_ano'] = $fechaExamen->format('m/d/Y');

            // Inyectar Variables Dinámicas
            $index = 1;
            if (!empty($resumenNotasCalculadas)) {
                foreach ($resumenNotasCalculadas as $itemResumen) {
                    $itemNombre = $itemResumen['nombre_item'] ?? 'Ítem ' . $index;
                    $itemNota = $itemResumen['nota_tribunal_sobre_20'] ?? 0;
                    $itemPonderacion = $itemResumen['ponderacion_global'] ?? 0;
                    $itemCalificacionPonderada = $itemResumen['puntaje_ponderado_item'] ?? 0;

                    // Llenar variables dinámicas
                    $datosPlanos['item' . $index . '_nombre'] = $itemNombre;
                    $datosPlanos['item' . $index . '_nota_sobre_20'] = number_format((float)$itemNota, 2, '.', '');
                    $datosPlanos['item' . $index . '_ponderacion'] = $itemPonderacion;
                    $datosPlanos['item' . $index . '_calificacion_ponderada'] = number_format((float)$itemCalificacionPonderada, 2, '.', '');

                    $index++;
                }
            }

            // Rellenar variables vacías hasta el 5 para evitar variables huérfanas en Word
            for ($i = $index; $i <= 5; $i++) {
                $datosPlanos['item' . $i . '_nombre'] = 'N/A';
                $datosPlanos['item' . $i . '_nota_sobre_20'] = '0.00';
                $datosPlanos['item' . $i . '_ponderacion'] = 0;
                $datosPlanos['item' . $i . '_calificacion_ponderada'] = '0.00';
            }

            // Variables de calificación detallada (retrocompatibles)
            $datosPlanos['nota_teorico_sobre_20'] = number_format((float)$notaTeoricoSobre20, 2, '.', '');
            $datosPlanos['ponderacion_teorico'] = $ponderacionTeorico;
            $datosPlanos['calificacion_teorico_ponderada'] = number_format((float)$calificacionTeoricoPonderada, 2, '.', '');

            $datosPlanos['nota_practico_sobre_20'] = number_format((float)$notaPracticoSobre20, 2, '.', '');
            $datosPlanos['ponderacion_practico'] = $ponderacionPractico;
            $datosPlanos['calificacion_practico_ponderada'] = number_format((float)$calificacionPracticoPonderada, 2, '.', '');

            // Variables para componentes individuales de rúbrica
            $componentesRubrica = [];
            foreach ($resumenNotasCalculadas as $itemResumen) {
                if ($itemResumen['tipo_item'] === 'RUBRICA_COMPONENTE') {
                    $componentesRubrica[] = $itemResumen;
                }
            }

            // Componente 1
            if (isset($componentesRubrica[0])) {
                $datosPlanos['componente1_nombre'] = 'Parte escrita (resolución del problema profesional / estudio de caso)';
                $datosPlanos['componente1_nota'] = number_format((float)($componentesRubrica[0]['nota_tribunal_sobre_20'] ?? 0), 2, '.', '');
                $datosPlanos['componente1_ponderacion'] = $componentesRubrica[0]['ponderacion_global'] ?? 0;
                $datosPlanos['componente1_calificacion_ponderada'] = number_format((float)($componentesRubrica[0]['puntaje_ponderado_item'] ?? 0), 2, '.', '');
            } else {
                $datosPlanos['componente1_nombre'] = 'N/A';
                $datosPlanos['componente1_nota'] = '0.00';
                $datosPlanos['componente1_ponderacion'] = 0;
                $datosPlanos['componente1_calificacion_ponderada'] = '0.00';
            }

            // Componente 2
            if (isset($componentesRubrica[1])) {
                $datosPlanos['componente2_nombre'] = 'Defensa / sustentación/ exposición oral';
                $datosPlanos['componente2_nota'] = number_format((float)($componentesRubrica[1]['nota_tribunal_sobre_20'] ?? 0), 2, '.', '');
                $datosPlanos['componente2_ponderacion'] = $componentesRubrica[1]['ponderacion_global'] ?? 0;
                $datosPlanos['componente2_calificacion_ponderada'] = number_format((float)($componentesRubrica[1]['puntaje_ponderado_item'] ?? 0), 2, '.', '');
            } else {
                $datosPlanos['componente2_nombre'] = 'N/A';
                $datosPlanos['componente2_nota'] = '0.00';
                $datosPlanos['componente2_ponderacion'] = 0;
                $datosPlanos['componente2_calificacion_ponderada'] = '0.00';
            }

            // Aquí procesamos dinámicamente y evaluamos operaciones antes de aplicar setValue
            $this->procesarVariablesYExpresiones($templateProcessor, $datosPlanos);

            $nombreEstudiante = $tribunal->estudiante->nombres_completos_id ?? 'Estudiante';
            $nombreEstudiante = Str::slug($nombreEstudiante, '_');
            $fecha = $tribunal->fecha ? date('Y-m-d', strtotime($tribunal->fecha)) : date('Y-m-d');
            $nombreArchivoWord = "acta_tribunal_{$nombreEstudiante}_{$fecha}.docx";
            $nombreArchivoPdf = "acta_tribunal_{$nombreEstudiante}_{$fecha}.pdf";

            // Guardar Word temporal
            $tempWordPath = storage_path('app/temp/' . $nombreArchivoWord);
            if (!file_exists(dirname($tempWordPath))) {
                mkdir(dirname($tempWordPath), 0755, true);
            }
            $templateProcessor->saveAs($tempWordPath);

            $tempPdfPath = storage_path('app/temp/' . $nombreArchivoPdf);
            $gotenbergUrl = config('services.gotenberg.url');

            if (!empty($gotenbergUrl)) {
                // Usar Gotenberg
                $response = \Illuminate\Support\Facades\Http::attach(
                    'files',
                    file_get_contents($tempWordPath),
                    'document.docx'
                )->post(rtrim($gotenbergUrl, '/') . '/forms/libreoffice/convert');

                if ($response->successful()) {
                    file_put_contents($tempPdfPath, $response->body());
                } else {
                    throw new \Exception('Error de Gotenberg: ' . $response->status() . ' - ' . $response->body());
                }
            } else {
                // Fallback a PHPWord
                \PhpOffice\PhpWord\Settings::setPdfRendererPath(base_path('vendor/mpdf/mpdf'));
                \PhpOffice\PhpWord\Settings::setPdfRendererName(\PhpOffice\PhpWord\Settings::PDF_RENDERER_MPDF);

                $phpWord = \PhpOffice\PhpWord\IOFactory::load($tempWordPath);
                $pdfWriter = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'PDF');
                $pdfWriter->save($tempPdfPath);
            }

            // Eliminar Word temporal
            if (file_exists($tempWordPath)) {
                unlink($tempWordPath);
            }

            session()->flash('info', 'Acta generada exitosamente. Descargando...');
            $this->dispatchBrowserEvent('showFlashMessage');
            $this->dispatchBrowserEvent('downloadFile', ['path' => $nombreArchivoPdf]);
        } catch (\Exception $e) {
            session()->flash('danger', 'Error al generar el acta: ' . $e->getMessage());
            $this->dispatchBrowserEvent('showFlashMessage');
            Log::error('Error al exportar acta del tribunal: ' . $e->getMessage(), [
                'tribunal_id' => $tribunalId,
                'usuario_id' => auth()->id(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function calcularCalificacionesParaPDF($tribunal, $planEvaluacionActivo)
    {
        $resumenNotasCalculadas = [];
        $todasLasCalificacionesDelTribunal = [];
        $notaFinalCalculadaDelTribunal = 0;
        $sumaPonderacionesGlobalesItems = 0;

        if (!$planEvaluacionActivo || !$tribunal) {
            return [
                'resumen' => $resumenNotasCalculadas,
                'detalle' => $todasLasCalificacionesDelTribunal,
                'notaFinal' => $notaFinalCalculadaDelTribunal
            ];
        }

        $miembrosDelTribunal = $tribunal->miembrosTribunales;
        $idsMiembrosDelTribunal = $miembrosDelTribunal->pluck('id')->all();

        $calificadoresGeneralesUsers = $tribunal->carrerasPeriodo->docentesCalificadoresGenerales ?? collect();
        $idsCalificadoresGenerales = $calificadoresGeneralesUsers->pluck('id')->all();

        $directorId = $tribunal->carrerasPeriodo->director_id;
        $apoyoId = $tribunal->carrerasPeriodo->docente_apoyo_id;

        $todasLasMiembroCalificacion = MiembroCalificacion::where('tribunal_id', $tribunal->id)
            ->with(['itemPlanEvaluacion', 'userCalificador', 'criterioCalificado', 'opcionCalificacionElegida'])
            ->get();

        $calificacionesAgrupadasPorItem = $todasLasMiembroCalificacion->groupBy('item_plan_evaluacion_id');
        $calificacionesAgrupadasPorItemYUsuario = $calificacionesAgrupadasPorItem->map(function ($calificacionesDelItem) {
            return $calificacionesDelItem->groupBy('user_id');
        });

        foreach ($planEvaluacionActivo->itemsPlanEvaluacion as $itemPlan) {
            $calificacionesParaEsteItem = $todasLasMiembroCalificacion->where('item_plan_evaluacion_id', $itemPlan->id);
            $notaFinalItemCalculada = 0;
            $sumaPonderacionesGlobalesItems += $itemPlan->ponderacion_global;

            $resumenNotasCalculadas[$itemPlan->id] = [
                'nombre_item_plan' => $itemPlan->nombre_item,
                'tipo_item' => $itemPlan->tipo_item,
                'ponderacion_global' => $itemPlan->ponderacion_global,
                'rubrica_plantilla_nombre' => ($itemPlan->tipo_item === 'RUBRICA_TABULAR' && $itemPlan->rubricaPlantilla) ? $itemPlan->rubricaPlantilla->nombre : null,
                'nota_tribunal_sobre_20' => 0,
                'puntaje_ponderado_item' => 0,
                'observacion_general' => ''
            ];

            if ($itemPlan->tipo_item === 'NOTA_DIRECTA') {
                $califNotaDirecta = $calificacionesParaEsteItem
                    ->whereIn('user_id', array_filter([$directorId, $apoyoId]))
                    ->whereNull('criterio_id')
                    ->sortByDesc('updated_at')
                    ->first();

                if ($califNotaDirecta && is_numeric($califNotaDirecta->nota_obtenida_directa)) {
                    $notaFinalItemCalculada = (float) $califNotaDirecta->nota_obtenida_directa;
                }
            } elseif ($itemPlan->tipo_item === 'RUBRICA_TABULAR' && $itemPlan->rubricaPlantilla) {
                $notasRubricaPorGrupoCalificador = [];

                foreach ($itemPlan->asignacionesCalificadorComponentes as $asignacion) {
                    $componenteRubrica = $itemPlan->rubricaPlantilla->componentesRubrica->find($asignacion->componente_rubrica_id);
                    if (!$componenteRubrica) continue;

                    $grupoCalificadorResponsable = $asignacion->calificado_por;
                    $idsUsuariosDeEsteGrupo = [];

                    if ($grupoCalificadorResponsable === 'MIEMBROS_TRIBUNAL') {
                        $idsUsuariosDeEsteGrupo = $miembrosDelTribunal->pluck('user_id')->all();
                    } elseif ($grupoCalificadorResponsable === 'CALIFICADORES_GENERALES') {
                        $idsUsuariosDeEsteGrupo = $idsCalificadoresGenerales;
                    } elseif ($grupoCalificadorResponsable === 'DIRECTOR_CARRERA') {
                        $idsUsuariosDeEsteGrupo = [$directorId];
                    } elseif ($grupoCalificadorResponsable === 'DOCENTE_APOYO') {
                        $idsUsuariosDeEsteGrupo = [$apoyoId];
                    }

                    $idsUsuariosDeEsteGrupo = array_filter($idsUsuariosDeEsteGrupo);

                    $sumaNotasComponenteEsteGrupo = 0;
                    $conteoNotasComponenteEsteGrupo = 0;

                    foreach ($idsUsuariosDeEsteGrupo as $userIdCalificador) {
                        $calificacionesDelUsuarioParaItem = $calificacionesParaEsteItem->where('user_id', $userIdCalificador);

                        $notaComponenteParaUsuario = $this->calcularNotaComponenteParaUsuario($componenteRubrica, $calificacionesDelUsuarioParaItem);
                        if (is_numeric($notaComponenteParaUsuario)) {
                            $sumaNotasComponenteEsteGrupo += $notaComponenteParaUsuario;
                            $conteoNotasComponenteEsteGrupo++;
                        }
                    }

                    if ($conteoNotasComponenteEsteGrupo > 0) {
                        $promedioNotaComponenteEsteGrupo = $sumaNotasComponenteEsteGrupo / $conteoNotasComponenteEsteGrupo;
                        if (!isset($notasRubricaPorGrupoCalificador[$grupoCalificadorResponsable])) {
                            $notasRubricaPorGrupoCalificador[$grupoCalificadorResponsable] = [];
                        }
                        $notasRubricaPorGrupoCalificador[$grupoCalificadorResponsable][$componenteRubrica->id] = $promedioNotaComponenteEsteGrupo;
                    }
                }

                $sumaPuntajesPonderadosComponentes = 0;
                $sumaPonderacionesDeComponentesUsados = 0;

                if ($itemPlan->rubricaPlantilla && $itemPlan->rubricaPlantilla->componentesRubrica) {
                    foreach ($itemPlan->rubricaPlantilla->componentesRubrica as $compR) {
                        $asignacionComp = $itemPlan->asignacionesCalificadorComponentes->firstWhere('componente_rubrica_id', $compR->id);
                        if ($asignacionComp && isset($notasRubricaPorGrupoCalificador[$asignacionComp->calificado_por][$compR->id])) {
                            $sumaPuntajesPonderadosComponentes += $notasRubricaPorGrupoCalificador[$asignacionComp->calificado_por][$compR->id];
                            $sumaPonderacionesDeComponentesUsados += $compR->ponderacion;
                        }
                    }
                }

                if ($sumaPonderacionesDeComponentesUsados > 0) {
                    $notaRubricaBase100 = ($sumaPuntajesPonderadosComponentes / $sumaPonderacionesDeComponentesUsados) * 100;
                    $notaFinalItemCalculada = ($notaRubricaBase100 / 100) * 20;
                }

                if ($itemPlan->rubricaPlantilla && $itemPlan->rubricaPlantilla->componentesRubrica) {
                    foreach ($itemPlan->rubricaPlantilla->componentesRubrica as $compR) {
                        $asignacionComp = $itemPlan->asignacionesCalificadorComponentes->firstWhere('componente_rubrica_id', $compR->id);
                        if ($asignacionComp && isset($notasRubricaPorGrupoCalificador[$asignacionComp->calificado_por][$compR->id])) {
                            $notaComponenteSobre20 = round(($notasRubricaPorGrupoCalificador[$asignacionComp->calificado_por][$compR->id] / $compR->ponderacion) * 20, 2);
                            $ponderacionComponenteEnActa = ($compR->ponderacion / 100) * $itemPlan->ponderacion_global;
                            $puntajePonderadoComponente = round(($notaComponenteSobre20 * $ponderacionComponenteEnActa) / 100, 2);

                            $resumenNotasCalculadas[$itemPlan->id . '_comp_' . $compR->id] = [
                                'nombre_item_plan' => $compR->nombre,
                                'tipo_item' => 'RUBRICA_COMPONENTE',
                                'ponderacion_global' => $ponderacionComponenteEnActa,
                                'rubrica_plantilla_nombre' => $itemPlan->rubricaPlantilla->nombre,
                                'nota_tribunal_sobre_20' => $notaComponenteSobre20,
                                'puntaje_ponderado_item' => $puntajePonderadoComponente,
                                'observacion_general' => '',
                                'item_padre_id' => $itemPlan->id
                            ];
                        }
                    }
                }
            }

            $notaFinalItemCalculada = round((float) $notaFinalItemCalculada, 2);
            $resumenNotasCalculadas[$itemPlan->id]['nota_tribunal_sobre_20'] = $notaFinalItemCalculada;
            $resumenNotasCalculadas[$itemPlan->id]['puntaje_ponderado_item'] =
                round(($notaFinalItemCalculada * $itemPlan->ponderacion_global) / 100, 2);

            $notaFinalCalculadaDelTribunal += $resumenNotasCalculadas[$itemPlan->id]['puntaje_ponderado_item'];
        }

        $todosLosCalificadoresRelevantesUsers = collect();
        $todosLosCalificadoresRelevantesUsers = $todosLosCalificadoresRelevantesUsers->merge(
            $miembrosDelTribunal->map(fn($mt) => $mt->user->setAttribute('rol_evaluador', $mt->status))
        );
        $todosLosCalificadoresRelevantesUsers = $todosLosCalificadoresRelevantesUsers->merge(
            $calificadoresGeneralesUsers->map(fn($u) => $u->setAttribute('rol_evaluador', 'CALIFICADOR_GENERAL'))
        );

        if ($directorId) {
            $director = User::find($directorId);
            if ($director) {
                $todosLosCalificadoresRelevantesUsers = $todosLosCalificadoresRelevantesUsers->push(
                    $director->setAttribute('rol_evaluador', 'DIRECTOR_CARRERA')
                );
            }
        }

        if ($apoyoId) {
            $apoyo = User::find($apoyoId);
            if ($apoyo) {
                $todosLosCalificadoresRelevantesUsers = $todosLosCalificadoresRelevantesUsers->push(
                    $apoyo->setAttribute('rol_evaluador', 'DOCENTE_APOYO')
                );
            }
        }

        $todosLosCalificadoresRelevantesUsers = $todosLosCalificadoresRelevantesUsers->filter()->unique('id');

        foreach ($todosLosCalificadoresRelevantesUsers as $calificadorUser) {
            $todasLasCalificacionesDelTribunal[$calificadorUser->id] = [
                'usuario' => $calificadorUser,
                'rol_evaluador' => $calificadorUser->rol_evaluador,
                'calificaciones_por_item' => []
            ];

            foreach ($planEvaluacionActivo->itemsPlanEvaluacion as $itemPlan) {
                $calificacionDelUsuarioParaItem = $todasLasMiembroCalificacion
                    ->where('item_plan_evaluacion_id', $itemPlan->id)
                    ->where('user_id', $calificadorUser->id)
                    ->sortByDesc('updated_at')
                    ->first();

                $todasLasCalificacionesDelTribunal[$calificadorUser->id]['calificaciones_por_item'][$itemPlan->id] =
                    $calificacionDelUsuarioParaItem;
            }
        }

        return [
            'resumen' => $resumenNotasCalculadas,
            'detalle' => $todasLasCalificacionesDelTribunal,
            'notaFinal' => $notaFinalCalculadaDelTribunal
        ];
    }

    private function calcularNotaComponenteParaUsuario(ComponenteRubrica $componenteR, $calificacionesDelUsuario)
    {
        $puntajeObtenidoCriterios = 0;
        $maxPuntajePosibleCriterios = 0;
        $criteriosCalificadosCount = 0;

        foreach ($componenteR->criteriosComponente as $criterioR) {
            if ($criterioR->calificacionesCriterio->isNotEmpty()) {
                $maxValorCriterio = $criterioR->calificacionesCriterio->max('valor');
                if (is_numeric($maxValorCriterio)) {
                    $maxPuntajePosibleCriterios += (float) $maxValorCriterio;
                }
            }

            $calificacionCriterio = $calificacionesDelUsuario
                ->where('criterio_id', $criterioR->id)
                ->sortByDesc('updated_at')
                ->first();

            if ($calificacionCriterio && $calificacionCriterio->opcionCalificacionElegida) {
                $opcionElegida = $calificacionCriterio->opcionCalificacionElegida;
                if (is_numeric($opcionElegida->valor)) {
                    $puntajeObtenidoCriterios += (float) $opcionElegida->valor;
                    $criteriosCalificadosCount++;
                }
            }
        }

        if ($maxPuntajePosibleCriterios > 0 && $criteriosCalificadosCount === $componenteR->criteriosComponente->count()) {
            return ($puntajeObtenidoCriterios / $maxPuntajePosibleCriterios) * $componenteR->ponderacion;
        }

        return null;
    }

    public function render()
    {
        $user = Auth::user();
        if (!$user) {
            return view('livewire.tribunales.principal.view', [
                'tribunalesAsignados' => collect(),
                'mensajeNoAutorizado' => 'Usuario no autenticado.'
            ]);
        }

        $tribunalesParaCalificar = $this->obtenerTodosLosTribunalesDelUsuario($user);

        if (ContextualAuth::isSuperAdminOrAdmin($user) && $tribunalesParaCalificar->isEmpty()) {
            return view('livewire.tribunales.principal.view', [
                'tribunalesAsignados' => collect(),
                'mensajeNoAutorizado' => 'Como administrador, no tienes tribunales asignados específicos. Usa las vistas administrativas para gestionar todos los tribunales.'
            ]);
        }

        if ($tribunalesParaCalificar->isEmpty()) {
            return view('livewire.tribunales.principal.view', [
                'tribunalesAsignados' => collect(),
            ]);
        }

        $tribunalIds = $tribunalesParaCalificar->pluck('id')->unique();

        $tribunales = Tribunale::whereIn('id', $tribunalIds)
            ->with([
                'estudiante',
                'carrerasPeriodo.carrera',
                'carrerasPeriodo.periodo',
                'carrerasPeriodo.director',
                'carrerasPeriodo.docenteApoyo',
                'miembrosTribunales' => function ($query) use ($user) {
                    $query->where('user_id', $user->id);
                }
            ])
            ->get();

        $carreraPeriodoIds = $tribunales->pluck('carrera_periodo_id')->unique();
        $planes = PlanEvaluacion::whereIn('carrera_periodo_id', $carreraPeriodoIds)
            ->with(['itemsPlanEvaluacion.asignacionesCalificadorComponentes'])
            ->get()
            ->keyBy('carrera_periodo_id');

        $calificadorGeneralIds = CalificadorGeneralCarreraPeriodo::whereIn('carrera_periodo_id', $carreraPeriodoIds)
            ->where('user_id', $user->id)
            ->pluck('carrera_periodo_id')
            ->toArray();

        $calificacionesUsuario = MiembroCalificacion::whereIn('tribunal_id', $tribunalIds)
            ->where('user_id', $user->id)
            ->get()
            ->groupBy(function ($calificacion) {
                return $calificacion->tribunal_id . '_' . $calificacion->item_plan_evaluacion_id;
            });

        $tribunalesConRoles = $tribunales->map(function ($tribunal) use ($user, $calificadorGeneralIds) {
            $tribunal->tiposAsignacionUsuario = $this->determinarTiposAsignacion($tribunal, $user, $calificadorGeneralIds);

            $tribunal->esPresidente = false;
            foreach ($tribunal->tiposAsignacionUsuario as $rol) {
                if (strtolower($rol['descripcion']) === 'presidente') {
                    $tribunal->esPresidente = true;
                    break;
                }
            }

            return $tribunal;
        });

        if (!empty($this->searchTerm)) {
            $tribunalesConRoles = $tribunalesConRoles->filter(function ($tribunal) {
                $estudiante = $tribunal->estudiante;
                $carrera = $tribunal->carrerasPeriodo->carrera ?? null;
                $periodo = $tribunal->carrerasPeriodo->periodo ?? null;

                $searchTerm = strtolower($this->searchTerm);

                if ($estudiante) {
                    $nombreCompleto = strtolower($estudiante->nombres . ' ' . $estudiante->apellidos);
                    $idEstudiante = strtolower($estudiante->ID_estudiante);
                    if (str_contains($nombreCompleto, $searchTerm) || str_contains($idEstudiante, $searchTerm)) {
                        return true;
                    }
                }

                if ($carrera && str_contains(strtolower($carrera->nombre), $searchTerm)) {
                    return true;
                }

                if ($periodo && str_contains(strtolower($periodo->codigo_periodo), $searchTerm)) {
                    return true;
                }

                return false;
            });
        }

        if ($this->filtroEstado !== 'TODOS') {
            $tribunalesConRoles = $tribunalesConRoles->filter(function ($tribunal) use ($user, $planes, $calificadorGeneralIds, $calificacionesUsuario) {
                if ($this->filtroEstado === 'CERRADOS') {
                    return $tribunal->estado === 'CERRADO';
                }

                if ($tribunal->estado === 'CERRADO') {
                    return false;
                }

                $estadoTribunal = $this->determinarEstadoTribunalOptimizado($tribunal, $user, $planes, $calificadorGeneralIds, $calificacionesUsuario);

                if ($this->filtroEstado === 'PENDIENTES') {
                    return $estadoTribunal === 'PENDIENTE';
                } elseif ($this->filtroEstado === 'COMPLETADOS') {
                    return $estadoTribunal === 'COMPLETADO';
                }

                return true;
            });
        }

        $tribunalesConRoles = $tribunalesConRoles->sortByDesc(function ($tribunal) {
            return $tribunal->fecha . ' ' . $tribunal->hora_inicio;
        });

        $page = $this->resolvePage();
        $perPage = 10;
        $itemsForCurrentPage = $tribunalesConRoles->slice(($page - 1) * $perPage, $perPage);
        $paginatedTribunales = new \Illuminate\Pagination\LengthAwarePaginator(
            $itemsForCurrentPage,
            $tribunalesConRoles->count(),
            $perPage,
            $page,
            ['path' => request()->url()]
        );

        return view('livewire.tribunales.principal.view', [
            'tribunalesAsignados' => $paginatedTribunales,
        ]);
    }

    private function obtenerTodosLosTribunalesDelUsuario($user)
    {
        $tribunales = collect();

        $tribunalesComoMiembro = MiembrosTribunal::where('user_id', $user->id)
            ->with('tribunal')
            ->get()
            ->pluck('tribunal')
            ->filter();

        $tribunales = $tribunales->merge($tribunalesComoMiembro);

        $carreraPeriodosComoCalificadorGeneral = CalificadorGeneralCarreraPeriodo::where('user_id', $user->id)
            ->pluck('carrera_periodo_id');

        if ($carreraPeriodosComoCalificadorGeneral->isNotEmpty()) {
            $tribunalesComoCalificadorGeneral = Tribunale::whereIn('carrera_periodo_id', $carreraPeriodosComoCalificadorGeneral)
                ->get();
            $tribunales = $tribunales->merge($tribunalesComoCalificadorGeneral);
        }

        $carreraPeriodosComoDirectorOApoyo = CarrerasPeriodo::where(function ($query) use ($user) {
            $query->where('director_id', $user->id)
                ->orWhere('docente_apoyo_id', $user->id);
        })->pluck('id');

        if ($carreraPeriodosComoDirectorOApoyo->isNotEmpty()) {
            $planesConNotaDirecta = PlanEvaluacion::whereIn('carrera_periodo_id', $carreraPeriodosComoDirectorOApoyo)
                ->whereHas('itemsPlanEvaluacion', function ($query) {
                    $query->where('tipo_item', 'NOTA_DIRECTA');
                })
                ->pluck('carrera_periodo_id');

            if ($planesConNotaDirecta->isNotEmpty()) {
                $tribunalesConNotaDirecta = Tribunale::whereIn('carrera_periodo_id', $planesConNotaDirecta)
                    ->get();
                $tribunales = $tribunales->merge($tribunalesConNotaDirecta);
            }
        }

        return $tribunales->unique('id');
    }

    private function determinarTiposAsignacion($tribunal, $user, $calificadorGeneralIds)
    {
        $roles = [];

        foreach ($tribunal->miembrosTribunales as $miembroDirecto) {
            $roles[] = [
                'tipo' => 'miembro_tribunal',
                'descripcion' => ucwords(strtolower(str_replace('_', ' ', $miembroDirecto->status))),
                'badge_class' => 'bg-primary'
            ];
        }

        if ($tribunal->carrerasPeriodo->director_id == $user->id) {
            $roles[] = [
                'tipo' => 'director',
                'descripcion' => 'Director de Carrera',
                'badge_class' => 'bg-success'
            ];
        }

        if ($tribunal->carrerasPeriodo->docente_apoyo_id == $user->id) {
            $roles[] = [
                'tipo' => 'apoyo',
                'descripcion' => 'Docente de Apoyo',
                'badge_class' => 'bg-info text-dark'
            ];
        }

        if (in_array($tribunal->carrera_periodo_id, $calificadorGeneralIds)) {
            $roles[] = [
                'tipo' => 'calificador_general',
                'descripcion' => 'Calificador General',
                'badge_class' => 'bg-warning text-dark'
            ];
        }

        if (empty($roles)) {
            $roles[] = [
                'tipo' => 'no_definido',
                'descripcion' => 'No Definido',
                'badge_class' => 'bg-secondary'
            ];
        }

        return $roles;
    }

    private function determinarEstadoTribunalOptimizado($tribunal, $user, $planes, $calificadorGeneralIds, $calificacionesUsuario)
    {
        $plan = $planes->get($tribunal->carrera_periodo_id);

        if (!$plan) {
            return 'PENDIENTE';
        }

        $itemsQueDebeCalificar = [];
        $itemsCalificados = [];

        $esCalificadorGeneral = in_array($tribunal->carrera_periodo_id, $calificadorGeneralIds);

        $esDirector = $tribunal->carrerasPeriodo->director_id == $user->id;
        $esDocenteApoyo = $tribunal->carrerasPeriodo->docente_apoyo_id == $user->id;

        foreach ($plan->itemsPlanEvaluacion as $itemPlan) {
            $debeCalificarEsteItem = false;

            if ($itemPlan->tipo_item === 'NOTA_DIRECTA') {
                if ($itemPlan->calificado_por_nota_directa === 'DIRECTOR_CARRERA' && $esDirector) {
                    $debeCalificarEsteItem = true;
                } elseif ($itemPlan->calificado_por_nota_directa === 'DOCENTE_APOYO' && $esDocenteApoyo) {
                    $debeCalificarEsteItem = true;
                }
            } elseif ($itemPlan->tipo_item === 'RUBRICA_TABULAR') {
                foreach ($itemPlan->asignacionesCalificadorComponentes as $asignacion) {
                    if ($asignacion->calificado_por === 'MIEMBROS_TRIBUNAL') {
                        $debeCalificarEsteItem = true;
                        break;
                    } elseif ($asignacion->calificado_por === 'CALIFICADORES_GENERALES' && $esCalificadorGeneral) {
                        $debeCalificarEsteItem = true;
                        break;
                    } elseif ($asignacion->calificado_por === 'DIRECTOR_CARRERA' && $esDirector) {
                        $debeCalificarEsteItem = true;
                        break;
                    } elseif ($asignacion->calificado_por === 'DOCENTE_APOYO' && $esDocenteApoyo) {
                        $debeCalificarEsteItem = true;
                        break;
                    }
                }
            }

            if ($debeCalificarEsteItem) {
                $itemsQueDebeCalificar[] = $itemPlan->id;

                $claveCalificacion = $tribunal->id . '_' . $itemPlan->id;
                if ($calificacionesUsuario->has($claveCalificacion)) {
                    $itemsCalificados[] = $itemPlan->id;
                }
            }
        }

        if (empty($itemsQueDebeCalificar)) {
            return 'PENDIENTE';
        }

        if (count($itemsCalificados) === count($itemsQueDebeCalificar)) {
            return 'COMPLETADO';
        }

        return 'PENDIENTE';
    }

    private function determinarEstadoTribunal($tribunal, $user)
    {
        $plan = PlanEvaluacion::where('carrera_periodo_id', $tribunal->carrera_periodo_id)
            ->with([
                'itemsPlanEvaluacion.asignacionesCalificadorComponentes'
            ])
            ->first();

        if (!$plan) {
            return 'PENDIENTE';
        }

        $itemsQueDebeCalificar = [];
        $itemsCalificados = [];

        $esCalificadorGeneral = CalificadorGeneralCarreraPeriodo::where('carrera_periodo_id', $tribunal->carrera_periodo_id)
            ->where('user_id', $user->id)
            ->exists();

        $esDirector = $tribunal->carrerasPeriodo->director_id == $user->id;
        $esDocenteApoyo = $tribunal->carrerasPeriodo->docente_apoyo_id == $user->id;

        foreach ($plan->itemsPlanEvaluacion as $itemPlan) {
            $debeCalificarEsteItem = false;

            if ($itemPlan->tipo_item === 'NOTA_DIRECTA') {
                if ($itemPlan->calificado_por_nota_directa === 'DIRECTOR_CARRERA' && $esDirector) {
                    $debeCalificarEsteItem = true;
                } elseif ($itemPlan->calificado_por_nota_directa === 'DOCENTE_APOYO' && $esDocenteApoyo) {
                    $debeCalificarEsteItem = true;
                }
            } elseif ($itemPlan->tipo_item === 'RUBRICA_TABULAR') {
                foreach ($itemPlan->asignacionesCalificadorComponentes as $asignacion) {
                    if ($asignacion->calificado_por === 'MIEMBROS_TRIBUNAL') {
                        $esMiembroTribunal = MiembrosTribunal::where('tribunal_id', $tribunal->id)
                            ->where('user_id', $user->id)
                            ->exists();
                        if ($esMiembroTribunal) {
                            $debeCalificarEsteItem = true;
                            break;
                        }
                    } elseif ($asignacion->calificado_por === 'CALIFICADORES_GENERALES' && $esCalificadorGeneral) {
                        $debeCalificarEsteItem = true;
                        break;
                    } elseif ($asignacion->calificado_por === 'DIRECTOR_CARRERA' && $esDirector) {
                        $debeCalificarEsteItem = true;
                        break;
                    } elseif ($asignacion->calificado_por === 'DOCENTE_APOYO' && $esDocenteApoyo) {
                        $debeCalificarEsteItem = true;
                        break;
                    }
                }
            }

            if ($debeCalificarEsteItem) {
                $itemsQueDebeCalificar[] = $itemPlan->id;

                $calificacionExistente = MiembroCalificacion::where('tribunal_id', $tribunal->id)
                    ->where('user_id', $user->id)
                    ->where('item_plan_evaluacion_id', $itemPlan->id)
                    ->exists();

                if ($calificacionExistente) {
                    $itemsCalificados[] = $itemPlan->id;
                }
            }
        }

        if (empty($itemsQueDebeCalificar)) {
            return 'PENDIENTE';
        }

        if (count($itemsCalificados) === count($itemsQueDebeCalificar)) {
            return 'COMPLETADO';
        }

        return 'PENDIENTE';
    }
    private function formatearNombreCompleto($name, $lastname): string
    {
        $name = trim($name ?? '');
        $lastname = trim($lastname ?? '');

        if (empty($lastname)) return $name;
        if (empty($name)) return $lastname;

        if (str_contains(strtoupper($name), strtoupper($lastname))) {
            return $name; // El apellido ya está incluido en el nombre
        }

        return $name . ' ' . $lastname;
    }

    private function numeroALetrasConPunto($numero): string
    {
        $parteEntera = floor($numero);
        $parteDecimal = round(($numero - $parteEntera) * 100);

        $textoEntera = $this->convertir0a99($parteEntera);
        $textoDecimal = $this->convertir0a99($parteDecimal);

        return number_format($numero, 2) . ' ' . $textoEntera . ' PUNTO ' . $textoDecimal;
    }

    private function convertir0a99($num): string
    {
        $num = (int)$num;
        $unidades = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE'];
        $decenas = ['', '', 'VEINTE', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];

        if ($num === 0) return 'CERO';
        if ($num < 20) return $unidades[$num];
        if ($num === 20) return 'VEINTE';
        if ($num < 30) return 'VEINTI' . $unidades[$num - 20];

        $decena = floor($num / 10);
        $unidad = $num % 10;

        if ($unidad === 0) return $decenas[$decena];
        return $decenas[$decena] . ' Y ' . $unidades[$unidad];
    }

    public function cerrarTribunal($tribunalId)
    {
        $tribunal = \App\Models\Tribunale::find($tribunalId);
        if (!$tribunal) return;

        $user = \Illuminate\Support\Facades\Auth::user();
        if (!\App\Helpers\ContextualAuth::isPresidentOfTribunal($user, $tribunalId)) {
            session()->flash('danger', 'Solo el Presidente del tribunal puede cerrarlo desde esta vista.');
            $this->dispatchBrowserEvent('showFlashMessage');
            return;
        }

        if ($tribunal->estado === 'CERRADO') {
            session()->flash('info', 'El tribunal ya está cerrado.');
            $this->dispatchBrowserEvent('showFlashMessage');
            return;
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($tribunal, $user) {
            $tribunal->update(['estado' => 'CERRADO']);

            \App\Models\TribunalLog::create([
                'tribunal_id' => $tribunal->id,
                'user_id' => $user->id,
                'accion' => 'CIERRE_TRIBUNAL',
                'descripcion' => 'Tribunal cerrado por el Presidente. No se permitirán más modificaciones ni evaluaciones.',
                'datos_antiguos' => ['estado' => 'ABIERTO'],
                'datos_nuevos' => ['estado' => 'CERRADO']
            ]);
        });

        session()->flash('success', 'Tribunal cerrado exitosamente. Ya puede exportar el acta.');
        $this->dispatchBrowserEvent('showFlashMessage');
    }

    public function abrirTribunal($tribunalId)
    {
        $tribunal = \App\Models\Tribunale::find($tribunalId);
        if (!$tribunal) return;

        $user = \Illuminate\Support\Facades\Auth::user();
        if (!\App\Helpers\ContextualAuth::isPresidentOfTribunal($user, $tribunalId)) {
            session()->flash('danger', 'Solo el Presidente del tribunal puede abrirlo desde esta vista.');
            $this->dispatchBrowserEvent('showFlashMessage');
            return;
        }

        if ($tribunal->estado === 'ABIERTO') {
            session()->flash('info', 'El tribunal ya está abierto.');
            $this->dispatchBrowserEvent('showFlashMessage');
            return;
        }

        $fechaHoraActual = now();
        $fechaHoraFinTribunal = \Carbon\Carbon::parse($tribunal->fecha . ' ' . $tribunal->hora_fin);

        if ($fechaHoraActual->greaterThan($fechaHoraFinTribunal)) {
            session()->flash('warning', 'No se puede abrir el tribunal. La franja horaria ya ha finalizado (' . $fechaHoraFinTribunal->format('d/m/Y H:i') . ').');
            $this->dispatchBrowserEvent('showFlashMessage');
            return;
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($tribunal, $user) {
            $tribunal->update(['estado' => 'ABIERTO']);

            \App\Models\TribunalLog::create([
                'tribunal_id' => $tribunal->id,
                'user_id' => $user->id,
                'accion' => 'APERTURA_TRIBUNAL',
                'descripcion' => 'Tribunal abierto por el Presidente. Se permiten modificaciones y evaluaciones.',
                'datos_antiguos' => ['estado' => 'CERRADO'],
                'datos_nuevos' => ['estado' => 'ABIERTO']
            ]);
        });

        session()->flash('success', 'Tribunal abierto exitosamente.');
        $this->dispatchBrowserEvent('showFlashMessage');
    }
}
