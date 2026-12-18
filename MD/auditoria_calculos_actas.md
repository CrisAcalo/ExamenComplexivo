# Auditoría de Cálculos: Plantillas de Actas Word

Se ha realizado una auditoría exhaustiva en la función `exportarActa()` y en la lógica de cálculo dentro de `app/Http/Livewire/TribunalProfile.php`. Se detectaron **4 vulnerabilidades graves en el cálculo de notas** que están afectando matemáticamente las calificaciones finales impresas en las actas de grado.

---

> [!WARNING]
> **1. Sobreescritura de la "Nota Práctica" (Bug de Bucle)**
> En lugar de sumar las notas de los componentes prácticos, el código sobreescribe los valores en cada ciclo.
>
> **Líneas afectadas (1069 - 1082):**
> ```php
> foreach ($this->resumenNotasCalculadas as $itemResumen) {
>     // ...
>     } elseif ($itemResumen['tipo_item'] === 'RUBRICA_TABULAR' || $itemResumen['tipo_item'] === 'RUBRICA_COMPONENTE') {
>         $notaPracticoSobre20 = $itemResumen['nota_tribunal_sobre_20'] ?? 0;
>         $ponderacionPractico = $itemResumen['ponderacion_global'] ?? 50;
>         $calificacionPracticoPonderada = $itemResumen['puntaje_ponderado_item'] ?? 0;
>     }
> }
> ```
> **El problema:** Al usar `=` en lugar de `+=`, el sistema procesa el "Componente 1" (Parte Escrita) y asigna su nota. Luego procesa el "Componente 2" (Defensa) y **borra** la nota de la parte escrita. Como resultado, en el Acta de Word, la sección general del "Examen Práctico" refleja únicamente la calificación del último componente, perjudicando al estudiante.

---

> [!CAUTION]
> **2. Alteración Estática de Ponderaciones (*2)**
> Se está inyectando un multiplicador estático artificial al momento de imprimir el porcentaje de los componentes.
>
> **Líneas afectadas (1105 y 1120):**
> ```php
> $templateProcessor->setValue('componente1_ponderacion', number_format(($componentesRubrica[0]['ponderacion_global'] ?? 0) * 2, 0));
> ```
> **El problema:** Se asume matemáticamente que todos los componentes representan la mitad del examen (50% x 2 = 100%). Si un docente configura un modelo de calificación donde la parte escrita vale 40% y la oral 60%, el acta imprimirá que valen 80% y 120% respectivamente, destruyendo la coherencia del documento.

---

> [!IMPORTANT]
> **3. Pérdida de Precisión por Redondeos Prematuros**
> Los subtotales están perdiendo decimales antes de la sumatoria final.
>
> **Líneas afectadas (~950):**
> ```php
> 'nota_tribunal_sobre_20' => round($notaComponenteSobre20, 2),
> 'puntaje_ponderado_item' => round($puntajePonderadoComponente, 2),
> ```
> **El problema:** Se aplica `round(..., 2)` a los resultados parciales en memoria, y la nota final es el resultado de la suma de estos valores ya cortados.
> *Ejemplo Matemático:* Un estudiante saca 9.444 en un componente y 9.444 en el otro. Su nota real es 18.888 (18.89). Sin embargo, el código lo redondea antes a 9.44 + 9.44, resultando en un 18.88 impreso en el acta, quitándole una centésima de punto al estudiante. **Solución:** Trabajar siempre con `floats` crudos y usar `number_format` únicamente al inyectar al Word.

---

> [!NOTE]
> **4. Hardcoding a 2 Componentes Estrictos**
> El sistema no es dinámico frente a los planes de evaluación.
>
> **Líneas afectadas (1101 - 1129):**
> El código pregunta estrictamente por `$componentesRubrica[0]` y `$componentesRubrica[1]`.
> **El problema:** Si en algún periodo académico una carrera decide usar una rúbrica de 3 componentes (Ej: 1. Ensayo, 2. Práctica en Laboratorio, 3. Defensa), la nota del tercer componente se promediará correctamente, pero **desaparecerá visualmente del Acta** porque el código del Word solo admite 2 campos preestablecidos (`componente1_nombre` y `componente2_nombre`).

---

### Conclusión y Siguientes Pasos
Los cálculos de exportación están comprometidos por deuda técnica. Se requiere una refactorización de la función `exportarActa()` para:
1. Reemplazar asignaciones `=` por acumuladores `+=`.
2. Eliminar el multiplicador `* 2` fantasma.
3. Posponer el truncamiento de decimales al último nivel (`number_format`).
4. (Opcional) Modificar el `.docx` original para soportar bloques iterativos dinámicos (`cloneBlock`) de PhpWord en lugar de variables fijas.

¿Deseas que proceda a corregir estos errores en el código ahora mismo?
