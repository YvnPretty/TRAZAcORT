"use strict";
const { mkdirSync } = require("node:fs");
const { join } = require("node:path");
const { crearApp } = require("./app.cjs");

try {
  const { TRAZA_USUARIO: correo, TRAZA_CLAVE: clave, PORT = "3000" } = process.env;
  const carpeta = join(__dirname, "..", "datos");
  process.umask(0o077);
  mkdirSync(carpeta, { recursive: true, mode: 0o700 });
  const app = crearApp({ correo, clave, ruta: join(carpeta, "trazacost.sqlite") });
  app.listen(Number(PORT), "127.0.0.1", () => console.log(`TrazaCost: http://127.0.0.1:${PORT}`));
} catch (error) {
  console.error(error.message);
  process.exitCode = 1;
}
