# Revisión de seguridad y rendimiento V1

Revisión del código HTTP/Livewire, cuenta/OAuth, consultas académicas, fuentes externas y módulos nuevos. Es una revisión y regresión automatizada; no una auditoría independiente, prueba de penetración ni ensayo de carga de producción.

## Hallazgos corregidos

- Dependencias existentes: Composer informó 59 avisos en 12 paquetes. Se actualizaron las familias afectadas dentro de sus restricciones compatibles y se preservaron/verificaron lockfiles. Laravel quedó en 13.46.0 y Livewire en 4.4.12; también se actualizaron componentes afectados de Symfony, Guzzle, CommonMark, Carbon, phpseclib y Predis con sus dependencias necesarias. La auditoría posterior no reportó avisos conocidos. npm no reportó vulnerabilidades en el lockfile actual. Los resultados se registran en la evidencia, no como garantía futura. Dompdf se añadió en 3.1.6; se siguieron las [recomendaciones oficiales de configuración segura](https://github.com/dompdf/dompdf/wiki/Securing-dompdf).
- PHPUnit heredaba valores de dotenv en `$_SERVER` que sombreaban los valores de prueba; ahora fuerza ambos canales y comprueba servicios efectivos aislados. No se desactivaron límites ni se vació Redis.
- CourseEditor y la edición de CareerBrowser cargaban repetidamente la misma carrera con relaciones. Cada acción mantiene autenticación/verificación y autorización propia con una carga local; no se reutilizan autorizaciones entre peticiones. Se retiraron estilos de los componentes eliminados de perfil/Inicio.
- Planes personales requieren autorización en listado y selección, incluso desde el servicio compartido. Se excluyen de la nueva audiencia automática de cartelera institucional.
- Cabeceras de seguridad: se impide framing, interpretación de contenido por tipo incorrecto y referencias entre orígenes; páginas autenticadas/seguridad usan caché privada sin almacenamiento. La CSP acota framing/base/objetos; no se presenta como una política completa de scripts.

## Protecciones verificadas

Propiedad en servidor para eventos, notas, bandeja, avance, fotos, importaciones y alternativas; no se toma el usuario del formulario. Los estados Livewire bloqueados se reautorizan. Los formularios de cambios usan POST/CSRF, validación y límites de intentos. Plantillas escapan contenido; el único HTML de iconos procede de un mapa estático.

Las fuentes HTTP tienen orígenes fijados, sin URLs aportadas por el estudiante. No se detectó un camino concreto de URL de usuario hacia las consultas de feeds/OAuth. Redirecciones y enlaces de seguridad conservan el origen confiable. Los jobs sensibles se cifran y los fallos SMTP no registran contraseñas, tokens o cuerpos. No se añadieron logs de archivos de usuario.

Las fotos se decodifican y reprocesan; SVG/GIF/PDF no se aceptan. La lectura de planes usa argumentos de proceso y rutas temporales, sin shell, con límites de archivo, páginas, salida, tiempo, memoria/CPU y descriptores. No ejecuta contenido activo ni hace OCR/IA externos. Borradores y planes son privados. El exportador no habilita recursos remotos o scripts. Ver contratos específicos para límites y retención.

Bloqueos por cuenta y transacciones protegen cambios académicos, revisión de importaciones y planificación. Las revisiones impiden sobrescritura desde pestañas antiguas. Una clave UUID persistida y la huella de contenido hacen idempotente cada envío Planificador → Calendario; no se recrea automáticamente un evento eliminado.

## Rendimiento y límites de lo medido

Relaciones académicas cargadas de forma anticipada; Advisory trabaja en memoria. El exportador comprueba un presupuesto acotado de consultas en sus pruebas. Alternativas y bandejas se paginan; se limitan 20 alternativas por carrera/100 por cuenta, 100 materias por importación y cinco borradores vigentes. Índices nuevos cubren propietario de plan, vencimiento de borradores y alternativas por inscripción.

La vista mensual conserva las consultas por período y las tarjetas muestran hasta tres elementos; no se afirma un ensayo con grandes cantidades de eventos o usuarios. Antes de un alojamiento público deben elegirse infraestructura, copias de seguridad, HTTPS y un servidor de producción. `php artisan serve` y Compose locales no son ese despliegue. No se desactivaron TLS, firmas ni checksums para instalar herramientas.

Windows/WSL2, otros navegadores, lectores de pantalla e integraciones externas reales mantienen el estado que indique la evidencia; no se acreditan con esta revisión local. Docentes y chat no tienen aún un modelo de permisos implementado.
