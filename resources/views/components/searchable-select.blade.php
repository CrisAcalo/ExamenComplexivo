@props(['placeholder' => 'Seleccione una opción...'])

@php
    $modelName = $attributes->wire('model')->value();
    $hasError = $errors->has($modelName);
@endphp

<div class="searchable-select-wrapper {{ $hasError ? 'has-livewire-error' : '' }}"
    wire:key="searchable-select-{{ str_replace('.', '-', $modelName) }}{{ $attributes->has('id') ? '-' . $attributes->get('id') : '' }}"
    x-data="searchableSelect({
        value: @entangle($attributes->wire('model')),
        placeholder: '{{ $placeholder }}'
    })" x-init="initSelect()">

    <!-- Contenedor oculto gestionado por Livewire para actualizar dinámicamente las opciones -->
    <div class="d-none" x-ref="optionsContainer">
        {{ $slot }}
    </div>

    <!-- Select real gestionado por TomSelect e ignorado por Livewire -->
    <div wire:ignore>
        <select x-ref="select" {{ $attributes->whereDoesntStartWith('wire:model')->merge(['class' => 'form-select']) }}>
        </select>
    </div>
</div>

@once
    @push('scripts')
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('searchableSelect', (config) => ({
                    value: config.value,
                    tom: null,
                    observer: null,
                    initTomSelect() {
                        if (this.$refs.select.tomselect) {
                            this.tom = this.$refs.select.tomselect;
                            return;
                        }

                        this.tom = new TomSelect(this.$refs.select, {
                            create: false,
                            placeholder: config.placeholder,
                            maxOptions: null,
                            render: {
                                no_results: function(data, escape) {
                                    return '<div class="no-results" style="padding: 10px;">No se encontraron resultados para "' +
                                        escape(data.input) + '"</div>';
                                }
                            }
                        });
                        this.tom.on('change', (val) => {
                            if (!this.isUpdating) {
                                this.value = val;
                                // Remover la clase de error visual instantáneamente en el frontend
                                this.$el.classList.remove('has-livewire-error');
                            }
                        });
                    },
                    initSelect() {
                        this.isUpdating = false;
                        this.lastHtml = this.$refs.optionsContainer.innerHTML;

                        // Escuchar cambios en el valor para quitar el estado de error instantáneamente
                        this.$watch('value', (newValue) => {
                            if (newValue && newValue !== '') {
                                this.$el.classList.remove('has-livewire-error');
                            }
                        });

                        if (this.$refs.select.tomselect) {
                            // Alpine se recreó pero el DOM de TomSelect sobrevivió al morphdom
                            this.tom = this.$refs.select.tomselect;
                            this.initTomSelect(); // Para volver a atar el listener de change si se perdió
                        } else {
                            // Clonar las opciones iniciales al select real solo si es la primera vez
                            this.$refs.select.innerHTML = this.$refs.optionsContainer.innerHTML;

                            // Inicializar TomSelect
                            this.initTomSelect();
                        }

                        // Establecer el valor inicial que tiene Livewire
                        if (this.value) {
                            this.isUpdating = true;
                            this.tom.setValue(this.value, true);
                            this.isUpdating = false;
                        }

                        // Evento: de Livewire/Alpine hacia TomSelect
                        this.$watch('value', (val) => {
                            if (this.tom && this.tom.getValue() !== val) {
                                this.isUpdating = true;
                                this.tom.setValue(val, true); // silent update
                                this.isUpdating = false;
                            }
                        });

                        // Observador de mutaciones para opciones dinámicas (e.g. cambia departamento -> cambian ciudades)
                        this.observer = new MutationObserver(() => {
                            if (!this.tom) return;

                            let newHtml = this.$refs.optionsContainer.innerHTML;
                            if (this.lastHtml === newHtml) return;
                            this.lastHtml = newHtml;

                            try {
                                this.isUpdating = true;

                                // Guardamos el valor seleccionado actualmente en TomSelect
                                let currentVal = this.tom.getValue();

                                // Limpiar solo las opciones (manteniendo intacta la instancia y los eventos)
                                this.tom.clearOptions();

                                // Sincronizar grupos (optgroups) si existen
                                let groups = this.$refs.optionsContainer.querySelectorAll(
                                    'optgroup');
                                groups.forEach(group => {
                                    this.tom.addOptionGroup(group.label, {
                                        label: group.label,
                                        value: group.label
                                    });
                                });

                                // Sincronizar las opciones vinculándolas a sus grupos correspondientes
                                let options = this.$refs.optionsContainer.querySelectorAll(
                                'option');
                                options.forEach(opt => {
                                    let group = opt.closest('optgroup');
                                    this.tom.addOption({
                                        value: opt.value,
                                        text: opt.text,
                                        optgroup: group ? group.label : '',
                                        disabled: opt.disabled
                                    });
                                });

                                // Restauramos el valor de Alpine (sincronizado con Livewire) en lugar del valor local para evitar race conditions
                                if (this.value) {
                                    this.tom.setValue(this.value, true);
                                }
                            } catch (e) {
                                console.error("Error updating TomSelect:", e);
                            } finally {
                                this.isUpdating = false;
                                // Sincronizar el valor final hacia Livewire en caso de que la opción ya no exista
                                if (this.value !== this.tom.getValue()) {
                                    this.value = this.tom.getValue();
                                }
                            }
                        });

                        this.observer.observe(this.$refs.optionsContainer, {
                            childList: true,
                            subtree: true
                        });
                    },
                    destroy() {
                        if (this.observer) this.observer.disconnect();
                        if (this.tom) this.tom.destroy();
                    }
                }));
            });
        </script>
        <style>
            .searchable-select-wrapper {
                width: 100%;
            }

            .input-group>.searchable-select-wrapper {
                flex: 1 1 auto;
                width: 1%;
                min-width: 0;
            }

            /* Asegurarnos de que el contenedor externo no tenga bordes que interfieran */
            .ts-wrapper.form-select {
                border: none !important;
                padding: 0 !important;
                background-image: none !important;
                box-shadow: none !important;
            }

            /* Ajustes estéticos base para hacer match con Bootstrap */
            .searchable-select-wrapper .ts-wrapper.form-select .ts-control {
                border: 1px solid #ced4da;
                border-radius: 0.375rem;
                min-height: 38px;
                padding: 0.375rem 2.25rem 0.375rem 0.75rem;
                font-size: 1rem;
                font-weight: 400;
                line-height: 1.5;
                color: #212529;
                background-color: #fff;
            }

            /* Bordes rectos para agrupar con el input-group-text */
            .searchable-select-wrapper .ts-wrapper.form-select.border-start-0 .ts-control {
                border-top-left-radius: 0;
                border-bottom-left-radius: 0;
                border-left: 0;
            }

            /* Focus state estándar */
            .searchable-select-wrapper .ts-wrapper.form-select.focus .ts-control {
                border-color: #86b7fe;
                box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
            }

            /* Estado de error manejado por Livewire/Alpine */
            .searchable-select-wrapper.has-livewire-error .ts-wrapper.form-select .ts-control {
                border-color: #dc3545;
                padding-right: calc(1.5em + 0.75rem);
                background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23dc3545'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3e%3c/svg%3e");
                background-repeat: no-repeat;
                background-position: right 2.25rem center;
                background-size: 16px 12px;
            }

            /* Focus cuando hay error */
            .searchable-select-wrapper.has-livewire-error .ts-wrapper.form-select.focus .ts-control {
                border-color: #dc3545;
                box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25);
            }

            /* Estilos para el ícono del input-group (usando CSS moderno :has) */
            .input-group:has(.searchable-select-wrapper.has-livewire-error) .input-group-text {
                border-color: #dc3545;
                color: #dc3545;
            }

            .input-group:has(.searchable-select-wrapper.has-livewire-error) .input-group-text i {
                color: #dc3545 !important;
            }

            .ts-wrapper.form-select-sm .ts-control {
                min-height: 31px;
                padding-top: 0.25rem;
                padding-bottom: 0.25rem;
                font-size: 0.875rem;
                border-radius: 0.25rem;
            }

            .ts-control>input {
                font-size: 1rem;
            }

            .ts-wrapper.form-select-sm .ts-control>input {
                font-size: 0.875rem;
            }
        </style>
    @endpush
@endonce
