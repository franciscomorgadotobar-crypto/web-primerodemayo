"""Test a throwaway CC1M server and DB. Never point this at production."""
import http.cookiejar
import json
import re
import sys
import quopri
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid
from datetime import date, timedelta

BASE = "http://127.0.0.1:8837"
PASSWORD = "Fixture-CC1M2027"
CSRF = r'name="csrf" value="([^"]+)"'


def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def request(c, path, *, form=None, payload=None):
    data = None
    headers = {}
    if form is not None:
        data = urllib.parse.urlencode(form).encode()
    elif payload is not None:
        data = json.dumps(payload).encode()
        headers["Content-Type"] = "application/json"
    try:
        with c.open(urllib.request.Request(BASE + path, data=data, headers=headers), timeout=15) as r:
            return r.status, r.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode()


def text(c, path, **kwargs):
    status, body = request(c, path, **kwargs)
    assert status == 200, (status, body[:1000])
    return body


def csrf(body):
    return re.search(CSRF, body)[1]


def staff(role):
    c = client()
    # The signed-out read records the desired safe return page.
    text(c, "/socio/solicitudes.php")
    body = text(c, "/socio/", form={"email": role + "-fixture@example.invalid", "clave": PASSWORD, "csrf": csrf(text(c, "/socio/"))})
    assert "Solicitudes de espacios" in body
    return c


def fixture(day, inicio, fin):
    return {"fecha": day.isoformat(), "inicio": inicio, "fin": fin}


today = date.today() + timedelta(days=9)
while today.weekday() != 0:
    today += timedelta(days=1)
closed = {"01-01", "09-18", "09-19", "12-25"}
while any((today + timedelta(days=i)).isoformat()[5:] in closed for i in [*range(5), *(7 * j for j in range(8))]):
    today += timedelta(days=7)
five = [fixture(today + timedelta(days=i), "10:00", "13:00") for i in range(5)]
eight = [fixture(today + timedelta(days=7 * i), "19:00", "21:00") for i in range(8)]
public = client()
page = text(public, "/agendar/")
assert "Varias jornadas" in page and 'id="agCal"' in page
token = json.loads(text(public, "/agendar/api/verificacion.php"))["token"]
time.sleep(2.1)


def payload(token, **kwargs):
    return dict(nombre="Persona de Prueba", email="taller-fixture@example.invalid", telefono="+56 9 0000 0000",
                tipo="Taller o clase", motivo="Una actividad ficticia sin enviar correos reales.",
                acepto=True, humano=True, verificacion=token, **kwargs)


def post(p):
    status, body = request(public, "/agendar/api/solicitar.php", payload=p)
    return status, json.loads(body)


p = payload(token, jornadas=five, envio=str(uuid.uuid4()))
status, a = post(p)
assert status == 200 and a["ok"], (status, a)
aid = a["id"]
assert post(p) == (200, a), "Retry must return the same ID despite the used verification token"
assert post(dict(p, jornadas=[five[0], five[0]]))[0] == 422
assert post(dict(p, jornadas=[five[0], dict(five[1], inicio="08:00")]))[0] == 422
# Get two one-use verification tokens before sleeping; never use the live site.
v1 = json.loads(text(public, "/agendar/api/verificacion.php"))["token"]
v2 = json.loads(text(public, "/agendar/api/verificacion.php"))["token"]
time.sleep(2.1)
status, b = post(payload(v1, jornadas=eight, envio=str(uuid.uuid4())))
assert status == 200 and b["ok"], (status, b)
bid = b["id"]
# Competing legacy single-day request overlaps the last morning of the grouped workshop.
status, c = post(payload(v2, fecha=five[-1]["fecha"], bloques=["manana"]))
assert status == 200 and c["ok"], (status, c)
cid = c["id"]


def occupied():
    return {(x["fecha"], x["bloque"]) for x in json.loads(text(public, f"/agendar/api/disponibilidad.php?desde={five[0]['fecha']}&hasta={eight[-1]['fecha']}"))["ocupados"]}


assert occupied() == set(), "Pending requests do not reserve time"
editor = staff("editor")
socio = staff("socio")
listing = text(editor, "/socio/solicitudes.php")
assert "5 jornadas" in listing and "8 jornadas" in listing, listing[:1000]
assert listing.count(f'solicitud.php?id={aid}"') == 3, "Expect one desktop row and one mobile card"
detail = lambda ident: f"/socio/solicitud.php?id={ident}"
page = text(editor, detail(aid))
assert "Aprobar las 5 jornadas" in page and "10:00 a 13:00 h" in page
assert "Aprobar las 5 jornadas" not in text(socio, detail(aid))


def action(client, ident, action, **fields):
    url = detail(ident)
    return text(client, url, form={"csrf": csrf(text(client, url)), "id": ident, "accion": action, **fields})


assert "no permite gestionar" in action(socio, aid, "aprobar")
assert "Solicitud aprobada" in action(editor, cid, "aprobar")
assert "No se reservó ninguna jornada" in action(editor, aid, "aprobar")
assert occupied() == {(five[-1]["fecha"], "manana")}
assert "Solicitud aprobada" in action(editor, bid, "aprobar")
assert len(occupied()) == 9
assert "Reserva cancelada" in action(editor, bid, "cancelar")
assert occupied() == {(five[-1]["fecha"], "manana")}
# Edit only the conflicting last session, keep the rest unchanged.
proposal = five[:-1] + [dict(five[-1], inicio="14:00", fin="16:30")]
fields = {f"jornadas[{i}][{k}]": v for i, j in enumerate(proposal) for k, v in j.items()}
assert "Propuesta enviada" in action(editor, aid, "proponer_jornadas", **fields)
sink = quopri.decodestring(open(sys.argv[1], "rb").read()).decode()
tokens = re.findall(fr"respuesta\.php\?id={aid}(?:&amp;|&)(?:t=)([a-f0-9]{{64}})", sink)
assert tokens, "One participant email with link was expected"
link = f"/agendar/respuesta.php?id={aid}&t={tokens[-1]}"
answer = text(public, link)
assert "Acepto todas las jornadas" in answer
rev = re.search(r'name="revision_serie" value="([^"]+)"', answer)[1]
assert "La propuesta cambió" in text(public, link, form={"accion": "aceptar", "revision_serie": "incorrecta"})
assert "Quedaron confirmadas todas las jornadas" in text(public, link, form={"accion": "aceptar", "revision_serie": rev})
assert occupied() == {*((j["fecha"], "manana") for j in five), (five[-1]["fecha"], "tarde")}
assert "Reserva cancelada" in action(editor, aid, "cancelar")
assert occupied() == {(five[-1]["fecha"], "manana")}
assert "Enlace no válido" in text(public, f"/agendar/respuesta.php?id={aid}&t={'0'*64}")
print("OK: cinco mañanas, ocho noches, idempotencia, permisos, cruce, propuesta alternativa, confirmación y cancelación")
