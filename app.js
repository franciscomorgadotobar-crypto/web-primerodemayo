/* Centro Cultural Primero de Mayo — lógica del sitio
   Contenido de ejemplo: reemplazar textos, fechas e imágenes por los reales. */
(function () {
  "use strict";

  // ---------- Utilidades ----------
  const $ = (s, c = document) => c.querySelector(s);
  const $$ = (s, c = document) => Array.from(c.querySelectorAll(s));
  const esc = (t) => String(t).replace(/[&<>"']/g, (m) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[m]));
  const MESES = ["enero","febrero","marzo","abril","mayo","junio","julio","agosto","septiembre","octubre","noviembre","diciembre"];
  const DIAS = ["domingo","lunes","martes","miércoles","jueves","viernes","sábado"];
  const d = (s) => { const [y, m, dd] = s.split("-").map(Number); return new Date(y, m - 1, dd); };
  const iso = (f) => `${f.getFullYear()}-${String(f.getMonth() + 1).padStart(2, "0")}-${String(f.getDate()).padStart(2, "0")}`;
  const fmt = (f) => `${f.getDate()} de ${MESES[f.getMonth()]}, ${f.getFullYear()}`;
  const fmtCorto = (f) => `${String(f.getDate()).padStart(2, "0")} ${MESES[f.getMonth()].slice(0, 3)} ${f.getFullYear()}`;
  const HOY = new Date(); HOY.setHours(0, 0, 0, 0);
  // Reactivar en el futuro sin eliminar la funcionalidad de reservas y tickets.
  const TICKETS_HABILITADOS = false;
  // Tienda oculta del sitio público; cambiar a true para volver a mostrarla.
  const TIENDA_HABILITADA = false;
  const store = {
    get(k, def) { try { const v = localStorage.getItem(k); return v ? JSON.parse(v) : def; } catch (e) { return def; } },
    set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  };

  const ICO = {
    reloj: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    lugar: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 22s7-7 7-12a7 7 0 0 0-14 0c0 5 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/></svg>',
    cal: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>',
    entrada: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/></svg>'
  };
  const FONDOS = ["f-via", "f-rojo", "f-estrella", "f-gris"];

  // ---------- Contenido ----------
  // El contenido publicado desde el panel «Soy socio» llega en window.CCPM_DATOS (api/datos.php).
  // Los arreglos escritos aquí son solo un RESPALDO por si la base de datos no responde.
  const DIN = window.CCPM_DATOS || null;
  const mostrarHome = clave => !DIN || !DIN.secciones_home || DIN.secciones_home[clave] !== false;
  const EXPOS_RESPALDO = [
    { id: "rieles-memoria", titulo: "Rieles de la memoria", sub: "Historia ferroviaria y movimiento obrero", desc: "Fotografías, herramientas y testimonios de las y los trabajadores que levantaron la vía férrea y sus comunidades.", sala: "Sala Andén", horario: "10:00 a 19:00", desde: "2026-11-05", hasta: "2027-03-07", entrada: "Entrada liberada", reserva: true, destacada: true },
    { id: "estacion-oficios", titulo: "Estación de oficios", sub: "Manos que construyen", desc: "Una muestra sobre los oficios tradicionales: herrería, carpintería, tejido y tipografía, con demostraciones en vivo los fines de semana.", sala: "Galería Maestranza", horario: "10:00 a 19:00", desde: "2026-10-15", hasta: "2027-01-10", entrada: "Entrada liberada", reserva: false },
    { id: "jugar-en-el-anden", titulo: "Jugar en el andén", sub: "Un espacio de arte para jugar e imaginar", desc: "Instalación interactiva para infancias: trenes de cartón, mapas gigantes y sonidos del viaje.", sala: "Galería Vagón Infantil", horario: "Martes a domingo", desde: "2026-06-11", hasta: "2027-05-30", entrada: "Entrada gratuita", reserva: true },
    { id: "afiches-de-lucha", titulo: "Afiches de lucha", sub: "Gráfica social chilena 1960–2020", desc: "Serigrafías, carteles y panfletos que acompañaron organizaciones sindicales, vecinales y estudiantiles.", sala: "Sala Estrella Roja", horario: "10:00 a 19:00", desde: "2026-08-20", hasta: "2026-12-06", entrada: "Entrada liberada", reserva: false },
    { id: "voces-del-barrio", titulo: "Voces del barrio", sub: "Archivo oral comunitario", desc: "Instalación sonora con relatos de vecinas y vecinos sobre la vida del barrio y su estación.", sala: "Sala Andén", horario: "10:00 a 19:00", desde: "2027-01-15", hasta: "2027-04-30", entrada: "Próximamente", reserva: false, futura: true },
    { id: "durmientes", titulo: "Durmientes", sub: "Escultura en madera recuperada", desc: "Obras creadas con durmientes de ferrocarril en desuso, por artistas de la región.", sala: "Patio de Maniobras", horario: "10:00 a 19:00", desde: "2026-03-01", hasta: "2026-07-31", entrada: "Finalizada", reserva: false, anterior: true }
  ];

  const EXPOS = (DIN ? DIN.exposiciones : EXPOS_RESPALDO).map((e) => Object.assign({}, e, { futura: d(e.desde) > HOY, anterior: d(e.hasta) < HOY }));

  // Eventos y días cerrados: api/datos.php o, de respaldo, datos-agenda.js (compartido con /agendar)
  const ACTIVIDADES = window.CCPM_AGENDA.actividades;
  const horaTxt = (a) => (a.hora ? `${a.hora}${a.horaFin ? "–" + a.horaFin : ""} h` : "");
  const fechaHoraTxt = (a) => [textoFecha(a), horaTxt(a)].filter(Boolean).join(" · ");

  const EDUCACION_RESPALDO = [
    { titulo: "Recorridos para comunidades", desc: "Visitas mediadas para colegios, juntas de vecinos, sindicatos y organizaciones sociales.", tipo: "Visitas mediadas", ruta: "#/contacto" },
    { titulo: "Material para leer y experimentar", desc: "Guías narradas y fichas descargables que profundizan los contenidos de cada exposición.", tipo: "Material educativo", ruta: "#/educacion" },
    { titulo: "Espacio Lector", desc: "Biblioteca abierta con libros, revistas y archivos sobre trabajo, arte y territorio.", tipo: "Espacio", ruta: "#/educacion" },
    { titulo: "Mochila de viaje", desc: "Material digital autónomo para recorrer las muestras en familia o con tu curso.", tipo: "Material educativo", ruta: "#/educacion" },
    { titulo: "Comunidades", desc: "Un espacio de acogida y trabajo conjunto con organizaciones del territorio.", tipo: "Programa", ruta: "#/centro" }
  ];

  const NOTICIAS_RESPALDO = [
    { id: "n1", titulo: "Abre «Rieles de la memoria», nuestra gran muestra de verano", bajada: "Más de 200 piezas del archivo ferroviario se exhiben por primera vez.", fecha: "2026-11-05" },
    { id: "n2", titulo: "Convocatoria abierta para talleristas 2027", bajada: "Buscamos propuestas de talleres en oficios, artes y memoria comunitaria.", fecha: "2026-11-01" },
    { id: "n3", titulo: "El Centro recibe a 3.000 estudiantes en su programa escolar", bajada: "Los recorridos mediados se consolidan como el corazón del área educativa.", fecha: "2026-10-20" }
  ];

  const EDUCACION = DIN ? DIN.educacion : EDUCACION_RESPALDO;
  const rutaEducacion = (e) => e.id && (e.cuerpo || !e.ruta || e.ruta === "#/educacion") ? "/educacion/" + encodeURIComponent(e.id) : (e.ruta || "#/educacion");
  const NOTICIAS = DIN ? DIN.noticias : NOTICIAS_RESPALDO;

  const TIENDAS = [
    { titulo: "La Tienda", desc: "Una selección de diseño, libros, gráfica y objetos del centro.", horario: "Lunes a domingo: 10:00 a 19:00 horas." },
    { titulo: "Artesanías del territorio", desc: "Piezas hechas a mano por artesanas y artesanos de la región.", horario: "Martes a domingo: 10:00 a 18:30 horas." }
  ];

  const CERRADOS = window.CCPM_AGENDA.cerrados;

  // ---------- Lógica de agenda ----------
  const estaCerrado = (f) => CERRADOS.includes(`${String(f.getMonth() + 1).padStart(2, "0")}-${String(f.getDate()).padStart(2, "0")}`);
  function actividadesDel(f) {
    if (estaCerrado(f)) return [];
    const k = iso(f);
    return ACTIVIDADES.filter((a) => (a.dia ? a.dia === k : a.semanal === f.getDay()) && !(f.getDay() === 1 && !a.dia))
      .sort((a, b) => a.hora.localeCompare(b.hora));
  }
  function exposDel(f) {
    if (estaCerrado(f) || f.getDay() === 1) return [];
    return EXPOS.filter((e) => d(e.desde) <= f && f <= d(e.hasta));
  }
  function proximaFecha(a) {
    if (a.dia) return d(a.dia);
    const f = new Date(HOY);
    while (f.getDay() !== a.semanal || estaCerrado(f)) f.setDate(f.getDate() + 1);
    return f;
  }
  const textoFecha = (a) => (a.dia ? fmt(d(a.dia)) : `Todos los ${DIAS[a.semanal]}`);

  // ---------- Plantillas ----------
  const meta = (items) => `<ul class="meta">${items.filter((x) => x && x[1]).map(([i, t]) => `<li>${ICO[i]}<span>${esc(t)}</span></li>`).join("")}</ul>`;
  const imagenTarjeta = (o) => o.imgMiniatura ? {...o.imgMiniatura, encuadrePropio:true} : o.img;
  const imagen = (texto, i, estado, verde, foto) =>
    `<div class="imagen${foto && foto.encuadrePropio ? " imagen-personalizada" : ""}">${foto ? `<img class="foto" src="${esc(foto.mini || foto.url)}" alt="${esc(foto.alt || "")}" loading="lazy">` : `<div class="fondo ${FONDOS[i % FONDOS.length]}"></div>`}${estado ? `<span class="estado${verde ? " verde" : ""}">${esc(estado)}</span>` : ""}<span class="marca-agua" aria-hidden="true">${esc(texto)}</span></div>`;
  // Texto largo escrito en el panel: párrafos separados por línea en blanco.
  const parrafos = (t) => window.CCPMFormato ? window.CCPMFormato.render(t) : String(t || "").trim().split(/\n\s*\n/).filter(Boolean).map((p) => `<p>${esc(p).replace(/\n/g, "<br>")}</p>`).join("");
  const galeriaHtml = (g, o) => (g && g.length ? `<div class="galeria-pub" data-galeria-pub data-galeria-titulo="${esc(o.titulo)}">${g.filter((f) => f && f.url).map((f) => `<a href="${esc(f.url)}" data-foto-pub aria-label="Ampliar foto: ${esc(f.alt || o.titulo)}"><img src="${esc(f.mini || f.url)}" alt="${esc(f.alt || o.titulo)}" loading="lazy"></a>`).join("")}</div>` : "");
  const fotoDetalle = (o) => (o.img ? `<img class="foto-detalle" src="${esc(o.img.url)}" alt="${esc(o.img.alt || o.titulo)}">` : "");

  function tarjetaExpo(e, i) {
    const vigente = !e.futura && !e.anterior;
    return `<article class="tarjeta">
      ${imagen(e.titulo.split(" ")[0], i, e.futura ? "Próximamente" : e.anterior ? "Finalizada" : e.entrada, vigente, imagenTarjeta(e))}
      <div class="cuerpo">
        <span class="tipo">Exposición</span>
        <h3>${esc(e.titulo)}</h3>
        <p class="sub">${esc(e.sub)}</p>
        ${meta([["reloj", e.horario], ["lugar", e.sala], ["cal", `${fmtCorto(d(e.desde))} — ${fmtCorto(d(e.hasta))}`]])}
        <div class="acciones">
          <a class="btn btn-borde" href="/exposicion/${e.id}">Ver más</a>
          ${TICKETS_HABILITADOS && e.reserva ? `<button class="btn btn-rojo" data-reservar="expo:${e.id}">Reserva</button>` : ""}
        </div>
      </div></article>`;
  }
  function tarjetaAct(a, i) {
    return `<article class="tarjeta">
      ${imagen(a.tipo, i + 1, a.inscripcion ? "Inscripciones abiertas" : "", true, imagenTarjeta(a))}
      <div class="cuerpo">
        <span class="tipo">${esc(a.tipo)}</span>
        <h3>${esc(a.titulo)}</h3>
        ${meta([["cal", textoFecha(a)], ["reloj", horaTxt(a)], ["lugar", a.lugar]])}
        <div class="acciones">
          <a class="btn btn-borde" href="/actividad/${a.id}">Ver más</a>
          ${TICKETS_HABILITADOS && a.inscripcion ? `<button class="btn btn-rojo" data-reservar="act:${a.id}">Inscripciones</button>` : ""}
        </div>
      </div></article>`;
  }
  function tarjetaSimple(o, i, tipo, ruta, extra) {
    return `<article class="tarjeta">
      ${imagen(o.titulo.split(" ")[0], i + 2, extra || "", true, imagenTarjeta(o))}
      <div class="cuerpo">
        <span class="tipo">${esc(tipo || o.tipo || "")}</span>
        <h3>${esc(o.titulo)}</h3>
        <p>${esc(o.desc || o.bajada || "")}</p>
        ${o.horario ? meta([["reloj", o.horario]]) : ""}
        ${o.fecha ? meta([["cal", fmt(d(o.fecha))]]) : ""}
        <div class="acciones"><a class="btn btn-borde" href="${ruta || o.ruta || "#/"}">Ver más</a></div>
      </div></article>`;
  }
  const seccion = (titulo, contenido, opts = {}) =>
    `<section class="seccion ${opts.clase || ""}"><div class="contenedor">
      <div class="seccion-cab"><h2 class="titulo">${esc(titulo)}</h2><div class="seccion-acciones">${opts.carrusel ? `<div class="carrusel-controles" aria-label="Navegación de ${esc(titulo)}"><button type="button" class="carrusel-flecha" data-carrusel-dir="-1" aria-label="Anterior en ${esc(titulo)}" disabled>‹</button><button type="button" class="carrusel-flecha" data-carrusel-dir="1" aria-label="Siguiente en ${esc(titulo)}">›</button></div>` : ""}${opts.link ? `<a class="ver-todo" href="${opts.link}">${opts.linkTxt || "Ver todos"}</a>` : ""}</div></div>
      ${contenido}</div></section>`;
  const carruselHome = (tarjetas, nombre, columnas, id = "") =>
    `<div class="carrusel-home" data-carrusel data-columnas="${columnas}"${id ? ' id="' + esc(id) + '"' : ""} role="region" aria-label="${esc(nombre)}" tabindex="0">${tarjetas.join("") || '<p class="vacio">No hay publicaciones en esta sección.</p>'}</div>`;
  const banner = (titulo, texto, fondo = "f-via", migas = "") =>
    `<section class="banner"><div class="fondo ${fondo} f-sombra"></div><div class="contenedor">
      <p class="migas"><a href="#/">Inicio</a> / ${migas || esc(titulo)}</p>
      <h1>${esc(titulo)}</h1>${texto ? `<p>${esc(texto)}</p>` : ""}</div></section>`;

  // Cabecera de detalle: ruta breve, título, subtítulo editorial y fecha independientes.
  const bannerPublicacion = (titulo, subtitulo, fondo, migas, fecha = "") =>
    `<section class="banner banner-publicacion"><div class="fondo ${fondo} f-sombra"></div><div class="contenedor">
      <p class="migas"><a href="#/">Inicio</a> / ${migas}</p>
      <h1>${esc(titulo)}</h1>${subtitulo ? `<p class="subtitulo-publicacion">${esc(subtitulo)}</p>` : ""}
      ${fecha ? `<p class="fecha-publicacion">${esc(fecha)}</p>` : ""}</div></section>`;
  const mesAnio = (f) => `${MESES[f.getMonth()].charAt(0).toUpperCase() + MESES[f.getMonth()].slice(1)} de ${f.getFullYear()}`;

  // ---------- Páginas ----------
  const vigentes = () => EXPOS.filter((e) => !e.futura && !e.anterior);
  const pasadas = () => ACTIVIDADES.filter((a) => a.dia && d(a.dia) < HOY).sort((a, b) => d(b.dia) - d(a.dia));
  function fotosPublicas() {
    const vistas = new Set(), out = [];
    const agregar = (o, cat, ruta, fecha) => [o.img].concat(o.galeria || []).forEach((f) => {
      if (!f || !f.url || vistas.has(f.url)) return;
      vistas.add(f.url);
      out.push({ url: f.url, mini: f.mini || f.url, alt: f.alt || "", titulo: o.titulo, cat, ruta, fecha: fecha || "" });
    });
    ACTIVIDADES.filter((a) => a.id).forEach((a) => agregar(a, "actividad", `/actividad/${a.id}`, a.dia));
    EXPOS.forEach((e) => agregar(e, "exposicion", `/exposicion/${e.id}`, e.desde));
    NOTICIAS.forEach((n) => agregar(n, "noticia", `/noticia/${n.id}`, n.fecha));
    return out.sort((a, b) => (b.fecha || "").localeCompare(a.fecha || ""));
  }
  const VIA_LOCO = `<span class="rota-via" aria-hidden="true"><span class="loco"><span class="vagon vagon-1"><svg viewBox="0 0 24 12" aria-hidden="true"><rect x="1" y="1" width="22" height="7" rx="1"/><rect x="0" y="8" width="24" height="1.2"/><circle cx="5" cy="10" r="1.7"/><circle cx="19" cy="10" r="1.7"/><path d="M5 3h4v3H5zm6 0h4v3h-4zm6 0h3v3h-3z" class="ventanas"/></svg></span><span class="vagon vagon-2"><svg viewBox="0 0 24 12" aria-hidden="true"><rect x="1" y="1" width="22" height="7" rx="1"/><rect x="0" y="8" width="24" height="1.2"/><circle cx="5" cy="10" r="1.7"/><circle cx="19" cy="10" r="1.7"/><path d="M6 2.5v4m6-4v4m6-4v4" class="divisiones"/></svg></span><span class="vagon vagon-3"><svg viewBox="0 0 24 12" aria-hidden="true"><rect x="1" y="1" width="22" height="7" rx="1"/><rect x="0" y="8" width="24" height="1.2"/><circle cx="5" cy="10" r="1.7"/><circle cx="19" cy="10" r="1.7"/><path d="M5 3h4v3H5zm6 0h4v3h-4zm6 0h3v3h-3z" class="ventanas"/></svg></span><span class="vagon vagon-4"><svg viewBox="0 0 24 12" aria-hidden="true"><rect x="1" y="1" width="22" height="7" rx="1"/><rect x="0" y="8" width="24" height="1.2"/><circle cx="5" cy="10" r="1.7"/><circle cx="19" cy="10" r="1.7"/><path d="M6 2.5v4m6-4v4m6-4v4" class="divisiones"/></svg></span><span class="vagon vagon-5"><svg viewBox="0 0 24 12" aria-hidden="true"><rect x="1" y="1" width="22" height="7" rx="1"/><rect x="0" y="8" width="24" height="1.2"/><circle cx="5" cy="10" r="1.7"/><circle cx="19" cy="10" r="1.7"/><path d="M5 3h4v3H5zm6 0h4v3h-4zm6 0h3v3h-3z" class="ventanas"/></svg></span><span class="vagon vagon-6"><svg viewBox="0 0 24 12" aria-hidden="true"><rect x="1" y="1" width="22" height="7" rx="1"/><rect x="0" y="8" width="24" height="1.2"/><circle cx="5" cy="10" r="1.7"/><circle cx="19" cy="10" r="1.7"/><path d="M6 2.5v4m6-4v4m6-4v4" class="divisiones"/></svg></span><span class="locomotora"><svg viewBox="0 0 26 12" aria-hidden="true"><rect x="0" y="1" width="7" height="7" rx="1"/><rect x="7" y="3" width="14" height="5" rx="2"/><rect x="16.5" y="0" width="3" height="3.5"/><polygon points="21,7 25.5,10.5 21,10.5"/><rect x="0" y="8" width="22" height="1.6"/><circle cx="3.5" cy="10.4" r="1.6"/><circle cx="9.5" cy="10.4" r="1.6"/><circle cx="15.5" cy="10.4" r="1.6"/></svg></span></span></span>`;
  const fotoDe = (o) => (o && (o.imgPortada || o.img || (o.galeria && o.galeria[0]))) || null;
  // En el Home, todo el historial publicado y visible participa sin prioridad por fecha.
  // Guardamos únicamente el orden de IDs localmente para que cada entrada
  // avance por el historial, incluso tras recargar, sin repetir el primer registro.
  const realizadas = () => pasadas().filter(a => !a.ocultar_asifue);
  function ordenAsiFue(lista, anterior = [], evitar = "", azar = Math.random) {
    const porId = new Map(lista.map(a => [String(a.id), a]));
    const ids = Array.from(porId.keys());
    const previos = Array.isArray(anterior) ? [...new Set(anterior.map(String))].filter(id => porId.has(id)) : [];
    let orden = previos.length ? previos.slice(1).concat(previos[0]) : [];
    const nuevos = ids.filter(id => !orden.includes(id));
    for (let i = nuevos.length - 1; i > 0; i--) {
      const j = Math.floor(azar() * (i + 1));
      [nuevos[i], nuevos[j]] = [nuevos[j], nuevos[i]];
    }
    orden = orden.concat(nuevos);
    // No repetir el primer registro anterior ni el de la otra sección si hay alternativas.
    const anteriorPrimero = previos[0];
    const mejor = orden.findIndex(id => id !== anteriorPrimero && id !== evitar);
    const alternativo = orden.findIndex(id => id !== anteriorPrimero);
    const indice = mejor >= 0 ? mejor : alternativo;
    if (indice > 0) orden = orden.slice(indice).concat(orden.slice(0, indice));
    return orden.map(id => porId.get(id));
  }
  const ordenesAsiFue = {};
  function seleccionarAsiFue(lista, bloque, evitar = "") {
    const llave = "ccpm-asi-fue-orden-v1-" + bloque;
    let anterior = ordenesAsiFue[bloque] || [];
    try { const guardado = JSON.parse(localStorage.getItem(llave) || "null"); if (Array.isArray(guardado)) anterior = guardado; } catch (_) {}
    const orden = ordenAsiFue(lista, anterior, evitar);
    const ids = orden.map(a => String(a.id));
    ordenesAsiFue[bloque] = ids;
    try { localStorage.setItem(llave, JSON.stringify(ids)); } catch (_) {}
    return orden;
  }
  const proximasActs = () => ACTIVIDADES.slice().sort((a, b) => proximaFecha(a) - proximaFecha(b)).filter((a) => proximaFecha(a) >= HOY);

  const PAGINAS = {
    inicio() {
      const vig = vigentes();
      const fondoTile = (o, f, franja = false) => {
        const normal = fotoDe(o), exclusiva = franja && o.imgFranja, ft = normal || exclusiva;
        if (!ft) return `<div class="fondo ${f}"></div>`;
        if (!franja) return `<img class="fondo foto" src="${esc(ft.url)}" alt="" loading="lazy">`;
        const pos = (v) => Number.isFinite(Number(v)) && v != null ? Math.max(0,Math.min(100,Number(v))) : 50;
        return `<picture class="fondo foto fondo-franja" style="--franja-x:${pos(o.franja_x)}%;--franja-y:${pos(o.franja_y)}%">
          ${exclusiva && normal ? `<source media="(min-width: 901px)" srcset="${esc(exclusiva.url)}">` : ""}
          <img src="${esc(ft.url)}" alt="" loading="lazy"></picture>`;
      };
      const historial = mostrarHome("asi_fue") ? realizadas() : [];
      const archivoHero = seleccionarAsiFue(historial, "tren");
      const archivo = seleccionarAsiFue(historial, "tarjetas", String(archivoHero[0]?.id || ""));
      const asiFue = archivoHero[0];
      const expos = vig.length ? vig : EXPOS.filter((e) => e.futura);
      const dest = mostrarHome("exposiciones") ? (expos.find((e) => e.destacada) || expos[0]) : null;

      // Una tarjeta por actividad, con texto fijo y hasta tres fondos seleccionados.
      const fotosDe = (a) => {
        const elegidas = Array.isArray(a.portada) ? a.portada : [];
        const fotos = elegidas.length ? elegidas : [fotoDe(a)].filter(Boolean);
        return fotos.filter((f,i,l) => f && f.url && l.findIndex(x => x && x.url === f.url) === i).slice(0,3);
      };
      const diaposAsi = archivoHero.slice(0,6).map((a,i) => {
        const fs = fotosDe(a);
        return `<a class="tile f-sombra diapo${i ? "" : " activa"}" href="/actividad/${esc(a.id)}"${i ? ' tabindex="-1" aria-hidden="true"' : ""}>
          <div class="asi-fondos" aria-hidden="true">${fs.length ? fs.map((f,j) => `<img class="asi-foto${j ? "" : " visible"}" src="${esc(f.url)}" alt="" decoding="async">`).join("") : `<div class="fondo ${FONDOS[i % FONDOS.length]}"></div>`}</div>
          <span class="etiqueta">Así fue · ${esc(fmtCorto(d(a.dia)))}</span>
          <h2>${esc(a.titulo)}</h2><p>${esc([a.tipo,a.lugar].filter(Boolean).join(" · "))}</p></a>`;
      });
      const principal = asiFue
        ? `<div class="hero-rota hero-principal" data-rota="asi" data-intervalo="7000" aria-label="Así fue: actividades realizadas">${diaposAsi.join("")}${VIA_LOCO}</div>`
        : dest ? `<a class="tile f-sombra" href="/exposicion/${esc(dest.id)}">${fondoTile(dest, "f-via")}
            <span class="etiqueta">${dest.futura ? "Próxima exposición" : "Exposición destacada"}</span>
            <h2>${esc(dest.titulo)}</h2><p>Desde el ${fmt(d(dest.desde))} · ${esc(dest.sala)} · ${esc(dest.entrada)}</p></a>`
        : `<a class="tile f-sombra" href="#/centro"><div class="fondo f-via"></div><span class="etiqueta">Centro Cultural</span><h2>Primero de Mayo</h2><p>Memoria del trabajo, los oficios y la vida comunitaria.</p></a>`;

      // Cuadros chicos: rotan solo entre las categorías habilitadas del Home.
      const cuadro = {
        expo: (e, franja = false) => `<a class="tile f-sombra" href="/exposicion/${esc(e.id)}">${fondoTile(e, "f-rojo", franja)}<span class="etiqueta" style="background:#0b0b0b">${e.futura ? "Próxima exposición" : "Exposición"}</span><h3>${esc(e.titulo)}</h3><p>${esc(e.sub || "")}</p></a>`,
        act: (a, franja = false) => `<a class="tile f-sombra" href="/actividad/${esc(a.id)}">${fondoTile(a, "f-estrella", franja)}<span class="etiqueta">Próxima actividad</span><h3>${esc(a.titulo)}</h3><p>${esc(fechaHoraTxt(a))}</p></a>`,
        noticia: (n, franja = false) => `<a class="tile f-sombra" href="/noticia/${esc(n.id)}">${fondoTile(n, "f-gris", franja)}<span class="etiqueta" style="background:#0b0b0b">Noticia</span><h3>${esc(n.titulo)}</h3><p>${n.fecha ? esc(fmt(d(n.fecha))) : ""}</p></a>`,
        educa: (e, franja = false) => `<a class="tile f-sombra" href="${esc(rutaEducacion(e))}">${fondoTile(e, "f-via", franja)}<span class="etiqueta" style="background:#0b0b0b">Educación</span><h3>${esc(e.titulo)}</h3><p>${esc(e.tipo || "")}</p></a>`,
        pasada: (a, franja = false) => `<a class="tile f-sombra" href="/actividad/${esc(a.id)}">${fondoTile(a, "f-gris", franja)}<span class="etiqueta" style="background:#0b0b0b">Así fue · ${esc(fmtCorto(d(a.dia)))}</span><h3>${esc(a.titulo)}</h3><p>${esc(a.tipo || "")}</p></a>`
      };
      const listas = [
        mostrarHome("exposiciones") ? expos.map(e => franja => cuadro.expo(e, franja)) : [],
        mostrarHome("actividades") ? proximasActs().slice(0, 4).map(a => franja => cuadro.act(a, franja)) : [],
        mostrarHome("noticias") ? NOTICIAS.slice(0, 3).map(n => franja => cuadro.noticia(n, franja)) : [],
        mostrarHome("educacion") ? EDUCACION.slice(0, 2).map(e => franja => cuadro.educa(e, franja)) : []
      ];
      const pool = [];
      for (let i = 0; listas.some((l) => l[i]); i++) listas.forEach((l) => l[i] && pool.push(l[i]));
      const nCuadros = Math.min(3, pool.length);
      // Cada cuadro tiene alternativas de todas las categorías para evitar títulos simultáneos.
      const cuadros = [];
      const accesos = [
        ["actividades", "#/actividades", "Actividades y talleres", "Consulta nuestra programación"],
        ["noticias", "#/noticias", "Noticias del Centro Cultural", "Descubre las novedades"],
        ["educacion", "#/educacion", "Memoria y educación", "Explora nuestros contenidos"]
      ];
      for (let k = 0; k < nCuadros; k++) {
        const diapos = pool.slice(k).concat(pool.slice(0, k)).map(render => render(k === 2));
        const [ruta, titulo, texto] = mostrarHome(accesos[k][0]) ? accesos[k].slice(1) : ["#/centro", "Centro Cultural Primero de Mayo", "Conoce nuestro espacio cultural"];
        const reserva = `<a class="tile f-sombra" href="${ruta}" data-rota-reserva><div class="fondo f-via"></div><span class="etiqueta">Centro Cultural</span><h3>${titulo}</h3><p>${texto}</p></a>`;
        cuadros.push(`<div class="hero-rota" data-rota="${k}" data-rota-sec>${diapos.concat(reserva).map((h, i) => h.replace('<a class="tile', `<a${i ? ' tabindex="-1" aria-hidden="true"' : ""} class="tile diapo${i ? "" : " activa"}`)).join("")}</div>`);
      }

      const proximas = proximasActs();
      const sec = (html) => html.replace('<section class="seccion', '<section class="seccion aparece');
      return `
      ${mostrarHome("portada") ? `<section class="hero"><div class="contenedor" style="padding:0">
        <div class="hero-grid${cuadros.length < 2 ? " sin-lateral" : ""}">${principal}${cuadros.slice(0, 2).join("")}</div>
        ${cuadros[2] ? `<div class="tile-fila">${cuadros[2]}</div>` : ""}
      </div></section>` : ""}
      ${mostrarHome("exposiciones") && expos.length ? sec(seccion(vig.length ? "Exposiciones" : "Próximas exposiciones", carruselHome(expos.map(tarjetaExpo), "Exposiciones", 3), { link: "#/exposiciones", linkTxt: "Ver todas", carrusel: true })) : ""}
      ${mostrarHome("actividades") && proximas.length ? sec(seccion("Actividades y talleres", carruselHome(proximas.map(tarjetaAct), "Actividades y talleres", 4), { link: "#/actividades", clase: "oscura", carrusel: true })) : ""}
      ${mostrarHome("asi_fue") && archivo.length ? sec(seccion("Así fue", carruselHome(archivo.map((a, i) => tarjetaAct({...a, inscripcion: false, img: a.img || fotoDe(a)}, i)), "Así fue", 4), { clase: "gris", carrusel: true })) : ""}
      ${mostrarHome("educacion") && EDUCACION.length ? sec(seccion("Educación", carruselHome(EDUCACION.map((e, i) => tarjetaSimple(e, i, e.tipo, rutaEducacion(e))), "Educación", 2), { link: "#/educacion", carrusel: true })) : ""}
      ${mostrarHome("noticias") && NOTICIAS.length ? sec(seccion("Noticias", carruselHome(NOTICIAS.map((n, i) => tarjetaSimple(n, i, "Noticia", `/noticia/${n.id}`)), "Noticias", 3), { link: "#/noticias", clase: "gris", carrusel: true })) : ""}`;
    },

    galeria() {
      const fotos = fotosPublicas();
      const cats = [["todas", "Todas"], ["actividad", "Actividades"], ["exposicion", "Exposiciones"], ["noticia", "Noticias"]]
        .filter(([k]) => k === "todas" || fotos.some((f) => f.cat === k));
      return `${banner("Galería", "Fotos de las actividades, exposiciones y encuentros del centro.", "f-gris")}
      <section class="seccion"><div class="contenedor">
        ${fotos.length ? `
        <section class="galeria-carrusel" id="galCarrusel" aria-label="Carrusel de fotografías">
          <div class="galeria-escena" id="galEscena" tabindex="0" aria-label="Usa las flechas o desliza para cambiar de fotografía">
            <img id="galFoto" src="${esc(fotos[0].url)}" alt="${esc(fotos[0].alt || fotos[0].titulo)}" draggable="false">
            <button class="gal-flecha gal-ant" type="button" data-gal-paso="-1" aria-label="Foto anterior" ${fotos.length<2?"hidden":""}>‹</button>
            <button class="gal-flecha gal-sig" type="button" data-gal-paso="1" aria-label="Foto siguiente" ${fotos.length<2?"hidden":""}>›</button>
          </div>
          <div class="galeria-carrusel-pie">
            <div class="galeria-descripcion"><b id="galTitulo">${esc(fotos[0].titulo)}</b><span id="galPosicion" aria-live="polite">1 / ${fotos.length}</span></div>
            <div class="galeria-acciones">
              <button type="button" class="gal-azar" id="galAleatorio" ${fotos.length<2?"hidden":""} aria-label="Mostrar foto aleatoria"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m18 3 4 4-4 4M18 13l4 4-4 4M2 7h3c6 0 8 10 14 10h3M2 17h3c6 0 8-10 14-10h3"/></svg> Aleatorio</button>
              <button type="button" class="btn btn-rojo" id="galAbrirCarrusel"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="m10 8 6 4-6 4z"/></svg> Presentar</button>
            </div>
          </div>
        </section>
        ${cats.length > 2 ? `<div class="filtros galeria-filtros" role="group" aria-label="Filtrar fotos">${cats.map(([k,t],i)=>`<button type="button" data-filtro-foto="${k}" aria-pressed="${i===0}">${t}</button>`).join("")}</div>` : ""}
        <p class="galeria-total" id="galTotal" role="status">Mostrando ${Math.min(GAL_LOTE,fotos.length)} de ${fotos.length} fotos</p>
        <div class="galeria-grande" id="galGrid">${fotos.slice(0,GAL_LOTE).map(tarjetaGaleria).join("")}</div>
        <div class="galeria-mas" id="galMas" ${fotos.length<=GAL_LOTE?"hidden":""}><button type="button" class="btn btn-borde" id="galVerMas">Ver más fotos <span aria-hidden="true">↓</span></button></div>`
        : `<p class="vacio">Pronto publicaremos fotos de nuestras actividades. Mientras tanto, revisa nuestro <a href="https://www.instagram.com/centroculturalprimerodemayo/" target="_blank" rel="noopener" style="color:var(--rojo);font-weight:700">Instagram</a>.</p>`}
      </div></section>`;
    },

    exposiciones() {
      return `${banner("Exposiciones", "Muestras sobre arte, trabajo, memoria y territorio.")}
      ${seccion("En exhibición", carruselHome(vigentes().map(tarjetaExpo), "En exhibición", 3), { carrusel: true })}
      ${seccion("Futuras exposiciones", carruselHome(EXPOS.filter((e) => e.futura).map(tarjetaExpo), "Futuras exposiciones", 3), { clase: "gris", carrusel: true })}
      ${seccion("Exposiciones anteriores", carruselHome(EXPOS.filter((e) => e.anterior).map(tarjetaExpo), "Exposiciones anteriores", 3), { carrusel: true })}
      <section class="bloques">
        <a class="bloque" href="#/exposiciones"><h3>Exposiciones anteriores</h3><span>Ver todas →</span></a>
        <a class="bloque" href="#/exposiciones"><h3>Itinerancias</h3><span>Muestras que viajan por el país →</span></a>
        <a class="bloque" href="#/exposiciones"><h3>Futuras exposiciones</h3><span>Lo que viene →</span></a>
        <a class="bloque" href="#/exposiciones"><h3>Publicaciones</h3><span>Catálogos en línea →</span></a>
      </section>`;
    },

    actividades() {
      const cats = [["todas", "Todas"], ["actividades", "Actividades"], ["musica", "Música"], ["eventos", "Eventos"]];
      return `${banner("Actividades y talleres", "Conciertos, conferencias, aniversarios y encuentros de la comunidad.", "f-estrella")}
      ${seccion("Programación", `
        <div class="filtros" role="group" aria-label="Filtrar por categoría">${cats.map(([k, t], i) => `<button type="button" data-filtro="${k}" aria-pressed="${i === 0}">${t}</button>`).join("")}</div>
        ${carruselHome(proximasActs().map(tarjetaAct), "Programación", 4, "gridActs")}`, { carrusel: true })}
      ${pasadas().length ? seccion("Actividades realizadas", carruselHome(pasadas().map(tarjetaAct), "Actividades realizadas", 4), { clase: "gris", carrusel: true }) : ""}
      ${seccion("Espacio Comunitario", `<div class="prosa"><p>Un lugar de encuentro y estudio abierto a organizaciones sociales, sindicatos y agrupaciones del barrio. Solicita su uso escribiéndonos desde la página de <a href="#/contacto" style="color:var(--rojo);font-weight:700">contacto</a>.</p></div>`, { clase: "gris" })}`;
    },

    educacion() {
      return `${banner("Educación", "Recursos educativos, espacio lector, visitas mediadas y más.", "f-rojo")}
      ${seccion("Materiales y programas", carruselHome(EDUCACION.map((e, i) => tarjetaSimple(e, i, e.tipo, rutaEducacion(e))), "Materiales y programas", 3), { clase: "gris", carrusel: true })}`;
    },

    centro() {
      return `${banner("El Centro", "Quiénes somos, dónde estamos y nuestros espacios.", "f-via")}
      <section class="seccion"><div class="contenedor">
        <div class="seccion-cab"><h2 class="titulo">Quiénes somos</h2></div>
        <div class="prosa">
          <p>El <strong>Centro Cultural Primero de Mayo</strong> impulsa el ejercicio pleno de los derechos culturales, poniendo en valor la memoria del trabajo, los oficios y la vida comunitaria que nació en torno a la línea férrea.</p>
          <p>Nuestra vía es el encuentro: exposiciones, talleres y actividades abiertas a todas las personas, de forma gratuita.</p>
        </div>
        <div class="datos">
          <div class="dato"><b>+40</b>actividades al mes</div>
          <div class="dato"><b>100%</b>programación gratuita</div>
          <div class="dato"><b>6</b>salas y espacios</div>
        </div>
      </div></section>
      <section class="seccion gris" id="visitanos"><div class="contenedor">
        <div class="seccion-cab"><h2 class="titulo">Visítanos</h2></div>
        <div class="prosa">
          <p><strong>1º de Mayo 147</strong>, 8071501 San Bernardo, Región Metropolitana.</p>
          <p>Por ahora no tenemos horario de atención fijo: revisa la <a href="#/actividades" style="color:var(--rojo);font-weight:700">agenda</a> para saber cuándo hay actividades, o escríbenos a <a href="mailto:contactocc1m@culturasanbernardo.cl" style="color:var(--rojo);font-weight:700">contactocc1m@culturasanbernardo.cl</a>.</p>
          <p><a class="btn btn-negro" href="https://www.google.com/maps/search/?api=1&query=1%C2%BA+de+Mayo+147%2C+San+Bernardo%2C+Regi%C3%B3n+Metropolitana" target="_blank" rel="noopener">Cómo llegar (Google Maps)</a></p>
        </div>
      </div></section>
      <section class="bloques">
        <a class="bloque" href="agendar/"><h3>Solicitar un espacio</h3><span>Revisa disponibilidad →</span></a>
        <a class="bloque" href="#/arriendo"><h3>Arriendo de espacios</h3><span>Salas y explanada →</span></a>
        <a class="bloque" href="#/contacto"><h3>Contacto</h3><span>Escríbenos →</span></a>
        <a class="bloque" href="https://www.instagram.com/centroculturalprimerodemayo/" target="_blank" rel="noopener"><h3>Instagram</h3><span>@centroculturalprimerodemayo →</span></a>
      </section>`;
    },

    tiendas() {
      return `${banner("Tienda", "Diseño, libros y artesanía en el corazón del centro.", "f-rojo")}
      ${seccion("Nuestros espacios", `<div class="grilla g3">${TIENDAS.map((t, i) => tarjetaSimple(t, i, "Tienda", "#/contacto", "Abierto")).join("")}</div>`)}`;
    },

    noticias() {
      return `${banner("Noticias", "Lo último del Centro Cultural Primero de Mayo.", "f-gris")}
      ${seccion("Noticias", carruselHome(NOTICIAS.map((n, i) => tarjetaSimple(n, i, "Noticia", `/noticia/${n.id}`)), "Noticias", 3), { carrusel: true })}`;
    },

    contacto() {
      return `${banner("Contacto", "Escríbenos y te responderemos a la brevedad.", "f-estrella")}
      <section class="seccion"><div class="contenedor">
        <p class="prosa" style="margin-bottom:24px"><strong>1º de Mayo 147</strong>, San Bernardo · <a href="mailto:contactocc1m@culturasanbernardo.cl" style="color:var(--rojo);font-weight:700">contactocc1m@culturasanbernardo.cl</a> · <a href="https://www.instagram.com/centroculturalprimerodemayo/" target="_blank" rel="noopener" style="color:var(--rojo);font-weight:700">Instagram</a></p>
        <form id="formContacto" novalidate style="max-width:760px">
          <div class="form-grid">
            <div class="campo"><label for="cNombre">Nombre *</label><input id="cNombre" required autocomplete="name"></div>
            <div class="campo"><label for="cEmail">Email *</label><input id="cEmail" type="email" required autocomplete="email"></div>
            <div class="campo ancho"><label for="cMotivo">Motivo</label>
              <select id="cMotivo"><option>Consulta general</option><option>Visitas mediadas</option><option>Arriendo de espacios</option><option>Prensa</option><option>Propuesta de taller</option></select></div>
            <div class="campo ancho"><label for="cMsg">Mensaje *</label><textarea id="cMsg" rows="6" required></textarea></div>
            <div class="ag-trampa" aria-hidden="true" style="position:absolute;left:-9999px"><label for="cWeb">No completar</label><input id="cWeb" tabindex="-1" autocomplete="off"></div>
          </div>
          <p class="aviso oculto" id="contactoMsg" role="status"></p>
          <button class="btn btn-rojo" type="submit" style="margin-top:16px">Enviar mensaje</button>
        </form>
      </div></section>`;
    },

    arriendo: () => paginaTexto("Arriendo de espacios", "Salas, explanada y auditorio disponibles para actividades culturales, sociales y comunitarias.", ["Contamos con espacios para charlas, lanzamientos, ensayos y ferias. Escríbenos con la fecha, el tipo de actividad y el número estimado de asistentes, y te enviaremos disponibilidad y condiciones."], true),
    terminos: () => paginaTexto("Términos y condiciones", "", ["La participación en las actividades puede estar sujeta a aforo y a condiciones informadas por la organización.", "El centro puede modificar horarios o actividades por razones de fuerza mayor, informando oportunamente en este sitio.", "Los datos entregados en los formularios se utilizan para responder consultas o enviar novedades si te suscribes."]),

    mapa() {
      const links = [["Inicio", "#/"], ["Exposiciones", "#/exposiciones"], ["Actividades y talleres", "#/actividades"], ["Educación", "#/educacion"], ["El Centro", "#/centro"], ["Noticias", "#/noticias"], ["Contacto", "#/contacto"], ["Solicitar un espacio", "agendar/"], ["Arriendo de espacios", "#/arriendo"], ["Términos y condiciones", "#/terminos"]];
      return `${banner("Mapa del sitio", "", "f-gris")}
      <section class="seccion"><div class="contenedor"><ul class="prosa" style="list-style:none;display:grid;gap:10px">
        ${links.map(([t, h]) => `<li><a href="${h}" class="ver-todo">${t}</a></li>`).join("")}
        ${EXPOS.map((e) => `<li style="padding-left:20px"><a href="/exposicion/${e.id}">— ${esc(e.titulo)}</a></li>`).join("")}
      </ul></div></section>`;
    }
  };

  function paginaTexto(titulo, sub, parrafos, conContacto) {
    return `${banner(titulo, sub, "f-gris")}
      <section class="seccion"><div class="contenedor"><div class="prosa">${parrafos.map((p) => `<p>${esc(p)}</p>`).join("")}</div>
      ${conContacto ? `<a href="#/contacto" class="btn btn-rojo" style="margin-top:24px">Escríbenos</a>` : ""}</div></section>`;
  }


  // Los enlaces públicos se resuelven en el servidor para WhatsApp y otras redes.
  function botonesCompartir(tipo, item) {
    const url = "/" + tipo + "/" + encodeURIComponent(item.id);
    return '<div class="acciones" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:18px;margin-bottom:18px">' +
      '<button type="button" class="btn btn-borde" data-compartir="' + esc(url) + '" data-titulo="' + esc(item.titulo) + '">Compartir</button>' +
      '<button type="button" class="btn btn-borde" data-copiar-enlace="' + esc(url) + '">Copiar enlace</button></div>';
  }
  async function copiarPublicacion(url) {
    try {
      if (!navigator.clipboard) throw new Error("Clipboard no disponible");
      await navigator.clipboard.writeText(url);
      toast("Enlace copiado");
    } catch (_) {
      window.prompt("Copia este enlace:", url);
    }
  }
  document.addEventListener("click", async (ev) => {
    const b = ev.target.closest("[data-compartir],[data-copiar-enlace]");
    if (!b) return;
    const url = new URL(b.dataset.compartir || b.dataset.copiarEnlace, location.origin).href;
    if (b.dataset.compartir && navigator.share) {
      try { await navigator.share({title:b.dataset.titulo,url}); return; }
      catch (e) { if (e.name === "AbortError") return; }
    }
    await copiarPublicacion(url);
  });

  function galeriaDetalle(item) {
    const fotos = (item.galeria || []).filter(f => f && f.url);
    return fotos.length ? `<section class="detalle-galeria" aria-label="Galería de imágenes"><h2>Galería de imágenes</h2>${galeriaHtml(fotos, item)}</section>` : "";
  }

  function detalleExpo(id) {
    const e = EXPOS.find((x) => x.id === id);
    if (!e) return null;
    return `${bannerPublicacion(e.titulo, e.sub, "f-via", '<a href="#/exposiciones">Exposiciones</a>', e.desde && e.hasta ? `${fmt(d(e.desde))} — ${fmt(d(e.hasta))}` : "")}
      <section class="seccion"><div class="contenedor detalle-publicacion" id="detalle">
        <div class="prosa">${fotoDetalle(e)}${botonesCompartir("exposicion", e)}${e.cuerpo ? parrafos(e.cuerpo) : `<p>${esc(e.desc)}</p><p>Exposición en ${esc(e.sala)}. ${esc(e.entrada)}.</p>`}</div>
        <div class="detalle-lateral">${meta([["reloj", e.horario], ["lugar", e.sala], ["cal", `${fmt(d(e.desde))} — ${fmt(d(e.hasta))}`], ["entrada", e.entrada]])}
          ${TICKETS_HABILITADOS && e.reserva ? `<button class="btn btn-rojo" style="margin-top:18px" data-reservar="expo:${e.id}">Reservar ticket</button>` : ""}</div>${galeriaDetalle(e)}
      </div></section>`;
  }
  function detalleAct(id) {
    const a = ACTIVIDADES.find((x) => x.id === id);
    if (!a) return null;
    const historica = a.dia && d(a.dia) < HOY;
    return `${bannerPublicacion(a.titulo, a.subtitulo || a.tipo, "f-estrella", historica ? '<a href="#/actividades">Así fue</a>' : '<a href="#/actividades">Actividades y talleres</a>', a.dia ? (historica ? mesAnio(d(a.dia)) : fmt(d(a.dia))) : "")}
      <section class="seccion"><div class="contenedor detalle-publicacion" id="detalle">
        <div class="prosa">${fotoDetalle(a)}${botonesCompartir("actividad", a)}${a.cuerpo ? parrafos(a.cuerpo) : `<p>${esc(a.desc)}</p>`}</div>
        <div class="detalle-lateral">${meta([["cal", textoFecha(a)], ["reloj", horaTxt(a)], ["lugar", a.lugar]])}
          ${TICKETS_HABILITADOS && a.inscripcion ? `<button class="btn btn-rojo" style="margin-top:18px" data-reservar="act:${a.id}">Inscribirme</button>` : ""}</div>${galeriaDetalle(a)}
      </div></section>`;
  }
  function detalleNoticia(id) {
    const n = NOTICIAS.find((x) => x.id === id);
    if (!n) return null;
    return `${bannerPublicacion(n.titulo, n.subtitulo || "", "f-gris", '<a href="#/noticias">Noticias</a>', n.fecha ? fmt(d(n.fecha)) : "")}
      <section class="seccion"><div class="contenedor detalle-publicacion detalle-sin-meta"><div class="prosa">${fotoDetalle(n)}${botonesCompartir("noticia", n)}<p><strong>${esc(n.bajada)}</strong></p>${parrafos(n.cuerpo)}</div>${galeriaDetalle(n)}</div></section>`;
  }

  function fuentesEducacion(fuente) {
    if (typeof fuente !== "string") return "";
    const filas = fuente.split(/\r\n?|\n/).map(linea => linea.trim()).filter(Boolean);
    if (!filas.length) return "";
    const items = filas.map(linea => {
      const sep = linea.lastIndexOf("|");
      const etiqueta = sep < 0 ? linea : linea.slice(0, sep).trim();
      const enlace = sep < 0 ? linea : linea.slice(sep + 1).trim();
      if (/^https?:\/\/[^\s]+$/i.test(enlace)) {
        try {
          const url = new URL(enlace);
          if (url.hostname && !url.username && !url.password) return '<li><a href="' + esc(url.href) + '">' + esc(etiqueta || enlace) + '</a></li>';
        } catch (_) {}
      }
      return '<li>' + esc(linea) + '</li>';
    });
    return '<section class="fuentes-educacion"><h2>' + (items.length === 1 ? 'Fuente' : 'Fuentes') + '</h2><ul>' + items.join("") + '</ul></section>';
  }

  function detalleEducacion(id) {
    const e = EDUCACION.find((x) => x.id === id);
    if (!e) return null;
    const externa = e.ruta && e.ruta !== "#/educacion" && /^(#\/[a-z0-9-]*|https?:\/\/)/i.test(e.ruta);
    const fecha = /^\d{4}-\d{2}-\d{2}$/.test(e.fecha_publicacion || "") ? fmt(d(e.fecha_publicacion)) : "";
    return `${bannerPublicacion(e.titulo, e.subtitulo || e.tipo, "f-via", '<a href="#/educacion">Educación</a>', fecha)}
      <section class="seccion"><div class="contenedor detalle-publicacion detalle-sin-meta"><div class="prosa">${e.autor ? `<p class="autor-educacion"><strong>Autor:</strong> ${esc(e.autor)}</p>` : ""}${fotoDetalle(e)}${botonesCompartir("educacion", e)}<p><strong>${esc(e.desc || "")}</strong></p>${parrafos(e.cuerpo)}${fuentesEducacion(e.fuente)}${externa ? `<p><a class="btn btn-borde" href="${esc(e.ruta)}">Más información</a></p>` : ""}</div>${galeriaDetalle(e)}</div></section>`;
  }

  // ---------- Router ----------
  const app = $("#app");
  const rutaEntrada = location.pathname + location.search + location.hash;
  const volverCategoria = {actividad:"#/actividades", exposicion:"#/exposiciones", noticia:"#/noticias", educacion:"#/educacion"};
  function enlaceVolver(ruta, id) {
    const destino = id ? (volverCategoria[ruta] || "#/") : "#/";
    return `<div class="volver-barra"><div class="contenedor"><a class="volver-enlace" data-volver href="${destino}"><span aria-hidden="true">‹</span> Volver</a></div></div>`;
  }
  app.addEventListener("click", e => {
    const enlace = e.target.closest("[data-volver]");
    if (!enlace || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    let interna = location.pathname + location.search + location.hash !== rutaEntrada;
    try { interna = interna || (!!document.referrer && new URL(document.referrer).origin === location.origin && document.referrer !== location.href); } catch (_) {}
    if (interna && history.length > 1) { e.preventDefault(); history.back(); }
  });
  function render() {
    const rutaHash = location.hash.replace(/^#\/?/, "");
    const rutaServidor = /^\/(actividad|noticia|exposicion|educacion)\/[a-z0-9-]+\/?$/.test(location.pathname) ? location.pathname.replace(/^\/|\/$/g, "") : "";
    const partes = (location.hash ? rutaHash : rutaServidor).split("/");
    const [ruta, id] = partes;
    // Evitar remontar el reproductor si hashchange y popstate notifican la misma ruta.
    if (ruta === "el-anden" && $("#andenAccion", app)) return;
    let html = null;
    if (!ruta) html = PAGINAS.inicio();
    else if (ruta === "exposicion") html = detalleExpo(id);
    else if (ruta === "actividad") html = detalleAct(id);
    else if (ruta === "noticia") html = detalleNoticia(id);
    else if (ruta === "educacion" && id) html = detalleEducacion(id);
    else if (ruta === "el-anden") html = window.CCPMAnden?.pagina() || null;
    else if (ruta === "tiendas" && !TIENDA_HABILITADA) html = null;
    else if (PAGINAS[ruta]) html = PAGINAS[ruta]();
    // Compatibilidad con enlaces históricos: sustituir la URL sin añadir pasos al historial.
    if (html && DIN && location.hash && /^(actividad|noticia|exposicion|educacion)$/.test(ruta) && /^[a-z0-9-]+$/.test(id || "")) {
      history.replaceState(history.state, "", "/" + ruta + "/" + id);
    }
    if (!html) html = paginaTexto("Página no encontrada", "", ["La página que buscas no existe o cambió de vía."], false);
    detenerRota();
    if (typeof cerrarVisor === "function") cerrarVisor();
    window.CCPMAnden?.desmontar();
    app.innerHTML = (ruta ? enlaceVolver(ruta, id) : "") + html;
    if (ruta === "el-anden") window.CCPMAnden?.montar();
    iniciarCarruseles();
    iniciarGaleriaVisible();
    iniciarRota();
    observarAparece();
    $$(".nav-principal a").forEach((a) => a.classList.toggle("activo", a.dataset.ruta === ruta || (a.dataset.ruta === "exposiciones" && ruta === "exposicion") || (a.dataset.ruta === "actividades" && ruta === "actividad")));
    cerrarMenu();
    window.scrollTo(0, 0);
    const det = $("#detalle");
    if (det && window.innerWidth < 900) det.style.gridTemplateColumns = "1fr";
  }
  // Con El Andén activo, las publicaciones internas navegan sin recargar el documento.
  document.addEventListener("click", e => {
    if (e.target.closest("[data-volver]") || !window.CCPMAnden?.activo() || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    const a = e.target.closest("a[href]");
    if (!a || a.hasAttribute("download") || (a.target && a.target !== "_self")) return;
    const u = new URL(a.href, location.href);
    if (u.origin !== location.origin) return;
    const hashInterno = u.pathname === "/" && u.hash.startsWith("#/");
    const detalleInterno = /^\/(actividad|noticia|exposicion|educacion)\/[a-z0-9-]+\/?$/.test(u.pathname) && !u.hash;
    if (!hashInterno && !detalleInterno) return;
    e.preventDefault();
    if (u.pathname + u.search + u.hash === location.pathname + location.search + location.hash) return;
    history.pushState(null, "", u.pathname + u.search + u.hash);
    render();
  });
  window.addEventListener("hashchange", render);
  window.addEventListener("popstate", render);

  // Carruseles manuales: controles por sección, teclado, desplazamiento táctil y estados accesibles.
  function iniciarCarruseles() {
    $$("[data-carrusel]", app).forEach((pista) => {
      if (pista.ccpmCarrusel) { pista.ccpmCarrusel(true); return; }
      const seccionPista = pista.closest(".seccion");
      const controles = $$("[data-carrusel-dir]", seccionPista);
      let pagina = 0, toque = null;
      const porPagina = () => Math.min(Number(pista.dataset.columnas) || 4, window.innerWidth <= 640 ? 1 : window.innerWidth <= 900 ? 2 : 4);
      const actualizar = (reiniciar = false) => {
        const fichas = $$(".tarjeta", pista);
        const cantidad = porPagina();
        const total = Math.max(1, Math.ceil(fichas.length / cantidad));
        pagina = reiniciar ? 0 : Math.max(0, Math.min(pagina, total - 1));
        fichas.forEach((ficha, i) => {
          const visible = i >= pagina * cantidad && i < (pagina + 1) * cantidad;
          ficha.hidden = !visible;
          if (visible) ficha.removeAttribute("aria-hidden");
          else ficha.setAttribute("aria-hidden", "true");
        });
        controles.forEach((boton) => {
          boton.disabled = boton.dataset.carruselDir === "-1" ? pagina === 0 : pagina >= total - 1;
        });
      };
      const avanzar = (dir) => { pagina += dir; actualizar(); };
      controles.forEach((boton) => boton.addEventListener("click", () => avanzar(Number(boton.dataset.carruselDir))));
      pista.addEventListener("keydown", (e) => {
        if (e.target.closest("a,button,input,select,textarea")) return;
        if (e.key !== "ArrowRight" && e.key !== "ArrowLeft") return;
        e.preventDefault(); avanzar(e.key === "ArrowRight" ? 1 : -1);
      });
      pista.addEventListener("touchstart", e => {
        toque = e.touches.length === 1 ? {x:e.touches[0].clientX,y:e.touches[0].clientY} : null;
      }, {passive:true});
      pista.addEventListener("touchcancel", () => { toque = null; }, {passive:true});
      pista.addEventListener("touchend", e => {
        if (!toque || !e.changedTouches.length) return;
        const dx = e.changedTouches[0].clientX - toque.x, dy = e.changedTouches[0].clientY - toque.y;
        toque = null;
        if (Math.abs(dx) > 45 && Math.abs(dx) > 1.5 * Math.abs(dy)) avanzar(dx < 0 ? 1 : -1);
      }, {passive:true});
      pista.ccpmCarrusel = actualizar;
      actualizar();
    });
  }
  window.addEventListener("resize", () => {
    $$("[data-carrusel]", app).forEach(pista => pista.ccpmCarrusel?.());
  }, {passive:true});

  // ---------- Hero rotativo y aparición al bajar ----------
  const SIN_MOV = window.matchMedia && matchMedia("(prefers-reduced-motion: reduce)").matches;
  let rotaTimers = [];
  function detenerRota() { rotaTimers.forEach((t) => { clearInterval(t); clearTimeout(t); }); rotaTimers = []; }
  function iniciarRota() {
    const cajas = $$("[data-rota]", app);
    const secundarios = cajas.filter(c => c.hasAttribute("data-rota-sec"));
    // La tercera tarjeta secundaria existe solo en escritorio. En móvil no
    // debe consumir publicaciones ni bloquear las dos tarjetas visibles.
    const visibleRota = caja => !caja.closest(".tile-fila") || !window.matchMedia("(max-width: 900px)").matches;
    const controles = [];
    const clave = (el) => {
      const h = el && $("h2,h3", el);
      return h ? h.textContent.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^\p{L}\p{N}]+/gu," ").trim() : "";
    };
    const principal = $(".hero-grid > :first-child", app);
    const clavePrincipal = () => clave(principal && (principal.matches("[data-rota]") ? $(".diapo.activa", principal) : principal));
    function activar(caja, diapos, i, inmediato = false) {
      diapos.forEach((el,n) => {
        const activa = n === i;
        if (activa) el.classList.remove("rota-corte");
        else if (inmediato && el.classList.contains("activa")) el.classList.add("rota-corte");
        el.classList.toggle("activa", activa);
        if (el.tagName === "IMG") return;
        if (activa) { el.removeAttribute("tabindex"); el.removeAttribute("aria-hidden"); }
        else { el.setAttribute("tabindex","-1"); el.setAttribute("aria-hidden","true"); }
      });
    }
    function bloqueados(caja, extra = "") {
      const claves = new Set([clavePrincipal(), extra].filter(Boolean));
      secundarios.forEach(otra => {
        if (otra !== caja && visibleRota(otra)) {
          const activa = $(".diapo.activa:not([data-rota-reserva])", otra);
          const k = clave(activa);
          if (k) claves.add(k);
        }
      });
      return claves;
    }
    function elegir(control, avanzar, extra = "", inmediato = false) {
      const {caja, diapos} = control;
      if (!visibleRota(caja)) return;
      const bloque = bloqueados(caja, extra);
      const actual = diapos[control.i];
      if (!avanzar && !actual.hasAttribute("data-rota-reserva") && !bloque.has(clave(actual))) return;
      const n = diapos.length - 1; // Última tarjeta = acceso de respaldo, nunca una actividad duplicada.
      let elegido = n;
      const inicio = control.i < n ? control.i + (avanzar ? 1 : 0) : 0;
      for (let j = 0; j < n; j++) {
        const idx = (inicio + j) % n;
        if (!bloque.has(clave(diapos[idx]))) { elegido = idx; break; }
      }
      if (elegido !== control.i) { control.i = elegido; activar(caja, diapos, elegido, inmediato); }
    }
    function reconciliar(extra = "") {
      controles.forEach(c => elegir(c, false, extra, true));
    }
    cajas.forEach((caja, k) => {
      const diapos = $$(".diapo", caja);
      if (caja.dataset.rota === "asi" && diapos.length) {
        // Un ciclo del tren equivale a una publicación: 7 s, repartidos
        // equitativamente entre sus hasta tres fotos, sin reiniciar el convoy.
        const DURACION = +caja.dataset.intervalo || 7000;
        const loco = $(".loco", caja);
        if (loco) loco.style.setProperty("--duracion-via", DURACION + "ms");
        const inicio = performance.now();
        let actual = 0, ultimoFondo = -1, anim = null;
        const fondos = diapos.map(d => $$(".asi-foto", d).slice(0, 3));
        const pintar = () => {
          // El tiempo de la animación CSS es el reloj maestro. El reloj
          // monotónico es respaldo para navegadores sin Web Animations o
          // con la preferencia de movimiento reducido.
          if (loco && typeof loco.getAnimations === "function" && (!anim || anim.playState === "idle")) {
            anim = loco.getAnimations().find(a => a.animationName === "viaContinua" || a.animationName === "rotaAvance") || null;
          }
          const tiempo = anim && typeof anim.currentTime === "number" ? anim.currentTime : performance.now() - inicio;
          const transcurrido = Math.max(0, tiempo);
          const siguiente = Math.floor(transcurrido / DURACION) % diapos.length;
          if (siguiente !== actual) {
            const anteriorClave = clave(diapos[actual]);
            actual = siguiente;
            ultimoFondo = -1;
            activar(caja, diapos, actual, true);
            reconciliar(anteriorClave);
          }
          const progreso = (transcurrido % DURACION) / DURACION;
          const fotos = fondos[actual];
          const indice = Math.min(fotos.length - 1, Math.floor(progreso * fotos.length));
          if (indice !== ultimoFondo) {
            fotos.forEach((f,i) => f.classList.toggle("visible", i === indice));
            ultimoFondo = indice;
          }
        };
        // El límite de cada vuelta actualiza la publicación al salir el
        // último vagón; el muestreo reparte las fotos dentro de esa vuelta.
        if (loco) loco.addEventListener("animationiteration", pintar);
        pintar();
        rotaTimers.push(setInterval(pintar, 25));
        return;
      }
      if (diapos.length < 2) return;
      const INTERVALO = (+caja.dataset.intervalo || 6000) * (SIN_MOV ? 1.5 : 1);
      const loco = $(".loco", caja);
      const control = {caja, diapos, i:0};
      const secundaria = caja.hasAttribute("data-rota-sec");
      if (secundaria) controles.push(control);
      let pausa = false;
      const andar = (ms) => { if (!loco) return; loco.style.animation = "none"; void loco.offsetWidth; loco.style.animation = `rotaAvance ${ms}ms linear both`; };
      ["mouseenter","focusin"].forEach(t => caja.addEventListener(t, () => { pausa = true; caja.classList.add("pausa"); }));
      ["mouseleave","focusout"].forEach(t => caja.addEventListener(t, () => { pausa = false; caja.classList.remove("pausa"); }));
      const paso = () => {
        if (pausa || document.hidden) return;
        if (secundaria) { elegir(control, true); return; }
        const anterior = diapos[control.i], anteriorClave = clave(anterior);
        control.i = (control.i + 1) % diapos.length;
        activar(caja, diapos, control.i);
        const actual = diapos[control.i];
        if (!actual.dataset.grupo || actual.dataset.grupo !== anterior.dataset.grupo) {
          andar(INTERVALO * (+actual.dataset.n || 1));
          reconciliar(anteriorClave);
        }
      };
      const porGrupos = !!diapos[0].dataset.grupo;
      const primero = porGrupos ? INTERVALO : 2500 + k * 1500;
      andar(porGrupos ? INTERVALO * (+diapos[0].dataset.n || 1) : primero);
      rotaTimers.push(setTimeout(() => { paso(); rotaTimers.push(setInterval(paso, INTERVALO)); }, primero));
    });
    reconciliar();
  }
  function observarAparece() {
    const els = $$(".aparece", app);
    if (SIN_MOV || !("IntersectionObserver" in window)) { els.forEach((el) => el.classList.add("visible")); return; }
    const io = new IntersectionObserver((ents) => ents.forEach((e) => { if (e.isIntersecting) { e.target.classList.add("visible"); io.unobserve(e.target); } }), { rootMargin: "0px 0px -8% 0px" });
    els.forEach((el) => io.observe(el));
  }

  // Filtros de actividades (delegado)
  app.addEventListener("click", (ev) => {
    const b = ev.target.closest("[data-filtro]");
    if (!b) return;
    const k = b.dataset.filtro;
    $$("[data-filtro]").forEach((x) => x.setAttribute("aria-pressed", x === b));
    const lista = proximasActs().filter((a) => k === "todas" || a.cat === k);
    const pista = $("#gridActs");
    pista.innerHTML = lista.map(tarjetaAct).join("") || `<p class="vacio">No hay actividades en esta categoría.</p>`;
    pista.ccpmCarrusel?.(true);
  });

  // El carrusel recorre toda la selección. La cuadrícula solo crea nodos en lotes de 30.
  const GAL_LOTE=30;
  let galFotos=[], galI=0, galVistas=new Set(), galMostradas=0;
  function tarjetaGaleria(f,i) {
    return `<button type="button" class="gal-item" data-foto="${i}" data-cat="${esc(f.cat)}" aria-label="Ver foto: ${esc(f.titulo)}">
      <img src="${esc(f.mini)}" alt="${esc(f.alt || f.titulo)}" loading="lazy" decoding="async"><span class="gal-pie"><b>${esc(f.titulo)}</b>${f.fecha ? `<small>${esc(fmtCorto(d(f.fecha)))}</small>` : ""}</span></button>`;
  }
  function actualizarCuentaGaleria() {
    $("#galTotal").textContent=`Mostrando ${galMostradas} de ${galFotos.length} fotos`;
    $("#galMas").hidden=galMostradas>=galFotos.length;
  }
  function cargarLoteGaleria(reiniciar=false) {
    const grid=$("#galGrid");if(!grid)return;
    if(reiniciar){grid.innerHTML="";galMostradas=0}
    const desde=galMostradas, hasta=Math.min(desde+GAL_LOTE,galFotos.length);
    if(hasta>desde)grid.insertAdjacentHTML("beforeend",galFotos.slice(desde,hasta).map((f,i)=>tarjetaGaleria(f,desde+i)).join(""));
    galMostradas=hasta;actualizarCuentaGaleria();
    if(!reiniciar&&hasta>desde)grid.querySelector(`[data-foto="${desde}"]`)?.focus({preventScroll:true});
  }
  function pintarGaleriaVisible() {
    const f=galFotos[galI], foto=$("#galFoto");
    if(!f||!foto)return;
    foto.src=f.url; foto.alt=f.alt||f.titulo;
    $("#galTitulo").textContent=f.titulo;
    $("#galPosicion").textContent=(galI+1)+" / "+galFotos.length;
    galVistas.add(galI);
    $("[data-gal-paso],#galAleatorio").forEach(b=>b.hidden=galFotos.length<2);
  }
  function moverGaleriaVisible(n) {
    if(galFotos.length<2)return;
    galI=(galI+n+galFotos.length)%galFotos.length; pintarGaleriaVisible();
  }
  function azarGaleriaVisible() {
    if(galFotos.length<2)return;
    let opciones=galFotos.map((_,i)=>i).filter(i=>!galVistas.has(i));
    if(!opciones.length){galVistas=new Set([galI]);opciones=galFotos.map((_,i)=>i).filter(i=>i!==galI)}
    galI=opciones[Math.floor(Math.random()*opciones.length)];pintarGaleriaVisible();
  }
  function iniciarGaleriaVisible() {
    galFotos=[];galI=0;galVistas=new Set();galMostradas=0;
    const escena=$("#galEscena");if(!escena)return;
    galFotos=fotosPublicas();galMostradas=Math.min(GAL_LOTE,galFotos.length);actualizarCuentaGaleria();pintarGaleriaVisible();
    let toque=null;
    escena.addEventListener("touchstart",e=>{toque=e.touches.length===1?{x:e.touches[0].clientX,y:e.touches[0].clientY}:null},{passive:true});
    escena.addEventListener("touchmove",e=>{if(e.touches.length!==1)toque=null},{passive:true});
    escena.addEventListener("touchcancel",()=>{toque=null},{passive:true});
    escena.addEventListener("touchend",e=>{if(!toque||e.touches.length||!e.changedTouches.length){toque=null;return}const t=e.changedTouches[0],dx=t.clientX-toque.x,dy=t.clientY-toque.y;toque=null;if(Math.abs(dx)>40&&Math.abs(dx)>Math.abs(dy)*1.4)moverGaleriaVisible(dx<0?1:-1)},{passive:true});
    escena.addEventListener("keydown",e=>{if(e.key==="ArrowLeft"||e.key==="ArrowRight"){e.preventDefault();moverGaleriaVisible(e.key==="ArrowLeft"?-1:1)}});
  }
  // Galería: filtros y visor compartido (galería general y fotos de cada publicación).
  app.addEventListener("click", (ev) => {
    const f = ev.target.closest("[data-filtro-foto]");
    if (f) {
      const k = f.dataset.filtroFoto;
      $$("[data-filtro-foto]").forEach((x) => x.setAttribute("aria-pressed", x === f));
      galFotos=fotosPublicas().filter(foto=>k==="todas"||foto.cat===k);
      galI=0;galVistas=new Set();cargarLoteGaleria(true);pintarGaleriaVisible();
      return;
    }
    if(ev.target.closest("#galVerMas")){cargarLoteGaleria();return}
    const pasoGal=ev.target.closest("[data-gal-paso]");
    if(pasoGal){moverGaleriaVisible(Number(pasoGal.dataset.galPaso));return}
    if(ev.target.closest("#galAleatorio")){azarGaleriaVisible();return}
    const inicio = ev.target.closest("#galAbrirCarrusel");
    const it = ev.target.closest("#galGrid [data-foto]");
    if (inicio || it) {
      abrirVisor(galFotos, it ? Number(it.dataset.foto) : galI, inicio || it);
      return;
    }
    const foto = ev.target.closest("[data-foto-pub]");
    if (foto && !ev.ctrlKey && !ev.metaKey && !ev.shiftKey && !ev.altKey) {
      const grupo = foto.closest("[data-galeria-pub]");
      const enlaces = $$("[data-foto-pub]", grupo);
      ev.preventDefault();
      abrirVisor(enlaces.map((a) => ({url:a.getAttribute("href"),mini:$("img",a).getAttribute("src"),alt:$("img",a).alt,titulo:grupo.dataset.galeriaTitulo})), enlaces.indexOf(foto), foto);
    }
  });

  let visor = null, visorFotos = [], visorI = 0, visorOrigen = null, visorOverflow = "", visorToque = null;
  let visorVistas = new Set();
  function pintarVisor() {
    const f = visorFotos[visorI];
    if (!f) return;
    visorVistas.add(visorI);
    const img = $(".visor-img", visor), miniaturas = $(".visor-miniaturas", visor);
    $(".visor-error", visor).hidden = true;
    img.hidden = false;
    img.alt = f.alt || f.titulo || "Foto";
    img.src = f.url;
    $(".visor-contador", visor).textContent = `${visorI + 1} / ${visorFotos.length}`;
    $(".visor-pie", visor).innerHTML = `<b>${esc(f.titulo || "Galería")}</b>${f.fecha ? `<span> · ${esc(fmt(d(f.fecha)))}</span>` : ""}${f.ruta ? ` · <a href="${esc(f.ruta)}">Ver ${f.cat === "exposicion" ? "exposición" : f.cat === "noticia" ? "noticia" : "actividad"}</a>` : ""}`;
    $(".visor-estado", visor).textContent = `Foto ${visorI + 1} de ${visorFotos.length}: ${f.alt || f.titulo || ""}`;
    $$(".visor-mini", visor).forEach((b,i)=>b.setAttribute("aria-current", i===visorI ? "true" : "false"));
    const actual = $(".visor-mini[aria-current=true]", visor);
    if (actual && !miniaturas.hidden) {
      miniaturas.scrollLeft = Math.max(0, actual.offsetLeft - (miniaturas.clientWidth - actual.offsetWidth)/2);
    }
  }
  function crearVisor() {
    visor = document.createElement("dialog");
    visor.className = "visor";
    visor.setAttribute("aria-label", "Visualizador de imágenes");
    visor.innerHTML = `<header class="visor-cab"><span class="visor-titulo">Galería de imágenes</span><span class="visor-contador"></span><button type="button" class="visor-cerrar" aria-label="Cerrar visualizador">×</button></header>
      <div class="visor-escena">
        <button type="button" class="visor-nav ant" aria-label="Foto anterior">‹</button>
        <div class="visor-marco"><img class="visor-img" alt="" draggable="false"><p class="visor-error" hidden>No se pudo cargar esta imagen. Puedes continuar a la siguiente.</p></div>
        <button type="button" class="visor-nav sig" aria-label="Foto siguiente">›</button>
      </div>
      <div class="visor-inferior"><div class="visor-pie"></div><div class="visor-miniaturas" aria-label="Elegir imagen"></div><div class="visor-opciones"><p class="visor-ayuda">Desliza o usa las flechas para avanzar</p><button type="button" class="visor-aleatorio" aria-label="Mostrar otra imagen al azar"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 3 4 4-4 4M18 13l4 4-4 4M2 7h3c6 0 8 10 14 10h3M2 17h3c6 0 8-10 14-10h3"/></svg> Aleatorio</button></div></div>
      <span class="sr visor-estado" role="status" aria-live="polite"></span>`;
    document.body.appendChild(visor);
    const marco = $(".visor-marco", visor), img = $(".visor-img", visor);
    img.addEventListener("error", () => { if (visor.open) { img.hidden = true; $(".visor-error", visor).hidden = false; } });
    visor.addEventListener("click", (e) => {
      if (e.target.closest(".visor-cerrar") || e.target === visor) cerrarVisor();
      else if (e.target.closest(".ant")) moverVisor(-1);
      else if (e.target.closest(".sig")) moverVisor(1);
      else if (e.target.closest(".visor-aleatorio")) fotoAleatoria();
      else if (e.target.closest(".visor-mini")) { visorI=Number(e.target.closest(".visor-mini").dataset.indice); pintarVisor(); }
      else if (e.target.closest(".visor-pie a")) cerrarVisor();
    });
    visor.addEventListener("cancel", (e) => { e.preventDefault(); cerrarVisor(); });
    visor.addEventListener("keydown", (e) => {
      if(e.key === "ArrowLeft" || e.key === "ArrowRight") { e.preventDefault(); moverVisor(e.key === "ArrowLeft" ? -1 : 1); }
      else if(e.key === "Home" || e.key === "End") { e.preventDefault(); visorI=e.key === "Home" ? 0 : visorFotos.length-1; pintarVisor(); }
    });
    marco.addEventListener("touchstart", (e) => {
      visorToque = e.touches.length === 1 ? {x:e.touches[0].clientX,y:e.touches[0].clientY} : null;
    }, {passive:true});
    marco.addEventListener("touchmove", (e) => { if(e.touches.length !== 1) visorToque=null; }, {passive:true});
    marco.addEventListener("touchcancel", () => { visorToque=null; }, {passive:true});
    marco.addEventListener("touchend", (e) => {
      if (!visorToque || e.touches.length || !e.changedTouches.length) { visorToque=null; return; }
      const t=e.changedTouches[0], dx=t.clientX-visorToque.x, dy=t.clientY-visorToque.y;
      visorToque=null;
      if(Math.abs(dx)>40 && Math.abs(dx)>Math.abs(dy)*1.4) moverVisor(dx<0?1:-1);
    }, {passive:true});
  }
  function abrirVisor(fotos, i, origen) {
    if (!fotos.length) return;
    if (!visor) crearVisor();
    if(visor.open) cerrarVisor();
    visorFotos=fotos; visorI=Math.max(0,Math.min(i,fotos.length-1)); visorOrigen=origen;
    visorVistas=new Set();
    const varias=fotos.length>1, miniaturas=$(".visor-miniaturas",visor);
    miniaturas.innerHTML=fotos.map((f,i)=>`<button type="button" class="visor-mini" data-indice="${i}" aria-label="Ir a imagen ${i+1}" aria-current="false"><img src="${esc(f.mini||f.url)}" alt="" loading="lazy"></button>`).join("");
    miniaturas.hidden=!varias;
    $$(".visor-nav",visor).forEach(b=>b.hidden=!varias);
    $(".visor-opciones",visor).hidden=!varias;
    visorOverflow=document.body.style.overflow;
    visor.showModal(); document.body.style.overflow="hidden";
    pintarVisor();
    $(".visor-cerrar",visor).focus({preventScroll:true});
  }
  function moverVisor(n) {
    if (!visor || !visor.open || visorFotos.length < 2) return;
    visorI = (visorI+n+visorFotos.length)%visorFotos.length; pintarVisor();
  }
  function fotoAleatoria() {
    if (!visor || !visor.open || visorFotos.length < 2) return;
    let candidatas = visorFotos.map((_,i)=>i).filter(i=>!visorVistas.has(i));
    if (!candidatas.length) {
      visorVistas = new Set([visorI]);
      candidatas = visorFotos.map((_,i)=>i).filter(i=>i!==visorI);
    }
    visorI = candidatas[Math.floor(Math.random()*candidatas.length)];
    pintarVisor();
  }
  function cerrarVisor() {
    if (!visor || !visor.open) return;
    visor.close(); document.body.style.overflow=visorOverflow; visorToque=null;
    if(visorOrigen && visorOrigen.isConnected) visorOrigen.focus({preventScroll:true});
    visorOrigen=null;
  }

  // ---------- Paneles / modales ----------
  const velo = $("#velo");
  let abierto = null;
  function abrir(el) {
    cerrarMenu();
    cerrar();
    abierto = el;
    el.classList.add("abierto");
    el.setAttribute("aria-hidden", "false");
    if (el.classList.contains("panel") || el.classList.contains("modal")) velo.classList.add("abierto");
    document.body.style.overflow = "hidden";
    const f = el.querySelector("input, select, button");
    setTimeout(() => f && f.focus(), 50);
  }
  function cerrar() {
    if (!abierto) return;
    abierto.classList.remove("abierto");
    abierto.setAttribute("aria-hidden", "true");
    velo.classList.remove("abierto");
    document.body.style.overflow = "";
    abierto = null;
  }
  velo.addEventListener("click", () => { cerrar(); cerrarMenu(); });
  $$("[data-cerrar]").forEach((b) => b.addEventListener("click", cerrar));
  $("#modalReserva").addEventListener("click", (e) => { if (e.target.id === "modalReserva") cerrar(); });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") { cerrar(); cerrarMenu(); } });

  // Menú móvil
  const nav = $("#navPrincipal"), btnMenu = $("#btnMenu"), btnCerrarMenu = $("#btnCerrarMenu");
  const menuMovil = window.matchMedia("(max-width:1100px)");
  function cerrarMenu() {
    const estabaAbierto = nav.classList.contains("abierto");
    const devolverFoco = estabaAbierto && nav.contains(document.activeElement);
    nav.classList.remove("abierto");
    document.body.classList.remove("menu-abierto");
    btnMenu.setAttribute("aria-expanded", "false");
    btnMenu.setAttribute("aria-label", "Abrir menú");
    if (!abierto) velo.classList.remove("abierto");
    if (devolverFoco && menuMovil.matches) btnMenu.focus({preventScroll:true});
  }
  btnMenu.addEventListener("click", () => {
    if (nav.classList.contains("abierto")) { cerrarMenu(); return; }
    if (!menuMovil.matches) return;
    cerrar();
    document.body.classList.add("menu-abierto");
    nav.classList.add("abierto");
    btnMenu.setAttribute("aria-expanded", "true");
    btnMenu.setAttribute("aria-label", "Cerrar menú");
    velo.classList.add("abierto");
    btnCerrarMenu.focus({preventScroll:true});
  });
  btnCerrarMenu.addEventListener("click", cerrarMenu);
  nav.addEventListener("click", e => { if (e.target.closest("a")) cerrarMenu(); });
  menuMovil.addEventListener("change", cerrarMenu);


  // Toast
  let tt;
  function toast(msg) { const t = $("#toast"); t.textContent = msg; t.classList.add("ver"); clearTimeout(tt); tt = setTimeout(() => t.classList.remove("ver"), 3200); }

  // Idioma (marcador)
  $("#btnIdioma").addEventListener("click", () => toast("English version coming soon · Versión en inglés próximamente."));

  // ---------- Agenda ----------
  let calRef = new Date(HOY.getFullYear(), HOY.getMonth(), 1);
  let calSel = new Date(HOY);
  function renderCal() {
    $("#calMes").textContent = `${MESES[calRef.getMonth()]} ${calRef.getFullYear()}`;
    const ini = (calRef.getDay() + 6) % 7; // semana parte el lunes
    const dias = new Date(calRef.getFullYear(), calRef.getMonth() + 1, 0).getDate();
    let h = ["Lu", "Ma", "Mi", "Ju", "Vi", "Sá", "Do"].map((x) => `<span class="dia-sem">${x}</span>`).join("");
    h += "<span></span>".repeat(ini);
    for (let i = 1; i <= dias; i++) {
      const f = new Date(calRef.getFullYear(), calRef.getMonth(), i);
      const cls = [
        iso(f) === iso(HOY) && "hoy",
        iso(f) === iso(calSel) && "sel",
        actividadesDel(f).length && "con-evento",
        estaCerrado(f) && "cerrado"
      ].filter(Boolean).join(" ");
      h += `<button type="button" class="${cls}" data-dia="${iso(f)}" aria-label="${fmt(f)}">${i}</button>`;
    }
    $("#cal").innerHTML = h;
    renderListaDia();
  }
  function renderListaDia() {
    const f = calSel;
    const acts = actividadesDel(f), expos = exposDel(f);
    let h = `<h3>${DIAS[f.getDay()]} ${fmt(f)}</h3>`;
    if (estaCerrado(f)) h += `<p class="vacio">El centro permanece cerrado este día.</p>`;
    else if (!acts.length && !expos.length) h += `<p class="vacio">${f.getDay() === 1 ? "Los lunes las salas de exposición están cerradas." : "No hay actividades programadas este día."}</p>`;
    h += acts.map((a) => `<div class="item-agenda${a.hora ? "" : " sin-hora"}">${a.hora ? `<span class="hora">${esc(a.hora)}</span>` : ""}<div><b>${esc(a.titulo)}</b><small>${esc(a.tipo)}${a.lugar ? " · " + esc(a.lugar) : ""}</small><br>
      <a href="/actividad/${a.id}" style="font-size:.82rem;font-weight:700">Ver más</a>${TICKETS_HABILITADOS && a.inscripcion ? ` · <button type="button" data-reservar="act:${a.id}" data-fecha="${iso(f)}">Inscribirme</button>` : ""}</div></div>`).join("");
    if (expos.length) h += `<h3 style="margin-top:20px">Exposiciones abiertas</h3>` + expos.map((e) => `<div class="item-agenda"><span class="hora" style="font-size:1rem">10–19</span><div><b>${esc(e.titulo)}</b><small>${esc(e.sala)}</small><br>
      <a href="/exposicion/${e.id}" style="font-size:.82rem;font-weight:700">Ver más</a>${TICKETS_HABILITADOS && e.reserva ? ` · <button type="button" data-reservar="expo:${e.id}" data-fecha="${iso(f)}">Reservar</button>` : ""}</div></div>`).join("");
    $("#calLista").innerHTML = h;
    // El botón «Deseo reservar» lleva la fecha elegida a /agendar (si no es pasada).
    $("#btnReservarEspacio").href = f >= HOY ? `agendar/?fecha=${iso(f)}` : "agendar/";
  }
  $("#cal").addEventListener("click", (e) => { const b = e.target.closest("[data-dia]"); if (b) { calSel = d(b.dataset.dia); renderCal(); } });
  $("#calPrev").addEventListener("click", () => { calRef.setMonth(calRef.getMonth() - 1); renderCal(); });
  $("#calNext").addEventListener("click", () => { calRef.setMonth(calRef.getMonth() + 1); renderCal(); });
  $("#btnAgenda").addEventListener("click", () => { renderCal(); abrir($("#panelAgenda")); });

  // ---------- Tickets ----------
  let tickets = store.get("ccpm_tickets", []);
  function guardarTickets() { store.set("ccpm_tickets", tickets); $("#contTickets").textContent = tickets.length; }
  function renderTickets() {
    const el = $("#listaTickets");
    if (!tickets.length) { el.innerHTML = `<div class="vacio"><div class="via-mini"></div><p>Aún no tienes tickets.</p><p style="font-size:.85rem;margin-top:6px">Reserva en exposiciones o actividades con cupos.</p></div>`; return; }
    el.innerHTML = tickets.slice().reverse().map((t) => `<div class="ticket">
      <b>${esc(t.titulo)}</b>
      <small>${esc(t.fechaTxt)} · ${esc(t.hora)} · ${t.cant} entrada${t.cant > 1 ? "s" : ""}</small>
      <small>${esc(t.lugar)} · A nombre de ${esc(t.nombre)}</small>
      <div class="codigo">CÓDIGO ${esc(t.codigo)}</div>
      <div class="t-acc"><button type="button" data-descargar="${t.codigo}">Descargar</button><button type="button" data-anular="${t.codigo}">Anular</button></div>
    </div>`).join("");
  }
  $("#btnTickets").addEventListener("click", () => { renderTickets(); abrir($("#panelTickets")); });
  $("#listaTickets").addEventListener("click", (e) => {
    const an = e.target.closest("[data-anular]"), de = e.target.closest("[data-descargar]");
    if (an) { tickets = tickets.filter((t) => t.codigo !== an.dataset.anular); guardarTickets(); renderTickets(); toast("Ticket anulado."); }
    if (de) {
      const t = tickets.find((x) => x.codigo === de.dataset.descargar);
      const txt = `CENTRO CULTURAL PRIMERO DE MAYO\n★ TICKET ★\n\n${t.titulo}\n${t.fechaTxt} · ${t.hora}\n${t.lugar}\nEntradas: ${t.cant}\nNombre: ${t.nombre}\nCódigo: ${t.codigo}\n`;
      const a = document.createElement("a");
      a.href = URL.createObjectURL(new Blob([txt], { type: "text/plain" }));
      a.download = `ticket-${t.codigo}.txt`;
      a.click();
      setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    }
  });

  // ---------- Reserva ----------
  let enReserva = null;
  document.addEventListener("click", (e) => {
    const b = e.target.closest("[data-reservar]");
    if (!b || !TICKETS_HABILITADOS) return;
    const [tipo, id] = b.dataset.reservar.split(":");
    const item = tipo === "expo" ? EXPOS.find((x) => x.id === id) : ACTIVIDADES.find((x) => x.id === id);
    enReserva = { tipo, item };
    $("#tituloReserva").textContent = tipo === "expo" ? "Reserva" : "Inscripción";
    $("#subReserva").textContent = item.titulo;
    // Fechas disponibles
    const fechas = [];
    if (tipo === "act" && item.dia) fechas.push(d(item.dia));
    else {
      const f = new Date(Math.max(HOY, tipo === "expo" ? d(item.desde) : HOY));
      const fin = tipo === "expo" ? d(item.hasta) : new Date(HOY.getFullYear(), HOY.getMonth() + 2, 0);
      while (fechas.length < 14 && f <= fin) {
        const ok = tipo === "expo" ? exposDel(f).includes(item) : actividadesDel(f).includes(item);
        if (ok) fechas.push(new Date(f));
        f.setDate(f.getDate() + 1);
      }
    }
    $("#rFecha").innerHTML = fechas.map((f) => `<option value="${iso(f)}"${b.dataset.fecha === iso(f) ? " selected" : ""}>${DIAS[f.getDay()]} ${fmt(f)}</option>`).join("");
    const horas = tipo === "expo" ? ["10:00", "11:30", "13:00", "14:30", "16:00", "17:30"] : [item.hora || "Por confirmar"];
    $("#rHora").innerHTML = horas.map((h) => `<option>${h}</option>`).join("");
    $("#reservaMsg").classList.add("oculto");
    abrir($("#modalReserva"));
  });

  const emailOk = (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
  $("#formReserva").addEventListener("submit", (e) => {
    e.preventDefault();
    if (!TICKETS_HABILITADOS) return;
    const nombre = $("#rNombre").value.trim(), email = $("#rEmail").value.trim(), msg = $("#reservaMsg");
    if (!nombre || !emailOk(email) || !$("#rFecha").value) {
      msg.textContent = !$("#rFecha").value ? "No hay fechas disponibles para esta reserva." : "Completa tu nombre y un email válido.";
      msg.classList.remove("oculto"); return;
    }
    const f = d($("#rFecha").value), it = enReserva.item;
    const codigo = "PM-" + Math.random().toString(36).slice(2, 8).toUpperCase();
    tickets.push({ codigo, titulo: it.titulo, fecha: iso(f), fechaTxt: `${DIAS[f.getDay()]} ${fmt(f)}`, hora: $("#rHora").value, lugar: it.sala || it.lugar, cant: Number($("#rCant").value), nombre, email });
    guardarTickets();
    cerrar();
    e.target.reset();
    toast(`¡Listo! Tu ticket ${codigo} quedó guardado en «Mis tickets».`);
  });

  // ---------- Newsletter / contacto ----------
  // Envía un formulario a la API del servidor (PHP). Devuelve { ok, error? }.
  async function enviarApi(url, datos) {
    try {
      const r = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(datos) });
      const j = await r.json().catch(() => ({}));
      return r.ok && j.ok ? j : { ok: false, error: j.error || "No pudimos enviar. Intenta de nuevo en unos minutos." };
    } catch (err) { return { ok: false, error: "No pudimos conectar con el servidor. Revisa tu conexión." }; }
  }
  $("#formNews").addEventListener("submit", async (e) => {
    e.preventDefault();
    const n = $("#nNombre").value.trim(), m = $("#nEmail").value.trim(), out = $("#newsMsg"), btn = e.target.querySelector("button");
    out.classList.remove("oculto");
    if (!n || !emailOk(m)) { out.textContent = "Ingresa tu nombre y un email válido."; return; }
    btn.disabled = true; out.textContent = "Enviando…";
    const r = await enviarApi("api/newsletter.php", { nombre: n, email: m, sitio_web: $("#nWeb").value });
    btn.disabled = false;
    if (!r.ok) { out.textContent = r.error; return; }
    out.textContent = r.ya ? `${m} ya estaba suscrito. ¡Gracias, ${n}!` : `¡Gracias, ${n}! Te enviamos un correo de bienvenida con la cartelera a ${m}. Revisa también spam.`;
    e.target.reset();
  });
  app.addEventListener("submit", (e) => {
    if (e.target.id !== "formContacto") return;
    e.preventDefault();
    const out = $("#contactoMsg");
    out.classList.remove("oculto");
    if (!$("#cNombre").value.trim() || !emailOk($("#cEmail").value.trim()) || !$("#cMsg").value.trim()) { out.textContent = "Completa todos los campos obligatorios con un email válido."; return; }
    const btn = e.target.querySelector("button[type=submit]");
    btn.disabled = true; out.textContent = "Enviando…";
    enviarApi("api/contacto.php", { nombre: $("#cNombre").value.trim(), email: $("#cEmail").value.trim(), motivo: $("#cMotivo").value, mensaje: $("#cMsg").value.trim(), sitio_web: $("#cWeb").value })
      .then((r) => { btn.disabled = false; out.textContent = r.ok ? "Mensaje enviado. Te responderemos pronto a tu correo." : r.error; if (r.ok) e.target.reset(); });
  });

  // ---------- Buscador ----------
  const INDICE = [
    ...EXPOS.map((e) => ({ t: e.titulo, s: e.sub + " " + e.desc, h: `/exposicion/${e.id}`, c: "Exposición" })),
    ...ACTIVIDADES.map((a) => ({ t: a.titulo, s: a.tipo + " " + a.desc + " " + (a.lugar || ""), h: `/actividad/${a.id}`, c: a.tipo })),
    ...NOTICIAS.map((n) => ({ t: n.titulo, s: n.bajada, h: `/noticia/${n.id}`, c: "Noticia" })),
    ...EDUCACION.map((x) => ({ t: x.titulo, s: x.desc, h: rutaEducacion(x), c: "Educación" })),
    ...(TIENDA_HABILITADA ? TIENDAS.map((x) => ({ t: x.titulo, s: x.desc, h: "#/tiendas", c: "Tienda" })) : []),
    { t: "Contacto", s: "escríbenos mensaje correo", h: "#/contacto", c: "Página" },
    { t: "Dirección y cómo llegar", s: "visítanos dirección 1 de mayo 147 san bernardo mapa ubicación", h: "#/centro", c: "Página" },
    { t: "Solicitar un espacio", s: "agendar reservar sala espacio arriendo", h: "agendar/", c: "Página" },
    { t: "Arriendo de espacios", s: "salas arriendo explanada", h: "#/arriendo", c: "Página" }
  ];
  const norm = (s) => s.toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, "");
  $("#btnBuscar").addEventListener("click", () => { cerrarMenu(); abrir($("#buscador")); $("#qBuscar").value = ""; $("#resultados").innerHTML = ""; });
  $("#qBuscar").addEventListener("input", (e) => {
    const q = norm(e.target.value.trim());
    if (q.length < 2) { $("#resultados").innerHTML = ""; return; }
    const r = INDICE.filter((x) => norm(x.t + " " + x.s).includes(q));
    $("#resultados").innerHTML = r.length ? r.map((x) => `<a href="${x.h}"><b>${esc(x.t)}</b><small>${esc(x.c)}</small></a>`).join("") : `<p style="opacity:.7">Sin resultados para «${esc(e.target.value)}».</p>`;
  });
  $("#resultados").addEventListener("click", (e) => { if (e.target.closest("a")) cerrar(); });

  // ---------- Inicio ----------
  $("#anio").textContent = HOY.getFullYear();
  // Ocultar por defecto las interfaces de tickets y reservas hasta su habilitación.
  ["btnTickets", "panelTickets", "modalReserva"].forEach((id) => { document.getElementById(id).hidden = !TICKETS_HABILITADOS; });
  $$("[data-tienda]").forEach((el) => { el.hidden = !TIENDA_HABILITADA; });
  guardarTickets();
  render();
})();
