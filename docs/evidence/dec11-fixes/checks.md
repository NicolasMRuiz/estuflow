# Correcciones de uso y estética · 11 de diciembre de 2026

Ejecución local en macOS ARM64 con Docker Desktop, sobre `codex/m05-perfil`. Cambios locales sobre la entrega M05; sin merge ni despliegue. No se modificaron dependencias ni lockfiles.

## Resultado real

| Comprobación | Resultado |
| --- | --- |
| `./scripts/check.sh` | PASS: Composer estricto, Pint, Larastan y build Vite |
| `./scripts/test.sh` | PASS: 183 pruebas / 1.342 aserciones en PostgreSQL aislado |
| `./scripts/e2e.sh tests/e2e/polish.spec.js` | PASS: 2 recorridos, incluido zoom real 200 % |
| `./scripts/e2e.sh` completo | PASS: 17 recorridos, seis especificaciones secuenciales (5 + 3 + 3 + 2 + 3 + 1) |
| `./scripts/start.sh` | PASS: configuración limpia, app/worker/scheduler healthy y login servido con CSRF |
| `.env` / `.env.testing` | Sin cambios, comparación de hashes local; ambos siguen ignorados |
| Compose y HTTP locales | PASS: `config --quiet`; login, SVG de flecha y Mailpit responden 200 |
| GitHub Actions para estos cambios | NO EJECUTADO: cambios locales sin commit/push |
| Brevo / Google / Microsoft reales | NO EJECUTADO en esta revisión |

PHPUnit y E2E se ejecutaron secuencialmente sobre `test-postgres/estuflow_test`. PHPUnit usa dobles y transportes array; E2E usa Redis, cola database y SMTP test-mailpit aislados, sin consultar OAuth ni enviar correos externos. El primer intento completo de PHPUnit detectó un fallo de aislamiento del cooldown: `artisan test --env=testing` heredaba Redis en `$_SERVER`, que Laravel prioriza sobre los valores de PHPUnit. Se corrigió forzando ambos canales en `phpunit.xml`, sin borrar Redis ni desactivar límites. Una guarda comprueba los servicios efectivos y la repetición completa pasó.

El build conserva un aviso de Vite sobre `/images/select-chevron.svg`, servido como archivo público en runtime. Las capturas y las comprobaciones de estilos verifican que la flecha local aparece. No se interpreta ese aviso como un fallo del build.

## Alcance y revisión

- Selects nativos con flecha separada del borde, teclado intacto y modo forced-colors con flecha del sistema.
- Final y promoción equivalentes en correlativas, condiciones anuales y conteos. Se conserva incertidumbre cuando no se especificó el método o la fuente no define el momento de exigencia de la práctica; no se alteraron las fuentes ni los estados personales.
- Acciones de cabecera alineadas a la derecha, avatar inicial compartido y accesible, actividades de Inicio con padding común, objetivos de interacción y foco visibles.
- Revisión adicional de Mis notas en móvil, navegación de mes a 320 px y marca Mes/Agenda automática que respeta la vista elegida explícitamente.
- Recordatorios con estados reales por canal, separados de la creación del evento. Los nuevos eventos con hora preseleccionan Al comenzar, desmarcable; email sigue siendo opt-in. Los eventos existentes no se cambian ni reciben avisos retroactivos.
- `ReminderSummary` concentra la presentación de estados fuera de Blade; `x-account-avatar` y el puente CLI de pruebas se reutilizan.

El E2E adelanta un recordatorio propio mediante el controlador CLI restringido a testing, comprueba su aparición real en la bandeja y que no se envió email. Eso no acredita una espera natural del scheduler de desarrollo, push del sistema operativo ni entrega de Brevo. PHPUnit verifica el reloj, el margen de diez minutos de Al comenzar sin fin explícito, el fin explícito, vencimientos, idempotencia y separación de canales.

## Capturas nuevas

| Pantalla | Móvil | Escritorio | QHD / 4K |
| --- | --- | --- | --- |
| Inicio | [320](inicio-320.png), [390](inicio-390.png) | [1440](inicio-1440.png) | [2560](inicio-2560.png), [3840](inicio-3840.png) |
| Calendario | [320](calendario-320.png), [390](calendario-390.png) | [1440](calendario-1440.png) | [2560](calendario-2560.png), [3840](calendario-3840.png) |
| Notificaciones | [320](notificaciones-320.png), [390](notificaciones-390.png) | [1440](notificaciones-1440.png) | [2560](notificaciones-2560.png), [3840](notificaciones-3840.png) |

[Selects](selects-1440.png), [recordatorio programado](aviso-programado.png) y [aviso en la bandeja](aviso-entregado.png). Zoom real de Chromium mediante `tabs.setZoom/getZoom`: [medición](zoom.json), [calendario](calendario-zoom200-superior.png), [bandeja](notificaciones-zoom200-superior.png), [perfil](perfil-zoom200-superior.png) y [formulario](formulario-zoom200-superior.png), con capturas adicionales del final de cada viewport. Cuentas ficticias, sin contraseñas, firmas ni barra de URL.

Se inspeccionaron capturas de móvil, escritorio, QHD/4K y zoom, sin recortes o solapamientos evidentes. Esto no acredita Safari/Firefox, Windows, escalado físico del monitor ni una auditoría con lector de pantalla. Las capturas históricas M02–M05 conservan su versión original.

## Prueba manual local

1. Abrir `http://localhost:8000` e ingresar con la cuenta habitual.
2. Crear un evento con hora dos o tres minutos futura. Mantener Al comenzar y dejar email desmarcado; guardar. El detalle debe mostrar En EstuFlow: Programado y Por email: Desactivado.
3. Mantener el equipo y EstuFlow encendidos. Al llegar la hora, el scheduler genera el aviso en Notificaciones; la campana se actualiza cada minuto con la página visible. No es una alerta del sistema operativo.
4. Abrir Notificaciones y seguir el enlace al evento. Para eventos existentes, editar y seleccionar un horario futuro si se desean avisos; crear un evento no genera una notificación inmediata.
5. Para probar email por separado, usar una cuenta verificada y un destinatario autorizado, seleccionar un horario futuro y activar También por email. Consultar la [guía de correo](../../mail.md) para distinguir Mailpit de Brevo; el envío real externo queda pendiente de esa prueba manual.
