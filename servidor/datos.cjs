"use strict";
const { DatabaseSync } = require("node:sqlite");

function abrirDatos(ruta) {
  const db = new DatabaseSync(ruta);
  db.exec(`CREATE TABLE IF NOT EXISTS clientes (
    id INTEGER PRIMARY KEY, nombre TEXT NOT NULL, contacto TEXT NOT NULL,
    correo TEXT NOT NULL, telefono TEXT NOT NULL,
    creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
  )`);
  const listar = db.prepare("SELECT * FROM clientes ORDER BY id DESC");
  const crear = db.prepare("INSERT INTO clientes (nombre, contacto, correo, telefono) VALUES (?, ?, ?, ?) RETURNING *");
  return { listar: () => listar.all(), crear: valores => crear.get(...valores), cerrar: () => db.close() };
}

function datosCliente(datos) {
  const limites = { nombre: 120, contacto: 120, correo: 160, telefono: 30 };
  const cliente = Object.entries(limites).map(([campo, max]) => {
    const dato = datos?.[campo];
    if (dato === undefined && campo !== "nombre") return "";
    if (typeof dato !== "string" || dato.trim().length > max) throw new Error("Revisa los datos del cliente.");
    return dato.trim();
  });
  if (!cliente[0]) throw new Error("Escribe el nombre o razón social.");
  if (cliente[2] && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cliente[2])) throw new Error("Revisa el correo electrónico.");
  if (cliente[3] && !/^[+\d().\s-]+$/.test(cliente[3])) throw new Error("Revisa el teléfono.");
  return cliente;
}

module.exports = { abrirDatos, datosCliente };
