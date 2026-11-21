# Instrucciones para IAs (Claude, ChatGPT, Copilot, etc.)

Sitio web del **Centro Cultural Primero de Mayo**. Es HTML/CSS/JS estático, sin build ni dependencias.

## Estructura
- `index.html` — esqueleto: barra superior, cabecera/menú, newsletter, pie, paneles (Agenda, Mis tickets), modal de reserva y buscador.
- `styles.css` — estilos. Colores del logo en `:root` (`--negro`, `--rojo`, `--blanco`). Fondos: degradados planos (`.f-via`, `.f-rojo`, `.f-gris`, `.f-estrella`), sin patrones ni efectos.
- `app.js` — contenido y lógica. **Casi todos los cambios de contenido se hacen en los arreglos del inicio de este archivo:**
  - `EXPOS` — exposiciones (`desde`/`hasta` en `AAAA-MM-DD`; `futura` o `anterior` para clasificarlas).
  - `ACTIVIDADES` — eventos. `dia: "AAAA-MM-DD"`; `hora: ""` muestra "Horario por confirmar"; `horaFin` opcional; `cat` ∈ `actividades | musica | eventos`; `inscripcion: true` muestra botón de inscripción.
  - `EDUCACION`, `NOTICIAS`, `TIENDAS`, `CERRADOS` (días cerrados `MM-DD`).
  - Páginas en el objeto `PAGINAS` (rutas con hash: `#/exposiciones`, `#/actividades`, `#/centro`, etc.).
- `img/logo.webp` — logo.

## Reglas
- Idioma: español de Chile.
- No publicar datos personales (teléfonos, nombres de contacto privados) ni eventos privados o reuniones internas.
- Mantener la paleta negro/rojo/blanco y los fondos con degradado plano.
- Probar localmente: `python -m http.server 5173` y abrir `http://localhost:5173`.

## Despliegue
Cada push a `main` publica automáticamente en Hostinger vía GitHub Actions (`.github/workflows/deploy.yml`, FTP).
Los datos FTP están en los secretos del repo (`FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`); nunca escribirlos en el código.
