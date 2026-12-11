# V1.0 · Resultados del 11 de diciembre de 2026

Checkout local macOS ARM64 con Docker Desktop; rama `codex/v1.0`, sobre M05. Se incluye el trabajo local de correcciones de diciembre. Main ya contiene M05; la PR V1 apunta a main sin ejecutar merge ni despliegue.

| Check | Resultado real local |
| --- | --- |
| setup.sh | PASS: dependencias/lockfiles, GD/EXIF/Poppler, compilación, migraciones pendientes y catálogo idempotente |
| check.sh | PASS: Composer strict, Composer audit, Pint, Larastan, build Vite y npm audit |
| test.sh | PASS: 221 pruebas / 1.840 aserciones en test-postgres/estuflow_test |
| e2e.sh | PASS: 21 recorridos, siete especificaciones secuenciales (5 + 3 + 3 + 2 + 3 + 1 + 4) |
| start.sh | PASS: app/worker/scheduler recreados, readiness y login con CSRF |
| Composer/npm audit | PASS: cero avisos conocidos en la verificación final; sin paquetes abandonados reportados |
| Word | PASS: DOCX editable de 11 páginas, renderizado con LibreOffice del runtime y revisión visual de cada página |
| PDF de avance | PASS: dos páginas de ejemplo renderizadas/inspeccionadas; contenido real y extracción de texto comprobados en PHPUnit |
| Configuración local | .env y .env.testing intactos por comparación local de hashes, ambos ignorados |
| GitHub Actions | Resultado del HEAD y enlaces a las corridas reales en [PR #6](https://github.com/NicolasMRuiz/estuflow/pull/6) |

Las suites PHP y E2E corrieron secuencialmente sobre la base aislada, con guardas efectivas de servicios. El correo usó dobles o test-mailpit y OAuth dobles, sin proveedores reales. El código de los cuatro módulos, sus permisos, reversiones y preservación del avance se probaron en PostgreSQL. Las fallas iniciales de integración (anotaciones de tipos, revisión inicial del borrador y envío automatizado del formulario con CSRF) se corrigieron y se repitieron los checks; los resultados de la tabla corresponden a la ejecución posterior completa.

La primera corrida de [push de `075f073`](https://github.com/NicolasMRuiz/estuflow/actions/runs/48851624700) terminó FAIL en test.sh y no ejecutó E2E. La configuración de aislamiento de PHPUnit, ya probada localmente, se publicó en `dc268fe`; la [corrida posterior](https://github.com/NicolasMRuiz/estuflow/actions/runs/48851801624) aprobó setup, arranque repetido, check y PHPUnit durante el registro. El resultado final de cada HEAD se mantiene en la PR para distinguirlo de los commits anteriores y no atribuir checks históricos a revisiones nuevas. No se hizo merge ni despliegue.

La revisión de seguridad detectó 59 avisos previos en 12 paquetes Composer. Se actualizaron las versiones compatibles afectadas y lockfiles, sin bajar protecciones. [Hallazgos, correcciones y límites](../../security-review-v1.md). Los avisos de Vite sobre la flecha SVG pública no impiden la compilación: el recurso se sirve en runtime y fue comprobado en navegador; npm también informa la disponibilidad de una versión nueva, sin cambiar la versión de Node fuera del alcance.

## Capturas de cuentas ficticias

| Pantalla | Móvil | Escritorio | QHD / 4K |
| --- | --- | --- | --- |
| Perfil con foto | [320](perfil-320.png), [390](perfil-390.png) | [1440](perfil-1440.png) | [2560](perfil-2560.png), [3840](perfil-3840.png) |
| Mi carrera y descarga | [320](mi-carrera-320.png), [390](mi-carrera-390.png) | [1440](mi-carrera-1440.png) | [2560](mi-carrera-2560.png), [3840](mi-carrera-3840.png) |
| Revisión del PDF | [320](revision-pdf-320.png), [390](revision-pdf-390.png) | [1440](revision-pdf-1440.png) | [2560](revision-pdf-2560.png), [3840](revision-pdf-3840.png) |
| Alternativa del Planificador | [320](planificador-320.png), [390](planificador-390.png) | [1440](planificador-1440.png) | [2560](planificador-2560.png), [3840](planificador-3840.png) |

[Materia personal con información ausente](materia-personal.png), [PDF de ejemplo](avance-estuflow.pdf). Capturas del viewport usadas en Word: [perfil](perfil-presentacion.png), [carrera](mi-carrera-presentacion.png), [revisión](revision-pdf-presentacion.png) y [alternativa](planificador-presentacion.png). Zoom real 200 %: [medición](zoom.json), [perfil](perfil-zoom200-superior.png), [importación](importar-zoom200-superior.png) y [formulario del Planificador](alternativa-zoom200-superior.png), con capturas adicionales de sus finales. Se inspeccionaron vistas móviles/escritorio/QHD/4K, sin desbordes detectados por las aserciones; no hay contraseñas ni URLs firmadas en las capturas. Las evidencias históricas mantienen sus imágenes originales.

## Límites y entrega

Brevo, Google y Microsoft reales: **NO EJECUTADO** en esta revisión. Windows/WSL2, Firefox/Safari, escalado físico y lector de pantalla: **NO EJECUTADO** para V1; no se atribuyen a Docker Mac o CI Linux. No se hizo prueba de carga ni auditoría independiente. La lectura PDF no promete interpretar cualquier formato, no hace OCR y obliga a revisar; el archivo se procesa localmente y no se conserva. Docentes, chat y varias carreras simultáneas siguen fuera del alcance.

El [Word editable](../../delivery/EstuFlow_V1_Presentacion_y_Guia.docx) explica módulos, operación, arquitectura, seguridad y una demostración para principiantes. La presentación de referencia anunciada no se recibió; se entrega un diseño propio, no una reproducción de ese material. Instrucciones de uso manual en [V1](../../v1.md), [fotos](../../profile.md), [planes personales](../../personal-plans.md) y [Planificador](../../planner.md).
