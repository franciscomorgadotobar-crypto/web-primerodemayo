# Integración editorial (v2)

ChatGPT crea, edita, publica y consulta contenidos de Soy socio a través de GitHub. Guía de uso con formatos y ejemplos: `editorial/LEEME.md`.

## Piezas

| Pieza | Archivo |
|---|---|
| API HTTPS (solo contenidos e imágenes) | `api/editorial.php` |
| Credencial y registro | `agendar/api/_editorial.php`, tabla `editorial_registro` (migración v9) |
| Motor compartido con el panel | `socio/_contenidos.php` (`validar_contenido_editorial`, `guardar_contenido_editorial`, `guardar_imagen`) |
| Administración (solo admin) | `socio/editorial.php` (Soy socio → Integración editorial) |
| Puente GitHub → API | `editorial/puente.py`, `.github/workflows/editorial.yml` (entorno `editorial`, secreto `EDITORIAL_TOKEN`) |
| Pruebas | `tests/editorial.php`, `tests/editorial-integracion.sh`, `tests/editorial_integracion.py`, `.github/workflows/editorial-pruebas.yml` |

## Credencial

- Se genera en Soy socio → Integración editorial (administrador). Queda asociada a la cuenta que la genera (debe ser admin o editor activa).
- El token se muestra una sola vez; se guarda como secreto `EDITORIAL_TOKEN` del entorno `editorial` en GitHub.
- En Hostinger solo queda su SHA-256: `/domains/culturasanbernardo.cl/privado/editorial-config.php` (fuera de la web).
- Revocar o rotar desde la misma página. «Permitir publicar» activa la publicación directa (si no, solo borradores).
- El token solo da acceso a contenidos e imágenes: no a solicitudes, usuarios, newsletter ni archivo de actividades.
- Compatibilidad: si no existe `editorial-config.php`, se acepta la clave `editorial_api` en `agenda-config.php` (formato v1).

## API directa

`Authorization: Bearer <token>` (o `X-Editorial-Token`). Opcional `X-Editorial-Origen` (queda en el registro).

- `GET /api/editorial.php` → estado de la conexión.
- `GET ?id=N` · `GET ?tipo=T&slug=S` → contenido completo. `GET ?tipo=&estado=&q=&limite=` → lista.
- `POST` JSON `{"accion":"guardar", ...}` → crear (con `slug`) o editar (con `id` + `actualizado` + `estado`; reemplaza los campos).
- `POST` multipart `contenido={"accion":"medio","alt":"…"}` + archivo `imagen` → `imagen_id`.

Códigos: 401 token, 403 permiso o cuenta, 409 duplicado o versión desactualizada, 422 validación, 429 límite (60/min), 503 sin credencial.
