# Web Centro Cultural Primero de Mayo

Sitio estático (HTML, CSS y JavaScript) del Centro Cultural Primero de Mayo.

- **Editar contenido:** eventos, exposiciones y noticias están al inicio de `app.js`. Ver [AGENTS.md](AGENTS.md).
- **Ver en local:** `python -m http.server 5173` → http://localhost:5173
- **Publicar:** cada cambio en `main` se sube solo a Hostinger (GitHub Actions → FTP).

## Configuración del despliegue (una sola vez)
En GitHub: *Settings → Secrets and variables → Actions → New repository secret*:

| Secreto | Valor (desde hPanel de Hostinger → Archivos → Cuentas FTP) |
|---|---|
| `FTP_SERVER` | Host FTP, p. ej. `ftp.tudominio.cl` o la IP |
| `FTP_USERNAME` | Usuario FTP |
| `FTP_PASSWORD` | Contraseña FTP |

Los archivos se suben a `/domains/culturasanbernardo.cl/public_html/` (ruta absoluta; el FTP entra en otra carpeta `/public_html`) (raíz web de culturasanbernardo.cl).
