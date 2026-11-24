"""Importa nuevas solicitudes JSON de main mediante la API editorial autenticada."""
import json
import os
import re
import subprocess
from pathlib import Path

API = "https://culturasanbernardo.cl/api/editorial.php"
root = Path(__file__).resolve().parent
token = os.environ.get("EDITORIAL_TOKEN", "")
if not re.fullmatch(r"[a-f0-9]{64}", token):
    raise SystemExit("Configura el secreto EDITORIAL_TOKEN del entorno editorial.")

def enviar(args):
    # Nunca imprimir el token ni incluirlo en la URL.
    r = subprocess.run(
        ["curl", "--silent", "--show-error", "--fail-with-body", "--proto", "=https",
         "--connect-timeout", "15", "--max-time", "90",
         "-H", "Authorization: Bearer " + token, *args, API],
        capture_output=True, text=True,
    )
    try:
        data = json.loads(r.stdout)
    except ValueError:
        raise RuntimeError("Respuesta no JSON de la API.") from None
    if r.returncode or not data.get("ok"):
        raise RuntimeError("API rechazó la operación: " + str(data.get("error", data.get("errores", "verificar servidor"))))
    return data

before, after = os.environ["BEFORE"], os.environ["AFTER"]
if not all(re.fullmatch(r"[a-f0-9]{40}", x) for x in (before, after)) or before == "0" * 40:
    raise SystemExit("No se puede determinar el rango de commits con seguridad.")
paths = subprocess.check_output(
    ["git", "diff", "--name-only", "--diff-filter=A", "-z", before, after, "--", "editorial/solicitudes/"]
).decode().split("\0")
for path in paths:
    if not re.fullmatch(r"editorial/solicitudes/[a-zA-Z0-9_-]+\.json", path):
        continue
    p = root.parent / path
    if p.is_symlink() or not p.is_file() or p.stat().st_size > 262144:
        raise RuntimeError("Solicitud inválida.")
    req = json.loads(p.read_text(encoding="utf-8"))
    if not isinstance(req, dict) or req.get("accion", "guardar") != "guardar":
        raise RuntimeError("El puente solo admite solicitudes de guardado.")
    imagen = req.pop("archivo_imagen", None)
    if imagen is not None:
        if not isinstance(imagen, str) or not re.fullmatch(r"[a-zA-Z0-9_-]+\.(png|jpg|jpeg|webp)", imagen):
            raise RuntimeError("Nombre de imagen inválido.")
        foto = root / "imagenes" / imagen
        if foto.is_symlink() or not foto.is_file() or foto.resolve().parent != (root / "imagenes").resolve() or foto.stat().st_size > 12*1024*1024:
            raise RuntimeError("Imagen no válida.")
        meta = json.dumps({"accion":"medio", "alt":req.get("titulo","")}, ensure_ascii=False)
        r = enviar(["--form-string", "contenido=" + meta, "--form", "imagen=@" + str(foto)])
        req["imagen_id"] = r["imagen_id"]
    data = enviar(["-H", "Content-Type: application/json", "--data-binary", json.dumps(req, ensure_ascii=False)])
    print("Contenido guardado:", data.get("id"), data.get("estado"), data.get("url_publica") or data.get("url_edicion"))
