"""Pruebas de integración: API editorial + puente + compatibilidad con el panel. Las llama tests/editorial-integracion.sh."""
import base64
import http.cookiejar
import io
import json
import os
import re
import secrets
import shutil
import subprocess
import sys
import tempfile
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
BASE = "http://127.0.0.1:8090"
API = BASE + "/api/editorial.php"
TOKEN = secrets.token_hex(32)
SUF = secrets.token_hex(3)
ok_total = 0


def check(cond, msg):
    global ok_total
    if not cond:
        print("✗ " + msg)
        sys.exit(1)
    ok_total += 1
    print("✓ " + msg)


def php(code):
    pre = "require '" + str(RAIZ / "agendar/api/_editorial.php") + "'; require '" + str(RAIZ / "socio/_contenidos.php") + "';"
    return subprocess.run(["php", "-r", pre + code], capture_output=True, text=True, check=True).stdout.strip()


def llamar(metodo="GET", consulta="", cuerpo=None, token=TOKEN):
    h = {"X-Editorial-Origen": "pruebas"}
    if token:
        h["Authorization"] = "Bearer " + token
    data = None
    if cuerpo is not None:
        data = json.dumps(cuerpo).encode()
        h["Content-Type"] = "application/json"
    req = urllib.request.Request(API + consulta, data=data, headers=h, method=metodo)
    try:
        with urllib.request.urlopen(req) as r:
            return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


def configurar(usuario_id, publicar=False, revocado=False):
    c = {"revocado": True} if revocado else {"usuario_id": int(usuario_id), "token_sha256": __import__("hashlib").sha256(TOKEN.encode()).hexdigest(), "permitir_publicar": publicar, "creado": "pruebas", "creado_por": "pruebas"}
    php("echo editorial_guardar_config(" + php_array(c) + ") ? 'ok' : 'no';")


def php_array(d):
    def val(v):
        return "true" if v is True else "false" if v is False else str(v) if isinstance(v, int) else "'" + str(v).replace("'", "\\'") + "'"
    return "[" + ",".join(f"'{k}'=>{val(v)}" for k, v in d.items()) + "]"


def imagen_png_b64(color=(180, 20, 30)):
    from PIL import Image
    buf = io.BytesIO()
    Image.new("RGB", (1200, 800), color).save(buf, "PNG")
    return base64.b64encode(buf.getvalue()).decode()


def puente(dir_editorial, nombre, solicitud, forzar=False):
    (dir_editorial / "solicitudes" / nombre).write_text(json.dumps(solicitud, ensure_ascii=False), encoding="utf-8")
    env = dict(os.environ, EDITORIAL_TOKEN=TOKEN, EDITORIAL_API=API, SOLICITUD=nombre, EDITORIAL_ORIGEN="pruebas-puente", FORZAR="1" if forzar else "0")
    subprocess.run([sys.executable, str(dir_editorial / "puente.py")], env=env, check=True, capture_output=True, text=True)
    return json.loads((dir_editorial / "resultados" / nombre).read_text(encoding="utf-8"))


# ---------- Preparación ----------
uid_admin = php(f"""$p=db(); $p->prepare("INSERT INTO socio_usuarios (nombre,email,pass_hash,rol,activo,activada,creado) VALUES ('Admin Pruebas','admin-{SUF}@prueba.cl',?, 'admin',1,1,NOW())")->execute([password_hash('prueba12345', PASSWORD_DEFAULT)]); echo $p->lastInsertId();""")
uid_socio = php(f"""$p=db(); $p->prepare("INSERT INTO socio_usuarios (nombre,email,pass_hash,rol,activo,activada,creado) VALUES ('Socio Pruebas','socio-{SUF}@prueba.cl','x','socio',1,1,NOW())")->execute(); echo $p->lastInsertId();""")
tmp = Path(tempfile.mkdtemp())
ed = tmp / "editorial"
(ed / "solicitudes").mkdir(parents=True)
(ed / "imagenes").mkdir()
shutil.copy(RAIZ / "editorial" / "puente.py", ed / "puente.py")

# ---------- Autenticación y permisos ----------
php("@unlink(editorial_config_ruta());")
s, r = llamar()
check(s == 503, "Sin credencial configurada: 503")
configurar(uid_admin)
s, r = llamar(token=None)
check(s == 401, "Sin token: 401")
s, r = llamar(token="0" * 64)
check(s == 401, "Token incorrecto: 401")
s, r = llamar()
check(s == 200 and r["version"] == 2 and r["publicacion_habilitada"] is False, "Token válido: 200 y publicación deshabilitada")
check("(API editorial)" in r["usuario"], "La identidad se marca como API editorial")
s, r = llamar("GET", "?recurso=solicitudes")
check(s == 200 and "contenidos" in r and not any("email" in json.dumps(x) for x in r["contenidos"]), "La API no expone solicitudes ni datos personales")

# ---------- Primera prueba: borrador desde el enlace de Monumentos ----------
slug = f"edificios-maestranza-san-bernardo-{SUF}"
nota = {
    "accion": "guardar", "tipo": "noticia", "slug": slug, "estado": "borrador",
    "titulo": f"Edificios de la Maestranza San Bernardo, Monumento Histórico {SUF}",
    "datos": {"fecha": "2026-11-24", "bajada": "Ficha del Consejo de Monumentos Nacionales sobre los edificios de la Maestranza de San Bernardo."},
    "cuerpo": "Los edificios de la Maestranza San Bernardo están protegidos como Monumento Histórico.\n\nFuente: https://www.monumentos.gob.cl/monumentos/monumentos-historicos/edificios-de-la-maestranza-san-bernardo",
    "imagen": {"base64": imagen_png_b64(), "nombre": "maestranza.png", "alt": "Edificios de la Maestranza San Bernardo"},
}
res = puente(ed, "01-maestranza.json", dict(nota))
check(res["ok"] and res["resultado"]["operacion"] == "creado" and res["resultado"]["estado"] == "borrador", "Puente: crea borrador de noticia")
cid = res["resultado"]["id"]
check(len(res["imagenes"]) == 1 and res["imagenes"][0]["miniatura"].endswith(".webp") or res["imagenes"][0]["miniatura"].endswith(".jpg"), "Puente: imagen base64 entra a la biblioteca con miniatura nativa")
img_id = res["imagenes"][0]["imagen_id"]
s, r = llamar("GET", f"?id={cid}")
check(s == 200 and r["contenido"]["imagen_id"] == img_id and r["contenido"]["url_publica"] is None, "Consulta por id: tiene la foto y no es pública")
hist = php(f"""$s=db()->prepare('SELECT autor FROM contenido_historial WHERE contenido_id=?'); $s->execute([{cid}]); echo implode('|',$s->fetchAll(PDO::FETCH_COLUMN));""")
check("(API editorial)" in hist, "Historial del contenido atribuido a «(API editorial)»")
medio_por = php(f"echo db()->query('SELECT subido_por FROM medios WHERE id={img_id}')->fetchColumn();")
check(medio_por == uid_admin, "La imagen queda asociada al usuario de la credencial")

# ---------- Duplicados ----------
res = puente(ed, "02-duplicado.json", dict(nota, imagen=None))
check(not res["ok"] and res["respuesta"]["http"] == 409 and res["respuesta"]["id"] == cid, "Mismo slug: 409 sin duplicar, informa el id existente")
dup = dict(nota, slug=slug + "-otro")
dup.pop("imagen")
s, r = llamar("POST", cuerpo=dup)
check(s == 409 and r["id"] == cid, "Mismo título con otro slug: 409 sin duplicar")

# ---------- Publicar sin permiso ----------
res = puente(ed, "03-publicar-sin-permiso.json", {"accion": "guardar", "editar": {"tipo": "noticia", "slug": slug}, "estado": "publicado"})
check(not res["ok"] and res["respuesta"]["http"] == 403, "Publicar con permiso deshabilitado: 403")

# ---------- Editar (parcial) ----------
res = puente(ed, "04-editar.json", {"accion": "guardar", "editar": {"tipo": "noticia", "slug": slug}, "datos": {"bajada": "Bajada corregida por la API."}})
check(res["ok"] and res["resultado"]["operacion"] == "editado", "Puente: edita por tipo+slug")
s, r = llamar("GET", f"?tipo=noticia&slug={slug}")
c = r["contenido"]
check(c["datos"]["bajada"] == "Bajada corregida por la API." and c["datos"]["fecha"] == "2026-11-24" and c["imagen_id"] == img_id and c["titulo"] == nota["titulo"], "Edición parcial conserva título, fecha e imagen")
s, r = llamar("POST", cuerpo={"accion": "guardar", "tipo": "noticia", "id": cid, "estado": "borrador", "actualizado": "2000-01-01 00:00:00", "titulo": "X x x", "datos": {}})
check(s == 409, "Editar con versión vieja: 409 (no pisa cambios hechos en el panel)")

# ---------- Publicar con permiso ----------
configurar(uid_admin, publicar=True)
res = puente(ed, "05-publicar.json", {"accion": "guardar", "id": cid, "estado": "publicado"})
check(res["ok"] and res["resultado"]["estado"] == "publicado" and res["resultado"]["url_publica"].endswith("/noticia/" + slug), "Publicar: queda publicado con URL pública")
datos_js = urllib.request.urlopen(BASE + "/api/datos.php").read().decode()
check(slug in datos_js, "Publicado aparece en los datos del sitio (api/datos.php)")

# ---------- Actividad externa, exposición y educación ----------
ev = {"accion": "guardar", "tipo": "evento", "slug": f"conversatorio-maestranza-{SUF}", "estado": "publicado", "titulo": f"Conversatorio la Maestranza {SUF}",
      "datos": {"tipo": "Conversatorio", "cat": "actividades", "dia": "2026-12-05", "hora": "19:00", "horaFin": "21:00", "lugar": "Plaza La Lata", "externa": True, "desc": "Encuentro ciudadano."},
      "cuerpo": "Actividad externa difundida por el centro."}
res = puente(ed, "06-evento.json", ev)
check(res["ok"] and res["resultado"]["estado"] == "publicado", "Crea y publica actividad externa")
check('"externa":true' in urllib.request.urlopen(BASE + "/api/datos.php").read().decode().replace(" ", ""), "La actividad externa llega al sitio marcada (no bloquea /agendar)")
s, r = llamar("POST", cuerpo={"accion": "guardar", "tipo": "evento", "slug": f"mala-{SUF}", "estado": "publicado", "titulo": "Mala hora", "datos": {"tipo": "X", "cat": "musica", "dia": "2026-12-06", "hora": "20:00", "horaFin": "19:00", "desc": "x"}})
check(s == 422 and any("término" in e for e in r["errores"]), "Valida igual que el panel (hora de término)")
expo = {"accion": "guardar", "tipo": "exposicion", "slug": f"expo-prueba-{SUF}", "estado": "borrador", "titulo": f"Exposición de prueba {SUF}",
        "datos": {"sub": "Sub", "sala": "Sala Andén", "horario": "10:00 a 19:00", "desde": "2026-12-01", "hasta": "2027-01-31", "entrada": "Liberada", "desc": "Muestra.", "destacada": False}}
check(puente(ed, "07-expo.json", expo)["ok"], "Crea exposición (borrador)")
edu = {"accion": "guardar", "tipo": "educacion", "slug": f"edu-prueba-{SUF}", "estado": "borrador", "titulo": f"Programa de prueba {SUF}",
       "datos": {"tipo": "Visitas mediadas", "desc": "Recorridos.", "ruta": "#/contacto"}}
check(puente(ed, "08-edu.json", edu)["ok"], "Crea contenido educativo (borrador)")
s, r = llamar("POST", cuerpo={"accion": "guardar", "tipo": "evento", "slug": f"campo-{SUF}", "titulo": "Campo raro", "datos": {"inventado": "x"}})
check(s == 422, "Rechaza campos que no existen en el gestor")

# ---------- Imagen suelta y galería desde archivo ----------
from PIL import Image
Image.new("RGB", (3000, 2000), (20, 20, 20)).save(ed / "imagenes" / "galeria-1.jpg", quality=95)
res = puente(ed, "09-medio.json", {"accion": "medio", "imagen": {"archivo": "galeria-1.jpg", "alt": "Registro"}})
check(res["ok"] and res["resultado"]["imagen_id"], "Sube imagen desde editorial/imagenes/ (reducida antes de enviar)")
res = puente(ed, "10-galeria.json", {"accion": "guardar", "id": cid, "galeria_imagenes": [{"base64": imagen_png_b64((10, 90, 30))}]})
check(res["ok"], "Agrega foto a la galería de un contenido existente")
s, r = llamar("GET", f"?id={cid}")
check(len(r["contenido"]["galeria"]) == 1 and r["contenido"]["estado"] == "publicado", "La galería se guardó y el estado publicado se mantuvo")

# ---------- Formatos editoriales en una operación ----------
res = puente(ed, "10-formatos-auto.json", {"accion": "guardar", "id": cid, "estado": "borrador",
    "imagen": {"base64": imagen_png_b64(), "alt": "Afiche completo"}, "auto_formatos": True})
check(res["ok"] and len(res["imagenes"]) == 4 and res["resultado"]["estado"] == "borrador",
      "Una sola imagen genera cuatro formatos y conserva borrador")
s, r = llamar("GET", f"?id={cid}")
c = r["contenido"]
ids = {x["formato"]: x["imagen_id"] for x in res["imagenes"]}
check(c["imagen_id"] == ids["interior"] and all(c["datos"][k + "_id"] == ids[k] for k in ("miniatura", "portada", "franja"))
      and c["url_publica"] is None, "Cada formato se asigna al campo correcto sin publicar")
for nombre, ancho, alto in [("miniatura", 800, 400), ("portada", 1600, 800), ("franja", 1600, 400)]:
    dim = php(f"echo db()->query('SELECT CONCAT(ancho,\":\",alto) FROM medios WHERE id={ids[nombre]}')->fetchColumn();")
    check(dim == f"{ancho}:{alto}", f"Dimensiones correctas de {nombre}")
res = puente(ed, "10-formatos-manual.json", {"accion": "guardar", "id": cid, "estado": "borrador",
    "imagenes_formatos": {"portada": {"base64": imagen_png_b64((20, 40, 80))}, "franja": None}})
check(res["ok"] and len(res["imagenes"]) == 1, "Permite sustituir una variante y quitar otra")
s, r = llamar("GET", f"?id={cid}")
c = r["contenido"]
check(c["imagen_id"] == ids["interior"] and c["datos"]["miniatura_id"] == ids["miniatura"]
      and c["datos"]["portada_id"] == res["imagenes"][0]["imagen_id"] and c["datos"]["franja_id"] is None,
      "Edición parcial de formatos conserva los no modificados")
res = puente(ed, "10-formatos-invalido.json", {"accion": "guardar", "id": cid,
    "imagenes_formatos": {"desconocido": {"base64": imagen_png_b64()}}})
check(not res["ok"], "Rechaza formatos desconocidos")
res = puente(ed, "10-formatos-sin-origen.json", {"accion": "guardar", "id": cid, "auto_formatos": True})
check(not res["ok"], "Rechaza formatos automáticos sin imagen de origen")
# Restablecer el estado original para las pruebas siguientes.
check(puente(ed, "10-formatos-restaurar.json", {"accion": "guardar", "id": cid, "estado": "publicado"})["ok"],
      "Restaura estado para pruebas posteriores")

# ---------- Consultas ----------
res = puente(ed, "11-consultar.json", {"accion": "consultar", "tipo": "noticia", "q": "Maestranza"})
check(res["ok"] and any(x["id"] == cid for x in res["resultado"]["contenidos"]), "Consulta de publicaciones existentes por texto")

# ---------- Resultado idempotente ----------
antes = (ed / "resultados" / "01-maestranza.json").read_text()
puente(ed, "01-maestranza.json", dict(nota))
check((ed / "resultados" / "01-maestranza.json").read_text() == antes, "Una solicitud ya procesada no se vuelve a ejecutar")

# ---------- Mover contenido sin duplicarlo ----------
s, r = llamar("GET", f"?id={cid}")
previo = r["contenido"]
res = puente(ed, "12-mover.json", {"accion":"mover", "id":cid, "nuevo_tipo":"educacion", "datos":{"tipo":"Patrimonio e historia"}})
check(res["ok"] and res["resultado"]["operacion"] == "movido" and res["resultado"]["id"] == cid, "Mover mantiene el mismo ID")
s, r = llamar("GET", f"?id={cid}")
movido = r["contenido"]
check(movido["tipo"] == "educacion" and movido["estado"] == "borrador" and movido["imagen_id"] == previo["imagen_id"] and movido["galeria"] == previo["galeria"] and movido["cuerpo"] == previo["cuerpo"] and movido["datos"]["desc"] == previo["datos"]["bajada"], "Mover conserva texto, imagen, galería y resumen; retira del sitio")
s, r = llamar("GET", f"?tipo=noticia&slug={slug}")
check(s == 404, "El registro no se duplica en Noticias")
s, r = llamar("POST", cuerpo={"accion":"eliminar","id":cid})
check(s == 422, "El token editorial no permite eliminación definitiva")

# ---------- Registro ----------
n = int(php("echo db()->query(\"SELECT COUNT(*) FROM editorial_registro WHERE origen IN ('pruebas','pruebas-puente')\")->fetchColumn();"))
check(n >= 15, f"Todas las operaciones quedan en el registro ({n})")
check(TOKEN not in php("echo json_encode(db()->query('SELECT * FROM editorial_registro')->fetchAll());"), "El registro nunca guarda el token")

# ---------- Cuenta sin rol editorial y revocación ----------
configurar(uid_socio)
s, r = llamar()
check(s == 403, f"Credencial asociada a un socio colaborador: 403 (obtenido {s} {r})")
configurar(uid_admin, revocado=True)
s, r = llamar()
check(s == 503, "Credencial revocada: 503")

# ---------- Compatibilidad: el panel sigue creando contenidos ----------
cj = http.cookiejar.CookieJar()
op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
html = op.open(BASE + "/socio/").read().decode()
csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', html).group(1)
op.open(BASE + "/socio/", urllib.parse.urlencode({"csrf": csrf, "email": f"admin-{SUF}@prueba.cl", "clave": "prueba12345"}).encode())
html = op.open(BASE + "/socio/editar.php?tipo=noticia").read().decode()
csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', html).group(1)
form = {"csrf": csrf, "id": "0", "tipo": "noticia", "titulo": f"Noticia manual {SUF}", "d[fecha]": "2026-11-24", "d[bajada]": "Hecha en el panel", "cuerpo": "", "accion": "borrador"}
token_nuevo = re.search(r'name="autoguardado_token" value="([^"]+)"', html).group(1)
nueva_copia = {"csrf":csrf,"id":0,"tipo":"noticia","token":token_nuevo,"campos":json.dumps({"titulo":f"Noticia manual {SUF}","cuerpo":"Sin guardar"})}
check(json.loads(op.open(BASE + "/socio/autoguardado.php", urllib.parse.urlencode(nueva_copia).encode()).read())["ok"], "Respalda una actividad nueva, incluso antes del primer guardado")
html_nuevo = op.open(BASE + f"/socio/editar.php?recuperar={token_nuevo}").read().decode()
check("Sin guardar" in html_nuevo, "Recupera una ficha nueva todavía sin ID")
form["autoguardado_token"] = token_nuevo
op.open(BASE + "/socio/editar.php", urllib.parse.urlencode(form).encode())
autor = php(f"""$s=db()->prepare("SELECT h.autor FROM contenidos c JOIN contenido_historial h ON h.contenido_id=c.id WHERE c.titulo=?"); $s->execute(['Noticia manual {SUF}']); echo $s->fetchColumn();""")
check(autor == "Admin Pruebas", "El formulario manual del panel sigue creando contenidos (autor sin «API»)")
# Recuperación real con sesión autorizada: respaldo privado, versiones y papelera.
manual_id = int(php(f"""$s=db()->prepare("SELECT id FROM contenidos WHERE titulo=?"); $s->execute(['Noticia manual {SUF}']); echo $s->fetchColumn();"""))
html = op.open(BASE + f"/socio/editar.php?id={manual_id}").read().decode()
check('value="eliminar"' in html and 'value="mover"' in html, "Botones Papelera y Mover en el panel")
csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', html).group(1)
version = re.search(r'name="version_guardada" value="([^"]+)"', html).group(1)
huella = re.search(r'name="version_edicion" value="([^"]+)"', html).group(1)
token_copia = re.search(r'name="autoguardado_token" value="([^"]+)"', html).group(1)
campos_copia = {"titulo": f"Noticia recuperable {SUF}", "cuerpo": "Texto pendiente de guardar", "d[bajada]": "Resumen", "d[fecha]": "2026-11-24", "responsable_email": "privado@example.invalid"}
post_copia = {"csrf": csrf, "token": token_copia, "tipo": "noticia", "id": manual_id, "campos": json.dumps(campos_copia)}
backup = json.loads(op.open(BASE + "/socio/autoguardado.php", urllib.parse.urlencode(post_copia).encode()).read())
check(backup["ok"], "Autoguardado autorizado en el servidor")
check(php(f"echo db()->query('SELECT titulo FROM contenidos WHERE id={manual_id}')->fetchColumn();") == f"Noticia manual {SUF}", "Autoguardado no modifica publicación")
check("privado@example.invalid" not in php(f"""echo db()->query("SELECT campos FROM contenido_autoguardados WHERE token='{token_copia}'")->fetchColumn();"""), "No respalda datos privados del responsable")
html_copia = op.open(BASE + f"/socio/editar.php?recuperar={token_copia}").read().decode()
check(f"Noticia recuperable {SUF}" in html_copia and "Texto pendiente de guardar" in html_copia, "Recupera los campos en el editor sin guardarlos")
edicion = dict(form, id=manual_id, titulo=f"Noticia editada {SUF}", cuerpo="Segunda versión", version_edicion=huella, autoguardado_token=token_copia)
op.open(BASE + "/socio/editar.php", urllib.parse.urlencode(edicion).encode())
check(php(f"echo db()->query('SELECT titulo FROM contenidos WHERE id={manual_id}')->fetchColumn();") == f"Noticia editada {SUF}", "Guarda la edición recuperable")
check(php(f"""echo db()->query("SELECT consumido FROM contenido_autoguardados WHERE token='{token_copia}'")->fetchColumn();""") == "1", "Elimina los datos de la copia guardada")
op.open(BASE + "/socio/editar.php", urllib.parse.urlencode(dict(edicion,titulo="Edición obsoleta")).encode())
check(php(f"echo db()->query('SELECT titulo FROM contenidos WHERE id={manual_id}')->fetchColumn();") == f"Noticia editada {SUF}", "No permite sobrescribir una versión más reciente")
html = op.open(BASE + f"/socio/editar.php?id={manual_id}").read().decode()
huella = re.search(r'name="version_edicion" value="([^"]+)"', html).group(1)
primera = php(f"echo db()->query('SELECT MIN(id) FROM contenido_versiones WHERE contenido_id={manual_id}')->fetchColumn();")
op.open(BASE + "/socio/editar.php", urllib.parse.urlencode({"csrf":csrf,"id":manual_id,"version_edicion":huella,"version_restaurar":primera}).encode())
check(php(f"echo db()->query('SELECT titulo FROM contenidos WHERE id={manual_id}')->fetchColumn();") == f"Noticia manual {SUF}", "Restauración de versión anterior desde el panel")
html = op.open(BASE + f"/socio/editar.php?id={manual_id}").read().decode()
version = re.search(r'name="version_guardada" value="([^"]+)"', html).group(1)
huella = re.search(r'name="version_edicion" value="([^"]+)"', html).group(1)
op.open(BASE + "/socio/editar.php", urllib.parse.urlencode({"csrf":csrf,"id":manual_id,"version_guardada":version,"version_edicion":huella,"accion":"eliminar"}).encode())
check(php(f"echo db()->query('SELECT COUNT(*) FROM contenidos WHERE id={manual_id} AND eliminado_en IS NOT NULL')->fetchColumn();") == "1", "Envía a papelera sin borrar el registro")
check(php(f"echo db()->query(\"SELECT COUNT(*) FROM contenido_historial WHERE contenido_id={manual_id} AND accion='enviado a papelera'\")->fetchColumn();") == "1", "Conserva registro de papelera")
papelera = op.open(BASE + "/socio/contenidos.php?tipo=noticia&estado=papelera").read().decode()
check(f"Noticia manual {SUF}" in papelera, "La publicación aparece en papelera")
op.open(BASE + "/socio/editar.php", urllib.parse.urlencode({"csrf":csrf,"id":manual_id,"accion":"recuperar_papelera"}).encode())
check(php(f"echo db()->query(\"SELECT COUNT(*) FROM contenidos WHERE id={manual_id} AND eliminado_en IS NULL AND estado='borrador'\")->fetchColumn();") == "1", "Recupera como borrador sin publicar")
configurar(uid_admin)
html = op.open(BASE + "/socio/editorial.php").read().decode()
check("Integración editorial" in html and "Registro de operaciones" in html, "La página de la integración carga para su dueño")
php(f"""db()->prepare("INSERT INTO socio_usuarios (nombre,email,pass_hash,rol,activo,activada,creado) VALUES ('Otro Admin','otro-{SUF}@prueba.cl',?, 'admin',1,1,NOW())")->execute([password_hash('prueba12345', PASSWORD_DEFAULT)]);""")
cj2 = http.cookiejar.CookieJar()
op2 = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj2))
csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', op2.open(BASE + "/socio/").read().decode()).group(1)
op2.open(BASE + "/socio/", urllib.parse.urlencode({"csrf": csrf, "email": f"otro-{SUF}@prueba.cl", "clave": "prueba12345"}).encode())
html = op2.open(BASE + "/socio/editorial.php").read().decode()
check("Registro de operaciones" not in html and "editorial.php" not in html, "Otro administrador no ve ni abre la integración")

shutil.rmtree(tmp)
print(f"\nTodas las pruebas OK ({ok_total}).")
