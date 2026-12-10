"use strict";
const test = require("node:test");
const assert = require("node:assert/strict");
const { mkdtemp, rm } = require("node:fs/promises");
const { tmpdir } = require("node:os");
const { join } = require("node:path");
const { once } = require("node:events");
const { crearApp } = require("../servidor/app.cjs");

test("administra proyectos y conserva las versiones aprobadas", async () => {
  const carpeta = await mkdtemp(join(tmpdir(), "traza-proyectos-test-"));
  let server, origen;
  let cookie = "";

  async function arrancar() {
    server = crearApp({
      correo: "prueba@example.test",
      clave: "solo-prueba-local-2026",
      ruta: join(carpeta, "prueba.sqlite")
    });
    server.listen(0, "127.0.0.1");
    await once(server, "listening");
    origen = `http://127.0.0.1:${server.address().port}`;
  }
  async function cerrar() {
    if (server?.listening) await new Promise(resolve => server.close(resolve));
  }
  async function request(ruta, metodo = "GET", datos) {
    const opciones = { method: metodo, headers: { Cookie: cookie, Origin: origen } };
    if (datos !== undefined) {
      opciones.headers["Content-Type"] = "application/json";
      opciones.body = JSON.stringify(datos);
    }
    return fetch(origen + ruta, opciones);
  }

  try {
    await arrancar();
    const login = await request("/api/sesion", "POST", {
      correo: "prueba@example.test",
      clave: "solo-prueba-local-2026"
    });
    assert.equal(login.status, 200);
    cookie = login.headers.get("set-cookie").split(";")[0];

    const cliente = await request("/api/clientes", "POST", { nombre: "Cliente de prueba" });
    assert.equal(cliente.status, 201);
    const clienteId = (await cliente.json()).id;
    const proyecto = {
      nombre: "Portal escolar",
      clienteId,
      responsable: "Ana Ruiz",
      tecnologias: "Node.js",
      inicio: "2026-12-01",
      entrega: "2027-03-01",
      avance: 25,
      estado: "En progreso"
    };
    const creado = await request("/api/proyectos", "POST", proyecto);
    assert.equal(creado.status, 201);
    const id = (await creado.json()).id;

    const listado = await request("/api/proyectos");
    assert.equal((await listado.json())[0].cliente_nombre, "Cliente de prueba");
    const actualizado = await request(`/api/proyectos/${id}`, "PUT", { ...proyecto, avance: 60 });
    assert.equal((await actualizado.json()).avance, 60);
    assert.equal((await request("/api/proyectos", "POST", {
      ...proyecto, entrega: "2026-01-01"
    })).status, 400);

    const presupuesto = { proyectoId: id, importe: 250000, moneda: "MXN", motivo: "Aprobación inicial" };
    const primera = await request("/api/presupuestos", "POST", presupuesto);
    const segunda = await request("/api/presupuestos", "POST", { ...presupuesto, importe: 275000, motivo: "Ampliación aprobada" });
    assert.equal((await primera.json()).version, 1);
    assert.equal((await segunda.json()).version, 2);
    const historial = await request("/api/presupuestos");
    assert.equal(historial.status, 200);
    assert.deepEqual((await historial.json()).map(item => item.version), [2, 1]);
    assert.equal((await request("/api/presupuestos", "POST", {
      ...presupuesto, moneda: "CAD"
    })).status, 400);
    assert.equal((await request(`/api/proyectos/${id}`, "DELETE")).status, 409);
    assert.equal((await request(`/api/clientes/${clienteId}`, "DELETE")).status, 409);

    await cerrar();
    await arrancar();
    const nuevoLogin = await request("/api/sesion", "POST", {
      correo: "prueba@example.test",
      clave: "solo-prueba-local-2026"
    });
    cookie = nuevoLogin.headers.get("set-cookie").split(";")[0];
    const persistido = await request("/api/presupuestos");
    assert.deepEqual((await persistido.json()).map(item => item.version), [2, 1]);

    const sinPresupuesto = await request("/api/proyectos", "POST", { ...proyecto, nombre: "Proyecto sin presupuesto" });
    const otroId = (await sinPresupuesto.json()).id;
    assert.equal((await request(`/api/proyectos/${otroId}`, "DELETE")).status, 200);
  } finally {
    await cerrar();
    await rm(carpeta, { recursive: true, force: true });
  }
});
