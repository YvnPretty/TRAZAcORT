"use strict";
const test = require("node:test");
const assert = require("node:assert/strict");
const { mkdtemp, rm } = require("node:fs/promises");
const { tmpdir } = require("node:os");
const { join } = require("node:path");
const { once } = require("node:events");
const { crearApp } = require("../servidor/app.cjs");

test("inicia sesión, guarda clientes y mantiene los registros al reiniciar", async () => {
  const carpeta = await mkdtemp(join(tmpdir(), "traza-test-"));
  const correo = "prueba@example.test";
  const clave = "solo-prueba-local-2026";
  let server, origen;
  async function arrancar() {
    server = crearApp({ correo, clave, ruta: join(carpeta, "prueba.sqlite") });
    server.listen(0, "127.0.0.1");
    await once(server, "listening");
    origen = `http://127.0.0.1:${server.address().port}`;
  }
  async function cerrar() {
    if (server?.listening) await new Promise((resolve, reject) => server.close(err => err ? reject(err) : resolve()));
  }
  function post(ruta, datos, cookie = "", origenOverride = origen) {
    return fetch(origen + ruta, {
      method: "POST", headers: { "Content-Type": "application/json", Origin: origenOverride, Cookie: cookie },
      body: JSON.stringify(datos)
    });
  }
  async function entrar() {
    const res = await post("/api/sesion", { correo, clave });
    assert.equal(res.status, 200);
    const cookie = res.headers.get("set-cookie");
    assert.match(cookie, /HttpOnly; SameSite=Strict/);
    return cookie.split(";")[0];
  }
  const listar = cookie => fetch(origen + "/api/clientes", { headers: { Cookie: cookie } });
  try {
    await arrancar();
    assert.match(await (await fetch(origen)).text(), /form-acceso/);
    assert.equal((await fetch(origen + "/datos/prueba.sqlite")).status, 404);
    assert.equal((await post("/api/clientes", { nombre: "Caso" })).status, 401);
    assert.equal((await post("/api/sesion", { correo, clave: "incorrecta" })).status, 401);
    const cookie = await entrar();
    assert.equal((await post("/api/clientes", { nombre: "Caso" }, cookie, "https://ejemplo.test")).status, 403);
    assert.equal((await post("/api/clientes", { nombre: " " }, cookie)).status, 400);
    const guardado = await post("/api/clientes", { nombre: "Cliente de prueba", correo }, cookie);
    assert.equal(guardado.status, 201);
    assert.equal((await guardado.json()).nombre, "Cliente de prueba");
    assert.equal((await (await listar(cookie)).json()).length, 1);
    assert.equal((await post("/api/salir", {}, cookie)).status, 200);
    assert.equal((await listar(cookie)).status, 401);
    await cerrar();
    await arrancar();
    const registros = await (await listar(await entrar())).json();
    assert.equal(registros[0].nombre, "Cliente de prueba");
    assert.equal(registros.length, 1);
  } finally {
    await cerrar();
    await rm(carpeta, { recursive: true, force: true });
  }
});
