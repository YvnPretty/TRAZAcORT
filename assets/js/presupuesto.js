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
  // El producto puede superar el entero seguro de Number. Se redondea en centavos.
  const recargo = Number((BigInt(base) * BigInt(escala(porcentaje)) + 5000n) / 10000n);
  return { base, recargo, total: base + recargo };
}

function compararConTope(total, tope) {
  if (!Number.isFinite(tope) || tope < 0 || tope > 20020000000) {
    throw new RangeError("Revisa el tope de presupuesto.");
  }
  return Math.round(tope * 100) - total;
}

function convertirACsv({manoDeObra, gastos, base, recargo, total, tope, diferencia}) {
  const monto = n => n === null ? "" : (n / 100).toFixed(2);
  return [
    "Concepto,Importe_MXN",
    `Mano de obra,${monto(manoDeObra)}`,
    `Gastos,${monto(gastos)}`,
    `Base,${monto(base)}`,
    `Recargo,${monto(recargo)}`,
    `Total estimado,${monto(total)}`,
    `Tope,${monto(tope)}`,
    `Margen respecto al tope,${monto(diferencia)}`
  ].join("\r\n") + "\r\n";
}

function descargarCsv(texto) {
  const url = URL.createObjectURL(new Blob(["\uFEFF", texto], { type: "text/csv;charset=utf-8" }));
  const enlace = document.createElement("a");
  enlace.href = url;
  enlace.download = "trazacost-presupuesto.csv";
  enlace.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function activarEstimador(form, salida, botonCSV, descargar = descargarCsv) {
  let resultado = null;
  const limpiarResultado = () => {
    resultado = null;
    if (botonCSV) botonCSV.disabled = true;
  };
  if (botonCSV) botonCSV.addEventListener("click", () => {
    if (resultado) descargar(convertirACsv(resultado));
  });
  const mxn = new Intl.NumberFormat("es-MX", { style: "currency", currency: "MXN" });
  const formato = centavos => mxn.format(centavos / 100);
  const valor = (campo, opcional = false) => {
    const input = form.elements.namedItem(campo);
    return opcional && input.value === "" ? 0 : input.valueAsNumber;
  };
  form.addEventListener("submit", e => {
    e.preventDefault();
    limpiarResultado();
    try {
      const importeGastos = valor("gastos", true);
      const { base, recargo, total } = calcularPresupuesto(
        valor("horas"), valor("tarifa"), importeGastos, valor("porcentaje", true)
      );
      const tope = form.elements.namedItem("tope");
      const diferencia = tope && tope.value !== "" ? compararConTope(total, tope.valueAsNumber) : null;
      const resumen = diferencia === null ? "" : diferencia === 0 ? " · Coincide con el tope."
        : diferencia > 0 ? ` · Disponible: ${formato(diferencia)}`
        : ` · Excede el tope por: ${formato(-diferencia)}`;
      const gastos = Math.round(importeGastos * 100);
      const manoDeObra = base - gastos;
      salida.textContent = `Mano de obra: ${formato(manoDeObra)} · Gastos: ${formato(gastos)} · Base: ${formato(base)} · Recargo: ${formato(recargo)} · Total estimado: ${formato(total)} MXN${resumen}`;
      resultado = { manoDeObra, gastos, base, recargo, total, tope: diferencia === null ? null : total + diferencia, diferencia };
      if (botonCSV) botonCSV.disabled = false;
    } catch (error) {
      salida.textContent = error.message;
    }
  });
  form.addEventListener("input", () => {
    limpiarResultado();
    salida.textContent = "Pulsa Calcular estimado para actualizar el resultado.";
  });
  form.addEventListener("reset", () => {
    limpiarResultado();
    salida.textContent = "Sin calcular.";
  });
}

function cargarEjemplo(form) {
  const valores = { horas: 8, tarifa: 100, gastos: 50, porcentaje: 5, tope: 800 };
  for (const [campo, monto] of Object.entries(valores)) form.elements.namedItem(campo).value = monto;
  form.requestSubmit();
}

if (typeof document !== "undefined") {
  const form = document.getElementById("form-presupuesto");
  const salida = document.getElementById("resultado-presupuesto");
  if (form && salida) {
    activarEstimador(form, salida, document.getElementById("descargar-presupuesto"));
    document.getElementById("cargar-ejemplo")?.addEventListener("click", () => cargarEjemplo(form));
  }
}
if (typeof module !== "undefined") module.exports = { calcularPresupuesto, activarEstimador, compararConTope, convertirACsv };
