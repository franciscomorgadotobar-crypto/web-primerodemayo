/* Editor visual del cuerpo de las publicaciones. Conserva el texto original si no se modifica. */
(function () {
  "use strict";
  const F = window.CCPMFormato;
  const campo = document.getElementById("cuerpo");
  const cont = document.getElementById("editorFormato");
  const area = document.getElementById("editorCuerpo");
  const barra = document.getElementById("editorBarra");
  const form = document.getElementById("formEditar");
  const error = document.getElementById("editorError");
  if (!F || !campo || !cont || !area || !barra || !form || !error) return;
  const editable = !campo.matches(":disabled");
  const original = campo.value;
  area.innerHTML = F.aHtml(original);
  area.contentEditable = editable ? "true" : "false";
  area.setAttribute("aria-readonly", editable ? "false" : "true");
  cont.hidden = false;
  campo.hidden = true;
  if (!editable) { barra.hidden = true; return; }
  let seleccion = null, modificado = false;
  function guardarSeleccion() {
    const s = window.getSelection();
    if (s && s.rangeCount && area.contains(s.anchorNode) && area.contains(s.focusNode)) {
      seleccion = s.getRangeAt(0).cloneRange();
    }
  }
  function restaurarSeleccion() {
    area.focus();
    const s = window.getSelection();
    if (!s) return;
    if (seleccion && area.contains(seleccion.startContainer) && area.contains(seleccion.endContainer)) {
      s.removeAllRanges(); s.addRange(seleccion);
    }
  }
  function estado() {
    guardarSeleccion();
    barra.querySelectorAll("[data-toggle]").forEach(b => {
      try { b.setAttribute("aria-pressed", String(document.queryCommandState(b.dataset.cmd))); } catch (_) {}
    });
  }
  function sync() {
    if (!modificado) return true;
    const valor = F.guardar(area.innerHTML);
    if (Array.from(valor).length > 60000) {
      error.textContent = "El texto supera el límite de 60.000 caracteres incluyendo formato.";
      error.hidden = false; return false;
    }
    campo.value = valor;
    error.hidden = true; return true;
  }
  document.addEventListener("selectionchange", estado);
  area.addEventListener("input", () => { modificado = true; sync(); estado(); });
  area.addEventListener("paste", e => {
    e.preventDefault();
    const plano = e.clipboardData && e.clipboardData.getData("text/plain");
    if (plano) document.execCommand("insertText", false, plano);
  });
  area.addEventListener("drop", e => e.preventDefault());
  barra.addEventListener("pointerdown", e => { if (e.target.closest("button")) { guardarSeleccion(); e.preventDefault(); } });
  barra.addEventListener("click", e => {
    const b = e.target.closest("button[data-cmd]");
    if (!b) return;
    restaurarSeleccion();
    const cmd = b.dataset.cmd;
    let val = b.dataset.val || null;
    if (cmd === "createLink") {
      guardarSeleccion();
      val = window.prompt("Dirección del enlace (https://…)", "https://");
      if (val === null) return;
      val = F.enlaceSeguro(val);
      if (!val) { error.textContent = "Introduce un enlace válido que comience con https://, http:// o mailto:."; error.hidden = false; return; }
      restaurarSeleccion();
      const s = window.getSelection();
      if (!s || s.isCollapsed) {
        const a = document.createElement("a"); a.href = val; a.textContent = val;
        document.execCommand("insertHTML", false, a.outerHTML);
      }
      else { document.execCommand(cmd, false, val); }
    } else {
      document.execCommand("styleWithCSS", false, false);
      document.execCommand(cmd, false, val);
    }
    modificado = true; sync(); estado();
  });
  form.addEventListener("submit", e => {
    if ((e.submitter && e.submitter.name === "version_restaurar") || ["mover","eliminar","despublicar","archivar","restaurar"].includes(e.submitter && e.submitter.value)) return;
    if (!sync()) { e.preventDefault(); area.focus(); }
  });
})();
