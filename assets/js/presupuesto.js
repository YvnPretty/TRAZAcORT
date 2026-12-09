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
      salida.textContent = `Base: ${formato(base)} · Recargo: ${formato(recargo)} · Total estimado: ${formato(total)} MXN`;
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
if (typeof module !== "undefined") module.exports = { calcularPresupuesto, activarEstimador };
