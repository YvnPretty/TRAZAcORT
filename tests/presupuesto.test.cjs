const test = require("node:test");
const assert = require("node:assert/strict");
const { calcularPresupuesto, activarEstimador } = require("../assets/js/presupuesto.js");

test("el recargo incluye mano de obra y gastos", () => {
  assert.deepEqual(calcularPresupuesto(10, 75, 250, 10),
    { base: 100000, recargo: 10000, total: 110000 });
});
test("redondea a centavos y admite cero", () => {
  assert.deepEqual(calcularPresupuesto(0.6, 12.33, 0, 12.5),
    { base: 740, recargo: 93, total: 833 });
  assert.equal(calcularPresupuesto(0, 0).total, 0);
});
test("rechaza entradas fuera de rango", () => {
  assert.throws(() => calcularPresupuesto(2, -3), RangeError);
  assert.throws(() => calcularPresupuesto(NaN, 10), RangeError);
  assert.throws(() => calcularPresupuesto(2, 3, 0, 105), RangeError);
});
test("el formulario calcula, invalida el resultado al editar y se reinicia", () => {
  const datos = {
    horas: { value: "8", valueAsNumber: 8 },
    tarifa: { value: "100", valueAsNumber: 100 },
    gastos: { value: "", valueAsNumber: NaN },
    porcentaje: { value: "5", valueAsNumber: 5 }
  };
  const eventos = {};
  const salida = {};
  const form = {
    elements: { namedItem: clave => datos[clave] },
    addEventListener: (tipo, fn) => { eventos[tipo] = fn; }
  };
  activarEstimador(form, salida);
  let prevenido = false;
  eventos.submit({ preventDefault: () => { prevenido = true; } });
  assert.ok(prevenido);
  assert.match(salida.textContent, /Total estimado: .*840\.00 MXN/);
  eventos.input();
  assert.match(salida.textContent, /actualizar/);
  eventos.reset();
  assert.equal(salida.textContent, "Sin calcular.");
});
