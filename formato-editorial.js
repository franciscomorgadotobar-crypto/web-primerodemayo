/* Formato editorial v1: texto histórico o HTML limitado, siempre reconstruido desde una lista segura. */
(function () {
  "use strict";
  const PREFIJO = "[CCPM-FORMATO-1]\n";
  const permitidos = new Set(["p","div","br","strong","b","em","i","u","h2","h3","ul","ol","li","blockquote","a","span","font"]);
  const omitir = new Set(["script","style","iframe","object","embed","svg","math","template","noscript","form","input","button","textarea","select","img","video","audio","link","meta"]);
  const rojo = /^(?:#e3000f|#b3000c|rgb\(\s*227\s*,\s*0\s*,\s*15\s*\)|rgb\(\s*179\s*,\s*0\s*,\s*12\s*\))$/i;
  function enlaceSeguro(valor) {
    const s = String(valor || "").trim();
    if (!/^(?:https?:\/\/|mailto:)/i.test(s) || /[\u0000-\u0020\u007f]/.test(s)) return "";
    try {
      const u = new URL(s);
      return ["http:","https:","mailto:"].includes(u.protocol) ? u.href : "";
    } catch (_) { return ""; }
  }
  // Enlazar URL y menciones de Instagram sin interpretar HTML aportado por usuarios.
  function agregarEnlaces(padre, texto) {
    const s = String(texto || "");
    const patron = /https?:\/\/[^\s<>"']+|(?:^|(?<=[\s(]))@[A-Za-z0-9_](?:[A-Za-z0-9_.]{0,28}[A-Za-z0-9_])?(?![A-Za-z0-9_])/gi;
    let pos = 0;
    for (const m of s.matchAll(patron)) {
      const raw = m[0], visible = raw.replace(/[.,;:!?…]+$/, "").replace(/\)+$/, v => {
        const abiertos = (raw.match(/\(/g) || []).length, cerrados = (raw.match(/\)/g) || []).length;
        return v.slice(0, Math.max(0, v.length - Math.max(0, cerrados - abiertos)));
      });
      const destino = enlaceSeguro(visible.startsWith("@") ? "https://www.instagram.com/" + visible.slice(1) + "/" : visible);
      if (!destino) continue;
      padre.append(document.createTextNode(s.slice(pos, m.index)));
      const a = document.createElement("a");
      a.setAttribute("href", destino); a.setAttribute("rel", "noopener noreferrer");
      a.textContent = visible; padre.append(a);
      pos = m.index + visible.length;
    }
    padre.append(document.createTextNode(s.slice(pos)));
  }
  function lineaEditorial(padre, linea) {
    const m = linea.match(/^(\s*(?:Entradas?|Entrada general|Compra de entradas|Fecha|Hora(?:rio)?|Lugar|Dirección|Produce|Colaboran|Instagram|Inscripciones|Valor|Precio|Organiza|Contacto|Más información)\s*:)(.*)$/i);
    if (!m) { agregarEnlaces(padre, linea); return; }
    const fuerte = document.createElement("strong"); fuerte.textContent = m[1]; padre.append(fuerte);
    agregarEnlaces(padre, m[2]);
  }
  function limpiarHtml(html) {
    const origen = document.createElement("template");
    origen.innerHTML = String(html || "");
    const salida = document.createElement("div");
    function copiar(n, padre, nivel, enEnlace = false) {
      if (nivel > 80) { padre.append(document.createTextNode(n.textContent || "")); return; }
      if (n.nodeType === 3) {
        // No anidar enlaces dentro de otro enlace.
        if (enEnlace) padre.append(document.createTextNode(n.nodeValue));
        else agregarEnlaces(padre, n.nodeValue);
        return;
      }
      if (n.nodeType !== 1) return;
      let tag = n.localName.toLowerCase();
      if (omitir.has(tag)) return;
      if (!permitidos.has(tag)) {
        for (const hijo of n.childNodes) copiar(hijo, padre, nivel + 1, enEnlace);
        return;
      }
      if (tag === "b") tag = "strong";
      if (tag === "i") tag = "em";
      if (tag === "font") tag = "span";
      if (tag === "a" && (enEnlace || !enlaceSeguro(n.getAttribute("href")))) {
        for (const hijo of n.childNodes) copiar(hijo, padre, nivel + 1, enEnlace);
        return;
      }
      const e = document.createElement(tag);
      if (tag === "a") {
        e.setAttribute("href", enlaceSeguro(n.getAttribute("href")));
        e.setAttribute("rel", "noopener noreferrer");
      }
      if (n.classList.contains("ccpm-rojo") || rojo.test(n.getAttribute("color") || "") || rojo.test(n.style.color || "")) e.classList.add("ccpm-rojo");
      if (n.classList.contains("ccpm-negro") || /^(?:#171717|#000000|#000|black|rgb\(\s*(?:0\s*,\s*0\s*,\s*0|23\s*,\s*23\s*,\s*23)\s*\))$/i.test(n.getAttribute("color") || n.style.color || "")) e.classList.add("ccpm-negro");
      // Algunos navegadores generan spans con estilos en vez de etiquetas semánticas.
      let interior = e;
      if (/^(?:bold|[6-9]00)$/i.test(n.style.fontWeight || "") && tag !== "strong") { const b = document.createElement("strong"); interior.append(b); interior = b; }
      if (n.style.fontStyle === "italic" && tag !== "em") { const i = document.createElement("em"); interior.append(i); interior = i; }
      if (/\bunderline\b/.test(n.style.textDecorationLine || n.style.textDecoration || "") && tag !== "u") { const u = document.createElement("u"); interior.append(u); interior = u; }
      for (const hijo of n.childNodes) copiar(hijo, interior, nivel + 1, enEnlace || tag === "a");
      padre.append(e);
    }
    for (const n of origen.content.childNodes) copiar(n, salida, 0);
    return salida.innerHTML;
  }
  function textoPlanoHtml(t) {
    const d = document.createElement("div");
    String(t || "").trim().replace(/\r\n?/g, "\n").split(/\n\s*\n/).filter(Boolean).forEach(p => {
      const e = document.createElement("p");
      p.split("\n").forEach((l, i) => { if (i) e.append(document.createElement("br")); lineaEditorial(e, l); });
      d.append(e);
    });
    return d.innerHTML;
  }
  function aHtml(t) {
    const s = String(t || "").replace(/\r\n?/g, "\n");
    return s.startsWith(PREFIJO) ? limpiarHtml(s.slice(PREFIJO.length)) : textoPlanoHtml(s);
  }
  function render(t) {
    return '<div class="ccpm-formato">' + aHtml(t) + '</div>';
  }
  function guardar(html) {
    const limpio = limpiarHtml(html);
    const t = document.createElement("template");
    t.innerHTML = limpio;
    return t.content.textContent.trim() ? PREFIJO + limpio : "";
  }
  window.CCPMFormato = {aHtml, render, guardar, limpiarHtml, enlaceSeguro, PREFIJO};
})();
