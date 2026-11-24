# Integración editorial (v1)

API HTTPS: `/api/editorial.php`. Reutiliza el motor editorial, la biblioteca de imágenes y el historial del portal Soy socio. No usa cookies, no permite administrar usuarios ni solicitudes, no crea contenido en HTML ni modifica las plantillas. Las actividades externas no ocupan los bloques de reserva.

## Habilitación por el administrador

1. Elegir una cuenta activa existente con rol editor o administrador. Una cuenta exclusiva de editor es opcional. Basta su correo registrado en Soy socio o su ID (configurar solo uno). El token editorial no hereda permisos administrativos; el historial identifica el origen API.
2. Generar un token aleatorio de 32 bytes codificado en hexadecimal en un entorno seguro (por ejemplo, `openssl rand -hex 32`). Calcular el SHA-256 del texto hexadecimal sin salto de línea: `printf '%s' "$TOKEN" | openssl dgst -sha256`. No pegar el token en chats ni commits.
3. En el archivo privado existente `/domains/culturasanbernardo.cl/privado/agenda-config.php`, añadir al array de configuración:
```php
'editorial_api' => [
    'usuario_email' => 'CORREO_REGISTRADO_EN_SOY_SOCIO', // o usuario_id (entero), no ambos
    'token_sha256' => 'REEMPLAZAR_POR_HASH_HEX_DE_64_CARACTERES',
    'permitir_publicar' => false,
],
```
4. Guardar el token original exclusivamente en el cliente autorizado o vault. Verificar GET con Authorization: Bearer TOKEN; debe devolver ok:true. Tras probar borrador y sus permisos, habilitar permitir_publicar si se desea publicación directa. Revocar eliminando editorial_api o rotando el token; no es necesario desactivar la cuenta personal.

## Operaciones

Todos los ejemplos requieren el encabezado Authorization: Bearer TOKEN. No pasar el token por URL. No usar sesiones de administrador.

- GET sin parámetros: prueba de conexión; GET ?id=123: lee los datos para edición.
- POST multipart: campo contenido con JSON {"accion":"medio","alt":"Descripción"} y archivo imagen. Devuelve imagen_id. Usa el procesamiento y miniatura nativos.
- POST application/json: acción guardar, tipo (evento, exposicion, noticia, educacion), slug estable para creación o id y actualizado para edición, titulo, cuerpo, datos completos según MODULOS, estado (borrador por defecto o publicado), imagen_id y galeria opcionales. No se duplican slugs; un 409 obliga a leer el ID existente antes de editar. No se permite alterar slug ni restaurar archivados. Las ediciones reemplazan los campos de texto; las imágenes se conservan si no se indican.
- La validación y persistencia de contenidos es compartida con Soy socio; el historial atribuye la operación a la cuenta editorial. Una exposición destacada conserva el comportamiento existente.

Ejemplo (primero subir la imagen y sustituir imagen_id por la respuesta):
```json
{
  "accion": "guardar",
  "tipo": "evento",
  "slug": "la-maestranza-que-vivimos",
  "titulo": "La Maestranza que vivimos",
  "estado": "borrador",
  "datos": {
    "tipo": "Conversatorio ciudadano",
    "cat": "actividades",
    "dia": "2026-11-27",
    "hora": "19:00",
    "horaFin": "21:00",
    "lugar": "Plaza La Lata, sede social del Parque Ernesto Merino Segura",
    "externa": true,
    "desc": "Encuentro ciudadano para recuperar la memoria de la Maestranza y sus barrios."
  },
  "cuerpo": "Segundo Conversatorio Ciudadano. Engranaje Maestrancino invita a vecinos, vecinas y organizaciones a compartir recuerdos, fotos y documentos. Entrada libre. No hay que firmar nada. Actividad del colectivo Archivo Abierto. Difunde: Centro Cultural Primero de Mayo."
}
```

## Pruebas antes de habilitar producción

- GET sin token: 401 cuando configurado; si no configurado: 503.
- GET con token válido: 200; cuenta desactivada: 403.
- Crear borrador y confirmar que aparece en Soy socio, no en web pública.
- Subir PNG/JPG/WEBP y verificar miniatura, biblioteca e historial.
- Repetir slug: 409 sin duplicar; editar con actualizado incorrecto: 409.
- Publicar con permiso desactivado: 403. Activar permiso, publicar y verificar la URL pública.
- Marcar evento externo y revisar que no bloquea los horarios en /agendar/.
- Confirmar que el formulario manual sigue creando y editando todos los tipos.

El endpoint no instala por sí solo un conector en ChatGPT. Para llamadas directas se requiere un cliente HTTPS autenticado con subida multipart o una integración MCP externa que exponga estas operaciones y guarde el token en un vault. No enviar el token al chat ni a archivos/commits de GitHub.

## Puente mediante GitHub Actions (alternativa al conector MCP)

Para cuentas que no permitan conectores personalizados de escritura, usar el repositorio privado como cola de comandos. El administrador debe crear el entorno GitHub `editorial` con el secreto `EDITORIAL_TOKEN` (token original, no hash) y limitarlo a la rama main. Opcionalmente exigir aprobación de despliegue si el plan lo admite.

Cada nuevo archivo JSON en `editorial/solicitudes/` incorporado a main activa el puente. El contenido utiliza el esquema anterior, y puede incluir `archivo_imagen` con el nombre de un PNG/JPG/WEBP previamente incluido en `editorial/imagenes/`. Estos directorios no se publican por FTP: la imagen se ingresa a la biblioteca real mediante el endpoint. No se aceptan rutas arbitrarias ni URLs remotas. No se imprimen tokens. Las solicitudes son archivos de operación de un solo uso; no se ejecutan al editarlos. Para corregir una publicación usar una nueva solicitud con id y actualizado vigente.

La carga de imagen y la publicación son operaciones independientes: si el segundo paso falla puede quedar una imagen sin usar en la biblioteca. Revisar el resultado de Actions antes de reintentar; un identificador repetido no crea otra publicación. Para subir una imagen binaria desde un chat se requiere una herramienta capaz de transferir el archivo al repositorio o al endpoint; no basta con el conector de texto.
