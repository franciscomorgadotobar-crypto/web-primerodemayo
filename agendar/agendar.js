/* Solicitud de agendamiento — Centro Cultural Primero de Mayo
   Disponibilidad = eventos publicados (../datos-agenda.js) + solicitudes APROBADAS (api/disponibilidad.php).
   Las solicitudes pendientes no bloquean: solo bloquea la aprobación del centro. */
(function () {
  "use strict";
  const $ = (s) => document.querySelector(s);
  const esc = (t) => String(t).replace(/[&<>"']/g, (m) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[m]));
  const MESES = ["enero","febrero","marzo","abril","mayo","junio","julio","agosto","septiembre","octubre","noviembre","diciembre"];
  const DIAS = ["domingo","lunes","martes","miércoles","jueves","viernes","sábado"];
  const pad = (n) => String(n).padStart(2, "0");
  const iso = (f) => `${f.getFullYear()}-${pad(f.getMonth() + 1)}-${pad(f.getDate())}`;
  const d = (s) => { const [y, m, dd] = s.split("-").map(Number); return new Date(y, m - 1, dd); };
  const fmt = (f) => `${DIAS[f.getDay()]} ${f.getDate()} de ${MESES[f.getMonth()]} de ${f.getFullYear()}`;
  const min = (h) => { const [a, b] = h.split(":").map(Number); return a * 60 + (b || 0); };

  const API = "api/";
  const REFRESCO_MS = 30000;
  const BLOQUES = [
    { id: "manana", nombre: "Mañana", desde: "09:00", hasta: "13:00" },
    { id: "tarde", nombre: "Tarde", desde: "14:00", hasta: "18:00" },
    { id: "noche", nombre: "Noche", desde: "19:00", hasta: "22:00" }
  ];
  const DATOS = window.CCPM_AGENDA || { actividades: [], cerrados: [] };

  const HOY = new Date(); HOY.setHours(0, 0, 0, 0);
  const PRIMERO = new Date(HOY); PRIMERO.setDate(PRIMERO.getDate() + 1); // desde mañana
  const ULTIMO = new Date(HOY); ULTIMO.setMonth(ULTIMO.getMonth() + 6);   // hasta 6 meses

  let mesRef = new Date(PRIMERO.getFullYear(), PRIMERO.getMonth(), 1);
  let fechaSel = null, bloquesSel = new Set(), verificacion = null;
  let aprobadas = {};        // "AAAA-MM-DD" -> Set(bloques)
  let apiOk = false;

  // ---------- Disponibilidad ----------
  function bloquesDeEvento(a) {
    if (!a.hora) return BLOQUES.map((b) => b.id); // sin hora: ocupa el día
    const ini = min(a.hora), fin = a.horaFin ? min(a.horaFin) : ini + 120;
    return BLOQUES.filter((b) => ini < min(b.hasta) && fin > min(b.desde)).map((b) => b.id);
  }
  const cerrado = (f) => DATOS.cerrados.includes(`${pad(f.getMonth() + 1)}-${pad(f.getDate())}`);
  const fueraDeRango = (f) => f < PRIMERO || f > ULTIMO;
  function ocupados(f) {
    const k = iso(f), s = new Set(aprobadas[k] || []);
    DATOS.actividades.filter((a) => !a.externa && a.dia === k).forEach((a) => bloquesDeEvento(a).forEach((b) => s.add(b)));
    return s;
  }
  function motivoOcupado(f, bloque) {
    const k = iso(f);
    const ev = DATOS.actividades.find((a) => !a.externa && a.dia === k && bloquesDeEvento(a).includes(bloque));
    return ev ? "Evento del centro" : "Reservado";
  }

  async function cargarMes(silencioso) {
    const desde = new Date(mesRef.getFullYear(), mesRef.getMonth(), 1);
    const hasta = new Date(mesRef.getFullYear(), mesRef.getMonth() + 1, 0);
    const estado = $("#agEstado");
    if (!silencioso) { estado.textContent = "Revisando disponibilidad…"; estado.classList.remove("error"); }
    try {
      const r = await fetch(`${API}disponibilidad.php?desde=${iso(desde)}&hasta=${iso(hasta)}`, { cache: "no-store" });
      const j = await r.json();
      if (!r.ok || !j.ok) throw new Error(j.error || "Error");
      for (const k of Object.keys(aprobadas)) if (k.slice(0, 7) === iso(desde).slice(0, 7)) delete aprobadas[k];
      j.ocupados.forEach((o) => { (aprobadas[o.fecha] = aprobadas[o.fecha] || new Set()).add(o.bloque); });
      apiOk = true;
      const h = new Date();
      estado.textContent = `Disponibilidad actualizada a las ${pad(h.getHours())}:${pad(h.getMinutes())}.`;
      estado.classList.remove("error");
    } catch (e) {
      apiOk = false;
      estado.textContent = "No pudimos revisar la disponibilidad en este momento. Intenta de nuevo en unos minutos.";
      estado.classList.add("error");
    }
    pintarCal();
    pintarBloques();
  }

  // ---------- Calendario ----------
  function pintarCal() {
    $("#agMes").textContent = `${MESES[mesRef.getMonth()]} ${mesRef.getFullYear()}`;
    const ini = (mesRef.getDay() + 6) % 7;
    const dias = new Date(mesRef.getFullYear(), mesRef.getMonth() + 1, 0).getDate();
    let h = ["Lu", "Ma", "Mi", "Ju", "Vi", "Sá", "Do"].map((x) => `<span class="dia-sem">${x}</span>`).join("") + "<span></span>".repeat(ini);
    for (let i = 1; i <= dias; i++) {
      const f = new Date(mesRef.getFullYear(), mesRef.getMonth(), i);
      const k = iso(f);
      const nOc = ocupados(f).size;
      const bloqueado = fueraDeRango(f) || cerrado(f) || nOc === BLOQUES.length;
      let cls = fueraDeRango(f) || cerrado(f) ? "" : nOc === 0 ? "libre" : nOc < BLOQUES.length ? "parcial" : "ocupado";
      if (fechaSel === k) cls += " sel";
      const etiqueta = `${fmt(f)}${cerrado(f) ? ", centro cerrado" : fueraDeRango(f) ? ", no disponible" : nOc === BLOQUES.length ? ", ocupado" : nOc ? ", disponibilidad parcial" : ", disponible"}`;
      h += `<button type="button" class="${cls.trim()}" data-dia="${k}" ${bloqueado ? "disabled" : ""} aria-label="${etiqueta}" aria-pressed="${fechaSel === k}">${i}</button>`;
    }
    $("#agCal").innerHTML = h;
    const primerMes = new Date(PRIMERO.getFullYear(), PRIMERO.getMonth(), 1);
    const ultimoMes = new Date(ULTIMO.getFullYear(), ULTIMO.getMonth(), 1);
    $("#agPrev").disabled = mesRef <= primerMes;
    $("#agNext").disabled = mesRef >= ultimoMes;
  }

  function pintarBloques() {
    const caja = $("#agBloques");
    if (!fechaSel) { caja.hidden = true; return; }
    const f = d(fechaSel), oc = ocupados(f);
    for (const b of bloquesSel) if (oc.has(b)) bloquesSel.delete(b); // se ocupó mientras miraba
    caja.hidden = false;
    $("#agFechaTxt").textContent = fmt(f);
    $("#agBloquesLista").innerHTML = BLOQUES.map((b) => {
      const ocu = oc.has(b.id);
      return `<button type="button" class="ag-bloque" role="checkbox" data-bloque="${b.id}" aria-checked="${bloquesSel.has(b.id)}" ${ocu ? "disabled" : ""}>
        <span><b>${b.nombre}</b><small>${b.desde} a ${b.hasta} h</small></span>
        <span class="ag-tag">${ocu ? esc(motivoOcupado(f, b.id)) : bloquesSel.has(b.id) ? "✓ Seleccionado" : "Disponible"}</span></button>`;
    }).join("");
    pintarElegido();
  }

  const modoSerie = () => $("#agModo").value === "serie";
  let jornadaId = 0;
  let ultimoEnvio = null;
  function leerJornadas() {
    return Array.from($("#agJornadas").children, (fila) => ({
      fecha: fila.querySelector('[data-j="fecha"]').value,
      inicio: fila.querySelector('[data-j="inicio"]').value,
      fin: fila.querySelector('[data-j="fin"]').value
    }));
  }
  function agregarJornada(copiar = true) {
    const lista = $("#agJornadas");
    if (lista.children.length >= 20) return;
    const n = ++jornadaId;
    const previo = leerJornadas().pop();
    const f = document.createElement("fieldset");
    f.className = "form-grid";
    f.innerHTML = `<legend>Jornada</legend>
      <div class="campo ancho"><label for="agJ${n}F">Fecha</label><input id="agJ${n}F" type="date" data-j="fecha" min="${iso(PRIMERO)}" max="${iso(ULTIMO)}"></div>
      <div class="campo"><label for="agJ${n}I">Desde</label><input id="agJ${n}I" type="time" data-j="inicio" min="09:00" max="22:00"></div>
      <div class="campo"><label for="agJ${n}T">Hasta</label><input id="agJ${n}T" type="time" data-j="fin" min="09:00" max="22:00"></div>
      <p class="ancho"><button type="button" class="btn btn-borde">Quitar jornada</button></p>`;
    if (copiar && previo) {
      f.querySelector('[data-j="inicio"]').value = previo.inicio;
      f.querySelector('[data-j="fin"]').value = previo.fin;
    }
    f.querySelector("button").addEventListener("click", () => { f.remove(); revisarJornadas(); $("#agAgregar").focus(); });
    lista.append(f);
    revisarJornadas();
    return f.querySelector('[data-j="fecha"]');
  }
  function revisarJornadas() {
    const filas = $("#agJornadas").children;
    Array.from(filas).forEach((f, i) => {
      f.querySelector("legend").textContent = "Jornada " + (i + 1);
      f.querySelector("button").disabled = filas.length <= 2;
    });
    $("#agAgregar").disabled = filas.length >= 20;
    pintarElegido();
  }
  $("#agModo").addEventListener("change", () => {
    const serie = modoSerie();
    $("#agSerie").hidden = !serie;
    $("#agUnDia").hidden = serie;
    if (serie && !$("#agJornadas").children.length) {
      agregarJornada(false);
      agregarJornada(false);
    }
    pintarElegido();
  });
  $("#agAgregar").addEventListener("click", () => agregarJornada()?.focus());
  $("#agJornadas").addEventListener("input", pintarElegido);
  function pintarElegido() {
    const el = $("#agElegido");
    if (modoSerie()) {
      const lista = leerJornadas();
      const n = lista.filter((j) => j.fecha && j.inicio && j.fin).length;
      el.textContent = n + " de " + lista.length + " jornadas completas.";
      el.classList.toggle("vacio", n < 2);
      return;
    }
    if (fechaSel && bloquesSel.size) {
      el.textContent = `${fmt(d(fechaSel))} · ${horariosTxt([...bloquesSel])}`;
      el.classList.remove("vacio");
    } else {
      el.textContent = fechaSel ? "Elige uno o más horarios para la fecha seleccionada." : "Aún no eliges fecha y horario.";
      el.classList.add("vacio");
    }
  }

  $("#agCal").addEventListener("click", (e) => {
    const b = e.target.closest("[data-dia]");
    if (!b || b.disabled) return;
    if (fechaSel !== b.dataset.dia) bloquesSel.clear();
    fechaSel = b.dataset.dia;
    pintarCal(); pintarBloques();
    if (window.innerWidth < 900) $("#agBloques").scrollIntoView({ behavior: "smooth", block: "start" });
  });
  $("#agBloquesLista").addEventListener("click", (e) => {
    const b = e.target.closest("[data-bloque]");
    if (!b || b.disabled) return;
    if (bloquesSel.has(b.dataset.bloque)) bloquesSel.delete(b.dataset.bloque); else bloquesSel.add(b.dataset.bloque);
    pintarBloques();
  });
  $("#agPrev").addEventListener("click", () => { mesRef.setMonth(mesRef.getMonth() - 1); cargarMes(); });
  $("#agNext").addEventListener("click", () => { mesRef.setMonth(mesRef.getMonth() + 1); cargarMes(); });

  function horariosTxt(ids) { return BLOQUES.filter(b => ids.includes(b.id)).map(b => `${b.nombre} (${b.desde} a ${b.hasta} h)`).join(" · "); }
  async function cargarVerificacion() {
    verificacion = null;
    const casilla = $("#agHumano");
    casilla.checked = false;
    casilla.disabled = true;
    $("#agVerEstado").textContent = "Cargando…";
    $("#agVerActualizar").hidden = true;
    try {
      const r = await fetch(API + "verificacion.php", {cache:"no-store"});
      const x = await r.json();
      if (!r.ok || !x.ok || !x.token) throw Error();
      verificacion = x.token;
      casilla.disabled = false;
      $("#agVerEstado").textContent = "";
    } catch (_) {
      $("#agVerEstado").textContent = "No se pudo cargar la verificación.";
      $("#agVerActualizar").hidden = false;
    }
  }
  $("#agVerActualizar").addEventListener("click", cargarVerificacion);
  function cerrarConfirmacion() {
    $("#agOk").hidden = true;
    $("#agForm").hidden = false;
    $("#agForm").reset();
    $("#agMsg").classList.add("oculto");
    bloquesSel.clear(); fechaSel = null;
    $("#agModo").value = "dia";
    $("#agJornadas").replaceChildren();
    ultimoEnvio = null;
    $("#agModo").dispatchEvent(new Event("change"));
    pintarCal(); pintarBloques(); pintarElegido();
    cargarVerificacion();
    $("#agCal").scrollIntoView({behavior:"smooth",block:"center"});
  }
  $("#agCerrarOk").addEventListener("click", cerrarConfirmacion);
  document.querySelectorAll("[data-ag-cerrar]").forEach(b => b.addEventListener("click", cerrarConfirmacion));

  // ---------- Envío ----------
  const emailOk = (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
  const telOk = (v) => (v.match(/\d/g) || []).length >= 8;
  function aviso(t) { const m = $("#agMsg"); m.textContent = t; m.classList.remove("oculto"); m.scrollIntoView({ behavior: "smooth", block: "center" }); }

  $("#agForm").addEventListener("submit", async (e) => {
    e.preventDefault();
    const datos = {
      fecha: fechaSel, bloques: BLOQUES.filter(b => bloquesSel.has(b.id)).map(b => b.id),
      acepto: $("#agAcepto").checked, humano: $("#agHumano").checked, verificacion: verificacion,
      nombre: $("#agNombre").value.trim(), email: $("#agEmail").value.trim(), telefono: $("#agTel").value.trim(),
      tipo: $("#agTipo").value, motivo: $("#agMotivo").value.trim(), sitio_web: $("#agWeb").value
    };
    if (modoSerie()) {
      datos.jornadas = leerJornadas();
      if (datos.jornadas.some(j => !j.fecha || !j.inicio || !j.fin || j.inicio >= j.fin)) return aviso("Completa la fecha y el horario de todas las jornadas.");
      if (new Set(datos.jornadas.map(j => j.fecha)).size !== datos.jornadas.length) return aviso("Cada fecha puede aparecer solo una vez.");
      for (const j of datos.jornadas) {
        if (fueraDeRango(d(j.fecha)) || cerrado(d(j.fecha))) return aviso("El centro no recibe solicitudes para el " + fmt(d(j.fecha)) + ".");
        if (!BLOQUES.some(b => j.inicio >= b.desde && j.inicio < b.hasta) || !BLOQUES.some(b => j.fin > b.desde && j.fin <= b.hasta)) {
          return aviso("El horario del " + fmt(d(j.fecha)) + " está fuera de los bloques del centro.");
        }
        if (BLOQUES.some(b => j.inicio < b.hasta && j.fin > b.desde && ocupados(d(j.fecha)).has(b.id))) {
          return aviso("El horario del " + fmt(d(j.fecha)) + " ya no está disponible.");
        }
      }
      const firma = JSON.stringify([datos.jornadas, datos.nombre, datos.email, datos.telefono, datos.tipo, datos.motivo]);
      if (ultimoEnvio?.firma !== firma) ultimoEnvio = { firma, clave: crypto.randomUUID() };
      datos.envio = ultimoEnvio.clave;
    } else if (!apiOk || !datos.fecha || !datos.bloques.length) return aviso("Elige una fecha y uno o más horarios disponibles en el calendario.");
    if (datos.nombre.length < 3) return aviso("Escribe tu nombre y apellido.");
    if (!emailOk(datos.email)) return aviso("Escribe un correo válido.");
    if (!telOk(datos.telefono)) return aviso("Escribe un teléfono válido (al menos 8 dígitos).");
    if (!datos.tipo) return aviso("Selecciona el tipo de actividad.");
    if (datos.motivo.length < 10) return aviso("Cuéntanos el motivo de la solicitud (mínimo 10 caracteres).");
    if (!$("#agAcepto").checked) return aviso("Debes aceptar el uso de tus datos para responder la solicitud.");

    if (!datos.humano || !verificacion) return aviso("Marca la casilla No soy un robot.");
    const btn = $("#agEnviar");
    btn.disabled = true; btn.textContent = "Enviando…";
    $("#agMsg").classList.add("oculto");
    try {
      const r = await fetch(`${API}solicitar.php`, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(datos) });
      const j = await r.json().catch(() => ({}));
      if (!r.ok || !j.ok) {
        if (j.codigo === "ocupado") { await cargarMes(true); await cargarVerificacion(); return aviso(j.error || "Uno de los horarios elegidos ya no está disponible. Revisa tu selección."); }
        await cargarVerificacion();
        return aviso(j.error || "No pudimos enviar tu solicitud. Intenta de nuevo en unos minutos.");
      }
      $("#agOkTxt").textContent = datos.jornadas
        ? `Recibimos una sola solicitud (N° ${j.id}) con ${datos.jornadas.length} jornadas.`
        : `Recibimos tu solicitud N° ${j.id} para el ${fmt(d(datos.fecha))}: ${horariosTxt(datos.bloques)}.`;
      bloquesSel.clear(); pintarBloques();
      $("#agForm").hidden = true;
      $("#agOk").hidden = false;
      $("#agOk").scrollIntoView({ behavior: "smooth", block: "center" });
    } catch (err) {
      await cargarVerificacion();
      aviso("No pudimos conectar con el servidor. Revisa tu conexión e intenta de nuevo.");
    } finally {
      btn.disabled = false; btn.textContent = "Enviar solicitud";
    }
  });

  // ---------- Inicio ----------
  $("#anio").textContent = HOY.getFullYear();
  const pedida = new URLSearchParams(location.search).get("fecha");
  if (pedida && /^\d{4}-\d{2}-\d{2}$/.test(pedida)) {
    const f = d(pedida);
    if (!fueraDeRango(f) && !cerrado(f)) { fechaSel = pedida; mesRef = new Date(f.getFullYear(), f.getMonth(), 1); }
  }
  pintarElegido();
  cargarMes();
  cargarVerificacion();
  setInterval(() => { if (!document.hidden) cargarMes(true); }, REFRESCO_MS);
  document.addEventListener("visibilitychange", () => { if (!document.hidden) cargarMes(true); });
})();
