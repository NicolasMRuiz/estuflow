# Mi perfil

El avatar Mi perfil del encabezado abre `/mi-perfil`. Requiere sesión y email verificado; se puede entrar antes de configurar carrera. Inicio conserva ese único acceso, sin repetir la tarjeta de cuenta junto al saludo. Tres grupos: Datos personales, Seguridad y accesos, Mi carrera. El título Datos personales se presenta por separado de la foto.

## Foto de perfil · V1

En Datos personales, Foto de perfil permite elegir JPEG, PNG o WebP, guardar y quitar la imagen. Es opcional: sin foto, el avatar del encabezado muestra la inicial. El archivo no se envía al seleccionarlo: requiere Guardar foto y el formulario funciona sin JavaScript. El recorte es cuadrado y centrado; no se ofrece un editor de recorte. Quitar foto vuelve a la inicial sin alterar nombre, acceso ni datos académicos.

El servidor exige cuenta autenticada/verificada, CSRF y el límite compartido de operaciones de perfil de 20/minuto por cuenta. Sólo acepta el archivo `photo`, no IDs ni atributos de usuario. Valida el contenido real y los límites antes de decodificar: 2 MB, 4096 píxeles por lado y 12 megapíxeles en total. SVG, GIF, PDF y archivos que sólo cambian su extensión se rechazan. GD vuelve a decodificar y renderizar a JPEG de 256×256, aplicando primero la orientación EXIF de fotos JPEG de teléfono mediante la extensión oficial `exif`; no conserva el archivo original, EXIF, nombres aportados ni otros metadatos. Requiere `exif` y GD con JPEG, PNG y WebP en la imagen PHP.

La única ruta persistida lleva un UUID aleatorio bajo `storage/app/private/profile-photos`; no se hace público el disco ni se genera `storage:link`. `profile_photo_path` no admite asignación masiva y está oculto de la representación del usuario. GET `/mi-perfil/foto` sirve exclusivamente la foto de la sesión propia, sin IDs ni tokens en URL, como `image/jpeg` con `nosniff` y caché `private, no-store`; una cuenta diferente no puede consultar el archivo de otra. El avatar reutiliza ese endpoint.

El reemplazo escribe la imagen nueva y bloquea la cuenta en una transacción. Si falla la persistencia, compensa quitando la copia nueva y conserva la anterior; la imagen previa sólo se elimina después del commit. Quitar también elimina el archivo después del commit. Un fallo de limpieza se registra con un mensaje constante sin rutas ni datos personales y conserva la foto vigente; no revierte una transición ya confirmada. La migración únicamente agrega una columna nullable y mantiene cuentas/datos existentes.

Para probar: guardar una foto, navegar a Inicio y comprobar el mismo avatar; reemplazarla y quitarla; enviar un PDF o SVG renombrado y una imagen de más de 2 MB y comprobar el error sin perder la foto vigente. La suite `ProfilePhotoTest` cubre formatos reales, límites, propiedad, caché privada, reemplazo/borrado, fallo de persistencia, restricciones de entrada y límites de intentos. Sus archivos usan un disco fake de testing; no toca fotos reales.

## Datos personales

Editar el nombre y elegir Guardar nombre. Cancelar recarga el dato guardado. Es un único nombre de hasta 100 caracteres, con espacios/acentos; se refleja en el saludo y la inicial de la cuenta. Funciona con POST normal sin JavaScript. La operación sólo acepta `name`: no permite modificar IDs, email, permisos ni campos sensibles por asignación masiva.

## Email

En Cambiar email, confirmar identidad con la contraseña actual o un proveedor ya vinculado (10 minutos). Ingresar otra dirección disponible. La solicitud pendiente **no cambia el email activo ni su verificación**; se sigue usando para login, recuperación y recordatorios.

Se envía una confirmación a cada dirección. Abrir cada correo, ingresar con la cuenta actual si hace falta y presionar Confirmar este correo. Abrir el enlace mediante GET sólo muestra la pantalla; la confirmación es POST con CSRF. El orden es indistinto. Sólo al completar ambas se cambia el email y queda verificado, conservando el mismo usuario y sus identidades/datos. Se notifica al email anterior, se renueva la sesión actual, se cierran las otras sesiones de esa cuenta, rota remember token y se eliminan sus solicitudes anteriores de recuperación.

Los enlaces vencen a los 60 minutos y son de un solo uso. Reenviar renueva la solicitud completa: invalida ambos enlaces y sus confirmaciones anteriores. Solicitar otro email también reemplaza el pendiente. Cancelar invalida los enlaces y conserva el activo. Límite compartido de solicitud/reenvío: 1 por minuto y 5 por hora por cuenta. La dirección se vuelve a comprobar bajo transacción/índice único al completar; una colisión conserva el email activo y permite cancelar/elegir otro, sin error 500.

El estado distingue correo en cola, aceptado por SMTP y envío no confirmado/fallido; la aceptación SMTP no garantiza recepción. Si falla, corregir el transporte y reenviar después de la espera. No se informa «email cambiado» por encolar o enviar un mensaje. Los trabajos cifrados se ligan a versión, propósito y destinatario; una solicitud cancelada/reemplazada no puede reactivarse con correo viejo. No compartir los enlaces ni capturas de la bandeja.

La política sigue la [guía de autenticación de OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html#changing-a-users-registered-email-address): reautenticación y confirmación en ambas direcciones para este flujo sin MFA. No agrega MFA ni una dirección secundaria de acceso.

## Contraseña y proveedores

Una cuenta local ingresa contraseña actual, nueva de 10–128 caracteres y confirmación. Cancelar no guarda. Una cuenta sólo OAuth confirma identidad con un proveedor **ya vinculado** y puede establecer una contraseña sin inventar una actual. Se conserva OAuth. Los proveedores deshabilitados siguen sin habilitarse; no hay desvinculación.

Guardar rota el token recordatorio, invalida las otras sesiones propias y solicitudes de recuperación, mantiene la sesión actual con ID renovado y envía el aviso de contraseña cambiada M02. No se flashean passwords. La recuperación M02 sigue disponible desde el login. El login OAuth conocido busca issuer/subject: nunca sobrescribe nombre/email editados ni vincula una cuenta por coincidencia de email.

Seguridad y accesos muestra contraseña/proveedores y reutiliza el flujo de vinculación. `/metodos-de-acceso` redirige a Mi perfil; sus POST y callbacks previos siguen operativos. La reautenticación iniciada en perfil vuelve a la operación iniciada mediante un destino permitido por servidor, sin aceptar URLs arbitrarias.

## Carrera

Mi carrera en el perfil muestra carrera/plan confirmados y el candidato sin confirmar por separado. Ver mis materias abre el editor habitual. Cambiar carrera reutiliza el borrador/resumen M03: cancelar devuelve al perfil con la selección anterior; confirmar vuelve al perfil con la nueva carrera. Interrumpir conserva la carrera confirmada y permite retomar el candidato. Si todavía no hay carrera completa, Completar mi carrera mantiene el recorrido inicial hacia Inicio al terminar.

Nombre, email y carrera conservan progreso de todos los planes, eventos/notas y asociaciones previas, programación de recordatorios, lecturas de bandeja e identidades OAuth. Los recordatorios usan el email activo verificado al despacharse; un cambio pendiente no redirige envíos.

## Comprobación manual

Con Mailpit local: crear/verificar dos cuentas ficticias, probar guardar/cancelar nombre, doble confirmación en ambos órdenes, vencimiento/cancelación/reenvío y cambio de contraseña. Mantener la misma cuenta abierta en otro navegador: tras email/contraseña, esa otra sesión debe pedir login y la actual seguir operativa. Ingresar con el nuevo email/password, comprobar materias/eventos/notas y recuperación. No modificar configuraciones privadas para correr las pruebas automatizadas: siempre usan testing/fakes/test-mailpit.

Una prueba con Brevo real y un login/reauth Google real son pruebas manuales separadas; Mailpit/dobles no acreditan esas integraciones. Microsoft real queda pendiente. Ver [correo](mail.md), [OAuth](oauth.md) y [evidencia](evidence/m05/checks.md).
