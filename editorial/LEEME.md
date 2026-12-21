# Puente editorial: cómo publicar en culturasanbernardo.cl desde GitHub

Guía para ChatGPT (u otro asistente con acceso de escritura al repositorio `franciscomorgadotobar-crypto/web-primerodemayo`).

## Cómo funciona

1. Creas **un archivo nuevo** `editorial/solicitudes/<nombre>.json` en la rama `main`, en un commit.
2. GitHub Actions («Puente editorial al backend») lo envía a la API del sitio con la credencial guardada como secreto.
3. En ~1 minuto aparece `editorial/resultados/<nombre>.json` con el resultado. Léelo para confirmar.

Reglas:
- Cada archivo de solicitud se ejecuta **una sola vez**. No edites una solicitud ya procesada: crea otra con nombre nuevo.
- Nombre sugerido: `AAAA-MM-DD-HHMM-descripcion.json` (letras, números, guion, punto, guion bajo).
- Todo lo creado queda en Soy socio, editable como si lo hubiera ingresado una persona, con el historial «Nombre (API editorial)».
- `estado`: `"borrador"` (por defecto) o `"publicado"`. Publicar solo funciona si el administrador lo habilitó en Soy socio → Integración editorial; si no, la respuesta es 403.

## Crear

```json
{
  "accion": "guardar",
  "tipo": "evento",
  "slug": "conversatorio-la-maestranza-2026-12-05",
  "titulo": "Conversatorio: la Maestranza que vivimos",
  "estado": "borrador",
  "datos": { "...": "campos según el tipo (abajo)" },
  "cuerpo": "Texto completo. Línea en blanco entre párrafos.",
  "imagen": { "base64": "<PNG/JPG/WEBP en base64>", "alt": "Afiche del conversatorio" }
}
```

- `slug`: identificador estable (minúsculas, números y guiones, máx. 80). Evita duplicados: si ya existe un contenido con ese slug, o con el mismo título (y la misma fecha en actividades), la respuesta es **409** con el `id` existente y **no se crea nada**.
- `cuerpo`: opcional.

### Campos por tipo (`datos`)

| tipo | campos (* obligatorio para publicar) |
|---|---|
| `evento` (Agenda y actividades) | `tipo`* (etiqueta: Concierto, Taller…), `cat`* (`actividades` \| `musica` \| `eventos`), `dia`* (AAAA-MM-DD), `hora` (HH:MM; vacío = «Horario por confirmar»), `horaFin`, `lugar`, `externa` (true/false), `desc`* (resumen de la tarjeta) |
| `exposicion` | `sub`*, `sala`*, `horario`*, `desde`* (AAAA-MM-DD), `hasta`*, `entrada`*, `desc`*, `destacada` (true/false: portada; solo una) |
| `noticia` | `fecha`* (AAAA-MM-DD), `bajada`* |
| `educacion` | `tipo`*, `desc`*, `ruta` (opcional: `#/contacto` o `https://…`), `autor`, `fecha_publicacion` (`AAAA-MM-DD`; automática si se omite), `fuente` |

**Actividades externas** (de otras organizaciones, en otro lugar): usa `"externa": true`. Aparecen en la agenda pero **no bloquean** la reserva de espacios del centro.
Campos que no existen en el gestor son rechazados (422). Las fechas, horas y obligatorios se validan igual que en el panel.

En Educación, `autor` es la firma pública (no el nombre de la cuenta). `fuente` admite una referencia por línea; `Nombre de la fuente | https://…` crea un enlace. El texto sin enlace también es válido. Omitir la fecha usa la primera fecha de publicación registrada.

## Editar

Por id o por tipo + slug. Solo envía lo que cambia; el resto se conserva (los `datos` se combinan, la foto se mantiene si no envías una nueva):

```json
{ "accion": "guardar", "editar": { "tipo": "evento", "slug": "conversatorio-la-maestranza-2026-12-05" }, "datos": { "hora": "18:30" } }
```
```json
{ "accion": "guardar", "id": 42, "estado": "publicado" }
```

No se puede cambiar el slug ni editar contenidos archivados.

## Publicar

Igual que editar, con `"estado": "publicado"` (o crear directamente con ese estado).

## Imágenes

En `imagen` (foto principal) o en la lista `galeria_imagenes` (se agregan a la galería):

- `{"base64": "...", "alt": "..."}`: la imagen dentro del JSON (lo más simple desde un chat). Conviene JPG ≤ 2 MB.
- `{"archivo": "afiche.jpg", "alt": "..."}`: archivo previamente subido a `editorial/imagenes/` en el mismo commit o antes.
- `{"url": "https://...", "alt": "..."}`: imagen pública descargable.

El puente la reduce (máx. 2400 px) y el sitio la procesa con su método nativo (1600 px + miniatura WEBP), quedando en la Biblioteca de fotos. Para subir solo una imagen: `{"accion": "medio", "imagen": {...}}` → devuelve `imagen_id`.

## Consultar

```json
{ "accion": "consultar", "tipo": "evento", "estado": "publicado", "q": "maestranza", "limite": 20 }
```
```json
{ "accion": "consultar", "tipo": "noticia", "slug": "mi-noticia" }
```
```json
{ "accion": "consultar", "id": 42 }
```

Con `id` o `slug` devuelve el contenido completo (datos, cuerpo, imagen_id, galeria, actualizado). Sin ellos, una lista.

## Resultado

`editorial/resultados/<nombre>.json`:

```json
{
  "solicitud": "editorial/solicitudes/2026-11-24-1030-conversatorio.json",
  "procesada": "2026-11-24T13:31:02+00:00",
  "ok": true,
  "imagenes": [{ "imagen_id": 57, "url": "https://culturasanbernardo.cl/media/…", "miniatura": "…" }],
  "resultado": { "operacion": "creado", "id": 42, "tipo": "evento", "slug": "…", "estado": "borrador",
                 "url_edicion": "https://culturasanbernardo.cl/socio/editar.php?id=42", "url_publica": null }
}
```

Con error: `"ok": false`, `"error": "mensaje"` y `"respuesta"` (incluye `http`: 401 credencial, 403 permiso, 409 duplicado o versión, 422 validación).
Si no aparece el resultado en 3 minutos, revisa la ejecución en Actions; se puede reintentar a mano con «Run workflow» indicando el nombre del archivo.

## Nunca

- Escribir credenciales, tokens o contraseñas en archivos, commits o mensajes.
- Publicar datos personales, reuniones internas o eventos privados.
- Modificar HTML, JavaScript o archivos de respaldo para publicar: todo pasa por esta vía.

## Cambiar de sección

`{"accion":"mover","id":41,"nuevo_tipo":"educacion","datos":{"tipo":"Patrimonio e historia"}}` mueve el mismo registro a Educación como borrador. Conserva su ID, slug, cuerpo, imágenes e historial. Los datos específicos de la sección anterior se reemplazan por los de destino; el resumen se traspasa automáticamente. No se permite mover archivados; mover publicados requiere permiso de publicación. El borrado definitivo se realiza únicamente desde Soy socio (editor o admin, con confirmación), no desde el token de integración. Las fotos permanecen en la biblioteca.

## Imágenes independientes
En cualquier tipo, `imagen`/`imagen_id` es la imagen interior. Los campos opcionales `datos.miniatura_id` y `datos.portada_id` aceptan un ID de medio ya subido o `null` para regresar al respaldo automático. La miniatura se usa en tarjetas y la portada en Home y redes. Si solo se asigna una imagen, se reutiliza en las demás vistas. La selección explícita de `portada_fotos` de eventos mantiene su comportamiento.

Los eventos, noticias y recursos de educación admiten `datos.subtitulo` opcional (máximo 300 caracteres); las exposiciones conservan `datos.sub`. Se recomienda un título de hasta 75 caracteres y reservar la frase editorial para el subtítulo.

Proporciones de imagen recomendadas: miniatura 2:1 (800 × 400 px), portada 2:1 (1600 × 800 px), interior horizontal 4:3 (1600 × 1200 px) o proporción original. Las tarjetas llenan su marco 2:1 mediante recorte centrado si hace falta, sin deformar la imagen. El editor muestra un aviso no bloqueante cuando miniatura o portada no coinciden con 2:1.

La franja horizontal del Home admite `datos.franja_id` (ID de medio o null), `datos.franja_x` y `datos.franja_y` (enteros 0–100, centro 50). En escritorio se usa la imagen dedicada si existe, en móvil la portada normal; no afecta las demás vistas.


### Carga de varios formatos en una sola solicitud

Para usar una imagen original sin recortar el afiche, agrega `"auto_formatos": true` junto a `imagen`. El puente sube la imagen interior y genera miniatura (800 × 400), portada (1600 × 800) y franja (1600 × 400) con ajuste proporcional y fondo oscuro. No modifica el archivo original.

Si ya tienes diseños preparados, puedes suministrar los archivos individuales con `imagenes_formatos`. Cada valor acepta las mismas fuentes que `imagen` (base64, archivo del repositorio o URL HTTPS); `null` elimina la asignación de ese formato y deja activo el respaldo automático. Los campos no incluidos se conservan. Con `auto_formatos` y `imagenes_formatos` juntos, las variantes explícitas tienen prioridad.

```json
{
  "accion": "guardar",
  "editar": {"tipo": "evento", "slug": "evento-existente"},
  "estado": "borrador",
  "imagen": {"archivo": "afiche.jpg", "alt": "Afiche original"},
  "auto_formatos": true,
  "imagenes_formatos": {
    "portada": {"archivo": "portada-1600x800.jpg"}
  }
}
```

El resultado indica el identificador de cada medio y su `formato`. Se usa el mismo token editorial y los mismos permisos, sin crear nuevas rutas públicas ni publicar el evento. La integración requiere que los bytes de las imágenes lleguen por alguno de los orígenes admitidos; una ruta local de ChatGPT o un identificador de adjunto no es una URL descargable por GitHub Actions.

## Estilo editorial de publicaciones
Para nuevas publicaciones utilizar `cuerpo` con el prefijo `[CCPM-FORMATO-1]\n` y HTML permitido (p, strong, em, h2, h3, ul, li, a, span.ccpm-rojo). Usar negritas selectivas para fechas, precios y nombres, y enlaces descriptivos como `<a href="https://…">Comprar entradas</a>`. Evitar URL largas como texto de enlace y párrafos enteros en negrita. Conservar los estados existentes al corregir estilo; nunca publicar un borrador sin instrucción.
