/* Datos de la agenda del Centro Cultural Primero de Mayo.
   Compartidos por el sitio (app.js) y la página de agendamiento (/agendar).
   Cada evento ocupa en /agendar el bloque de su hora; sin hora, ocupa el día completo. */
window.CCPM_AGENDA = {
  // dia: fecha única · semanal: día de la semana (0=domingo)
  // hora vacía = horario por confirmar
  actividades: [
    { id: "conferencia-bulboa", titulo: "Producciones musicales", tipo: "Conferencia", cat: "actividades", hora: "", dia: "2026-11-20", desc: "Conferencia de Felipe Bulboa sobre producciones musicales." },
    { id: "mf-producciones-nov", titulo: "Jornada musical MF Producciones", tipo: "Música", cat: "musica", hora: "", dia: "2026-11-27", desc: "Jornada musical organizada por MF Producciones." },
    { id: "ensamble-maestranza", titulo: "Ensamble Maestranza", tipo: "Concierto", cat: "musica", hora: "", dia: "2026-11-28", desc: "Concierto de Ensamble Maestranza." },
    { id: "aniversario-grupo-flores", titulo: "4º aniversario de Grupo Flores", tipo: "Aniversario", cat: "eventos", hora: "", dia: "2026-12-04", desc: "Celebración del cuarto aniversario de Grupo Flores." },
    { id: "aniversario-rehue-10", titulo: "Aniversario Rehue 10", tipo: "Aniversario", cat: "eventos", hora: "", dia: "2026-12-12", desc: "Aniversario Rehue 10, organizado por AUCAS." },
    { id: "panel-gestion-cultural", titulo: "Panel de Gestión Cultural Comunitaria", tipo: "Panel", cat: "actividades", hora: "09:00", horaFin: "20:00", dia: "2026-12-13", desc: "Jornada de panel sobre gestión cultural comunitaria, con Wladimir Bolton." },
    { id: "mf-producciones-dic", titulo: "Jornada musical MF Producciones", tipo: "Música", cat: "musica", hora: "", dia: "2026-12-18", desc: "Jornada musical organizada por MF Producciones." },
    { id: "jimmy-fest", titulo: "Jimmy Fest", tipo: "Tocata", cat: "musica", hora: "", dia: "2026-12-19", desc: "Tocata con cuatro bandas en vivo." }
  ],
  // Días cerrados (MM-DD)
  cerrados: ["01-01", "09-18", "09-19", "12-25"]
};
