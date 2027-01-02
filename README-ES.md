<div align="center">
<h1>Turtle — Portal de Gestión de Inquilinos</h1>
</div>
<p align="center">
<br>
<picture><img src="https://repository-images.githubusercontent.com/1275477979/f74f5103-328f-47ca-8a45-ef8eb8f2c23c" width="600"></picture>
</p>

Una aplicación web para gestionar propiedades de alquiler, inquilinos, contratos de arrendamiento, tickets de mantenimiento, pagos de renta y solicitudes de alquiler. Diseñada para Docker y como aplicación de Home Assistant.

## Inicio Rápido

### Docker

Ejecute esto desde el directorio donde desea crear un directorio `Turtle/`.

```bash
curl -fsSL https://raw.githubusercontent.com/jessica12ryan/Turtle/refs/heads/stable/install.sh | bash
```

Luego abra `http://localhost` en su navegador (macOS: `open http://localhost`, Linux: `xdg-open http://localhost`).

El primer inicio presenta un asistente de configuración. Elija **Nueva instalación** para configurar la información del sitio y crear su cuenta de administrador, o **Restaurar copia de seguridad** para cargar un archivo `.turtle`.

### Complemento de Home Assistant

Turtle está disponible como complemento de Home Assistant en dos variantes:

| Complemento | Canal | Fuente |
|-------------|-------|--------|
| **Turtle** | Estable | `turtle-ha/` |
| **Turtle (Dev)** | Desarrollo | `turtle-ha-dev/` (compila desde `master`) |

Ambos soportan **ingress** (integrado en la interfaz de HA) y **acceso directo** a través del puerto.

## Funcionalidades

- **Propiedades** — gestionar detalles, fotos, tipo de calefacción, depósitos de garantía, estado de listado
- **Inquilinos** — inquilinos principal/secundario, fechas de contrato, mudanza programada, archivado automático
- **Contratos y documentos** — carga con título automático, tipos de documento, correo electrónico con archivos adjuntos
- **Tickets de mantenimiento** — crear, asignar, comentar, seguimiento de estado, archivos adjuntos, archivado/restauración con resolución de conflictos
- **Panel de renta** — seguimiento de pagos por propiedad y período de pago definido (día de vencimiento hasta el día anterior al siguiente vencimiento), indicadores de estado (pagado/parcial/no pagado/exento/vacante) y exenciones de períodos que solo pueden marcar los administradores y propietarios. Las propiedades vacantes no aparecen y no esperan pagos; su historial permanece asociado a la propiedad, incluso después de eliminar a un inquilino. El historial pagado o impago de inquilinos anteriores se conserva, y los administradores y propietarios pueden eximir cualquier período (incluso pasados o vacantes) para indicar que no se espera pago.
- **Solicitudes de alquiler** — formulario de envío público, flujo de revisión, conversión a inquilino. El menú de conversión ofrece propiedades vacantes dentro de su alcance, estén o no publicadas actualmente.
- **Asistente de IA** — consultas en lenguaje natural sobre propiedades, inquilinos y tickets. Habilitado por el administrador para la instalación; los inquilinos nunca tienen acceso. Elija un proveedor en Configuración → Asistente de IA: OpenAI, Claude (Anthropic), Gemini (Google), OpenRouter, OpenCode (puerta de enlace Zen) u OpenCode Server (HttpApi autoalojado en, por ejemplo, `http://192.168.2.4:4096`, autenticado con HTTP Basic usando el nombre de usuario `opencode` y la contraseña configurada; se intenta un respaldo con nombre de usuario vacío ante un 401). Cada proveedor mantiene su propia clave API y la lista de modelos se puede actualizar desde el proveedor antes de guardar. Los identificadores de propiedades e inquilinos se seudonimizan antes de que cualquier dato salga de la instalación; las respuestas pueden ser inexactas.
- **Calendario** — fechas de mudanza, fin de contrato y mudanza programada
- **Recursos** — página de enlaces compartidos, categorías generales y solo para el personal
- **Copia de seguridad y restauración** — copia de seguridad completa del sistema (formato `.turtle`) desde la configuración de administración
- **Mensajería** — panel lateral con usuarios en línea y su rol principal, mensajes directos, insignias de no leídos, alertas de sonido, límite de frecuencia, activación por administrador e historial de conversaciones con búsqueda en Configuración
- **Listados públicos y chats de visitantes** — los visitantes anónimos ven las propiedades publicadas con un texto publicitario por propiedad y pueden iniciar una conversación privada bidireccional con el equipo de la propiedad; el personal responde desde la bandeja de entrada de chats de visitantes
- **Perfil** — datos personales, preferencias y foto de perfil
- **Correo electrónico** — cliente SMTP ligero, preferencias de notificación por correo y en la aplicación según el rol
- **Control de acceso** — Administrador, Propietario, Gestor de propiedades, Mantenimiento, Inquilino

## Permisos

El control de acceso utiliza middleware de rutas y permisos granulares configurables en **Configuración → Permisos**.

| Rol | Alcance |
|-----|---------|
| **Administrador** | Acceso sin restricciones |
| **Propietario** | Gestión completa de propiedades, inquilinos, personal, contratos, tickets, renta |
| **Gestor de propiedades** | Propiedades asignadas, inquilinos, tickets, renta |
| **Mantenimiento** | Tickets (ver, actualizar estado, comentar) |
| **Inquilino** | Sus propios tickets, contratos asignados, estado de renta, recursos |

### Listados públicos y chats de visitantes

Los visitantes que no han iniciado sesión ven los listados públicos de propiedades en `/` en lugar del formulario de inicio de sesión; se muestra un enlace **Iniciar sesión** en el encabezado de la página. Solo aparecen las propiedades marcadas como publicadas (y no archivadas), con su foto principal y la descripción publicitaria escrita por el gestor. Edite la descripción en la página de edición de la propiedad; los marcadores `{{name}}`, `{{address}}`, `{{city}}`, `{{province}}`, `{{rent}}`, `{{heating}}` y `{{deposit}}` se reemplazan cuando se muestra la tarjeta. Las descripciones largas se limitan a tres líneas con un enlace **Ver más** que revela el texto completo y, para propiedades con más de una foto, una galería de miniaturas. Esas propiedades también muestran una insignia **Ver las N fotos** sobre la foto principal; la insignia o una miniatura abre un visor con navegación anterior/siguiente. Cada URL de foto sigue autorizándose del lado del servidor solo para propiedades publicadas.

Un visitante puede enviar un mensaje al equipo de la propiedad desde cualquier tarjeta. Esto inicia una conversación privada bidireccional: el navegador recibe una cookie de larga duración y una URL compartible, mientras que la aplicación solo almacena un hash SHA-256 del token de acceso. Solo quien tenga esa URL puede leer la conversación. Los visitantes se identifican por la dirección de correo que usan y tienen **una conversación por propiedad** — escribir nuevamente a la misma propiedad agrega mensajes al mismo hilo. Al visitante se le envía por correo el enlace privado cuando escribe por primera vez, además de un único enlace “hub” en `/listings/conversations/{token}` que lista todas sus conversaciones de propiedades; el enlace hub también funciona después de borrar los datos del navegador. El panel “Retomar una conversación” en `/listings` muestra los chats guardados en el navegador actual y puede enviar por correo un nuevo enlace hub a la dirección utilizada. Emitir otro enlace nunca invalida los enlaces anteriores, y solo se almacenan hashes de todos los tokens emitidos. El personal con el permiso `guest_chats.access` (propietarios, gestores de propiedades y administradores por defecto) lee y responde desde **Chats de visitantes**; las respuestas se limitan a las propiedades que gestiona el miembro del personal. Cada nuevo mensaje de visitante crea una notificación en la aplicación y un correo para el gestor de propiedades asignado únicamente — o para el propietario cuando la propiedad no tiene gestor; los administradores no reciben notificaciones. Cada respuesta del personal envía al visitante un correo con un nuevo enlace directo a la conversación.

## Correo Electrónico

Configurado a través de **Configuración → General** (SMTP) y **Configuración → Notificaciones** (preferencias por rol).

- **Docker dev**: Mailpit incluido en `mailpit:1025`, interfaz en `localhost:8025`
- **Complemento HA**: Mailpit incluido en el contenedor, puerto configurable
- **SMTP personalizado**: Establecido en la interfaz de configuración o archivo `.env`

### Gmail OAuth2 (XOAUTH2)

1. En Google Cloud Console, cree un **ID de cliente OAuth** (aplicación web) con el alcance de Gmail API `https://mail.google.com/`.
2. Copie la **URI de redirección** exacta que se muestra en **Configuración → General → Correo electrónico (SMTP)** en las *URI de redirección autorizadas* del cliente.
3. Guarde el ID de cliente y el secreto de cliente en Turtle, elija **OAuth2 (Google)** como método de autenticación y haga clic en **Conectar con Google**.
4. Configure el host SMTP como `smtp.gmail.com`, el puerto `587` (STARTTLS) o `465` (TLS implícito), y deje la contraseña en blanco.

Como alternativa, pegue un token de actualización generado fuera de Turtle en el campo **Token de actualización**. Los tokens se almacenan en la tabla de configuración, por lo que persisten en Docker y en el complemento de HA. El complemento también acepta las opciones `mail_auth_mode`, `mail_oauth_client_id`, `mail_oauth_client_secret`, `mail_oauth_refresh_token` y `mail_oauth_email`.

## Localización

- Idiomas: inglés, francés, español — configurables en Configuración o por usuario
- Zona horaria: valor global predeterminado + anulación por usuario
- País: Canadá o Estados Unidos (provincias/estados, formatos postales/código postal)
- Sincronización NTP: servidor configurable, almacenamiento en caché por hora, alerta de desviación en el panel

## Actualización

**Docker** (admin): Configuración → Actualizaciones → Aplicar actualización. El panel de administración comprueba automáticamente las actualizaciones disponibles como máximo cada seis horas; Configuración → Actualizaciones → Buscar actualizaciones ejecuta una comprobación inmediata.

**Complemento HA**: Reconstruir el complemento o usar el actualizador dentro del contenedor.

## Datos Persistentes

- Base de datos MySQL → volumen Docker `mysql-data`
- Archivos cargados (contratos, fotos, tickets) → volumen Docker `turtle-storage`
- Los registros de errores de MySQL/MariaDB solo son legibles por el grupo web (`0640`); la página Configuración → Registros usa ese acceso de grupo, por lo que no se necesita un archivo de registro legible por todos.

## Licencia

Licencia dual: **AGPL-3.0** (`LICENSE-AGPL.md`) para la aplicación alojada (uso en red) y **MIT** (`LICENSE-MIT.md`) para código de biblioteca reutilizable. Consulte `LICENSE-AGPL.md` para los términos de AGPL y `LICENSE-MIT.md` para los términos de MIT.

Mantenedor: jessica12ryan — jessica12ryan@outlook.com

## Contribución

Consulte [CONTRIBUTING.md](CONTRIBUTING.md) para la configuración de desarrollo, estándares de codificación y pautas para solicitudes de extracción.

## Versiones

- **`stable`** — Versiones etiquetadas para producción
- **`master`** — Rama de desarrollo activa
