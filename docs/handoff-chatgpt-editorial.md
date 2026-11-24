# Handoff técnico para ChatGPT: integración editorial con culturasanbernardo.cl

Este documento te explica cómo crear, editar, publicar y consultar contenidos del sitio del Centro Cultural Primero de Mayo **sin entrar al portal Soy socio**, usando el repositorio de GitHub. Guía operativa breve y siempre vigente: `editorial/LEEME.md`.

---

## 1. Arquitectura

```
Tú (ChatGPT)                    GitHub                                   Hostinger (culturasanbernardo.cl)
──────────────                  ──────                                   ───────────────────────────────
commit a main:                  Workflow «Puente editorial al backend»   api/editorial.php (HTTPS)
editorial/solicitudes/X.json ─► (.github/workflows/editorial.yml)    ─►  · valida el token (solo compara SHA-256)
                                entorno «editorial»                      · usa el MISMO motor que Soy socio
                                secreto EDITORIAL_TOKEN                  · guarda en MySQL (tabla contenidos)
                                editorial/puente.py                      · imágenes → Biblioteca (medios)
                                                                         · historial «Nombre (API editorial)»
lees el resultado:          ◄── commit automático                        · registro en editorial_registro
editorial/resultados/X.json     editorial/resultados/X.json          ◄── respuesta JSON
```

- **Identidad**: todas las operaciones quedan asociadas a la cuenta de Francisco (la que generó la credencial) y se identifican como «(API editorial)» en el historial de cada contenido. Ver Soy socio → Integración editorial → Registro de operaciones.
- **Alcance**: la credencial solo permite contenidos (actividades, exposiciones, noticias, educación) e imágenes de la biblioteca. **No** accede a solicitudes de espacios, usuarios, newsletter ni archivo de actividades, aunque la cuenta sea administradora.
- **Permiso de publicar**: lo controla Francisco en Soy socio → Integración editorial («Permitir publicar directamente»). Si está apagado, solo se pueden guardar borradores (publicar devuelve 403).
- **Nada se escribe en HTML, JavaScript ni archivos de respaldo**: todo queda en la base de datos, visible y editable en Soy socio.

## 2. Rutas y archivos

| Qué | Dónde |
|---|---|
| Solicitudes (las creas tú) | `editorial/solicitudes/*.json` en `main` |
| Imágenes como archivo (opcional) | `editorial/imagenes/*.jpg|png|webp` |
| Resultados (los escribe GitHub) | `editorial/resultados/*.json` (mismo nombre que la solicitud) |
| Guía de formatos | `editorial/LEEME.md` |
| Puente | `editorial/puente.py`, `.github/workflows/editorial.yml` |
| API | `api/editorial.php` (+ `agendar/api/_editorial.php`) |
| Motor de contenidos (compartido con el panel) | `socio/_contenidos.php` |
| Administración de la credencial | `socio/editorial.php` (solo la cuenta dueña) |
| Pruebas | `tests/editorial.php`, `tests/editorial-integracion.sh`, `tests/editorial_integracion.py`, `.github/workflows/editorial-pruebas.yml` |
| Documentación técnica | `docs/api-editorial.md` |

Las carpetas `editorial/` y `tests/` **no** se publican en el sitio (están excluidas del despliegue por FTP).

## 3. Formato JSON por tipo

Campos comunes para crear: `accion: "guardar"`, `tipo`, `slug` (estable, minúsculas-y-guiones, máx. 80), `titulo`, `estado` (`borrador` | `publicado`), `datos`, `cuerpo` (opcional; párrafos separados por línea en blanco), `imagen` (opcional), `galeria_imagenes` (opcional).

### Actividad (`evento`)
```json
{
  "accion": "guardar", "tipo": "evento", "slug": "tocata-solidaria-2026-12-12", "estado": "borrador",
  "titulo": "Tocata solidaria",
  "datos": { "tipo": "Concierto", "cat": "musica", "dia": "2026-12-12", "hora": "19:00", "horaFin": "22:00",
             "lugar": "Explanada", "externa": false, "desc": "Bandas del barrio en apoyo a la olla común." },
  "cuerpo": "Texto completo…"
}
```
`cat`: `actividades` | `musica` | `eventos`. `hora` vacía = «Horario por confirmar». **Actividades de otras organizaciones fuera del centro: `"externa": true`** (se muestran en la agenda pero no bloquean la reserva de espacios).

### Exposición (`exposicion`)
```json
{ "accion": "guardar", "tipo": "exposicion", "slug": "rieles-de-la-memoria", "estado": "borrador", "titulo": "Rieles de la memoria",
  "datos": { "sub": "Historia ferroviaria y movimiento obrero", "sala": "Sala Andén", "horario": "10:00 a 19:00",
             "desde": "2026-11-05", "hasta": "2027-03-07", "entrada": "Entrada liberada", "desc": "Resumen…", "destacada": false } }
```

### Noticia (`noticia`)
```json
{ "accion": "guardar", "tipo": "noticia", "slug": "convocatoria-talleristas-2027", "estado": "borrador", "titulo": "Convocatoria abierta para talleristas 2027",
  "datos": { "fecha": "2026-11-24", "bajada": "Buscamos propuestas de talleres en oficios, artes y memoria." }, "cuerpo": "…" }
```

### Educación (`educacion`)
```json
{ "accion": "guardar", "tipo": "educacion", "slug": "recorridos-para-comunidades", "estado": "borrador", "titulo": "Recorridos para comunidades",
  "datos": { "tipo": "Visitas mediadas", "desc": "Visitas para colegios y organizaciones.", "ruta": "#/contacto" } }
```

Obligatorios para publicar: evento `tipo, cat, dia, desc`; exposición `sub, sala, horario, desde, hasta, entrada, desc`; noticia `fecha, bajada`; educación `tipo, desc`. Un borrador puede ir incompleto. Campos que no existen se rechazan.

## 4. Procedimiento desde GitHub

1. **Antes de crear, consulta** si ya existe algo parecido (evita duplicados):
   `{"accion":"consultar","tipo":"evento","q":"tocata"}`.
2. **Crea** un archivo nuevo `editorial/solicitudes/AAAA-MM-DD-HHMM-descripcion.json` con el JSON y haz commit a `main` (un archivo = una operación; nunca reutilices un nombre).
3. **Espera ~1 minuto** y lee `editorial/resultados/<mismo nombre>.json`.
4. **Editar**: nueva solicitud con `"editar": {"tipo": "...", "slug": "..."}` (o `"id": N`) y solo los campos que cambian. Los `datos` se combinan con los actuales; título, cuerpo, foto y estado se conservan si no los envías.
5. **Publicar**: nueva solicitud `{"accion":"guardar","id":N,"estado":"publicado"}` (requiere el permiso activado).
6. Si el resultado trae `ok: false`, corrige y envía **otra** solicitud con nombre nuevo.

## 5. Imágenes desde ChatGPT

Flujo para un afiche o invitación:
1. Adapta la imagen en tu entorno (recorte, formato horizontal si sirve para la tarjeta). Expórtala como **JPG ≤ 2 MB**.
2. Inclúyela en la misma solicitud, en base64:
   ```json
   "imagen": { "base64": "<JPG en base64, sin saltos de línea>", "alt": "Afiche de la tocata solidaria" }
   ```
   Alternativas: `{"archivo":"afiche.jpg"}` si subiste el archivo binario a `editorial/imagenes/` en el mismo commit, o `{"url":"https://…"}` si es pública.
3. El puente la reduce a ≤ 2400 px y el sitio aplica su procesamiento nativo (1600 px + miniatura WEBP) y la deja en la Biblioteca de fotos.
4. Fotos adicionales: `"galeria_imagenes": [ {...}, {...} ]` (se agregan a la galería).
5. Solo subir una imagen: `{"accion":"medio","imagen":{...}}` → `imagen_id` para usar después en `"imagen_id"` o `"galeria"`.

## 6. Ejemplos funcionales (probados en producción)

Crear borrador con imagen:
```json
{
  "accion": "guardar", "tipo": "noticia",
  "slug": "edificios-de-la-maestranza-san-bernardo-monumento-historico", "estado": "borrador",
  "titulo": "Edificios de la Maestranza San Bernardo, Monumento Histórico",
  "datos": { "fecha": "2026-11-24", "bajada": "Los edificios de la Maestranza de San Bernardo están protegidos como Monumento Histórico por el Consejo de Monumentos Nacionales." },
  "cuerpo": "…\n\nConoce la ficha oficial del monumento: https://www.monumentos.gob.cl/monumentos/monumentos-historicos/edificios-de-la-maestranza-san-bernardo",
  "imagen": { "base64": "…", "alt": "Centro Cultural Primero de Mayo" }
}
```
Consultar: `{ "accion": "consultar", "tipo": "noticia", "q": "Maestranza", "limite": 10 }`
Editar parcialmente:
```json
{ "accion": "guardar", "editar": { "tipo": "noticia", "slug": "edificios-de-la-maestranza-san-bernardo-monumento-historico" },
  "datos": { "bajada": "Los edificios de la Maestranza de San Bernardo están protegidos como Monumento Histórico de Chile." } }
```

## 7. Consultar el resultado de cada operación

`editorial/resultados/<nombre>.json`:
- `ok: true` → `resultado` trae `operacion` (`creado`/`editado`), `id`, `slug`, `estado`, `actualizado`, `url_edicion` (Soy socio) y `url_publica` (si está publicado). `imagenes` lista lo subido (`imagen_id`, `url`, `miniatura`).
- `ok: false` → `error` y `respuesta.http`: 401 credencial inválida · 403 sin permiso de publicar o cuenta no habilitada · 404 no existe · 409 duplicado (trae el `id` existente) o versión desactualizada · 422 validación (lista `errores`) · 429 demasiadas solicitudes (60/min) · 503 integración desactivada.
- Si no aparece en 3 minutos: la ejecución puede estar en cola en GitHub Actions. Se puede reintentar a mano (Actions → «Puente editorial al backend» → Run workflow → nombre del archivo).

## 8. Resultados de las pruebas

- **Automáticas** (`tests/editorial-integracion.sh`, 37 verificaciones) en local y en GitHub Actions con base de datos limpia: autenticación (sin token 401, token inválido 401, sin credencial 503, revocada 503), alcance (no expone solicitudes ni datos personales; cuenta sin rol editorial 403), creación de los 4 tipos, duplicados por slug y por título (409, sin duplicar), validaciones iguales al panel (422), edición parcial que conserva campos e imagen, bloqueo optimista (409), publicar sin permiso (403) y con permiso (URL pública y aparición en `api/datos.php`), actividad externa marcada, imágenes por base64 y por archivo con miniatura nativa, galería, consultas, idempotencia del puente, registro completo sin token, panel manual intacto y acceso exclusivo de la cuenta dueña a la página de administración.
- **Producción**: ver la sección 9.

## 9. Confirmación en producción

- Despliegue en Hostinger completado (migración de base de datos v9 aplicada al primer uso).
- 24-11-2026: solicitud `2026-11-24-1300-prueba-maestranza.json` → **creado borrador N° 41** «Edificios de la Maestranza San Bernardo, Monumento Histórico», con imagen N° 108 procesada por el sitio (WEBP + miniatura). Visible y editable en Soy socio; no publicado.
- `2026-11-24-1310-consulta.json` → **200**, encontró el contenido N° 41 (borrador).
- `2026-11-24-1311-duplicado.json` (misma solicitud otra vez) → **409** «Ya existe un contenido igual. No se duplicó», con `id: 41`. No se creó nada.
- `2026-11-24-1312-editar.json` (edición parcial por tipo+slug) → **200**, `editado` N° 41: cambió solo la bajada; título, fecha, cuerpo, imagen y estado borrador se conservaron.
- Acceso a la página de administración restringido a la cuenta dueña (desplegado).

## 10. Limitaciones y configuraciones pendientes

- **Publicar** está deshabilitado hasta que Francisco active «Permitir publicar directamente» en Soy socio → Integración editorial.
- Cada operación tarda lo que tarde GitHub Actions en iniciar (normalmente < 1 minuto; a veces más). No es instantáneo.
- Necesitas permiso de **escritura** en el repositorio desde tu conector de GitHub. Si tu conector no puede subir binarios, usa `base64` dentro del JSON.
- No se pueden archivar ni borrar contenidos, cambiar slugs ni editar contenidos archivados por esta vía: eso se hace en Soy socio.
- La edición por API reemplaza los campos de texto enviados; si alguien está editando el mismo contenido en el panel al mismo tiempo, la API responde 409 y hay que volver a enviar la solicitud.
- Si se rota la credencial en Soy socio, hay que actualizar el secreto `EDITORIAL_TOKEN` del entorno `editorial` en GitHub.
- No escribas nunca credenciales en archivos, commits ni mensajes. No publiques datos personales, reuniones internas ni eventos privados.


## Cambio de sección

La operación `{"accion":"mover","id":41,"nuevo_tipo":"educacion","datos":{"tipo":"Patrimonio e historia"}}` reasigna el registro existente, sin duplicarlo y dejándolo como borrador. Conserva ID, título, cuerpo, fotos, slug e historial. Educación dispone de URL de detalle `/educacion/<slug>`. Eliminar definitivamente está disponible solo para editores y administradores desde Soy socio con confirmación; no por API.
