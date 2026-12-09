const test = require("node:test");
const assert = require("node:assert/strict");
const { calcularPresupuesto, activarEstimador, compararConTope } = require("../assets/js/presupuesto.js");

test("el recargo incluye mano de obra y gastos", () => {
  assert.deepEqual(calcularPresupuesto(10, 75, 250, 10),
    { base: 100000, recargo: 10000, total: 110000 });
});
test("redondea a centavos y admite cero", () => {
  assert.deepEqual(calcularPresupuesto(0.6, 12.33, 0, 12.5),
    { base: 740, recargo: 93, total: 833 });
  assert.equal(calcularPresupuesto(0, 0).total, 0);
});
test("mantiene el redondeo exacto en los importes admitidos más altos", () => {
  assert.deepEqual(calcularPresupuesto(100000, 100000, 16.67, 99.97),
    { base: 1000000001667, recargo: 999700001666, total: 1999700003333 });
});
test("rechaza entradas fuera de rango", () => {
  assert.throws(() => calcularPresupuesto(2, -3), RangeError);
  assert.throws(() => calcularPresupuesto(NaN, 10), RangeError);
  assert.throws(() => calcularPresupuesto(2, 3, 0, 105), RangeError);
});
test("compara el total contra el tope, incluido el presupuesto cero", () => {
  assert.equal(compararConTope(95000, 1000), 5000);
  assert.equal(compararConTope(95000, 950), 0);
  assert.equal(compararConTope(95000, 0), -95000);
  assert.throws(() => compararConTope(250, -1), RangeError);
});
test("el formulario calcula, invalida el resultado al editar y se reinicia", () => {
  const datos = {
    horas: { value: "8", valueAsNumber: 8 },
    tarifa: { value: "100", valueAsNumber: 100 },
    gastos: { value: "50", valueAsNumber: 50 },
    porcentaje: { value: "5", valueAsNumber: 5 },
    tope: { value: "800", valueAsNumber: 800 }
  };
  const eventos = {};
  const salida = {};
  const form = {
    elements: { namedItem: clave => datos[clave] },
    addEventListener: (tipo, fn) => { eventos[tipo] = fn; }
  };
  const descargas = [];
  const boton = { disabled: true, addEventListener: (tipo, fn) => { eventos[tipo] = fn; } };
  activarEstimador(form, salida, boton, csv => descargas.push(csv));
  eventos.click();
  assert.equal(descargas.length, 0);
  let prevenido = false;
  eventos.submit({ preventDefault: () => { prevenido = true; } });
  assert.ok(prevenido);
  assert.match(salida.textContent, /Total estimado: .*892\.50 MXN/);
  assert.match(salida.textContent, /Excede el tope por: .*92\.50/);
  assert.equal(boton.disabled, false);
  eventos.click();
  assert.match(salida.textContent, /Mano de obra: .*800\.00 · Gastos: .*50\.00/);
  assert.match(descargas[0], /Mano de obra,800\.00/);
  assert.match(descargas[0], /Gastos,50\.00/);
  assert.match(descargas[0], /Total estimado,892\.50/);
  assert.match(descargas[0], /Margen respecto al tope,-92\.50/);
  eventos.input();
  assert.equal(boton.disabled, true);
  eventos.click();
  assert.equal(descargas.length, 1);
  assert.match(salida.textContent, /actualizar/);
  eventos.reset();
  assert.equal(salida.textContent, "Sin calcular.");
});
