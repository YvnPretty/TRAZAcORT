"use strict";
async function cargarPanel() {
  const lista = document.querySelector("#lista-proyectos-panel");
  try {
    const sesion = await fetch("/api/sesion", { cache: "no-store" });
    if (!sesion.ok || !(await sesion.json()).activa) return;
    document.querySelector("#status-panel").textContent = "Sesión activa";
    const respuesta = await fetch("/api/proyectos", { cache: "no-store" });
    if (respuesta.status === 401) return;
    if (!respuesta.ok) throw Error("No se pudo consultar la cartera.");
    const proyectos = await respuesta.json();
    const activos = proyectos.filter(proyecto => proyecto.estado !== "Completado").length;
    document.querySelector("#proyectos-activos").textContent = String(activos);
    document.querySelector("#proyectos-activos").setAttribute("aria-label", `${activos} proyectos activos`);
    document.querySelector("#proyectos-activos-detalle").textContent =
      activos === 1 ? "1 proyecto activo" : `${activos} proyectos activos`;
    document.querySelector("#total-proyectos-panel").textContent =
      proyectos.length === 1 ? "1 registro" : `${proyectos.length} registros`;
    lista.replaceChildren();
    const recientes = proyectos.slice(0, 5);
    if (!recientes.length) {
      const fila = lista.insertRow();
      const celda = fila.insertCell();
      celda.colSpan = 5;
      celda.className = "empty";
      celda.textContent = "Aún no hay proyectos.";
      return;
    }
    for (const proyecto of recientes) {
      const fila = lista.insertRow();
      fila.insertCell().textContent = proyecto.nombre;
      fila.insertCell().textContent = proyecto.cliente_nombre;
      fila.insertCell().textContent = proyecto.responsable || "—";
      fila.insertCell().textContent = `${proyecto.avance}%`;
      fila.insertCell().textContent = proyecto.estado;
    }
  } catch {
    const fila = lista.insertRow();
    const celda = fila.insertCell();
    celda.colSpan = 5;
    celda.className = "empty";
    celda.textContent = "No se pudo cargar el panel.";
  }
}

if (location.protocol !== "file:") cargarPanel();
