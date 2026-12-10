"use strict";
const form = document.querySelector("#form-cliente");
const filas = document.querySelector("#lista-clientes");
const estado = document.querySelector("#estado-cliente");
const salir = document.querySelector("#cerrar-sesion");
const busqueda = document.querySelector("#buscar-cliente");
const cancelar = document.querySelector("#cancelar-cliente");
const clientes = [];

async function api(ruta, metodo = "GET", datos) {
  const opciones = { method: metodo };
  if (datos !== undefined) {
    opciones.headers = { "Content-Type": "application/json" };
    opciones.body = JSON.stringify(datos);
  }
  const res = await fetch(ruta, opciones);
  if (res.status === 401) location.assign("../index.html");
  const valor = await res.json();
  if (!res.ok) throw Error(valor.error);
  return valor;
}

function render() {
  const termino = busqueda.value.trim().toLocaleLowerCase("es");
  const visibles = clientes.filter(cliente =>
    [cliente.nombre, cliente.contacto, cliente.correo].some(valor =>
      String(valor || "").toLocaleLowerCase("es").includes(termino)
    )
  );
  filas.replaceChildren();
  document.querySelector("#total-clientes").textContent =
    visibles.length === 1 ? "1 registrado" : `${visibles.length} registrados`;
  if (!visibles.length) {
    const fila = filas.insertRow();
    const celda = fila.insertCell();
    celda.colSpan = 4;
    celda.className = "empty";
    celda.textContent = termino ? "No hay coincidencias." : "Aún no hay clientes.";
    return;
  }
  for (const cliente of visibles) {
    const fila = filas.insertRow();
    fila.insertCell().textContent = cliente.nombre;
    fila.insertCell().textContent =
      [cliente.contacto, cliente.correo, cliente.telefono].filter(Boolean).join(" · ") || "Sin contacto";
    fila.insertCell().textContent = "Registrado";
    const acciones = fila.insertCell();
    const editar = document.createElement("button");
    editar.className = "action";
    editar.type = "button";
    editar.dataset.edit = cliente.id;
    editar.textContent = "Editar";
    const eliminar = document.createElement("button");
    eliminar.className = "action delete";
    eliminar.type = "button";
    eliminar.dataset.delete = cliente.id;
    eliminar.textContent = "Eliminar";
    acciones.append(editar, eliminar);
  }
}

function limpiarFormulario() {
  form.reset();
  form.elements.id.value = "";
  cancelar.hidden = true;
  form.querySelector('button[type="submit"]').textContent = "Guardar cliente";
}

async function cargar() {
  try {
    const res = await fetch("/api/sesion", { cache: "no-store" });
    if (!res.ok || !(await res.json()).activa) return;
    clientes.push(...await api("/api/clientes"));
    render();
    for (const campo of form.elements) campo.disabled = false;
    document.querySelector("#modo-clientes").textContent = "Sesión activa";
    salir.hidden = false;
    estado.textContent = "El nombre es obligatorio; los datos de contacto son opcionales.";
  } catch {
    estado.textContent = "No se pudo conectar con el directorio.";
  }
}

form.addEventListener("submit", async evento => {
  evento.preventDefault();
  const datos = Object.fromEntries(new FormData(form));
  const id = datos.id;
  delete datos.id;
  const boton = form.querySelector('button[type="submit"]');
  boton.disabled = true;
  try {
    const guardado = await api(id ? `/api/clientes/${id}` : "/api/clientes", id ? "PUT" : "POST", datos);
    const indice = clientes.findIndex(cliente => cliente.id === guardado.id);
    if (indice === -1) clientes.unshift(guardado);
    else clientes[indice] = guardado;
    limpiarFormulario();
    render();
    estado.textContent = "Cliente guardado.";
    form.elements.nombre.focus();
  } catch (error) {
    estado.textContent = error.message || "No se pudo guardar el cliente.";
  } finally {
    boton.disabled = false;
  }
});

filas.addEventListener("click", async evento => {
  const editar = evento.target.closest("[data-edit]");
  const eliminar = evento.target.closest("[data-delete]");
  if (editar) {
    const cliente = clientes.find(item => item.id === Number(editar.dataset.edit));
    if (!cliente) return;
    for (const campo of ["id", "nombre", "contacto", "correo", "telefono"]) {
      form.elements[campo].value = cliente[campo] ?? "";
    }
    cancelar.hidden = false;
    form.querySelector('button[type="submit"]').textContent = "Guardar cambios";
    form.elements.nombre.focus();
  }
  if (eliminar) {
    const cliente = clientes.find(item => item.id === Number(eliminar.dataset.delete));
    if (!cliente || !window.confirm(`¿Eliminar a ${cliente.nombre}?`)) return;
    eliminar.disabled = true;
    try {
      await api(`/api/clientes/${cliente.id}`, "DELETE");
      clientes.splice(clientes.indexOf(cliente), 1);
      render();
      estado.textContent = "Cliente eliminado.";
    } catch (error) {
      estado.textContent = error.message || "No se pudo eliminar el cliente.";
    } finally {
      eliminar.disabled = false;
    }
  }
});

cancelar.addEventListener("click", limpiarFormulario);
busqueda.addEventListener("input", render);
salir.addEventListener("click", async () => {
  try { await api("/api/salir", "POST", {}); location.assign("../index.html"); }
  catch { estado.textContent = "No se pudo cerrar la sesión."; }
});

render();
if (location.protocol !== "file:") cargar();
