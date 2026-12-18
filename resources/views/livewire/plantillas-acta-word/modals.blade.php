{{-- Modal Subir Plantilla --}}
<div wire:ignore.self class="modal fade" id="uploadModal" data-bs-backdrop="static" tabindex="-1"
    role="dialog" aria-labelledby="uploadModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <div class="w-100">
                    <h5 class="modal-title fw-bold" id="uploadModalLabel">
                        <i class="bi bi-cloud-upload me-2"></i>Subir Plantilla Word
                    </h5>
                    <hr>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"
                        style="position: absolute; right: 20px; top: 20px;"></button>
            </div>

            <div class="modal-body p-4">
                <form wire:submit.prevent="subirPlantilla">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Nombre de la Plantilla <span class="text-danger">*</span></label>
                        <input type="text" class="form-control @error('nombre') is-invalid @enderror"
                               wire:model="nombre" placeholder="Ej: Acta Tribunal 2025">
                        @error('nombre')
                            <div class="text-danger small mt-1">
                                <i class="bi bi-exclamation-circle me-1"></i>{{ $message }}
                            </div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Descripción (Opcional)</label>
                        <textarea class="form-control @error('descripcion') is-invalid @enderror"
                                  wire:model="descripcion" rows="2"></textarea>
                        @error('descripcion')
                            <div class="text-danger small mt-1">
                                <i class="bi bi-exclamation-circle me-1"></i>{{ $message }}
                            </div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">
                            <i class="bi bi-file-earmark-word text-primary me-1"></i>Archivo Word
                            <span class="text-danger">*</span>
                        </label>
                        <input type="file" class="form-control @error('archivoWord') is-invalid @enderror"
                               wire:model="archivoWord" accept=".doc,.docx" id="archivoWord">
                        @error('archivoWord')
                            <div class="text-danger small mt-1">
                                <i class="bi bi-exclamation-circle me-1"></i>{{ $message }}
                            </div>
                        @enderror
                    </div>

                    <div wire:loading wire:target="archivoWord" class="alert alert-secondary">
                        <i class="bi bi-hourglass-split me-2"></i>
                        Cargando archivo...
                    </div>

                    @if ($archivoWord && !$errors->has('archivoWord'))
                        <div class="alert alert-success">
                            <i class="bi bi-check-circle me-2"></i>
                            Archivo cargado: <strong>{{ $archivoWord->getClientOriginalName() }}</strong>
                            ({{ number_format($archivoWord->getSize() / 1024, 2) }} KB)
                        </div>
                    @endif

                    <div class="d-flex justify-content-end">
                        <button type="submit"
                                class="btn btn-primary px-4"
                                wire:loading.attr="disabled"
                                wire:target="subirPlantilla, archivoWord">
                            <span wire:loading wire:target="subirPlantilla"
                                  class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                            <i class="bi bi-upload me-2" wire:loading.remove wire:target="subirPlantilla"></i>
                            <span wire:loading.remove wire:target="subirPlantilla">Subir Plantilla</span>
                            <span wire:loading wire:target="subirPlantilla">Subiendo...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- Modal Eliminar --}}
<div wire:ignore.self class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle me-2"></i>Confirmar Eliminación
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>¿Estás seguro de que deseas eliminar esta plantilla?</p>
                <p class="text-muted"><small>Esta acción no se puede deshacer.</small></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" wire:click="delete">Eliminar</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal Variables Disponibles --}}
<div class="modal fade" id="variablesModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header" style="background-color: #f8f9fa;">
                <h5 class="modal-title fw-bold" style="color: #2d7a5f;">
                    <i class="bi bi-info-circle me-2"></i>Variables Disponibles para Plantillas
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="alert alert-info m-3 rounded-3 border-0 bg-opacity-25" style="background-color: #d1ecf1;">
                    <i class="bi bi-lightbulb-fill text-info me-2"></i>
                    <strong>Tip:</strong> Copia la variable (incluyendo los símbolos <code>${}</code>) y pégala en tu documento de Word donde desees que aparezca la información.
                </div>

                <div class="alert alert-warning m-3 mt-0 rounded-3 border-0 bg-opacity-25" style="background-color: #fff3cd;">
                    <h6 class="fw-bold mb-2"><i class="bi bi-lightning-charge-fill text-warning me-2"></i>¡NUEVO! Operaciones Avanzadas</h6>
                    <p class="mb-2 text-dark small">Ahora puedes realizar operaciones matemáticas, condicionales lógicos y transformaciones de texto directamente dentro de tu plantilla de Word.</p>
                    <ul class="mb-0 text-dark small ps-3">
                        <li><strong>Sumas/Restas:</strong> <code>${item1_ponderacion + item2_ponderacion}</code></li>
                        <li><strong>Condicionales lógicos:</strong> <code>${nota_final >= 14 ? 'APROBADO' : 'REPROBADO'}</code></li>
                        <li><strong>Transformación a letras:</strong> <code>${letras(nota_final)}</code></li>
                        <li><strong>Redondeo (2 decimales por defecto):</strong> <code>${redondear(nota_final, 1)}</code></li>
                    </ul>
                </div>
                
                <div class="accordion accordion-flush" id="variablesAccordion">
                    {{-- Variables Generales --}}
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="headingGenerales">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseGenerales" aria-expanded="true" aria-controls="collapseGenerales">
                                <strong>Variables Generales (Comunes)</strong>
                            </button>
                        </h2>
                        <div id="collapseGenerales" class="accordion-collapse collapse show" aria-labelledby="headingGenerales">
                            <div class="accordion-body p-0">
                                <table class="table table-hover mb-0">
                                    <thead class="bg-light">
                                        <tr>
                                            <th class="ps-4">Variable</th>
                                            <th>Significado / Valor que se mostrará</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($variablesDisponibles as $variable => $descripcion)
                                        <tr>
                                            <td class="ps-4 text-nowrap">
                                                <code class="user-select-all bg-light px-2 py-1 rounded border">{{ $variable }}</code>
                                            </td>
                                            <td class="text-muted">{{ $descripcion }}</td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    {{-- Variables por Plan --}}
                    @if(!empty($variablesPorPlan))
                        @foreach($variablesPorPlan as $planKey => $variablesPlan)
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="headingPlan{{ $loop->index }}">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapsePlan{{ $loop->index }}" aria-expanded="false" aria-controls="collapsePlan{{ $loop->index }}">
                                    <strong>Plan de Evaluación: {{ $planKey }}</strong>
                                </button>
                            </h2>
                            <div id="collapsePlan{{ $loop->index }}" class="accordion-collapse collapse" aria-labelledby="headingPlan{{ $loop->index }}">
                                <div class="accordion-body p-0">
                                    <table class="table table-hover mb-0">
                                        <thead class="bg-light">
                                            <tr>
                                                <th class="ps-4">Variable</th>
                                                <th>Significado</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($variablesPlan as $variable => $descripcion)
                                            <tr>
                                                <td class="ps-4 text-nowrap">
                                                    <code class="user-select-all bg-light px-2 py-1 rounded border">{{ $variable }}</code>
                                                </td>
                                                <td class="text-muted">{{ $descripcion }}</td>
                                            </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        @endforeach
                    @endif
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal Previsualización PDF --}}
<div class="modal fade" id="previewModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered" style="max-width: 90%;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header" style="background-color: #f8f9fa;">
                <h5 class="modal-title fw-bold" style="color: #2d7a5f;" id="previewModalTitle">
                    <i class="bi bi-file-pdf me-2"></i>Previsualización de Plantilla
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="alert alert-warning m-3 mb-0 rounded-3 border-0 d-flex align-items-center">
                    <i class="bi bi-pencil-square fs-5 me-3 text-warning"></i>
                    <div>
                        <strong>¿Desea editar esta plantilla?</strong>
                        Descargue el archivo Word usando el botón <i class="bi bi-cloud-download"></i>,
                        modifíquelo en su computadora y vuelva a subirlo al sistema.
                    </div>
                </div>
                <div style="height: 75vh;" class="p-3">
                    <iframe id="previewIframe" src="" style="width: 100%; height: 100%; border: 1px solid #dee2e6; border-radius: 8px;"></iframe>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    window.addEventListener('closeModal', event => {
        let modal = bootstrap.Modal.getInstance(document.getElementById('uploadModal'));
        if (modal) modal.hide();
    });

    window.addEventListener('openDeleteModal', event => {
        let modal = new bootstrap.Modal(document.getElementById('deleteModal'));
        modal.show();
    });

    window.addEventListener('closeDeleteModal', event => {
        let modal = bootstrap.Modal.getInstance(document.getElementById('deleteModal'));
        if (modal) modal.hide();
    });

    window.addEventListener('openVariablesModal', event => {
        let modal = new bootstrap.Modal(document.getElementById('variablesModal'));
        modal.show();
    });

    function openPreviewModal(url, nombre) {
        document.getElementById('previewModalTitle').innerHTML = '<i class="bi bi-file-pdf me-2"></i>Previsualización: ' + nombre;
        document.getElementById('previewIframe').src = url;
        let modal = new bootstrap.Modal(document.getElementById('previewModal'));
        modal.show();
    }

    // Limpiar iframe al cerrar el modal de previsualización
    document.getElementById('previewModal').addEventListener('hidden.bs.modal', function () {
        document.getElementById('previewIframe').src = '';
    });
</script>
@endpush
