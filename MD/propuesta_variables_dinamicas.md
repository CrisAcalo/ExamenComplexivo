# Propuesta: Variables Dinámicas para Plantillas de Acta

> **Estado:** Pendiente / Futura implementación
> **Fecha:** 2026-07-22
> **Prioridad:** Baja (el sistema actual con 2 componentes fijos cubre el caso de uso real)

## Contexto

Actualmente, las variables que se inyectan en las plantillas Word están **hardcodeadas** para un esquema fijo de 2 componentes (teórico y práctico). Los nombres de los componentes también están escritos directamente en el código (`TribunalProfile.php`, líneas ~1104 y ~1119).

Esto funciona correctamente porque históricamente todas las carreras han utilizado exactamente 2 componentes en su Plan de Evaluación.

## Problema Potencial

Si en el futuro una carrera necesita un Plan de Evaluación con 3 o más ítems (por ejemplo: Cuestionario, Parte Escrita, Defensa Oral, Proyecto Integrador), el sistema actual **no podría representar** esos componentes adicionales en el acta Word. Las variables `${componente3_*}` simplemente no existen.

## Solución Propuesta

### Arquitectura

```
CarrerasPeriodo
├── plantilla_acta_word_id  →  PlantillaActaWord (.docx)
└── PlanEvaluacion
    ├── Ítem 1 (NOTA_DIRECTA)      → genera ${item1_nombre}, ${item1_nota}, ${item1_ponderacion}, ${item1_calificacion_ponderada}
    ├── Ítem 2 (RUBRICA_TABULAR)   → genera ${item2_nombre}, ${item2_nota}, ${item2_ponderacion}, ${item2_calificacion_ponderada}
    └── Ítem N (...)               → genera ${itemN_*}
```

### Cambios Necesarios

1. **`TribunalProfile.php` (exportarActaWord / exportarActaPdfDesdeWord):**
   - Reemplazar el bucle hardcodeado de componente1/componente2 por un bucle dinámico que itere sobre todos los ítems del `resumenNotasCalculadas`.
   - Generar variables con formato `${itemN_nombre}`, `${itemN_nota}`, `${itemN_ponderacion}`, `${itemN_calificacion_ponderada}` donde N es el índice (1-based).
   - Tomar el nombre real del componente desde la base de datos en lugar de texto fijo.

2. **`PlantillasActaWord.php` (variablesDisponibles):**
   - La lista estática de variables de componentes se debe reemplazar por una nota informativa que diga: *"Las variables de ítems (${item1_*}, ${item2_*}, ...) se generan dinámicamente según el Plan de Evaluación de cada carrera."*
   - Opcionalmente, mostrar un selector de carrera/período en el modal de variables para que el usuario pueda ver exactamente qué variables tendrá disponibles para un contexto específico.

3. **Validación de coherencia:**
   - Al guardar un Plan de Evaluación, si la carrera ya tiene una plantilla asignada, mostrar un aviso: *"Ha modificado la estructura del plan. Verifique que su plantilla Word contenga las variables actualizadas."*

### Riesgos

- Si se modifica el plan de evaluación (agregar/quitar ítems) **después** de haber diseñado la plantilla Word, las variables podrían quedar desincronizadas.
- Solución: alertar al usuario cuando detectemos que el plan cambió y la plantilla podría necesitar actualización.

## Decisión Actual

**No implementar por ahora.** El sistema se mantendrá con los 2 componentes fijos actuales, que cubren el 100% de los casos de uso reales. Este documento queda como referencia para una futura iteración si las necesidades cambian.
