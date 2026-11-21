# Instrucciones para IAs (Claude, ChatGPT, Copilot, etc.)

Sitio web del **Centro Cultural Primero de Mayo**. Es HTML/CSS/JS estático, sin build ni dependencias.

## Estructura
- `index.html` — esqueleto: barra superior, cabecera/menú, newsletter, pie, paneles (Agenda, Mis tickets), modal de reserva y buscador.
- `styles.css` — estilos. Colores del logo en `:root` (`--negro`, `--rojo`, `--blanco`). Fondos: degradados planos (`.f-via`, `.f-rojo`, `.f-gris`, `.f-estrella`), sin patrones ni efectos.
- `app.js` — contenido y lógica. **Casi todos los cambios de contenido se hacen en los arreglos del inicio de este archivo:**
  - `EXPOS` — exposiciones (`desde`/`hasta` en `AAAA-MM-DD`; `futura` o `anterior` para clasificarlas).
  - `EDUCACION`, `NOTICIAS`, `TIENDAS`.
  - Páginas en el objeto `PAGINAS` (rutas con hash: `#/exposiciones`, `#/actividades`, `#/centro`, etc.).
  - `TICKETS_HABILITADOS` y `TIENDA_HABILITADA` están en `false`: tickets y tienda ocultos. No reactivar sin instrucción expresa. La cafetería fue eliminada.
- `datos-agenda.js` — **eventos (`actividades`) y días cerrados (`cerrados`, `MM-DD`)**, compartidos por el sitio y por `/agendar`.
  Evento: `dia: "AAAA-MM-DD"`; `hora: ""` = "Horario por confirmar" (en `/agendar` ocupa el día completo); `horaFin` opcional; `cat` ∈ `actividades | musica | eventos`.
- `agendar/` — página pública de solicitud de espacios (`culturasanbernardo.cl/agendar/`), con disponibilidad en vivo.
  - Bloques: mañana 09–13, tarde 14–18, noche 19–22 (definidos en `agendar/agendar.js` y `agendar/api/_comun.php`; mantener iguales).
  - Ocupado = evento de `datos-agenda.js` o solicitud **aprobada**. Las pendientes no bloquean.
  - API PHP + MySQL en `agendar/api/`: `disponibilidad.php` (sin datos personales), `solicitar.php` (guarda y avisa por correo a `AVISO_EMAIL` = culturasanbdo@gmail.com, definido en `_comun.php`), `gestionar.php` (aprobar/rechazar desde el enlace del correo).
  - Credenciales MySQL FUERA de la web en Hostinger: `/domains/culturasanbernardo.cl/privado/agenda-config.php` (plantilla en `docs/agenda-config.ejemplo.php`). Nunca subir credenciales al repo.
- `img/logo.webp` — logo.

## Reglas
- Idioma: español de Chile.
- No publicar datos personales (teléfonos, nombres de contacto privados) ni eventos privados o reuniones internas.
- Mantener la paleta negro/rojo/blanco y los fondos con degradado plano.
- Probar localmente: `python -m http.server 5173` y abrir `http://localhost:5173`.

## Despliegue
Cada push a `main` publica automáticamente en Hostinger vía GitHub Actions (`.github/workflows/deploy.yml`, FTP).
Los datos FTP están en los secretos del repo (`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`); nunca escribirlos en el código.
