"use strict";
const form = document.querySelector("#form-cliente");
const filas = document.querySelector("#lista-clientes");
const estado = document.querySelector("#estado-cliente");
const salir = document.querySelector("#cerrar-sesion");

async function api(ruta, datos) {
  const res = await fetch(ruta, datos === undefined ? {} : {
    method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(datos)
  });
  if (res.status === 401) location.assign("../index.html");
  const valor = await res.json();
  if (!res.ok) throw Error(valor.error);
  return valor;
}
function agregarFila(cliente) {
  filas.querySelector("[data-vacio]")?.remove();
  const fila = filas.insertRow(0);
  for (const texto of [cliente.nombre, [cliente.contacto, cliente.correo, cliente.telefono].filter(Boolean).join(" · ") || "Sin contacto", "Registrado"]) {
    fila.insertCell().textContent = texto;
  }
  document.querySelector("#total-clientes").textContent = `${filas.rows.length} registrados`;
}
async function cargar() {
  try {
    const res = await fetch("/api/sesion", { cache: "no-store" });
    if (!res.ok || !(await res.json()).activa) return;
    const clientes = await api("/api/clientes");
    for (const cliente of clientes.reverse()) agregarFila(cliente);
    for (const campo of form.elements) campo.disabled = false;
    document.querySelector("#modo-clientes").textContent = "Sesión activa";
    salir.hidden = false;
    estado.textContent = "El nombre es obligatorio; los datos de contacto son opcionales.";
  } catch { estado.textContent = "No se pudo conectar con el directorio."; }
}
form.addEventListener("submit", async evento => {
  evento.preventDefault();
  const datos = Object.fromEntries(new FormData(form));
  const boton = form.querySelector("button");
  boton.disabled = true;
  try {
    agregarFila(await api("/api/clientes", datos));
    form.reset();
    estado.textContent = "Cliente guardado.";
    form.elements.nombre.focus();
  } catch (error) { estado.textContent = error.message || "No pude guardar el cliente."; }
  finally { boton.disabled = false; }
});
salir.addEventListener("click", async () => {
  try { await api("/api/salir", {}); location.assign("../index.html"); }
  catch { estado.textContent = "No se pudo cerrar la sesión."; }
});
if (location.protocol !== "file:") cargar();
