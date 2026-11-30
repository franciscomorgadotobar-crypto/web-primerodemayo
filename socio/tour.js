/* Tutorial guiado del panel «Soy socio».
   - Se abre solo cuando la persona tiene partes asignadas (body[data-tour]); se asignan en Usuarios y permisos.
   - También se abre a voluntad con «Tutorial guiado» en el menú.
   - Recorre varias páginas: el avance se guarda en sessionStorage y al terminar se registra en tour.php. */
(function () {
  'use strict';
  var B = document.body;
  var ROL = B.dataset.rol || 'socio';
  var GESTOR = ROL === 'admin' || ROL === 'editor';
  var PARTES = window.CCPM_TOUR_PARTES || [];
  var CLAVE = 'ccpmTour';

  /* Pasos. p = página (archivo y parámetros que deben coincidir; vacío = cualquier página).
     s = elemento a destacar (si no está, el paso se muestra al centro).
     x = texto, o {g: para administrador/editor, s: para socio colaborador}.
     dyn + desde = página que se abre siguiendo el primer enlace que calce con «desde» (p. ej. la primera solicitud). */
  var RECORRIDO = {
    inicio: [
      { p: 'solicitudes.php', t: 'Te damos la bienvenida a «Soy socio»',
        x: 'Este es el panel privado del Centro Cultural Primero de Mayo. En pocos minutos te mostramos cada sección.<br><br>Usa <b>Siguiente</b> o las flechas del teclado. Puedes salir cuando quieras y retomarlo desde <b>Tutorial guiado</b> en el menú.' },
      { p: 'solicitudes.php', s: '.sidebar', t: 'El menú',
        x: 'Desde aquí llegas a todas las secciones. Solo aparecen las que tu rol permite usar.' },
      { p: 'solicitudes.php', s: '.sideBottom', t: 'Tu nombre y tu rol',
        x: 'Abajo del menú ves con qué cuenta entraste y su rol: <b>Administrador</b>, <b>Editor</b> o <b>Socio colaborador</b>. El rol define lo que puedes hacer en cada sección.' },
      { p: 'solicitudes.php', s: '.top .btnline', t: 'Ver el sitio público',
        x: 'Abre culturasanbernardo.cl en otra pestaña para revisar cómo se ve lo publicado.' },
      { p: 'solicitudes.php', s: '[data-tour="ayuda"]', t: 'Ayuda siempre a mano',
        x: '<b>Tutorial guiado</b> repite este recorrido completo o solo la parte que elijas. <b>Manual en PDF</b> abre la guía completa para leer o imprimir.' },
      { p: 'solicitudes.php', s: '.sidebar a[href="cuenta.php"]', t: 'Mi cuenta',
        x: 'Aquí cambias tu contraseña. Si la olvidas, usa «¿Olvidaste tu contraseña?» en la pantalla de ingreso y te llegará un enlace por correo.' },
      { p: 'solicitudes.php', s: '.sidebar form button', t: 'Cerrar sesión',
        x: 'Cierra la sesión al terminar, sobre todo en computadores compartidos. Si pasas 2 horas sin actividad, se cierra sola.' }
    ],
    solicitudes: [
      { p: 'solicitudes.php', s: '.pageHeading', t: 'Solicitudes de espacios',
        x: 'Aquí llega lo que las personas piden desde <b>culturasanbernardo.cl/agendar</b>. Solo las solicitudes <b>aprobadas</b> ocupan el horario en la web; las pendientes no lo bloquean.' },
      { p: 'solicitudes.php', s: '.stats', t: 'Resumen',
        x: 'Cuántas hay pendientes de revisar, cuántas esperan respuesta de la persona, las aprobadas próximas y el total recibido.' },
      { p: 'solicitudes.php', s: '.sidebar a[href="solicitudes.php"]', t: 'Aviso en el menú',
        x: 'El número junto a «Solicitudes de espacios» indica cuántas pendientes hay. Lo ves desde cualquier página del panel.' },
      { p: 'solicitudes.php', s: '.filtros', t: 'Filtros por estado',
        x: '<b>Por resolver</b> junta las pendientes, las que esperan información y las que tienen otra fecha propuesta. Usa <b>Todas</b> para buscar en el historial completo.' },
      { p: 'solicitudes.php', s: '.tablewrap, .mainContent .note', t: 'Listado',
        x: 'Haz clic en el número o en la fecha para abrir la ficha. Si aparece <b>⚠</b>, hay otra solicitud para el mismo día y horario.' },
      { p: 'solicitud.php', dyn: true, desde: '.tablewrap a.fila', s: 'dl.ficha', t: 'Ficha de la solicitud',
        x: 'Datos de quien solicita: nombre, correo, teléfono, tipo de actividad y motivo. Son datos personales: úsalos solo para responder y no los compartas fuera del equipo.' },
      { p: 'solicitud.php', dyn: true, s: '[data-tour="sol-acciones"], details.accion', t: 'Acciones',
        x: { g: '<b>Aprobar y reservar</b> bloquea el horario en la web y avisa por correo. También puedes <b>proponer otra fecha</b>, <b>pedir más información</b> o <b>rechazar</b>. Cada opción permite escribir un mensaje para la persona. Una reserva aprobada se puede <b>cancelar</b> después, con o sin aviso.',
             s: 'Tu rol puede ver las solicitudes y agregar notas internas. Aprobar, proponer otra fecha, pedir información o rechazar lo hacen un editor o un administrador.' } },
      { p: 'solicitud.php', dyn: true, s: '.timeline', t: 'Historial',
        x: 'Todo queda registrado con fecha y autor: cuándo llegó, cambios de estado, preguntas, propuestas y respuestas de la persona, y notas del equipo.' },
      { p: 'solicitud.php', dyn: true, s: '[data-tour="sol-nota"]', t: 'Notas internas',
        x: 'Las notas solo las ve el equipo; la persona no las recibe. Úsalas para coordinar (por ejemplo, quién abre la sala).' },
      { t: 'Cómo responde la persona',
        x: 'Cuando propones otra fecha o pides información, la persona recibe un correo con un <b>enlace personal</b> para responder. Su respuesta aparece en el historial y, si acepta una fecha libre, la solicitud queda aprobada sola.' }
    ],
    archivo: [
      { p: 'archivo.php?f=todas', s: '[data-tour="arch-explicacion"]', t: 'Archivo de actividades', x: 'Recibe afiches antes de la actividad y fotos y videos después. Es privado: nada se publica automáticamente.' },
      { p: 'archivo.php?f=todas', s: '.filtros', t: 'Encuentra el material', x: 'Todas es la vista inicial. Filtra próximas, realizadas sin material o con material, y busca por actividad u organización.' },
      { p: 'archivo.php?f=todas', s: '.tablewrap, .mainContent .note', t: 'Ver material y compartir el enlace', x: { g: 'Desde cada actividad puedes abrir su carpeta, copiar el enlace para compartirlo o enviar y reenviar el correo con el kit de difusión. Si está cerrada, primero debes abrirla.', s: 'Abre Ver material para revisar y descargar archivos. Un administrador o editor gestiona el enlace de carga.' } },
      { p: 'archivo.php?f=todas', s: '[data-tour="arch-crear"]', t: 'Carpetas nuevas', x: { g: 'Usa Nueva carpeta para actividades que no llegaron por una solicitud de espacio. Las solicitudes aprobadas crean su carpeta automáticamente.', s: 'Las carpetas se crean al aprobar solicitudes de espacio o por un administrador o editor.' } }
    ],
    contenidos: [
      { p: 'contenidos.php?tipo=evento', s: '.pageHeading', t: 'Contenido del sitio',
        x: 'Lo que publiques en <b>Agenda y actividades</b> aparece en la agenda del sitio y en la cartelera del newsletter. <b>Exposiciones</b>, <b>Noticias</b> y <b>Educación</b> funcionan igual.' },
      { p: 'contenidos.php?tipo=evento', s: '.filtros', t: 'Estados y buscador',
        x: '<b>Borrador</b>: no se ve en el sitio. <b>En revisión</b>: espera que un editor lo publique. <b>Publicado</b>: visible. <b>Archivado</b>: retirado, pero guardado. El buscador encuentra por título o texto.' },
      { p: 'contenidos.php?tipo=evento', s: '.tablewrap, .mainContent .note', t: 'Listado',
        x: 'Primero aparece lo que está en revisión y los borradores, para que no se pierda nada. Haz clic en el título para abrirlo.' },
      { p: 'contenidos.php?tipo=evento', s: '.pageHeading .btnred', t: 'Crear contenido nuevo',
        x: 'Este botón abre un formulario en blanco. Veamos cómo es.' },
      { p: 'editar.php?tipo=evento', s: '#formEditar .panel', t: 'Título y datos',
        x: 'Completa el título y los campos. Los que tienen <b>*</b> son obligatorios para publicar o enviar a revisión; un borrador puede quedar incompleto. Si dejas la hora vacía, el sitio muestra «Horario por confirmar».' },
      { p: 'editar.php?tipo=evento', s: '#editorFormato', t: 'Texto completo',
        x: 'Es lo que se lee al abrir la página del evento. Deja una línea en blanco entre párrafos.' },
      { p: 'editar.php?tipo=evento', s: '[data-tour="ed-fotos"]', t: 'Fotos',
        x: 'Elige la <b>foto principal</b> desde la biblioteca o sube una nueva. La <b>galería</b> admite varias fotos, por ejemplo el registro de una actividad.' },
      { p: 'editar.php?tipo=evento', s: '#previa', t: 'Vista previa',
        x: 'Muestra en vivo cómo se verá la tarjeta en el sitio mientras escribes.' },
      { p: 'editar.php?tipo=evento', s: '[data-tour="ed-publicar"]', t: 'Guardar y publicar',
        x: { g: '<b>Guardar y publicar</b> lo deja visible de inmediato. <b>Guardar borrador</b> lo guarda sin mostrarlo. Lo que ya está publicado se puede <b>retirar del sitio</b> o <b>archivar</b>. Cuando un socio envía algo a revisión, llega un aviso por correo y lo encuentras en el filtro «En revisión».',
             s: '<b>Enviar a revisión</b> avisa al equipo para que un editor lo publique. <b>Guardar borrador</b> te deja seguir después. Una vez publicado, solo un editor o administrador puede modificarlo.' } },
      { t: 'Cuidado con lo que se publica',
        x: 'No publiques datos personales (teléfonos, nombres de contactos privados) ni reuniones internas o eventos privados. Ante la duda, guárdalo como borrador y consulta.' }
    ],
    fotos: [
      { p: 'medios.php', s: '.pageHeading', t: 'Biblioteca de fotos',
        x: 'Todas las fotos del panel en un solo lugar. Se reducen solas a 1600 px y se convierten a WEBP para que la web cargue rápido.' },
      { p: 'medios.php', s: '[data-tour="med-subir"]', t: 'Subir fotos',
        x: 'Elige una o varias fotos (JPG, PNG o WEBP, hasta 12 MB cada una). Escribe una descripción breve: ayuda a quienes usan lectores de pantalla.' },
      { p: 'medios.php', s: '.biblioteca figure, .mainContent .note', t: 'Cada foto',
        x: { g: 'Muestra su tamaño, su peso y si está en uso. Puedes corregir la descripción y <b>eliminar</b> las que no se usan en ningún contenido.',
             s: 'Muestra su tamaño, su peso y si está en uso. Puedes corregir la descripción. Borrar fotos lo hacen un editor o un administrador.' } }
    ],
    newsletter: [
      { p: 'newsletter.php', s: '.pageHeading', t: 'Newsletter',
        x: 'La cartelera sale sola los días <b>1 y 15 a las 10:00</b>. Se arma con los eventos y exposiciones <b>publicados</b>: si algo no aparece, revisa que esté publicado.' },
      { p: 'newsletter.php', s: '.stats', t: 'Números',
        x: 'Suscriptores activos, bajas, envíos realizados y correos en cola. Los envíos salen en tandas para no saturar el correo.' },
      { p: 'newsletter.php', s: 'iframe', t: 'Vista previa',
        x: 'Así se verá el próximo correo, con lo publicado hasta este momento.' },
      { p: 'newsletter.php', s: '[data-tour="news-envio"]', t: 'Prueba y envío',
        x: (ROL === 'admin' ? '<b>Enviarme una prueba</b> te manda el correo solo a ti. <b>Enviar ahora a todos</b> adelanta el envío: úsalo con cuidado, porque llega a todas las personas suscritas.'
                           : '<b>Enviarme una prueba</b> te manda el correo solo a ti para revisarlo. El envío manual a todos lo hace un administrador.') },
      { p: 'newsletter.php', s: '[data-tour="news-subs"]', t: 'Suscriptores',
        x: 'Personas inscritas desde el formulario del sitio. Puedes dar de baja a quien lo pida; cada correo trae además su propio enlace de baja.' }
    ],
    usuarios: [
      { p: 'usuarios.php', s: '.tablewrap', t: 'Cuentas del panel',
        x: 'Todas las cuentas, su rol, estado, último acceso y tutorial. No hay registro público: cada cuenta la crea un administrador.' },
      { p: 'usuarios.php', s: '[data-tour="usr-rol"]', t: 'Cambiar rol',
        x: 'Elige el rol y presiona <b>Guardar</b>. Siempre debe quedar al menos un administrador activo.' },
      { p: 'usuarios.php', s: '[data-tour="usr-tutorial"]', t: 'Asignar tutorial',
        x: 'En <b>Asignar</b> eliges qué partes del tutorial verá cada persona, según lo que necesite. Se le mostrará al entrar al panel. Aquí también ves si lo completó u omitió.' },
      { p: 'usuarios.php', s: '[data-tour="usr-acciones"]', t: 'Activar, desactivar y enlaces',
        x: '<b>Desactivar</b> impide el ingreso sin borrar su historial. <b>Reenviar invitación</b> o <b>Enviar enlace de contraseña</b> le mandan un correo para crear o restablecer su clave.' },
      { p: 'usuarios.php', s: '[data-tour="usr-crear"]', t: 'Crear cuenta',
        x: 'Nombre, correo y rol. La persona recibe una invitación válida por 72 horas y, al entrar por primera vez, ve el tutorial de su rol.' }
    ]
  };
  var FINAL = { t: '¡Listo!', x: 'Terminaste el tutorial. Puedes repetirlo cuando quieras desde <b>Tutorial guiado</b> o leer el <b>Manual en PDF</b>, ambos en el menú.', fin: true };

  /* ---------- Utilidades ---------- */
  function leer() { try { return JSON.parse(sessionStorage.getItem(CLAVE) || 'null'); } catch (e) { return null; } }
  function guardar(e) { try { e ? sessionStorage.setItem(CLAVE, JSON.stringify(e)) : sessionStorage.removeItem(CLAVE); } catch (er) {} }
  function nombreParte(id) { for (var i = 0; i < PARTES.length; i++) if (PARTES[i].id === id) return PARTES[i].nombre; return ''; }
  function permitidas(lista) { return lista.filter(function (id) { return RECORRIDO[id] && nombreParte(id); }); }
  function pasosDe(partes) {
    var out = [];
    partes.forEach(function (id) { RECORRIDO[id].forEach(function (p) { var c = Object.assign({}, p); c.parte = id; out.push(c); }); });
    out.push(Object.assign({ parte: '' }, FINAL));
    return out;
  }
  function textoDe(p) { return typeof p.x === 'object' ? (GESTOR ? p.x.g : p.x.s) : p.x; }
  function archivoActual() { return location.pathname.split('/').pop() || 'index.php'; }
  function enPagina(p) {
    if (!p) return true;
    var partes = p.split('?'), q = new URLSearchParams(location.search), ok = partes[0] === archivoActual();
    if (ok && partes[1]) new URLSearchParams(partes[1]).forEach(function (v, k) { if (q.get(k) !== v) ok = false; });
    return ok;
  }
  function visible(el) { return el && el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden'; }
  function buscar(sel) {
    if (!sel) return null;
    var l = document.querySelectorAll(sel);
    for (var i = 0; i < l.length; i++) if (visible(l[i])) return l[i];
    return null;
  }
  function el(tag, cls, html) { var e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; }

  /* ---------- Interfaz ---------- */
  var capa, foco, globo, estado, pasos, actual = null;

  function montar() {
    if (capa) return;
    capa = el('div', 'tour-capa'); foco = el('div', 'tour-foco'); globo = el('div', 'tour-globo');
    globo.setAttribute('role', 'dialog'); globo.setAttribute('aria-modal', 'true'); globo.setAttribute('aria-labelledby', 'tourTitulo'); globo.tabIndex = -1;
    document.body.appendChild(capa); document.body.appendChild(foco); document.body.appendChild(globo);
    window.addEventListener('resize', ubicar); window.addEventListener('scroll', ubicar, true);
    document.addEventListener('keydown', teclas);
  }
  function desmontar() {
    if (!capa) return;
    [capa, foco, globo].forEach(function (n) { n.remove(); });
    capa = foco = globo = null; actual = null;
    window.removeEventListener('resize', ubicar); window.removeEventListener('scroll', ubicar, true);
    document.removeEventListener('keydown', teclas);
  }
  function teclas(e) {
    if (!globo) return;
    if (e.key === 'Escape') { e.preventDefault(); preguntarSalir(); }
    else if (e.key === 'ArrowRight' && estado) { e.preventDefault(); ir(estado.i + 1, 1); }
    else if (e.key === 'ArrowLeft' && estado && estado.i > 0) { e.preventDefault(); ir(estado.i - 1, -1); }
    else if (e.key === 'Tab') { // mantener el foco dentro del cuadro
      var f = globo.querySelectorAll('button, input'); if (!f.length) return;
      var a = f[0], z = f[f.length - 1];
      if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
      else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
    }
  }

  function ubicar() {
    if (!globo) return;
    var vw = window.innerWidth, vh = window.innerHeight, movil = vw < 760;
    globo.classList.toggle('movil', movil);
    var r = actual && visible(actual) ? actual.getBoundingClientRect() : null;
    if (r) {
      var m = 6;
      foco.style.display = 'block';
      foco.style.top = (r.top - m) + 'px'; foco.style.left = (r.left - m) + 'px';
      foco.style.width = (r.width + m * 2) + 'px'; foco.style.height = (r.height + m * 2) + 'px';
      capa.classList.add('transparente');
    } else { foco.style.display = 'none'; capa.classList.remove('transparente'); }

    var w = globo.offsetWidth, h = globo.offsetHeight, top, left;
    if (movil) {
      globo.style.left = '0'; globo.style.right = '0';
      var arriba = r && (r.top + r.height / 2) > vh / 2;
      globo.style.top = arriba ? '0' : 'auto'; globo.style.bottom = arriba ? 'auto' : '0';
      return;
    }
    globo.style.right = 'auto'; globo.style.bottom = 'auto';
    if (!r) { top = (vh - h) / 2; left = (vw - w) / 2; }
    else if (r.bottom + 14 + h <= vh) { top = r.bottom + 14; left = r.left; }
    else if (r.top - 14 - h >= 0) { top = r.top - 14 - h; left = r.left; }
    else if (r.right + 14 + w <= vw) { left = r.right + 14; top = r.top; }
    else if (r.left - 14 - w >= 0) { left = r.left - 14 - w; top = r.top; }
    else { top = vh - h - 16; left = (vw - w) / 2; }
    globo.style.top = Math.max(16, Math.min(top, vh - h - 16)) + 'px';
    globo.style.left = Math.max(16, Math.min(left, vw - w - 16)) + 'px';
  }

  function mostrar(p) {
    montar();
    actual = buscar(p.s);
    if (actual) actual.scrollIntoView({ block: 'center', inline: 'nearest' });
    var n = estado.i + 1, total = pasos.length, parte = nombreParte(p.parte);
    globo.innerHTML = '';
    globo.appendChild(el('div', 'tour-parte', (parte ? parte + ' · ' : '') + 'Paso ' + n + ' de ' + total));
    var barra = el('div', 'tour-barra'); var i = el('i'); i.style.width = Math.round(n / total * 100) + '%'; barra.appendChild(i); globo.appendChild(barra);
    var t = el('h3', null); t.id = 'tourTitulo'; t.textContent = p.t; globo.appendChild(t);
    globo.appendChild(el('p', null, textoDe(p)));
    var bot = el('div', 'tour-botones');
    var salir = el('button', 'tour-link', p.fin ? '' : 'Saltar tutorial'); salir.type = 'button';
    salir.onclick = preguntarSalir; if (p.fin) salir.style.visibility = 'hidden';
    var der = el('span');
    if (estado.i > 0 && !p.fin) { var ant = el('button', 'btn btnline', 'Anterior'); ant.type = 'button'; ant.onclick = function () { ir(estado.i - 1, -1); }; der.appendChild(ant); }
    var sig = el('button', 'btn btnred', p.fin ? 'Terminar' : 'Siguiente'); sig.type = 'button';
    sig.onclick = p.fin ? function () { terminar('completo'); } : function () { ir(estado.i + 1, 1); };
    der.appendChild(sig); bot.appendChild(salir); bot.appendChild(der); globo.appendChild(bot);
    ubicar();
    requestAnimationFrame(ubicar);
    sig.focus({ preventScroll: true });
  }

  function ir(i, dir) {
    if (i < 0) i = 0;
    if (i >= pasos.length) return terminar('completo');
    var p = pasos[i];
    estado.i = i; guardar(estado);
    if (enPagina(p.p)) return mostrar(p);
    if (p.dyn) {
      // Página que depende de un dato (p. ej. una solicitud): se abre desde un enlace de la página actual.
      var link = p.desde && buscar(p.desde);
      if (link) { location.href = link.href; return; }
      var j = i; while (pasos[j] && pasos[j].dyn) j += dir; // no hay datos: se saltan esos pasos
      return ir(j, dir);
    }
    location.href = p.p;
  }

  function comenzar(partes, asignado) {
    partes = permitidas(partes);
    if (!partes.length) return;
    estado = { partes: partes, i: 0, asignado: !!asignado };
    pasos = pasosDe(partes);
    cerrarModal();
    ir(0, 1);
  }

  function registrar(resultado, partes) {
    var d = new URLSearchParams();
    d.set('csrf', B.dataset.csrf || ''); d.set('resultado', resultado); d.set('partes', (partes || []).join(','));
    return fetch('tour.php', { method: 'POST', credentials: 'same-origin', body: d }).catch(function () {});
  }
  function terminar(resultado) {
    var e = estado; guardar(null); estado = null; desmontar();
    if (!e) return;
    if (resultado === 'completo' || e.asignado) registrar(resultado, e.partes);
    B.dataset.tour = '';
  }
  function preguntarSalir() {
    if (!globo || !estado) return;
    var p = pasos[estado.i]; if (p && p.fin) return terminar('completo');
    globo.innerHTML = '';
    var t = el('h3', null, '¿Saltar el tutorial?'); t.id = 'tourTitulo'; globo.appendChild(t);
    globo.appendChild(el('p', null, 'Podrás verlo cuando quieras desde <b>Tutorial guiado</b> en el menú.'));
    var bot = el('div', 'tour-botones'), der = el('span');
    var seguir = el('button', 'btn btnline', 'Seguir el tutorial'); seguir.type = 'button'; seguir.onclick = function () { mostrar(pasos[estado.i]); };
    var si = el('button', 'btn btnblack', 'Sí, saltar'); si.type = 'button'; si.onclick = function () { terminar('omitido'); };
    der.appendChild(seguir); der.appendChild(si); bot.appendChild(el('span')); bot.appendChild(der); globo.appendChild(bot);
    ubicar(); seguir.focus({ preventScroll: true });
  }

  /* ---------- Ventanas: tutorial asignado y elegir partes ---------- */
  var modal = null;
  function cerrarModal() { if (modal) { modal.remove(); modal = null; } }
  function abrirModal(titulo, html, botones) {
    cerrarModal();
    modal = el('div', 'tour-modal');
    var caja = el('div', 'tour-caja'); caja.setAttribute('role', 'dialog'); caja.setAttribute('aria-modal', 'true'); caja.setAttribute('aria-labelledby', 'tourModalT');
    caja.appendChild(el('div', 'eyebrow', 'Tutorial guiado'));
    var h = el('h2', null); h.id = 'tourModalT'; h.textContent = titulo; caja.appendChild(h);
    caja.appendChild(el('div', null, html));
    var bot = el('div', 'tour-botones'), der = el('span');
    botones.forEach(function (b) { var x = el('button', 'btn ' + b[1], b[0]); x.type = 'button'; x.onclick = b[2]; der.appendChild(x); });
    bot.appendChild(el('span')); bot.appendChild(der); caja.appendChild(bot);
    modal.appendChild(caja); document.body.appendChild(modal);
    modal.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrarModal(); });
    var f = caja.querySelectorAll('button'); f[f.length - 1].focus();
    return caja;
  }
  function lista(ids) { return '<ul class="tour-lista">' + ids.map(function (id) { return '<li>' + nombreParte(id) + '</li>'; }).join('') + '</ul>'; }

  function ofrecerAsignado(ids) {
    abrirModal('Tienes un tutorial pendiente',
      '<p>Te preparamos un recorrido por el panel. Toma unos minutos e incluye:</p>' + lista(ids),
      [['Más tarde', 'btnline', function () { try { sessionStorage.setItem(CLAVE + 'Luego', '1'); } catch (e) {} cerrarModal(); }],
       ['Comenzar', 'btnred', function () { comenzar(ids, true); }]]);
  }
  function elegirPartes() {
    var pend = (B.dataset.tour || '').split(',').filter(Boolean);
    var html = '<p>Elige qué quieres recorrer:</p><div class="tour-opciones">' + PARTES.map(function (p) {
      return '<label class="check"><input type="checkbox" value="' + p.id + '" checked> ' + p.nombre + '</label>';
    }).join('') + '</div>';
    var caja = abrirModal('¿Qué quieres repasar?', html,
      [['Cancelar', 'btnline', cerrarModal],
       ['Comenzar', 'btnred', function () {
         var ids = Array.prototype.filter.call(caja.querySelectorAll('input:checked'), function () { return true; }).map(function (i) { return i.value; });
         if (!ids.length) return;
         comenzar(ids, pend.length > 0 && ids.some(function (id) { return pend.indexOf(id) >= 0; }));
       }]]);
  }

  /* ---------- Inicio ---------- */
  var boton = document.getElementById('abrirTour');
  if (boton) boton.addEventListener('click', function () { if (estado) { guardar(null); estado = null; desmontar(); } elegirPartes(); });

  // Al cerrar sesión se olvida el «Más tarde», para que el aviso vuelva en el próximo ingreso.
  var salir = document.querySelector('form[action="salir.php"]');
  if (salir) salir.addEventListener('submit', function () { guardar(null); try { sessionStorage.removeItem(CLAVE + 'Luego'); } catch (e) {} });

  var previo = leer();
  if (previo && previo.partes) {
    estado = previo; estado.partes = permitidas(estado.partes); pasos = pasosDe(estado.partes);
    if (estado.i >= pasos.length) estado.i = pasos.length - 1;
    var p = pasos[estado.i];
    if (enPagina(p.p)) mostrar(p);
    else if (p.dyn && archivoActual() === p.p) mostrar(p);
    else ir(estado.i, 1);
    return;
  }
  var pendientes = permitidas((B.dataset.tour || '').split(',').filter(Boolean));
  var luego = false; try { luego = sessionStorage.getItem(CLAVE + 'Luego') === '1'; } catch (e) {}
  if (pendientes.length && !luego) ofrecerAsignado(pendientes);
})();
