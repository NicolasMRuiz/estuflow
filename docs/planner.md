# Planificador · V1

El Planificador guarda alternativas personales de una carrera confirmada: nombre, período con fechas, materias, notas y disponibilidad personal opcional. No inscribe, no modifica el progreso y no combina carreras. La situación real se sigue declarando en **Mi carrera**.

## Uso

1. Abrir **Planificador → Nueva alternativa**. Indicar nombre, nombre del período y fechas de inicio y fin.
2. Elegir materias. El filtro por año recarga la selección guardada: guardar antes de cambiarlo. Las materias seleccionadas de otros años se conservan al editar y guardar con el filtro activo.
3. Revisar la orientación y las correlativas; se permite planificar aunque falten condiciones declaradas. EstuFlow no autoriza una inscripción ni supone que las materias elegidas ya están aprobadas.
4. Guardar. Se pueden conservar alternativas distintas para comparar períodos, cargas o selecciones.
5. Desde una alternativa guardada, **Crear un compromiso** permite elegir una materia de esa alternativa, tipo (sesión de estudio, examen o entrega), título y fecha/hora explícitos. Antes de crear se confirma el envío al calendario. El período limita las fechas del compromiso.
6. **Al comenzar** aparece seleccionado en el formulario nuevo; puede desmarcarse. Email requiere una selección explícita y al menos un horario de aviso. Sin horarios no se crean recordatorios. Los avisos usan el scheduler/worker y canales de Calendario; no hay alertas push del sistema.

Editar o eliminar una alternativa no altera eventos ya creados ni avance. Eliminar requiere pantalla de confirmación. Cambiar de carrera conserva las alternativas anteriores en modo lectura; volver y confirmar esa carrera permite editarlas de nuevo. Preparar un candidato sin confirmarlo conserva la carrera actualmente confirmada.

## Carga y orientación

Se suman únicamente las horas totales informadas por la fuente académica. **No se presentan como horas semanales ni como esfuerzo personal requerido**. Las materias sin horas se cuentan expresamente, sin inventar ceros como información de la fuente. Con horas personales disponibles por semana se muestra una comparación aritmética `ceil(horas fuente / disponibilidad)`, etiquetada como referencia, no duración oficial ni garantía de finalización. Si falta alguna carga de la fuente, no se calculan semanas.

`PlannerOverview` reutiliza `Advisory` y el progreso de la inscripción de la alternativa. Las relaciones se cargan juntas; no se consulta PostgreSQL por cada correlativa. La orientación se actualiza al consultar, no es una autorización persistida. Horas/correlativas desconocidas de un plan personal permanecen desconocidas.

## Persistencia y seguridad

`planner_alternatives` pertenece a un usuario y a su inscripción/plan. `planner_courses` usa claves foráneas compuestas que impiden mezclar materias de planes diferentes. Límite: 20 alternativas por carrera, 100 por cuenta, 100 materias por alternativa, notas de 2000 caracteres. Validación común en `PlannerInput`, Form Request y servicio. Nombre/período/notas se escapan mediante Blade.

Las rutas exigen cuenta autenticada y verificada. Cada mutación vuelve a comprobar propiedad y carrera activa confirmada bajo el bloqueo del usuario; el ID de inscripción enviado debe coincidir. Las revisiones numéricas impiden sobrescribir una edición desde una pestaña anterior. No se acepta un propietario arbitrario desde formularios. POST usa CSRF y el límite `planner` de 30 solicitudes por minuto por usuario/IP. Las alternativas ajenas devuelven 404.

El envío al calendario utiliza `Events::save`, validación de fechas/canales, transacción y orden de locks compartido con los cambios académicos. `planner_calendar_links` persiste una UUID de envío, hash del contenido e ID del evento. Repetir el mismo POST retorna el mismo evento; reutilizar esa UUID con contenido distinto se rechaza. El usuario se bloquea antes de comprobar/crear el vínculo y la restricción única lo respalda. Si el evento se elimina, repetir el envío anterior no lo recrea: se solicita abrir un compromiso nuevo. No depende de Redis ni de un botón deshabilitado para evitar duplicados. La eliminación de una alternativa borra sus vínculos, pero conserva los eventos.

## Pruebas

`PlannerTest` cubre acceso y propiedad, configuración incompleta/candidato, validación atómica, revisiones, cambio/retorno de carrera, correlativas orientativas, horas de fuente/ausentes, cancelación, eliminación con eventos preservados y envío explícito con idempotencia persistida, UTC/Buenos Aires, recordatorios optativos y progreso inalterado. Usa PostgreSQL aislado, reloj de prueba y dobles de red/correo. Ningún caso envía emails reales ni consulta proveedores. Los resultados efectivamente ejecutados se registran con la evidencia V1; esta descripción no implica un PASS.

## Integración de rutas

Dentro de `auth` + `verified`, fuera de `AcademicConfigured` para poder consultar el historial sin una carrera activa:

```php
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/planificador', [PlannerController::class, 'index'])->name('planner.index');
    Route::get('/planificador/nuevo', [PlannerController::class, 'create'])->name('planner.create');
    Route::post('/planificador', [PlannerController::class, 'store'])->middleware('throttle:planner')->name('planner.store');
    Route::get('/planificador/{planner}', [PlannerController::class, 'show'])->whereNumber('planner')->name('planner.show');
    Route::get('/planificador/{planner}/editar', [PlannerController::class, 'edit'])->whereNumber('planner')->name('planner.edit');
    Route::post('/planificador/{planner}', [PlannerController::class, 'update'])->middleware('throttle:planner')->whereNumber('planner')->name('planner.update');
    Route::get('/planificador/{planner}/eliminar', [PlannerController::class, 'confirm'])->whereNumber('planner')->name('planner.delete');
    Route::post('/planificador/{planner}/eliminar', [PlannerController::class, 'destroy'])->middleware('throttle:planner')->whereNumber('planner')->name('planner.destroy');
    Route::get('/planificador/{planner}/calendario', [PlannerController::class, 'eventForm'])->whereNumber('planner')->name('planner.event');
    Route::post('/planificador/{planner}/calendario', [PlannerController::class, 'event'])->middleware('throttle:planner')->whereNumber('planner')->name('planner.event.store');
});
```
