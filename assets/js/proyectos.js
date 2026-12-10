"use strict";
const form = document.querySelector("#form-proyecto");
const lista = document.querySelector("#lista-proyectos");
const busqueda = document.querySelector("#buscar-proyecto");
const estado = document.querySelector("#estado-proyecto");
const cancelar = document.querySelector("#cancelar-proyecto");
const proyectos = [];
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

function renderProyectos() {
  const termino = busqueda.value.trim().toLocaleLowerCase("es");
  const visibles = proyectos.filter(proyecto =>
    [proyecto.nombre, proyecto.cliente_nombre, proyecto.responsable, proyecto.estado].some(valor =>
      String(valor || "").toLocaleLowerCase("es").includes(termino)
    )
  );
  lista.replaceChildren();
  document.querySelector("#total-proyectos").textContent =
    visibles.length === 1 ? "1 proyecto" : `${visibles.length} proyectos`;
  if (!visibles.length) {
    const fila = lista.insertRow();
    const celda = fila.insertCell();
    celda.colSpan = 6;
    celda.className = "empty";
    celda.textContent = termino ? "No hay coincidencias." : "Aún no hay proyectos.";
    return;
  }
  for (const proyecto of visibles) {
    const fila = lista.insertRow();
    fila.insertCell().textContent = proyecto.nombre;
    fila.insertCell().textContent = proyecto.cliente_nombre;
    fila.insertCell().textContent = proyecto.responsable || "—";
    const avance = fila.insertCell();
    const pista = document.createElement("div");
    pista.className = "progress-track";
    pista.setAttribute("role", "img");
    pista.setAttribute("aria-label", `${proyecto.avance}% completado`);
    const barra = document.createElement("span");
    barra.style.width = `${proyecto.avance}%`;
    pista.append(barra);
    avance.append(pista, document.createTextNode(`${proyecto.avance}%`));
    fila.insertCell().textContent = proyecto.estado;
    const acciones = fila.insertCell();
    const editar = document.createElement("button");
    editar.className = "action";
    editar.type = "button";
    editar.dataset.edit = proyecto.id;
    editar.textContent = "Editar";
    const eliminar = document.createElement("button");
    eliminar.className = "action delete";
    eliminar.type = "button";
    eliminar.dataset.delete = proyecto.id;
    eliminar.textContent = "Eliminar";
    acciones.append(editar, eliminar);
  }
}

function poblarSelectores() {
  const cliente = form.elements.clienteId;
  const presupuesto = document.querySelector("#form-version-presupuesto").elements.proyectoId;
  cliente.replaceChildren(new Option("Seleccionar", ""));
  presupuesto.replaceChildren(new Option("Seleccionar", ""));
  for (const item of clientes) {
    const opcion = new Option(item.nombre, item.id);
    cliente.add(opcion);
  }
  for (const item of proyectos) presupuesto.add(new Option(item.nombre, item.id));
}

function limpiarFormulario() {
  form.reset();
  form.elements.id.value = "";
  document.querySelector("#avance-proyecto").textContent = "0%";
  document.querySelector("#titulo-form-proyecto").textContent = "Ficha de proyecto";
  form.querySelector('button[type="submit"]').textContent = "Guardar proyecto";
  cancelar.hidden = true;
}

function renderPresupuestos(presupuestos) {
  const tabla = document.querySelector("#lista-presupuestos");
  tabla.replaceChildren();
  document.querySelector("#total-presupuestos").textContent =
    presupuestos.length === 1 ? "1 versión" : `${presupuestos.length} versiones`;
  if (!presupuestos.length) {
    const fila = tabla.insertRow();
    const celda = fila.insertCell();
    celda.colSpan = 5;
    celda.className = "empty";
    celda.textContent = "Aún no hay presupuestos.";
    return;
  }
  for (const presupuesto of presupuestos) {
    const fila = tabla.insertRow();
    fila.insertCell().textContent = `v${presupuesto.version}`;
    fila.insertCell().textContent = presupuesto.proyecto_nombre;
    fila.insertCell().textContent = new Intl.NumberFormat("es-MX", {
      style: "currency", currency: presupuesto.moneda
    }).format(presupuesto.importe_centavos / 100);
    fila.insertCell().textContent = presupuesto.creado.slice(0, 10);
    fila.insertCell().textContent = presupuesto.motivo;
  }
}

async function cargar() {
  try {
    const sesion = await fetch("/api/sesion", { cache: "no-store" });
    if (!sesion.ok || !(await sesion.json()).activa) return;
    clientes.push(...await api("/api/clientes"));
    proyectos.push(...await api("/api/proyectos"));
    const presupuestos = await api("/api/presupuestos");
    poblarSelectores();
    renderProyectos();
    renderPresupuestos(presupuestos);
    for (const campo of form.elements) campo.disabled = false;
    for (const campo of document.querySelector("#form-version-presupuesto").elements) campo.disabled = false;
    document.querySelector("#modo-proyectos").textContent = "Sesión activa";
    document.querySelector("#status-proyectos").textContent = "Sesión activa";
    estado.textContent = "Los proyectos y presupuestos se guardan en la base de datos local.";
  } catch (error) {
    estado.textContent = error.message || "No se pudo cargar la cartera de proyectos.";
  }
}

form.elements.avance.addEventListener("input", () => {
  document.querySelector("#avance-proyecto").textContent = `${form.elements.avance.value}%`;
});

form.addEventListener("submit", async evento => {
  evento.preventDefault();
  const datos = Object.fromEntries(new FormData(form));
  const id = datos.id;
  delete datos.id;
  datos.clienteId = Number(datos.clienteId);
  datos.avance = Number(datos.avance);
  const boton = form.querySelector('button[type="submit"]');
  boton.disabled = true;
  try {
    const guardado = await api(id ? `/api/proyectos/${id}` : "/api/proyectos", id ? "PUT" : "POST", datos);
    const indice = proyectos.findIndex(proyecto => proyecto.id === guardado.id);
    if (indice === -1) proyectos.unshift(guardado);
    else proyectos[indice] = guardado;
    limpiarFormulario();
    poblarSelectores();
    renderProyectos();
    renderPresupuestos(await api("/api/presupuestos"));
    estado.textContent = "Proyecto guardado.";
  } catch (error) {
    estado.textContent = error.message || "No se pudo guardar el proyecto.";
  } finally {
    boton.disabled = false;
  }
});

lista.addEventListener("click", async evento => {
  const editar = evento.target.closest("[data-edit]");
  const eliminar = evento.target.closest("[data-delete]");
  if (editar) {
    const proyecto = proyectos.find(item => item.id === Number(editar.dataset.edit));
    if (!proyecto) return;
    for (const campo of ["id", "nombre", "clienteId", "responsable", "tecnologias", "inicio", "entrega", "avance", "estado"]) {
      form.elements[campo].value = proyecto[campo] ?? "";
    }
    document.querySelector("#avance-proyecto").textContent = `${proyecto.avance}%`;
    document.querySelector("#titulo-form-proyecto").textContent = "Editar proyecto";
    form.querySelector('button[type="submit"]').textContent = "Guardar cambios";
    cancelar.hidden = false;
    form.elements.nombre.focus();
  }
  if (eliminar) {
    const proyecto = proyectos.find(item => item.id === Number(eliminar.dataset.delete));
    if (!proyecto || !window.confirm(`¿Eliminar el proyecto ${proyecto.nombre}?`)) return;
    eliminar.disabled = true;
    try {
      await api(`/api/proyectos/${proyecto.id}`, "DELETE");
      proyectos.splice(proyectos.indexOf(proyecto), 1);
      poblarSelectores();
      renderProyectos();
      estado.textContent = "Proyecto eliminado.";
    } catch (error) {
      estado.textContent = error.message || "No se pudo eliminar el proyecto.";
    } finally {
      eliminar.disabled = false;
    }
  }
});

cancelar.addEventListener("click", limpiarFormulario);
busqueda.addEventListener("input", renderProyectos);

const presupuestoForm = document.querySelector("#form-version-presupuesto");
presupuestoForm.addEventListener("submit", async evento => {
  evento.preventDefault();
  const datos = Object.fromEntries(new FormData(presupuestoForm));
  datos.proyectoId = Number(datos.proyectoId);
  datos.importe = Number(datos.importe);
  const boton = presupuestoForm.querySelector('button[type="submit"]');
  boton.disabled = true;
  try {
    await api("/api/presupuestos", "POST", datos);
    const proyectoId = datos.proyectoId;
    presupuestoForm.reset();
    presupuestoForm.elements.proyectoId.value = String(proyectoId);
    renderPresupuestos(await api("/api/presupuestos"));
    document.querySelector("#estado-presupuesto").textContent = "Nueva versión aprobada y registrada.";
  } catch (error) {
    document.querySelector("#estado-presupuesto").textContent =
      error.message || "No se pudo registrar la versión del presupuesto.";
  } finally {
    boton.disabled = false;
  }
});

renderProyectos();
if (location.protocol !== "file:") cargar();
