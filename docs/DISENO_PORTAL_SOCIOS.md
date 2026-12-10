# Diseño funcional — Portal «Soy socio» y gestor web

**Estado:** propuesta para revisión. **NO PUBLICAR**. Esta rama no contiene autenticación real ni integra base de datos.

## Objetivo
Incorporar junto a «Agenda» un acceso «Soy socio», que conduzca al inicio de sesión del portal privado. Las personas autorizadas podrán administrar actividades, exposiciones, noticias, educación, Tienda, páginas, imágenes y configuración, con roles y publicación controlada.

## Roles y permisos

| Acción | Administrador | Editor | Colaborador / socio |
| --- | :---: | :---: | :---: |
| Leer el panel y calendario interno | Sí | Sí | Sí |
| Crear borradores | Sí | Sí | Sí (sus contenidos) |
| Editar contenido ajeno | Sí | Sí | No |
| Solicitar revisión | Sí | Sí | Sí |
| Aprobar/publicar/despublicar | Sí | Sí | No |
| Configurar menú, páginas estructurales y datos del centro | Sí | No | No |
| Administrar usuarios y roles | Sí | No | No |
| Consultar registros de auditoría | Sí | Sí (lectura) | No |

> «Soy socio» identifica el punto de acceso, no asigna automáticamente permisos.

## Flujo A — acceso
1. Sitio público → botón «Soy socio» (barra superior, junto a Agenda).
2. Pantalla de acceso: correo/usuario y contraseña, restablecer contraseña.
3. Backend valida la identidad; MFA para personas con permiso de publicación.
4. Se consultan roles/estado de la cuenta y se ofrece el menú permitido.
5. Si la sesión caduca o se revoca, regresar al acceso; nunca confiar en ocultar botones como medida de seguridad.

## Flujo B — administración general
1. Ingreso → tablero de inicio.
2. Indicadores: eventos próximos, borradores, pendientes de aprobación, últimas publicaciones y formularios recibidos.
3. Menú principal: Inicio, Agenda y actividades, Exposiciones, Noticias, Educación, Páginas del sitio, Tienda, Biblioteca multimedia, Contactos y newsletter, Usuarios y permisos, Configuración, Auditoría.
4. Cada módulo incluye listado, filtros, edición, vista previa y registro de cambios.

## Flujo C — contenido y publicación
1. **Nuevo/Editar** → formulario con campos obligatorios y opcionales.
2. **Guardar borrador** → no altera el sitio público.
3. **Vista previa** → representación de la ficha y de la tarjeta pública.
4. **Enviar a revisión** → aprobación según rol.
5. **Publicar ahora / programar** → contenido aparece en el sitio público solo luego de la publicación efectiva.
6. **Despublicar / archivar** → conserva el registro y su historial.
7. **Restaurar versión** → genera un nuevo borrador basado en una versión anterior.

**Estados:** borrador → en revisión → aprobado → programado/publicado → archivado. Cambios de un contenido publicado crean una revisión pendiente, no sustituyen silenciosamente lo visible.

## Flujo D — agenda y actividades
Campos: título, tipo (concierto, taller, exposición, encuentro, etc.), descripción breve/larga, fecha, hora inicio/fin, lugar, organizador, aforo opcional, imagen, galería, enlaces, visibilidad, destacado, SEO.
- Evento aprobado → aparece en calendario y en «Actividades y talleres».
- Después del evento → opción para adjuntar galería de registros y marcar como finalizado.
- **Entradas/tickets:** mantienen el estado deshabilitado previamente solicitado; no mostrar reservas ni botones «Mis tickets».

## Flujo E — otras secciones
- **Exposiciones:** sala, fecha inicio/fin, estado (actual/futura/anterior), ficha, portada, galería.
- **Noticias:** título, bajada, cuerpo con editor enriquecido, fecha, portada, autor, categoría, SEO.
- **Educación:** talleres/recursos, materiales descargables, orden de bloques.
- **Tienda:** fichas informativas, imágenes y horarios; **sin cafetería**.
- **Páginas:** Inicio, El Centro, Contacto, Arriendo de espacios, Transparencia, Preguntas frecuentes, Términos y condiciones; editor por bloques de contenido aprobados.
- **Configuración:** logotipo y piezas gráficas, navegación, footer, horarios, redes sociales, datos públicos de contacto, SEO, etiquetas y banner.
- **Medios:** almacenamiento de imágenes/documentos con título, descripción, alt, asociación con publicaciones y control de formatos/peso.
- **Formularios:** revisar consultas y suscripciones reales con consentimiento y políticas de retención. Actualmente el sitio solo muestra confirmaciones de envío en navegador; deben conectarse a un servidor para registrar mensajes.

## Arquitectura propuesta para implementación posterior a aprobación
- Conservar el sitio público y su paleta negro/rojo/blanco.
- Añadir una aplicación administrativa en /socio/ con autenticación robusta, restablecimiento de contraseña y MFA para publicadores.
- Backend recomendado: base PostgreSQL, autenticación gestionada, almacenamiento de medios y funciones de publicación; Supabase es una alternativa para la web estática de Hostinger, **en un proyecto dedicado o lógicamente aislado del resto de negocios**.
- Migrar los arreglos EXPOS, ACTIVIDADES, NOTICIAS, EDUCACION, TIENDAS y las páginas HTML codificadas a tablas o contenidos configurables.
- Sitio público con solo lectura de contenido publicado, sin exponer claves secretas. Políticas RLS explícitas en todas las tablas expuestas; autorización con roles controlados por servidor, nunca por campos editables por usuarios.
- Publicación atomizada: crear versión, validar, aprobar y cambiar estado publicado con auditoría.
- Guardar historial/actor/fechas/antes-después. Imágenes con validación de tipos y límites de tamaño.
- Copias de seguridad, protección anti-abuso, políticas de privacidad, consentimiento de newsletter y exportación de registros.

## Criterios de aceptación (etapa de construcción)
1. Usuarios sin sesión no pueden consultar ni alterar datos privados por API.
2. «Soy socio» permanece al lado de Agenda en escritorio y móvil.
3. Los editores pueden crear borradores y ver cambios antes de publicar.
4. Publicaciones aprobadas se reflejan correctamente en fichas y agenda.
5. No reaparece cafetería ni la venta/reserva de tickets.
6. Una publicación anterior puede restaurarse sin pérdida de auditoría.
7. El sistema permite editar el contenido existente sin tocar código fuente.
8. El modo borrador nunca actualiza datos públicos.
9. Existe trazabilidad por usuario y un registro de cambios.
10. Se validan permisos en la base de datos y el servidor, no solo en botones del frontend.

## Alcance del prototipo
El archivo `socio/index.html` es una **maqueta interactiva**: la pantalla de usuario/clave representa el flujo, pero el acceso de demostración no autentica, no guarda contraseñas y no escribe datos reales. Sus botones de guardado y publicación solo simulan estados en memoria local durante la vista previa. No es un backend seguro ni debe integrarse a producción sin autenticación y API reales.

## Paso previo a publicar
Revisar este diseño, confirmar alcance/roles y recién entonces implementar el backend y verificar seguridad, UX y pruebas con contenido de ejemplo. **Ningún cambio de esta rama debe mezclarse a main antes de aprobación.**
