"use strict";

function calcularPresupuesto(horas, tarifa, gastos = 0, porcentaje = 0) {
  const valores = [horas, tarifa, gastos, porcentaje];
  const topes = [100000, 100000, 10000000, 100];
  if (valores.some((n, i) => !Number.isFinite(n) || n < 0 || n > topes[i])) {
    throw new RangeError("Revisa los importes: deben estar dentro del rango permitido.");
  }
  const escala = n => Math.round(n * 100);
  const manoDeObra = Math.round(escala(horas) * escala(tarifa) / 100);
  const base = manoDeObra + escala(gastos);
  const recargo = Math.round(base * escala(porcentaje) / 10000);
  return { base, recargo, total: base + recargo };
}

function compararConTope(total, tope) {
  if (!Number.isFinite(tope) || tope < 0 || tope > 20020000000) {
    throw new RangeError("Revisa el tope de presupuesto.");
  }
  return Math.round(tope * 100) - total;
}

function activarEstimador(form, salida) {
  const mxn = new Intl.NumberFormat("es-MX", { style: "currency", currency: "MXN" });
  const formato = centavos => mxn.format(centavos / 100);
  const valor = (campo, opcional = false) => {
    const input = form.elements.namedItem(campo);
    return opcional && input.value === "" ? 0 : input.valueAsNumber;
  };
  form.addEventListener("submit", e => {
    e.preventDefault();
    try {
      const { base, recargo, total } = calcularPresupuesto(
        valor("horas"), valor("tarifa"), valor("gastos", true), valor("porcentaje", true)
      );
      const tope = form.elements.namedItem("tope");
      const diferencia = tope && tope.value !== "" ? compararConTope(total, tope.valueAsNumber) : null;
      const resumen = diferencia === null ? "" : diferencia === 0 ? " · Coincide con el tope."
        : diferencia > 0 ? ` · Disponible: ${formato(diferencia)}`
        : ` · Excede el tope por: ${formato(-diferencia)}`;
      salida.textContent = `Base: ${formato(base)} · Recargo: ${formato(recargo)} · Total estimado: ${formato(total)} MXN${resumen}`;
    } catch (error) {
      salida.textContent = error.message;
    }
  });
  form.addEventListener("input", () => { salida.textContent = "Pulsa Calcular estimado para actualizar el resultado."; });
  form.addEventListener("reset", () => { salida.textContent = "Sin calcular."; });
}

if (typeof document !== "undefined") {
  const form = document.getElementById("form-presupuesto");
  const salida = document.getElementById("resultado-presupuesto");
  if (form && salida) activarEstimador(form, salida);
}
if (typeof module !== "undefined") module.exports = { calcularPresupuesto, activarEstimador, compararConTope };
