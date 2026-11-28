"""Genera la vista exclusiva de Instagram desde el formulario principal."""
from pathlib import Path
import json
import re

root = Path(__file__).resolve().parents[1]
origen = (root / "agendar/index.html").read_text(encoding="utf-8")
pagina = origen
pares = json.loads("[[\"<meta charset=\\\"utf-8\\\">\",\"<meta charset=\\\"utf-8\\\">\\n<base href=\\\"/agendar/\\\">\\n<meta name=\\\"robots\\\" content=\\\"noindex, follow\\\">\"],[\"https://culturasanbernardo.cl/agendar/\",\"https://culturasanbernardo.cl/agendar/instagram/\"],[\"<body>\",\"<body class=\\\"ag-instagram\\\">\"],[\"<div class=\\\"barra-util\\\"><div class=\\\"contenedor\\\"><div class=\\\"util-acciones\\\"><a href=\\\"../#/\\\">Volver al sitio</a></div></div></div>\\n\\n\",\"\"],[\"<a href=\\\"../#/\\\" class=\\\"marca\\\" aria-label=\\\"Inicio Centro Cultural Primero de Mayo\\\">\",\"<div class=\\\"marca\\\">\"],[\"    </a>\\n  </div>\\n</header>\",\"    </div>\\n  </div>\\n</header>\"],[\"  <section class=\\\"banner\\\"><div class=\\\"fondo f-via f-sombra\\\"></div><div class=\\\"contenedor\\\">\\n    <p class=\\\"migas\\\"><a href=\\\"../#/\\\">Inicio</a> / Solicitar un espacio</p>\\n    <h1>Solicitar un espacio</h1>\\n    <p>Elige fecha y horario, cuéntanos tu actividad y el equipo del centro te responderá por correo. La solicitud no queda confirmada hasta que el centro la apruebe.</p>\\n  </div></section>\",\"  <section class=\\\"ag-ig-intro\\\"><div class=\\\"contenedor\\\">\\n    <h1>Solicita un espacio</h1>\\n    <p>Elige una fecha y uno o más horarios. Cuéntanos qué actividad quieres realizar y te responderemos por correo.</p>\\n    <p class=\\\"ag-ig-nota\\\">Tu reserva se confirma únicamente cuando el Centro Cultural aprueba la solicitud.</p>\\n  </div></section>\"],[\"<a class=\\\"btn btn-negro\\\" href=\\\"../#/\\\">Volver al sitio</a>\",\"<button type=\\\"button\\\" class=\\\"btn btn-negro\\\" data-ag-cerrar>Consultar otra fecha</button>\"],[\"Cierra este mensaje con × para consultar otra fecha o realizar una nueva solicitud.\",\"También puedes cerrar este mensaje con × para continuar.\"]]")
for antes, despues in pares:
    if antes not in pagina:
        raise SystemExit("Cambió el formulario principal: revisar transformación de Instagram: " + antes[:100])
    pagina = pagina.replace(antes, despues)
assert sorted(re.findall(r'\bid="([^"]+)"', origen)) == sorted(re.findall(r'\bid="([^"]+)"', pagina))
assert not re.search(r'<a\s', pagina, re.I)
assert '<base href="/agendar/">' in pagina
destino = root / "agendar/instagram/index.html"
destino.parent.mkdir(parents=True, exist_ok=True)
destino.write_text(pagina, encoding="utf-8")
