# Instrucciones para IAs (Claude, ChatGPT, Copilot, etc.)

Sitio web del **Centro Cultural Primero de Mayo**. Es HTML/CSS/JS estático, sin build ni dependencias.

## Estructura
- `index.html` — esqueleto: barra superior, cabecera/menú, newsletter, pie, paneles (Agenda, Mis tickets), modal de reserva y buscador.
- `styles.css` — estilos. Colores del logo en `:root` (`--negro`, `--rojo`, `--blanco`). Fondos: degradados planos (`.f-via`, `.f-rojo`, `.f-gris`, `.f-estrella`), sin patrones ni efectos.
- **El contenido (eventos, exposiciones, noticias, educación y fotos) se administra desde el panel `socio/`** y se guarda en MySQL. El sitio lo lee de `api/datos.php` (define `window.CCPM_DATOS` y `window.CCPM_AGENDA`). Los arreglos `*_RESPALDO` de `app.js` y `datos-agenda.js` son solo respaldo si la base no responde: **no editar contenido ahí**.
- `app.js` — lógica y plantillas del sitio. Arreglos de respaldo al inicio:
  - `EXPOS` — exposiciones (`desde`/`hasta` en `AAAA-MM-DD`; `futura` o `anterior` para clasificarlas).
  - `EDUCACION`, `NOTICIAS`, `TIENDAS`.
  - Portada (`PAGINAS.inicio`): el cuadro grande del hero rota **solo entre actividades realizadas** («Así fue», `realizadas()`), hasta 3 fotos de portada elegidas por actividad (7 s por actividad, repartidos entre sus fondos; hasta 6 actividades por visita, tomadas de todo el historial visible, sin corte por antigüedad). Sin selección se muestra solo la foto principal o primera de galería. Título, etiqueta y subtítulo permanecen estáticos durante cambios de fondo; es el único con el convoy SVG de locomotora y seis vagones (`VIA_LOCO`, mismo diseño que /enlaces/, en blanco sobre la foto), que recorre la vía de borde a borde, entra y sale por completo y reaparece por la izquierda en bucle lineal (7 s tanto en móvil como en escritorio). El tiempo de la animación es el reloj maestro: cada vuelta cambia la actividad y reparte sus hasta tres fondos en partes iguales (7 s, 3,5 s o 2,33 s). Los 3 cuadros chicos cambian cada 6 s, desfasados y sin temporizador visible, entre exposición, próxima actividad, noticia y educación (nunca «Así fue»). Comparten alternativas y evitan títulos simultáneos, normalizados sin tildes ni puntuación, respecto al cuadro principal y a los otros secundarios. Al cambiar «Así fue», se reemplazan inmediatamente los cuadros coincidentes; si no hay alternativa se muestra un acceso general. No se eliminan publicaciones de la agenda. Se pausan con el mouse o el foco; con «reducir movimiento» rotan más lento y sin fundido. Las secciones vacías se ocultan; las demás aparecen suavemente al bajar (`.aparece`). Sin zoom ni otros efectos.
  - Galería (`#/galeria`, `PAGINAS.galeria`): biblioteca de fotos pública armada solo con fotos de contenido publicado (foto principal + galería; `fotosPublicas()`), con carrusel visible al entrar, botón Presentar dentro del carrusel, navegación manual/táctil, Aleatorio y filtros sincronizados con la cuadrícula. Sin exportación pública. El visor compartido de fotos es un dialog nativo a pantalla completa con miniaturas, contador, flechas, gesto táctil y teclado; respeta el filtro activo y también abre las galerías de cada publicación. No rota automáticamente. El botón Aleatorio muestra una foto no visitada de la selección actual; cuando se agotan, comienza otro ciclo sin repetir la foto que está en pantalla.
  - Páginas en el objeto `PAGINAS` (rutas con hash: `#/exposiciones`, `#/actividades`, `#/centro`, etc.).
  - `TICKETS_HABILITADOS` y `TIENDA_HABILITADA` están en `false`: tickets y tienda ocultos. No reactivar sin instrucción expresa. La cafetería fue eliminada.
- `datos-agenda.js` — **eventos (`actividades`) y días cerrados (`cerrados`, `MM-DD`)**, compartidos por el sitio y por `/agendar`.
  Evento: `dia: "AAAA-MM-DD"`; `hora: ""` = no mostrar texto ni icono de horario en la web pública (en `/agendar` ocupa el día completo); `horaFin` opcional; `cat` ∈ `actividades | musica | eventos`.
- `agendar/` — página pública de solicitud de espacios (`culturasanbernardo.cl/agendar/`), con disponibilidad en vivo.
  - Bloques: mañana 09–13, tarde 14–18, noche 19–22 (definidos en `agendar/agendar.js` y `agendar/api/_comun.php`; mantener iguales).
  - Ocupado = evento de `datos-agenda.js` o solicitud **aprobada**. Las pendientes no bloquean.
  - API PHP + MySQL en `agendar/api/`: `disponibilidad.php` (sin datos personales), `solicitar.php` (guarda y avisa por correo a `AVISO_EMAIL` = culturasanbdo@gmail.com, definido en `_comun.php`), `gestionar.php` (aprobar/rechazar desde el enlace del correo).
  - Credenciales MySQL FUERA de la web en Hostinger: `/domains/culturasanbernardo.cl/privado/agenda-config.php` (plantilla en `docs/agenda-config.ejemplo.php`). Nunca subir credenciales al repo.
- `socio/` — portal privado **«Soy socio»** (PHP + sesiones + MySQL). Primer módulo real: **Solicitudes de espacios**.
  - `index.php` login · `instalar.php` crea el primer admin (solo con código de instalación y si no hay usuarios) · `solicitudes.php` listado · `solicitud.php` ficha, historial y acciones · `usuarios.php` (solo admin; al crear una cuenta se envía invitación por correo) · `activar.php` (crear contraseña desde el enlace) · `recuperar.php` (¿olvidaste tu contraseña?) · `cuenta.php`.
  - Estados: `pendiente`, `info` (esperando respuesta), `propuesta` (otra fecha), `aprobada`, `rechazada`, `cancelada`. Solo `aprobada` ocupa horario (`clave_aprobada` única).
  - Acciones: aprobar, proponer otra fecha, pedir información, rechazar, cancelar aprobada (aviso opcional), volver a pendiente (desde rechazada o cancelada, para corregir errores; aviso opcional), notas internas.
  - Roles: admin (todo), editor (gestiona solicitudes, publica contenido, newsletter sin envío masivo), socio (ve solicitudes, agrega notas, crea borradores y los envía a revisión). Permisos validados en el servidor.
  - La persona responde propuestas/preguntas en `agendar/respuesta.php` con su enlace personal (`token_persona`).
  - Esquema versionado en `migrar()` de `agendar/api/_comun.php` (tabla `agenda_meta`). Para cambiar tablas, subir `ESQUEMA_VERSION` y agregar el paso.
  - Módulos de contenido: `contenidos.php?tipo=evento|exposicion|noticia|educacion` (listado) y `editar.php` (formulario, fotos, galería, vista previa). Campos de cada tipo en `socio/_contenidos.php` (`MODULOS`).
  - **Así fue**: vista editorial `contenidos.php?tipo=evento&vista=asi-fue` de actividades con fecha anterior a hoy, con creación de registros históricos y el mismo editor, fotos, estados y permisos. Agenda muestra hoy, próximas y borradores sin fecha. No se crea otro tipo de contenido ni tabla. En el editor se seleccionan hasta tres fotos de portada de la principal o galería; se guardan en `datos.portada_fotos` y la API pública entrega sus imágenes como `portada`. El campo booleano `ocultar_asifue` excluye el evento de la portada sin retirarlo del historial público. Archivo de actividades sigue siendo la recepción privada de material.
  - Flujo editorial: borrador → en revisión → publicado → archivado. Socio colaborador crea borradores y envía a revisión; editor/admin publica.
  - **Exportación ZIP**: Galería pública (`api/galeria-exportar.php`) solo incluye fotos de actividades, exposiciones y noticias publicadas; respeta categoría y admite carpetas por publicación o todos los archivos en la raíz del ZIP, sin duplicados. Biblioteca privada (`socio/medios-exportar.php`, POST autenticado + CSRF) incluye todas las imágenes almacenadas, incluso sin asignar y de borradores. Motor compartido `api/_galeria_zip.php`: archivos de tamaño web, no originales privados ni miniaturas; nombres seguros, límite de 1 GiB para exportación privada y limpieza del ZIP temporal.
  - `medios.php`: biblioteca de fotos. Se suben a `/media/AAAA/MM/` (fuera del repo, no se borra al desplegar), validadas y reducidas con GD (1600 px + miniatura 480 px, WEBP).
  - Carga inicial del contenido: `socio/_semilla.json` (migración v4, solo si la tabla está vacía).
  - **Tutorial guiado** (`socio/tour.js`, estilos al final de `socio.css`): recorrido interactivo por varias páginas, adaptado al rol. Partes en `TOUR_PARTES` (`_base.php`); pasos y textos en `RECORRIDO` (`tour.js`), con elementos marcados con `data-tour="…"`. Se abre solo si la persona tiene partes pendientes (`socio_usuarios.tour_modulos`: `'auto'` = las de su rol, lista separada por comas, o NULL); cuentas nuevas quedan en `'auto'`. El admin asigna partes en `usuarios.php` (columna Tutorial). Al terminar u omitir, `tour.php` lo registra (`tour_visto`, `tour_resultado`). A voluntad: menú Ayuda → Tutorial guiado. Si se cambia la interfaz de una página, revisar que los selectores del tour sigan existiendo.
  - **Manual en PDF**: `socio/manual.php` sirve `socio/_manual.pdf` solo con sesión. Fuente en `docs/manual-socio/` (HTML + capturas con datos de prueba); se genera con Playwright (`page.pdf`, A4) y se une portada + cuerpo. Actualizarlo cuando cambien funciones del panel.
  - **Archivo de actividades** (Manual de difusión, `difusion/manual-difusion.pdf`): cada actividad tiene una carpeta privada (`archivo_carpetas` / `archivo_archivos`, migración v8; funciones en `agendar/api/_archivo.php`). Archivos FUERA de la web en `/domains/culturasanbernardo.cl/privado/archivo/AAAA/<fecha-slug-id>/`. La organización sube con su enlace personal en `entrega/?c=ID&t=TOKEN` (subida por partes en `entrega/subir.php`, hasta 2 GB por archivo y 15 GB por carpeta; valida el contenido real con finfo; exige autorización de uso + créditos). Panel: `socio/archivo.php` (listado y crear carpeta), `socio/carpeta.php` (ver, descargar, ZIP, pasar fotos a la Biblioteca, cerrar, reenviar), `socio/archivo-ver.php` (entrega archivos solo con sesión). Al **aprobar** una solicitud (o aceptar la persona una fecha propuesta) se crea la carpeta y el correo incluye el kit de difusión y el enlace. Kit público en `difusion/` (logo PNG, redes, cómo nombrar el lugar, manual).
  - Tono con las organizaciones: cercano y simple; su material «nos ayuda a llegar a más personas». No exigir publicaciones ni dar listas de qué registrar.
  - Tareas diarias: `.github/workflows/tareas.yml` → `api/tareas-cron.php` (misma clave que el newsletter): recordatorio 6–9 días antes si la carpeta está vacía, al día siguiente pide el registro, y un último recordatorio 7 días después; limpia subidas incompletas. Se marca solo si el correo salió.
  - **Integración editorial (ChatGPT)**: ChatGPT deja solicitudes JSON en `editorial/solicitudes/` (rama `main`); `.github/workflows/editorial.yml` (entorno `editorial`, secreto `EDITORIAL_TOKEN`) las envía con `editorial/puente.py` a `api/editorial.php` y escribe el resultado en `editorial/resultados/`. La API usa el mismo motor que el panel, solo maneja contenidos e imágenes, registra todo en `editorial_registro` (migración v9) y firma el historial como «Nombre (API editorial)». Credencial: Soy socio → Integración editorial (solo admin); en Hostinger solo su SHA-256 en `privado/editorial-config.php`. Campo `externa` en eventos: no bloquea `/agendar`. Guía de formatos: `editorial/LEEME.md`; técnica: `docs/api-editorial.md`. Pruebas: `bash tests/editorial-integracion.sh`.
  - Pendiente: «Páginas del sitio» (textos de El Centro, Contacto, etc.) y «Configuración».
- `img/logo.webp` — logo.

## Datos del centro
- Dirección: 1º de Mayo 147, 8071501 San Bernardo, Región Metropolitana. Sin teléfono ni horario de atención publicados (no inventarlos).
- Correo público: contactocc1m@culturasanbernardo.cl (`REMITENTE` en `agendar/api/_comun.php`; todos los correos salen desde ahí). Avisos internos a `AVISO_EMAIL`.
- Instagram: https://www.instagram.com/centroculturalprimerodemayo/
- Páginas retiradas: Preguntas frecuentes, Transparencia, Trabaja con nosotros, Tienda, Cafetería, botón English. No reponer sin instrucción.

## Newsletter y contacto
- Suscripción: `api/newsletter.php` (envía de inmediato la bienvenida con la cartelera actual). Baja: `newsletter/baja.php` (enlace en cada correo).
- Cartelera solo texto, armada con lo publicado (`cartelera_texto()` en `api/_newsletter.php`). Sale los días 1 y 15 a las 10:00 (Chile) vía `.github/workflows/newsletter.yml` → `api/newsletter-cron.php` (clave en el secreto `NEWSLETTER_CLAVE`; en el código solo su SHA-256). Envía por tandas de 40.
- Panel: `socio/newsletter.php` (suscriptores, vista previa, prueba, envío manual).
- Formulario de contacto: `api/contacto.php` → correo a `AVISO_EMAIL` + acuse de recibo a la persona.
- **Todos los correos** usan la plantilla común (`correo_plantilla` / `correo_desde_texto` en `agendar/api/_comun.php`): basta escribir el texto y `enviar_correo()` lo convierte (ficha «Etiqueta: valor», enlaces solos = botón rojo). Vista previa en `socio/correos.php`.
- Al solicitar un espacio, la persona recibe «Recibimos tu solicitud» (sin repetir textos libres, para evitar abuso).

## Reglas
- Idioma: español de Chile.
- No publicar datos personales (teléfonos, nombres de contacto privados) ni eventos privados o reuniones internas.
- Mantener la paleta negro/rojo/blanco y los fondos con degradado plano.
- Probar localmente: `python -m http.server 5173` y abrir `http://localhost:5173`.
- `index.html` y `agendar/index.html` cargan CSS/JS con `?v=__VERSION__`; el despliegue lo reemplaza por el commit (no quitarlo: evita que los navegadores usen versiones viejas).

## Despliegue
Cada push a `main` publica automáticamente en Hostinger vía GitHub Actions (`.github/workflows/deploy.yml`, FTP).
Los datos FTP están en los secretos del repo (`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`); nunca escribirlos en el código.


## Enlaces públicos compartibles

Las rutas `/actividad/<slug>`, `/noticia/<slug>` y `/exposicion/<slug>` se sirven mediante `publicacion.php` y rewrite de Apache. Consultan únicamente contenido publicado y generan metadatos Open Graph/Twitter en el HTML inicial. La imagen Open Graph primaria se convierte a JPEG cuadrado 800×800 a partir de la imagen interior, con ajuste proporcional sin recorte, para vistas compactas de WhatsApp y otras redes. Twitter/X conserva la portada JPEG 1200×630; las URLs incluyen el ID y la versión del formato cuadrado. El frontend mantiene las rutas hash para secciones y admite enlaces históricos. Las tarjetas, botones Compartir/Copiar, Soy socio y newsletter usan enlaces limpios. Verificar tras desplegar con curl la ruta de detalle, sus metadatos y la imagen, y comprobar 404 para borradores.

## Formato editorial
El cuerpo de las publicaciones admite formato visual en el editor Soy socio mediante `formato-editorial.js` (renderizado seguro compartido) y `socio/editor-formato.js`. El texto histórico sin prefijo conserva su formato plano. El prefijo `[CCPM-FORMATO-1]` seguido de un salto de línea identifica HTML limitado y reconstruido con lista de etiquetas y atributos permitidos antes de renderizar. No insertar HTML arbitrario. Los resúmenes y títulos se mantienen en texto plano. No se necesita migración de base de datos.

## Agendamiento de varios bloques (esquema v10)
Una solicitud puede contener uno o varios bloques de una misma fecha. Los campos bloque y prop_bloque son SET ordenados; bloque_txt admite todos los bloques. Los índices únicos generados por fecha para mañana, tarde y noche garantizan exclusión al aprobar. No usar clave_aprobada para detectar cruces: usar horario_ocupado/bloque_aprobado y máscara de bloques. Disponibilidad devuelve un registro por bloque aprobado. La verificación pública usa casilla «No soy un robot» con token de sesión de un solo uso, tiempo mínimo, trampa y límites de solicitudes por IP y correo; no es un CAPTCHA y no distingue por sí sola humanos de bots. Las solicitudes pendientes no reservan horarios.

## Enlace de Instagram
`/agendar/instagram/` es una vista independiente, sin enlaces de navegación hacia la web principal, no indexada y no enlazada desde el Home. Comparte los JS, CSS, API, sesión de seguridad y base de datos de `/agendar/` mediante base href. Se genera desde `agendar/index.html` con `scripts/generar-agenda-instagram.py` en cada despliegue; actualizar el generador si cambia la estructura del formulario. No modificar solo la copia generada. El acceso de agendamiento preexistente del sitio permanece intacto.

## Página de enlaces para redes
`/enlaces/` es el hub público de enlaces del Centro Cultural para la biografía de Instagram. No se enlaza desde la portada y tiene noindex. Sus accesos fijos viven en `enlaces/index.html`; el carrusel mixto se actualiza desde `/api/datos.php` (actividades próximas, noticias publicadas con cuerpo, exposiciones vigentes o futuras, educación y Así fue visible). Utiliza el agendamiento independiente `/agendar/instagram/` y no crea otra agenda. Los archivos están versionados por el despliegue.

La página /enlaces/ tiene diseño editorial ferroviario (paleta institucional, acceso principal con convoy de locomotora y seis vagones con recorrido continuo de izquierda a derecha, sale completo y reaparece, carrusel horizontal mixto con categorías intercaladas, rotación automática con pausa y navegación manual, sin bloque inferior duplicado de noticias). Respeta reducción de movimiento, oculta secciones vacías y no usa datos de respaldo. Conserva la frase descriptiva «Arte, memoria e identidad local desde el Barrio Obrero Ferroviario» tomada de la bio, no como eslogan oficialmente acreditado.


La prueba gráfica histórica se retiró de ambas páginas. Mantener el convoy SVG sencillo de seis vagones en Home y /enlaces/; el Home sincroniza el ciclo continuo de 7 segundos con las fotos y actividades de Así fue, y /enlaces/ conserva su ciclo continuo de 11 segundos.

Menú móvil: `.cabecera` sticky crea un contexto de apilamiento. Al abrir el menú, `body.menu-abierto` eleva la cabecera a 95, por encima de `.velo` (90) y por debajo de paneles (100/110). Al cerrar, se restaura la capa original y el desplazamiento. Mantener cierre interno, por fondo, Escape y cambio de ancho.

Galería pública: la cuadrícula genera solo 30 fotos al entrar y añade lotes de 30 al pulsar Ver más fotos, con contador de mostradas/total. Al filtrar reinicia el lote. El carrusel y el visor Presentar usan toda la selección filtrada, no los nodos de la cuadrícula. No añadir scroll infinito automático.

## Imágenes independientes de publicaciones
En los cuatro módulos, `imagen_id` sigue siendo la imagen interior; `datos.miniatura_id` y `datos.portada_id` son IDs opcionales de medios. La API pública entrega `imgMiniatura` para tarjetas y `imgPortada` para destacados; `img` es el interior o la portada/miniatura de respaldo. La miniatura recomendada es 2:1 (800 × 400 px) y la portada 2:1 (1600 × 800 px); la tarjeta pública y la vista previa llenan el marco con recorte centrado solo si la proporción difiere. El editor avisa si la imagen no es 2:1. El detalle conserva proporción. Open Graph usa el interior ajustado a un cuadrado; Twitter/X conserva la portada horizontal. La selección explícita de hasta tres imágenes de «Así fue» sigue prevaleciendo sobre la portada individual. Las variantes no se incorporan a la galería automáticamente y se protegen contra borrado en la biblioteca. No hay migración de esquema.

## Traslado directo a Así fue
El selector Cambiar sección separa Agenda y próximas actividades de Así fue, aunque ambos usan el tipo `evento`. El traslado exige una fecha explícita (pasada para Así fue, hoy o futura para Agenda) y conserva ID, slug, texto, imágenes, variantes e historial; vuelve a borrador hasta la republicación. No se infiere la fecha de realización de la fecha de una noticia. El motor también permite trasladar entre ambas vistas de eventos sin duplicarlos.

## Jerarquía editorial de detalles
Las cabeceras de publicaciones usan `bannerPublicacion`: ruta sin repetir el título, título breve, subtítulo editorial independiente (`datos.subtitulo` en eventos, noticias y educación; `datos.sub` en exposiciones) y fecha cuando existe. Para eventos realizados la ruta indica Así fue y se muestra mes/año en la cabecera; el detalle conserva la fecha exacta. El CSS de detalles es responsivo y no cambia los banners de secciones. No se altera el contenido de artículos existentes automáticamente.

## Estadísticas web
`visitas.js` registra vistas de rutas públicas y clics del hub `/enlaces/`; `api/visitas.php` valida origen y agrega contadores diarios en `web_visitas_diarias` (v11). No guarda IP, usuarios ni URL completas. `socio/visitas.php` ofrece solo lectura de tráfico agregado a todos los roles autenticados. La configuración del Home y El Andén conservan su permiso independiente, `puede_configurar_sitio()`. No confundir vistas con visitantes únicos ni clics con solicitudes. La serie comienza al desplegar; no se importa historial de Google.

## Archivo de actividades: recepción y envío de enlaces
La vista inicial muestra Todas. La bajada explica recepción privada de afiches, fotos y videos, creación automática al aprobar solicitudes o manual, y diferencia con Agenda/Así fue. Administradores y editores pueden copiar y enviar/reenviar el mismo enlace desde el listado y la ficha (POST con CSRF; solo carpetas abiertas); el correo conserva el kit de difusión. El tutorial incluye la sección Archivo. No se modifica el almacenamiento ni los tokens existentes.

## Material de eventos (interno)
El menú y tutorial independiente Archivo de actividades quedan ocultos; las rutas antiguas conservan autenticación y los enlaces externos siguen funcionando. Al aprobar una solicitud continúa creándose su carpeta privada y enviándose el kit. La ficha de solicitud permite abrir material y reenviar; el evento guardado en Agenda/Así fue tiene Material recibido (interno), con vinculación explícita por ID de carpeta mediante evento_material (v12). No se crean ni publican eventos automáticamente: evita duplicados y exposición de reservas privadas. Las nuevas entregas se separan físicamente en imagenes/videos/documentos dentro de cada carpeta; las existentes conservan su ruta. Para usar fotos en la biblioteca se exige autorización. Los vínculos no cambian los tokens ni mueven archivos.

## PWA de administración (Soy socio)
La única PWA institucional corresponde al portal privado `/socio/`. El manifiesto raíz conserva el id de instalación previo para compatibilidad, pero su inicio y alcance son `/socio/` y solo se referencia desde el portal. El botón Instalar app aparece en el menú autenticado; el sitio público no enlaza manifiesto ni registra worker. `socio/sw.js` solo intercepta navegaciones del portal y almacena únicamente `/socio/offline.html`, sin datos privados. El antiguo `/sw.js` se retira automáticamente y limpia su caché propia. El sitio público, enlaces, reservas y entrega siguen funcionando como web normal. La instalación no otorga acceso: siguen vigentes sesión y permisos del servidor. Los iconos se generan en el workflow de despliegue.

## Biblioteca privada por carpetas
`socio/medios.php` agrupa virtualmente todas las fotos por publicación (principal, portada, miniatura, galería) y Sin asignar. No cambia rutas ni IDs; una foto compartida puede verse en varias carpetas. Lista cerrada inicialmente, búsqueda por nombre/categoría, solo una carpeta abierta y lotes de 12 miniaturas solicitados al servidor mediante `?lote=1`, autenticado. Detalles por foto conserva edición y borrado con permisos; el selector JSON del editor sigue igual. Exportación privada incluye también miniaturas y portadas independientes. No mostrar todas las imágenes al entrar.

## Franja horizontal del Home
El tercer carrusel secundario (`.tile-fila`) admite una imagen opcional `datos.franja_id` y posición de recorte `datos.franja_x`, `datos.franja_y` (0–100, centro 50). Se usa solo en escritorio, con respaldo en la portada y proporción orientativa 6:1 (1600 × 267 px). En móvil conserva la portada normal. El editor ofrece vista previa y controles de posición. Se mantiene la rotación, el contenido, las imágenes de las tarjetas y el carrusel Así fue. La biblioteca protege y agrupa también la imagen de franja.

Home móvil (hasta 900 px): mantener el carrusel principal Así fue y solo dos recuadros secundarios; la tercera franja panorámica queda visible exclusivamente en escritorio y no bloquea publicaciones en la rotación móvil.

## Rotación del historial de Así fue en Home
Ambos bloques usan todo el historial publicado visible (`realizadas`), no solo los más recientes. `ordenAsiFue` mezcla inicialmente y avanza el orden almacenado por bloque en localStorage al entrar, evitando repetir el primer registro cuando hay alternativas. El tren mantiene hasta seis actividades por visita, rotando en ciclos de siete segundos; las tarjetas inferiores contienen el historial completo y avanzan automáticamente cada siete segundos mientras están visibles, con pausa manual y respeto a movimiento reducido. Las flechas detienen la rotación automática hasta reanudarla. No cambia el orden cronológico de Agenda ni la exclusión explícita `ocultar_asifue`.

## Navegación y estilo editorial
Los carruseles de tarjetas de Home y páginas de categorías son manuales, con dos flechas, teclado y gesto horizontal. No usar play/pausa ni temporizador en estas tarjetas. Mantener el tren y la rotación del hero, y el reproductor El Andén independientes. El filtro de actividades reinicia la página y se puede recorrer todo el historial. En páginas interiores, «Volver» usa historial interno o la categoría/Inicio como respaldo para accesos directos. El formato editorial convierte URL y menciones en enlaces seguros y destaca las etiquetas de información en texto plano; para publicaciones nuevas preferir HTML editorial con el prefijo indicado, negritas selectivas, títulos breves y enlaces con texto descriptivo.

## Material recibido en la ficha de evento
En socio/editar.php el bloque es plegable y cerrado al entrar; tras acciones de material se abre mediante material=1. Un editor/admin puede crear y vincular una carpeta privada usando título y fecha guardados, sin correo obligatorio ni envío automático. Se reutiliza el token de entrega; copiar, WhatsApp y correo explícito están disponibles en el bloque. El cron omite carpetas sin correo. No publicar ni cambiar estado editorial al gestionar material. Mantener comprobación CSRF, permisos, vínculo de carpeta y protección de solicitudes internas.

El correo de enlace de material utiliza el cuerpo común `archivo_texto_enlace()` tanto para el envío real como para las vistas previas de actividad próxima y realizada en socio/correos.php. Mantener plantilla institucional y botones generados por `correo_desde_texto`; sin correo de prueba automático.

Para actividades realizadas, `archivo_texto_enlace()` omite íntegramente el kit de difusión y su botón; para próximas actividades lo conserva. La vista previa usa la misma función.

El responsable del evento se guarda en la tabla privada evento_responsable (v17, FK al contenido). Para material, se prefiere el responsable registrado; si no existe, se utiliza el contacto de la solicitud o carpeta vinculada explícitamente. Nunca inferir por coincidencia de fecha ni usar el autor editorial. No enviar correos al guardar responsable ni exponer esos datos en API editorial o pública.

La sección Material recibido del evento debe ser compacta: contacto y estado en una sola vista, Ver archivos y tres acciones de compartir (Copiar, WhatsApp, Correo); sin repetir el título del evento salvo varias carpetas. Crear enlace con los datos ya guardados. Guardar responsable, vincular y desvincular quedan bajo Configuración plegada. No perder las funciones, los vínculos ni el historial.

Material recibido: acción PDF descarga una versión institucional del mismo cuerpo del correo (`archivo_texto_enlace`), con anotaciones URI clicables a la carpeta y al kit solo si corresponde. Endpoint autenticado para admin/editor, valida relación evento/carpeta abierta, sin caché ni envío de correo. No almacenar PDF con token en el repositorio. Prueba: php tests/material-pdf.test.php.

Entrega de contenidos: conservar enlaces antiguos /entrega/?c=...&t=... (DirectoryIndex PHP y rewrite explícito); los enlaces compartidos usan /m/<código base64url de 22 caracteres, 128 bits del token aleatorio>. No publicar tokens reales ni códigos de carpetas en GitHub o pruebas. La ruta corta valida código canónico, resuelve una única carpeta y conserva la autorización y el estado. El correo, PDF, WhatsApp y copia utilizan archivo_enlace(). Los recursos y API de subida usan rutas absolutas.

La miniatura de enlaces de material usa Open Graph genérico (sin datos de carpeta) y la imagen horizontal entrega-compartir-v2.jpg generada en el despliegue a partir del logo oficial, centrado en 440×440 dentro de 1200×630. No modificar el logo del sitio ni los enlaces privados para ajustar la vista previa.

### Trasbambalinas: Inicio y navegación privada

- La entrada autenticada vuelve a `socio/solicitudes.php` y el menú lateral de «Soy socio» conserva los accesos directos que explica el manual, sin resúmenes ni páginas duplicadas. `socio/inicio.php` redirige los enlaces de la versión anterior y conserva la guía rápida en Ayuda. Mantener enlaces profundos y los mismos controles de sesión, rol, titular y CSRF de cada módulo.
- Bienvenida breve de tres pasos en Ayuda: solo navegación GET. No llamar el punto de «saltar» del tutorial anterior ni borrar asignaciones. El recorrido largo y el manual siguen disponibles bajo demanda.
- No duplicar registros, formularios ni copias de material privado en los accesos de Inicio. `php tests/trasbambalinas.test.php` verifica las rutas con usuarios ficticios, sin tocar producción.

### Agenda: reservas aprobadas pendientes de difusión
En Agenda y actividades, la vista Activos/Todos muestra las solicitudes aprobadas no internas con jornadas futuras y sin evento editorial vinculado. No se modifica la reserva ni se publica automáticamente. Un editor/admin puede ingresar el título público y preparar un único borrador vinculado por `evento_material`, con la próxima fecha y el horario de la solicitud y el listado de jornadas en el cuerpo. Revisar y completar el resumen antes de publicar. No copiar contactos ni motivo de la solicitud a la ficha pública. La ficha mantiene el modelo editorial de una fecha; el detalle conserva el listado de jornadas. Las solicitudes internas no son elegibles.

### Recuperación editorial
- Migración v19: contenido_versiones (instantáneas antes y después de cambios), contenido_autoguardados (copias privadas por usuario y token), eliminado_en/eliminado_por (papelera). No borrar físicamente publicaciones. Restaurar siempre como borrador; conservar ID y vínculos. Las copias no publican ni contienen responsable/correo/CSRF. Los archivos seleccionados desde el dispositivo requieren guardado explícito; se respaldan IDs de imágenes de la biblioteca.
- La API editorial no lista la papelera. Proteger imágenes utilizadas por versiones y copias. Las ediciones del panel comparan huella de contenido bajo bloqueo para no sobrescribir cambios concurrentes. Pruebas: php tests/recuperacion.test.php en DB desechable de CI.

### Atribución de actividades y talleres
Cuando una actividad es propuesta, creada, organizada o impartida por talleristas, artistas u organizaciones que solicitan el espacio, reconocer explícitamente a sus responsables en la comunicación pública a partir del afiche o la carta. Nombrar al Centro Cultural Primero de Mayo como lugar de realización, no como creador, organizador o convocante. Usar lenguaje informativo en tercera persona; evitar «el Centro Cultural invita», «invitamos», «nuestro taller» u otras fórmulas que atribuyan indebidamente la actividad al Centro. Indicar los canales de inscripción de los talleristas cuando estén disponibles. Solo atribuir organización al Centro si está explícitamente confirmada. Esta distinción no cambia la reserva del espacio ni el campo de actividad externa.
