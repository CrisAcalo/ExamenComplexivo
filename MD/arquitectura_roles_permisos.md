# 🏛️ Arquitectura Integral de Roles, Permisos y Autorización Contextual

El sistema de titulación y examen complexivo implementa un **Modelo Híbrido de Doble Capa (Global Estático + Contextual Relacional)**. Esta arquitectura está diseñada para resolver la complejidad del entorno académico universitario, donde un docente no ejerce el mismo nivel de autoridad en toda la institución, sino que sus facultades varían dinámicamente según la **Carrera**, el **Período Académico** y el **Tribunal de Evaluación** en el que interactúa.

---

## 1. Visión General: El Modelo Híbrido de Doble Capa

```
+-----------------------------------------------------------------------------------+
|                           CAPA 1: GLOBAL / ESTÁTICA                               |
|                         (Spatie Laravel Permission)                               |
|   - Roles globales de sistema: Super Admin, Docente                              |
|   - Permisos globales de administración de plataforma (Usuarios, Roles, Config)   |
+-----------------------------------------------------------------------------------+
                                         │
                                         ▼
+-----------------------------------------------------------------------------------+
|                        CAPA 2: DE DOMINIO / CONTEXTUAL                            |
|                          (App\Helpers\ContextualAuth)                             |
|                                                                                   |
|   [Nivel Carrera - Período]                                                       |
|   ├── Director de Carrera      ──► Gestión total (Estudiantes, Rúbricas, Cierres) |
|   └── Docente de Apoyo         ──► Co-gestión operativa de la carrera-período     |
|                                                                                   |
|   [Nivel Tribunal - Evaluación]                                                   |
|   ├── Presidente de Tribunal   ──► Calificación + Firma y Exportación de Actas    |
|   ├── Miembro (Integrante 1/2) ──► Calificación de defensa de grado               |
|   └── Calificador General      ──► Calificación transversal de rúbricas generales |
+-----------------------------------------------------------------------------------+
```

1. **Capa Global Estática (`Spatie\Permission`, guard `web`)**: Controla el acceso administrativo al sistema, la gestión de usuarios y la configuración global.
2. **Capa de Dominio Dinámica (`ContextualAuth`)**: Evalúa en tiempo de ejecución (`runtime`) la relación en base de datos entre el usuario autenticado (`user_id`), la entidad de gestión (`carrera_periodo_id`) y el examen (`tribunal_id`).

---

## 2. Roles y Permisos Estáticos (Capa Global)

Definidos y gestionados a través de la tabla de roles y permisos de Spatie (ver [RoleSeeder.php](../database/seeders/RoleSeeder.php)). Aplicables a nivel global en toda la plataforma.

### 🛡️ Rol: `Super Admin` (o Administrador Global)
* **Permisos Asociados**: Tiene acceso implícito universal a todo el sistema a través de un interceptor `Gate::before` en [AuthServiceProvider.php](../app/Providers/AuthServiceProvider.php), y tiene asignados explícitamente todos los permisos del sistema:
  * `gestionar usuarios` (CRUD de docentes, estudiantes y administradores).
  * `gestionar roles y permisos` (Creación de roles, asignación de accesos).
  * `ver dashboard administrativo` (Métricas globales de la institución).
  * `gestionar configuracion sistema` (Parámetros y mantenimientos).
* **Capacidad de Acción**:
  * Acceso irrestricto a cualquier carrera, período o tribunal sin necesidad de estar asignado como docente o director.
  * Puede forzar la apertura o cierre de tribunales, auditar actas y modificar configuraciones en cualquier momento.
* **Impacto en el Sistema**:
  * Es el rol de mayor jerarquía. Sus acciones sobreescriben cualquier restricción de dominio.
  * **Impacto crítico**: Si un Super Admin elimina o desactiva un usuario, ese usuario pierde instantáneamente el acceso a todas sus asignaciones contextuales (direcciones de carrera, tribunales, etc.) en cascada.

### 👨‍🏫 Rol: `Docente` (Estático)
* **Permisos Asociados**: **Ningún permiso global estático** (según consta en [RoleSeeder.php:L49-50](../database/seeders/RoleSeeder.php#L49-L50)).
* **Capacidad de Acción**:
  * El rol estático de `Docente` únicamente autoriza al usuario a iniciar sesión en la plataforma.
* **Impacto en el Sistema**:
  * Un usuario que posea solo el rol estático de `Docente` —y que no tenga ninguna vinculación relacional en una carrera o tribunal— verá un panel sin opciones de gestión ni evaluación. Su autoridad e impacto real en el sistema **es 100% dependiente de la Capa Contextual**.

---

## 3. Roles y Permisos Contextuales / Dinámicos (Capa de Dominio)

Los permisos contextuales son evaluados dinámicamente por la clase helper [ContextualAuth.php](../app/Helpers/ContextualAuth.php) y los middlewares de acceso ([CheckCarreraPeriodoAccess.php](../app/Http/Middleware/CheckCarreraPeriodoAccess.php), [CheckTribunalAccess.php](../app/Http/Middleware/CheckTribunalAccess.php)).

### A. Nivel de Gestión: Carrera - Período (`carreras_periodos`)

#### 🎯 Figura Dinámica: Director de Carrera (`director_id`)
Se activa cuando el `user_id` del docente coincide con el campo `director_id` en una fila de `carreras_periodos`.
* **Capacidad de Acción**:
  * **Gestión de Estudiantes**: Crear, importar, editar y asignar estudiantes a esa carrera y período ([ContextualAuth::canManageEstudiantesInCarreraPeriodo](../app/Helpers/ContextualAuth.php#L118)).
  * **Gestión de Rúbricas y Planes**: Crear componentes, criterios, definir escalas de notas y pesos para la evaluación ([ContextualAuth::canManageRubricasInCarreraPeriodo](../app/Helpers/ContextualAuth.php#L131)).
  * **Gestión de Tribunales**: Armar tribunales, designar al Presidente, Integrante 1, Integrante 2, fijar fecha/aula y asignar Calificadores Generales.
  * **Cierre y Apertura de Tribunales**: Ejecutar los métodos `cerrarTribunal()` y `abrirTribunal()` en [TribunalProfile.php](../app/Http/Livewire/TribunalProfile.php#L382).
  * **Gestión de Actas Firmadas**: A través del módulo unificado, puede descargar todas las actas firmadas de su carrera-período como respaldo legal, y posee privilegios de contingencia para **subir** actas en lugar del Presidente si fuese necesario.
* **Impacto en el Sistema**:
  * **Cierre de Tribunal (`estado = 'CERRADO'`)**:
    * *Impacto en Evaluación*: **Ningún profesor** (ni presidente, ni integrantes, ni calificadores generales) puede modificar o ingresar nuevas calificaciones ([TribunalesCalificar.php:L204](../app/Http/Livewire/TribunalesCalificar.php#L204)). La nota del estudiante queda congelada e inmutable.
    * *Impacto en Estructura*: Se bloquea la modificación de datos básicos del tribunal (no se pueden cambiar docentes asignados ni el aula/horario).
    * *Impacto Documental*: **Se habilita la exportación y descarga de Actas Definitivas** para su posterior firma ([TribunalProfile.php:L876](../app/Http/Livewire/TribunalProfile.php#L876)).
  * **Reapertura de Tribunal (`abrirTribunal()`)**:
    * *Impacto*: Restaura el estado a `ABIERTO`, volviendo a habilitar la edición de notas y modificando los registros en la bitácora de auditoría (`tribunal_logs`).
  * **Modificación de Rúbricas**:
    * *Impacto*: Alterar pesos o criterios en una rúbrica activa recalcula o altera la base sobre la cual los tribunales evalúan a los estudiantes vinculados a ese plan.

#### 🤝 Figura Dinámica: Docente de Apoyo (`docente_apoyo_id`)
Se activa cuando el `user_id` coincide con el campo `docente_apoyo_id` en una fila de `carreras_periodos`.
* **Capacidad de Acción**:
  * Posee idénticos privilegios operativos que el Director de Carrera para ese período específico. Puede gestionar estudiantes, armar rúbricas, crear tribunales y ejecutar cierres/reaperturas de tribunales.
* **Impacto en el Sistema**:
  * Actúa como co-director u operador de delegación. Sus acciones (por ejemplo, cerrar un tribunal o cambiar un miembro) tienen el mismo impacto de inmutabilidad y auditoría que si las realizara el Director, permitiendo descentralizar la carga de trabajo sin otorgar privilegios globales de Super Admin.

---

### B. Nivel de Evaluación: Tribunales y Calificación (`miembros_tribunal` y `calificador_general_carrera_periodos`)

La capacidad para entrar a la interfaz de calificación y asentar notas se determina mediante la función [ContextualAuth::canCalifyInTribunal()](../app/Helpers/ContextualAuth.php#L193).

#### 👑 Figura Dinámica: Presidente de Tribunal (`status = 'PRESIDENTE'`)
Docente vinculado en la tabla `miembros_tribunal` como Presidente para una defensa de estudiante específica.
* **Capacidad de Acción**:
  * Ingresar a la pantalla de calificación del tribunal mientras se encuentre en estado `ABIERTO`.
  * **Cierre y Apertura de Tribunal**: Desde su panel de evaluaciones (`TribunalesPrincipal.php`), puede cambiar el estado de su tribunal a `CERRADO` (cuando todas las notas están listas para congelarse) o `ABIERTO` (para permitir correciones, siempre y cuando esté dentro de la franja horaria).
  * Asentar y modificar calificaciones en los componentes y criterios asignados al tribunal.
  * Ver el consolidado de calificaciones del estudiante.
  * **Exportación y Gestión de Actas Firmadas**: Una vez que el tribunal es pasado a estado `CERRADO` por el Director/Apoyo, el Presidente tiene acceso al módulo unificado de Actas Firmadas para descargar el documento final, firmarlo y **subirlo** al sistema. Comparte el acceso a este módulo con el Director y el Super Admin.
* **Impacto en el Sistema**:
  * Las notas ingresadas impactan en tiempo real el promedio del estudiante.
  * Es el responsable final de validar que el acta generada refleje fielmente el consenso del tribunal antes de la firma.

#### ⚖️ Figura Dinámica: Integrante de Tribunal (`status = 'INTEGRANTE_1'` o `'INTEGRANTE_2'`)
Docente vinculado en la tabla `miembros_tribunal` en calidad de vocal o integrante.
* **Capacidad de Acción**:
  * Evaluar y calificar al estudiante en los ítems correspondientes mientras el tribunal esté `ABIERTO`.
  * Visualizar el resumen de calificaciones.
  * **Restricción Explicita**: No pueden modificar datos administrativos del tribunal (fecha, aula, cambiar a otros miembros), según lo restringe [TribunalProfile.php:L217](../app/Http/Livewire/TribunalProfile.php#L217).
* **Impacto en el Sistema**:
  * Su calificación alimenta la fórmula final del acta. Una vez que la dirección cierra el tribunal (`CERRADO`), pierden totalmente el acceso de escritura sobre sus notas.

#### 🌐 Figura Dinámica: Calificador General (`calificador_general_carrera_periodos`)
Docente designado a nivel transversal para toda una carrera-período (módulo de Calificadores Generales) para evaluar rúbricas o componentes comunes (ej. examen escrito o componente teórico).
* **Capacidad de Acción**:
  * Acceso automático de calificación a **todos los tribunales** de la carrera-período en la que fue designado ([ContextualAuth::isCalificadorGeneralOf](../app/Helpers/ContextualAuth.php#L181)).
  * Puede evaluar exclusivamente los componentes de rúbrica marcados para ser evaluados por "Calificadores Generales".
* **Impacto en el Sistema**:
  * **Impacto de Eficiencia**: Permite que un docente evalúe un componente transversal de 50 o 100 estudiantes sin tener que ser registrado manualmente dentro de los 100 tribunales individuales.
  * **Impacto del Cierre**: Si el Director cierra el *Tribunal #1*, el Calificador General ya no puede editar la nota de ese estudiante; sin embargo, mantiene acceso ininterrumpido para seguir evaluando en el *Tribunal #2* si este permanece en estado `ABIERTO`.

---

## 4. Matriz Resumen de Privilegios e Impacto Operacional

| Rol / Figura Dinámica | Alcance (Scope) | Gestión Estudiantes / Rúbricas | Crear / Editar Tribunales | Calificar (Tribunal Abierto) | Calificar (Tribunal Cerrado) | Cerrar / Abrir Tribunal | Gestión Acta Firmada (Subir/Descargar) |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Super Admin** | 🌍 **Global** | ✅ Sí | ✅ Sí | ✅ Sí | ❌ No* | ✅ Sí | ✅ Sí (Bypass global) |
| **Docente (Estático)** | 🚫 **Ninguno (Sin asignar)** | ❌ No | ❌ No | ❌ No | ❌ No | ❌ No | ❌ No |
| **Director de Carrera** | 🎓 **Carrera-Período** | ✅ Sí | ✅ Sí | ✅ Sí (Heredado) | ❌ No | ✅ Sí | ✅ Sí (Descarga + Subida contingencia) |
| **Docente de Apoyo** | 🎓 **Carrera-Período** | ✅ Sí | ✅ Sí | ✅ Sí (Heredado) | ❌ No | ✅ Sí | ✅ Sí (Descarga + Subida contingencia) |
| **Presidente de Tribunal** | 🏛️ **Tribunal Específico** | ❌ No | ❌ No | ✅ Sí | ❌ No | ✅ Sí (Desde panel de evaluación) | ✅ Sí (Principal responsable) |
| **Integrante (1 / 2)** | 🏛️ **Tribunal Específico** | ❌ No | ❌ No | ✅ Sí | ❌ No | ❌ No | ❌ No |
| **Calificador General** | 🎓 **Transversal (Carrera)** | ❌ No | ❌ No | ✅ Sí (En todos) | ❌ No | ❌ No | ❌ No |

> *\*Nota sobre Super Admin y Tribunal Cerrado: Aunque el Super Admin tiene bypass global, la lógica del controlador de calificación (`TribunalesCalificar.php`) bloquea la edición de notas cuando el estado es `CERRADO`. Si un Super Admin requiere corregir una nota, debe primero ejecutar la acción `abrirTribunal()`, modificar la nota y volver a cerrarlo, garantizando así la trazabilidad en la auditoría (`tribunal_logs`).*
