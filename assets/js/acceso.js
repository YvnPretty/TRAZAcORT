"use strict";
const form = document.querySelector("#form-acceso");
const estado = document.querySelector("#estado-acceso");
const nota = "El acceso y el guardado requieren el servidor local. Puedes explorar la vista previa.";
async function activar() {
  try {
    const res = await fetch("/api/sesion", { cache: "no-store" });
    if (!res.ok) return;
    const { activa } = await res.json();
    if (activa) { location.assign("vistas/clientes.html"); return; }
    for (const campo of form.elements) campo.disabled = false;
    estado.textContent = "Entra con el correo y la contraseña configurados en este servidor.";
  } catch { estado.textContent = nota; }
}
form.addEventListener("submit", async evento => {
  evento.preventDefault();
  const datos = Object.fromEntries(new FormData(form));
  const boton = form.querySelector("button");
  boton.disabled = true;
  try {
    const res = await fetch("/api/sesion", {
      method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(datos)
    });
    if (!res.ok) throw Error((await res.json()).error);
    location.assign("vistas/clientes.html");
  } catch (error) { estado.textContent = error.message || "No pude iniciar sesión."; }
  finally { boton.disabled = false; }
});
if (location.protocol !== "file:") activar();
