"""Puente editorial: GitHub (ChatGPT) -> API editorial de culturasanbernardo.cl.

Cada archivo nuevo en editorial/solicitudes/*.json es una operación de un solo uso. El resultado se escribe en
editorial/resultados/<mismo nombre>.json para que ChatGPT lo lea. Nunca imprime ni guarda el token.
Formato y ejemplos: editorial/LEEME.md
"""
import base64
import io
import json
import os
import re
import subprocess
import sys
import tempfile
import urllib.parse
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

API = os.environ.get("EDITORIAL_API", "https://culturasanbernardo.cl/api/editorial.php")
RAIZ = Path(__file__).resolve().parent
SOLICITUDES, RESULTADOS, IMAGENES = RAIZ / "solicitudes", RAIZ / "resultados", RAIZ / "imagenes"
TOKEN = os.environ.get("EDITORIAL_TOKEN", "")
NOMBRE_OK = re.compile(r"[A-Za-z0-9][A-Za-z0-9_.-]{0,100}\.json")
MAX_SOLICITUD = 25 * 1024 * 1024      # admite imágenes en base64
MAX_IMAGEN = 20 * 1024 * 1024
ORIGEN = os.environ.get("EDITORIAL_ORIGEN", "github-actions")


class Fallo(Exception):
    def __init__(self, mensaje, respuesta=None):
        super().__init__(mensaje)
        self.respuesta = respuesta


def api(metodo, consulta="", json_body=None, archivo=None, meta=None):
    """Llama a la API con curl. El token va por stdin (no queda en la línea de comandos ni en los registros)."""
    cfg = f'header = "Authorization: Bearer {TOKEN}"\nheader = "X-Editorial-Origen: {ORIGEN}"\n'
    args = ["curl", "--silent", "--show-error", "--proto", "=https,http", "--connect-timeout", "20", "--max-time", "120",
            "-K", "-", "-w", "\n%{http_code}"]
    if metodo == "GET":
        args += [API + consulta]
    elif archivo:
        args += ["--form-string", "contenido=" + json.dumps(meta, ensure_ascii=False), "--form", f"imagen=@{archivo}", API]
    else:
        args += ["-H", "Content-Type: application/json", "--data-binary", json.dumps(json_body, ensure_ascii=False), API]
    r = subprocess.run(args, input=cfg, capture_output=True, text=True)
    cuerpo, _, codigo = r.stdout.rpartition("\n")
    try:
        data = json.loads(cuerpo)
    except ValueError:
        raise Fallo(f"Respuesta no válida de la API (HTTP {codigo or '?'}).") from None
    data["http"] = int(codigo) if codigo.isdigit() else 0
    if not data.get("ok"):
        raise Fallo(data.get("error") or "; ".join(data.get("errores", [])) or "La API rechazó la operación.", data)
    return data


def preparar_imagen(spec, nombre_base):
    """Devuelve la ruta de un archivo de imagen listo para subir (reducido si es muy grande)."""
    if isinstance(spec, str):
        spec = {"archivo": spec}
    if not isinstance(spec, dict):
        raise Fallo("Imagen inválida: usa {\"archivo\"}, {\"base64\"} o {\"url\"}.")
    datos = None
    if "archivo" in spec:
        n = spec["archivo"]
        if not isinstance(n, str) or not re.fullmatch(r"[A-Za-z0-9_.-]+\.(png|jpe?g|webp)", n, re.I):
            raise Fallo("Nombre de archivo de imagen inválido.")
        p = IMAGENES / n
        if p.is_symlink() or not p.is_file() or p.resolve().parent != IMAGENES.resolve():
            raise Fallo(f"No existe editorial/imagenes/{n}.")
        datos = p.read_bytes()
    elif "base64" in spec:
        b64 = re.sub(r"^data:image/[a-z]+;base64,", "", str(spec["base64"]).strip())
        try:
            datos = base64.b64decode(b64, validate=False)
        except Exception:
            raise Fallo("El base64 de la imagen no es válido.") from None
    elif "url" in spec:
        url = str(spec["url"])
        if not url.startswith("https://"):
            raise Fallo("La URL de la imagen debe ser https.")
        req = urllib.request.Request(url, headers={"User-Agent": "Mozilla/5.0 (editorial-ccpm)"})
        with urllib.request.urlopen(req, timeout=40) as resp:
            if not resp.headers.get("Content-Type", "").startswith("image/"):
                raise Fallo("La URL no entrega una imagen.")
            datos = resp.read(MAX_IMAGEN + 1)
    else:
        raise Fallo("Imagen sin origen: usa archivo, base64 o url.")
    if not datos or len(datos) > MAX_IMAGEN:
        raise Fallo("La imagen está vacía o supera 20 MB.")
    # Reducir con Pillow (si está) a 2400 px y < 1,8 MB para no chocar con los límites de subida del hosting.
    # El sitio la procesa después con su método nativo (1600 px + miniatura WEBP).
    try:
        from PIL import Image, ImageOps
        im = ImageOps.exif_transpose(Image.open(io.BytesIO(datos)))
        if im.mode not in ("RGB", "L"):
            fondo = Image.new("RGB", im.size, (255, 255, 255))
            fondo.paste(im, mask=im.convert("RGBA").split()[-1])
            im = fondo
        im.thumbnail((2400, 2400))
        for q in (90, 84, 78, 70, 60):
            buf = io.BytesIO()
            im.convert("RGB").save(buf, "JPEG", quality=q, optimize=True)
            if buf.tell() <= 1_800_000:
                break
        datos, ext = buf.getvalue(), "jpg"
    except ImportError:
        ext = "png" if datos[:4] == b"\x89PNG" else "webp" if datos[8:12] == b"WEBP" else "jpg"
    except Exception:
        raise Fallo("El archivo no es una imagen válida (PNG, JPG o WEBP).") from None
    f = tempfile.NamedTemporaryFile(delete=False, suffix="." + ext, prefix=re.sub(r"[^a-z0-9-]", "", nombre_base.lower())[:40] + "-")
    f.write(datos)
    f.close()
    return f.name, (spec.get("alt") if isinstance(spec.get("alt"), str) else None)


def subir_imagen(spec, alt_defecto, nombre_base):
    ruta, alt = preparar_imagen(spec, nombre_base)
    try:
        return api("POST", archivo=ruta, meta={"accion": "medio", "alt": (alt or alt_defecto or "")[:250]})
    finally:
        os.unlink(ruta)


# Las imágenes interiores conservan su proporción original. Las variantes
# automáticas se ajustan completas, sin estirar ni recortar el afiche.
FORMATOS = {
    "miniatura": ("miniatura_id", (800, 400)),
    "portada": ("portada_id", (1600, 800)),
    "franja": ("franja_id", (1600, 400)),
}


def validar_formatos(req, imagen):
    variantes = req.pop("imagenes_formatos", {})
    automaticos = req.pop("auto_formatos", False)
    if not isinstance(variantes, dict) or set(variantes) - set(FORMATOS):
        raise Fallo("imagenes_formatos solo admite miniatura, portada y franja.")
    if not isinstance(automaticos, bool):
        raise Fallo("auto_formatos debe ser true o false.")
    if automaticos and imagen is None:
        raise Fallo("auto_formatos requiere la imagen interior como origen.")
    for spec in variantes.values():
        if spec is not None and not isinstance(spec, (dict, str)):
            raise Fallo("Cada variante debe ser una imagen o null.")
    return variantes, automaticos


def subir_formato_automatico(ruta, nombre, alt, base):
    from PIL import Image, ImageOps
    _, tam = FORMATOS[nombre]
    with Image.open(ruta) as fuente:
        im = ImageOps.exif_transpose(fuente).convert("RGB")
        # Fondo oscuro neutro: no inventa contenido ni altera el original.
        ajustada = ImageOps.contain(im, tam, Image.Resampling.LANCZOS)
        lienzo = Image.new("RGB", tam, (24, 24, 24))
        lienzo.paste(ajustada, ((tam[0] - ajustada.width) // 2, (tam[1] - ajustada.height) // 2))
        buf = io.BytesIO()
        lienzo.save(buf, "JPEG", quality=90, optimize=True)
    return subir_imagen({"base64": base64.b64encode(buf.getvalue()).decode("ascii"),
                         "alt": (alt + " — " + nombre)[:250]}, alt, base + "-" + nombre)


def leer(tipo=None, slug=None, cid=None):
    if cid:
        return api("GET", f"?id={int(cid)}")["contenido"]
    return api("GET", f"?tipo={tipo}&slug={slug}")["contenido"]


def procesar(req, nombre):
    accion = req.get("accion", "guardar")
    out = {"imagenes": []}
    base = Path(nombre).stem

    if accion == "consultar":
        q = []
        for k in ("id", "tipo", "slug", "estado", "q", "limite"):
            if req.get(k) not in (None, ""):
                q.append(f"{k}={urllib.parse.quote(str(req[k]))}")
        out["resultado"] = api("GET", "?" + "&".join(q) if q else "?limite=30")
        return out

    if accion == "medio":
        r = subir_imagen(req.get("imagen"), req.get("alt"), base)
        out["imagenes"].append(r)
        out["resultado"] = r
        return out

    if accion == "mover":
        actual = leer(cid=req.get("id"))
        req["id"] = actual["id"]
        req["actualizado"] = actual["actualizado"]
        out["resultado"] = api("POST", json_body=req)
        return out

    if accion != "guardar":
        raise Fallo("Acción no soportada. Usa guardar, consultar, mover o medio.")

    # Edición: por id o por {"editar": {"tipo": ..., "slug": ...}}. Se parte del contenido actual y se cambian
    # solo los campos indicados (los «datos» se combinan).
    editar = req.pop("editar", None)
    actual = None
    if req.get("id") or editar:
        actual = leer(cid=req.get("id")) if req.get("id") else leer(editar.get("tipo"), editar.get("slug"))
        req["id"] = actual["id"]
        req.setdefault("tipo", actual["tipo"])
        req.setdefault("titulo", actual["titulo"])
        req.setdefault("cuerpo", actual["cuerpo"])
        req["datos"] = {**actual["datos"], **(req.get("datos") or {})}
        req.setdefault("estado", "publicado" if actual["estado"] == "publicado" else "borrador")
        req["actualizado"] = actual["actualizado"]
        req.pop("slug", None)

    imagen = req.pop("imagen", None) or req.pop("archivo_imagen", None)
    galeria = req.pop("galeria_imagenes", None)
    variantes, automaticos = validar_formatos(req, imagen)
    if imagen is not None:
        if automaticos:
            ruta, alt = preparar_imagen(imagen, base)
            try:
                alt = (alt or req.get("titulo") or "")[:250]
                r = api("POST", archivo=ruta, meta={"accion": "medio", "alt": alt})
                out["imagenes"].append({**r, "formato": "interior"})
                req["imagen_id"] = r["imagen_id"]
                for nombre, (campo, _) in FORMATOS.items():
                    if nombre in variantes:
                        continue
                    r = subir_formato_automatico(ruta, nombre, alt, base)
                    out["imagenes"].append({**r, "formato": nombre})
                    req.setdefault("datos", {})[campo] = r["imagen_id"]
            finally:
                os.unlink(ruta)
        else:
            r = subir_imagen(imagen, req.get("titulo"), base)
            out["imagenes"].append(r)
            req["imagen_id"] = r["imagen_id"]
    for nombre, spec in variantes.items():
        campo, _ = FORMATOS[nombre]
        if spec is None:
            req.setdefault("datos", {})[campo] = None
            continue
        r = subir_imagen(spec, req.get("titulo"), base + "-" + nombre)
        out["imagenes"].append({**r, "formato": nombre})
        req.setdefault("datos", {})[campo] = r["imagen_id"]
    if galeria:
        if not isinstance(galeria, list) or len(galeria) > 20:
            raise Fallo("galeria_imagenes debe ser una lista (máximo 20).")
        ids = list(req.get("galeria") or (actual or {}).get("galeria") or [])
        for i, g in enumerate(galeria, 1):
            r = subir_imagen(g, req.get("titulo"), f"{base}-{i}")
            out["imagenes"].append(r)
            ids.append(r["imagen_id"])
        req["galeria"] = ids
    req["accion"] = "guardar"
    req.setdefault("cuerpo", "")
    out["resultado"] = api("POST", json_body=req)
    return out


def archivos_a_procesar():
    unico = os.environ.get("SOLICITUD", "").strip()
    if unico:
        return [unico if unico.startswith("editorial/") else f"editorial/solicitudes/{unico}"]
    antes, despues = os.environ.get("BEFORE", ""), os.environ.get("AFTER", "")
    if not all(re.fullmatch(r"[a-f0-9]{40}", x) for x in (antes, despues)) or antes == "0" * 40:
        raise SystemExit("No se puede determinar el rango de commits con seguridad.")
    salida = subprocess.check_output(["git", "diff", "--name-only", "--diff-filter=A", "-z", antes, despues, "--", "editorial/solicitudes/"])
    return [p for p in salida.decode().split("\0") if p]


def main():
    if not re.fullmatch(r"[a-f0-9]{64}", TOKEN):
        raise SystemExit("Falta el secreto EDITORIAL_TOKEN en el entorno «editorial» de GitHub.")
    RESULTADOS.mkdir(exist_ok=True)
    fallos = 0
    for ruta in archivos_a_procesar():
        nombre = Path(ruta).name
        if Path(ruta).parent.as_posix() != "editorial/solicitudes" or not NOMBRE_OK.fullmatch(nombre):
            continue
        p = RAIZ.parent / ruta
        destino = RESULTADOS / nombre
        if destino.exists() and os.environ.get("FORZAR") != "1":
            print(f"{nombre}: ya tiene resultado, se omite.")
            continue
        res = {"solicitud": f"editorial/solicitudes/{nombre}", "procesada": datetime.now(timezone.utc).isoformat(timespec="seconds")}
        try:
            if p.is_symlink() or not p.is_file() or p.stat().st_size > MAX_SOLICITUD:
                raise Fallo("Archivo de solicitud inválido o demasiado grande.")
            req = json.loads(p.read_text(encoding="utf-8"))
            if not isinstance(req, dict):
                raise Fallo("La solicitud debe ser un objeto JSON.")
            res.update(procesar(req, nombre))
            res["ok"] = True
            r = res["resultado"]
            print(f"{nombre}: OK {r.get('operacion', req.get('accion', 'guardar'))} id={r.get('id', r.get('imagen_id', '-'))} estado={r.get('estado', '-')}")
        except Fallo as e:
            fallos += 1
            res.update({"ok": False, "error": str(e)})
            if e.respuesta:
                res["respuesta"] = e.respuesta
            print(f"{nombre}: ERROR {e}")
        except (ValueError, OSError) as e:
            fallos += 1
            res.update({"ok": False, "error": f"Solicitud no procesable: {type(e).__name__}"})
            print(f"{nombre}: ERROR {type(e).__name__}")
        destino.write_text(json.dumps(res, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    if fallos:
        print(f"{fallos} solicitud(es) con error: revisa editorial/resultados/.")


if __name__ == "__main__":
    sys.exit(main())
