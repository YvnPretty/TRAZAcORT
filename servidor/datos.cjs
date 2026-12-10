"use strict";
const { DatabaseSync } = require("node:sqlite");

function abrirDatos(ruta) {
  const db = new DatabaseSync(ruta);
  db.exec(`PRAGMA foreign_keys = ON;
    CREATE TABLE IF NOT EXISTS clientes (
    id INTEGER PRIMARY KEY, nombre TEXT NOT NULL, contacto TEXT NOT NULL,
    correo TEXT NOT NULL, telefono TEXT NOT NULL,
    creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
  );
  CREATE TABLE IF NOT EXISTS proyectos (
    id INTEGER PRIMARY KEY, nombre TEXT NOT NULL,
    cliente_id INTEGER NOT NULL REFERENCES clientes(id) ON DELETE RESTRICT,
    responsable TEXT NOT NULL, tecnologias TEXT NOT NULL,
    inicio TEXT NOT NULL, entrega TEXT NOT NULL,
    avance INTEGER NOT NULL CHECK (avance BETWEEN 0 AND 100),
    estado TEXT NOT NULL CHECK (estado IN ('Planeación', 'En progreso', 'Pausado', 'Completado')),
    creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
  );
  CREATE TABLE IF NOT EXISTS presupuestos (
    id INTEGER PRIMARY KEY,
    proyecto_id INTEGER NOT NULL REFERENCES proyectos(id) ON DELETE RESTRICT,
    version INTEGER NOT NULL CHECK (version > 0),
    importe_centavos INTEGER NOT NULL CHECK (importe_centavos >= 0),
    moneda TEXT NOT NULL CHECK (moneda IN ('MXN', 'USD', 'EUR')),
    motivo TEXT NOT NULL,
    creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (proyecto_id, version)
  );`);
  const listar = db.prepare("SELECT * FROM clientes ORDER BY id DESC");
  const crear = db.prepare("INSERT INTO clientes (nombre, contacto, correo, telefono) VALUES (?, ?, ?, ?) RETURNING *");
  const actualizar = db.prepare("UPDATE clientes SET nombre = ?, contacto = ?, correo = ?, telefono = ? WHERE id = ? RETURNING *");
  const eliminar = db.prepare("DELETE FROM clientes WHERE id = ?");
  const clienteTieneProyectos = db.prepare("SELECT 1 FROM proyectos WHERE cliente_id = ? LIMIT 1");
  const proyectoTienePresupuestos = db.prepare("SELECT 1 FROM presupuestos WHERE proyecto_id = ? LIMIT 1");
  const listarProyectos = db.prepare(`SELECT p.*, c.nombre AS cliente_nombre
    FROM proyectos p JOIN clientes c ON c.id = p.cliente_id ORDER BY p.id DESC`);
  const obtenerProyecto = db.prepare(`SELECT p.*, c.nombre AS cliente_nombre
    FROM proyectos p JOIN clientes c ON c.id = p.cliente_id WHERE p.id = ?`);
  const crearProyecto = db.prepare(`INSERT INTO proyectos
    (nombre, cliente_id, responsable, tecnologias, inicio, entrega, avance, estado)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING id`);
  const actualizarProyecto = db.prepare(`UPDATE proyectos SET
    nombre = ?, cliente_id = ?, responsable = ?, tecnologias = ?, inicio = ?, entrega = ?, avance = ?, estado = ?
    WHERE id = ? RETURNING id`);
  const eliminarProyecto = db.prepare("DELETE FROM proyectos WHERE id = ?");
  const clienteExiste = db.prepare("SELECT 1 FROM clientes WHERE id = ?");
  const versionSiguiente = db.prepare("SELECT COALESCE(MAX(version), 0) + 1 AS version FROM presupuestos WHERE proyecto_id = ?");
  const crearPresupuesto = db.prepare(`INSERT INTO presupuestos
    (proyecto_id, version, importe_centavos, moneda, motivo)
    VALUES (?, ?, ?, ?, ?) RETURNING *`);
  const listarPresupuestos = db.prepare(`SELECT b.*, p.nombre AS proyecto_nombre
    FROM presupuestos b JOIN proyectos p ON p.id = b.proyecto_id
    ORDER BY b.proyecto_id, b.version DESC`);
  return {
    listar: () => listar.all(),
    crear: valores => crear.get(...valores),
    actualizar: (id, valores) => actualizar.get(...valores, id),
    eliminar: id => Number(eliminar.run(id).changes) > 0,
    clienteTieneProyectos: id => Boolean(clienteTieneProyectos.get(id)),
    clienteExiste: id => Boolean(clienteExiste.get(id)),
    listarProyectos: () => listarProyectos.all(),
    obtenerProyecto: id => obtenerProyecto.get(id),
    crearProyecto: valores => obtenerProyecto.get(crearProyecto.get(...valores).id),
    actualizarProyecto: (id, valores) => {
      if (!actualizarProyecto.get(...valores, id)) return null;
      return obtenerProyecto.get(id);
    },
    eliminarProyecto: id => {
      if (proyectoTienePresupuestos.get(id)) return false;
      return Number(eliminarProyecto.run(id).changes) > 0;
    },
    crearPresupuesto: ({ proyectoId, importeCentavos, moneda, motivo }) => {
      const version = versionSiguiente.get(proyectoId).version;
      return crearPresupuesto.get(proyectoId, version, importeCentavos, moneda, motivo);
    },
    listarPresupuestos: () => listarPresupuestos.all(),
    cerrar: () => db.close()
  };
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

function texto(datos, campo, maximo, requerido = false) {
  const valor = datos?.[campo] ?? "";
  if (typeof valor !== "string" || valor.trim().length > maximo || (requerido && !valor.trim())) {
    throw new Error(`Revisa el campo ${campo}.`);
  }
  return valor.trim();
}

function fechaValida(valor, campo) {
  if (!valor) return "";
  const fecha = new Date(`${valor}T00:00:00.000Z`);
  if (!/^\d{4}-\d{2}-\d{2}$/.test(valor) || Number.isNaN(fecha.getTime()) || fecha.toISOString().slice(0, 10) !== valor) {
    throw new Error(`Revisa la fecha ${campo}.`);
  }
  return valor;
}

function datosProyecto(datos) {
  const nombre = texto(datos, "nombre", 120, true);
  const clienteId = datos?.clienteId;
  const responsable = texto(datos, "responsable", 120);
  const tecnologias = texto(datos, "tecnologias", 200);
  const inicio = fechaValida(texto(datos, "inicio", 10), "de inicio");
  const entrega = fechaValida(texto(datos, "entrega", 10), "de entrega");
  const avance = datos?.avance ?? 0;
  const estado = datos?.estado ?? "Planeación";
  const estados = ["Planeación", "En progreso", "Pausado", "Completado"];
  if (typeof clienteId !== "number" || !Number.isSafeInteger(clienteId) || clienteId < 1) {
    throw new Error("Selecciona un cliente.");
  }
  if (inicio && entrega && entrega < inicio) throw new Error("La fecha de entrega debe ser posterior al inicio.");
  if (!Number.isInteger(avance) || avance < 0 || avance > 100) throw new Error("El avance debe estar entre 0 y 100.");
  if (!estados.includes(estado)) throw new Error("Selecciona un estado válido.");
  return [nombre, clienteId, responsable, tecnologias, inicio, entrega, avance, estado];
}

function datosPresupuesto(datos) {
  const proyectoId = datos?.proyectoId;
  const importe = datos?.importe;
  const moneda = datos?.moneda;
  const motivo = texto(datos, "motivo", 500, true);
  const importeCentavos = Math.round(importe * 100);
  if (typeof proyectoId !== "number" || !Number.isSafeInteger(proyectoId) || proyectoId < 1) {
    throw new Error("Selecciona un proyecto.");
  }
  if (typeof importe !== "number" || !Number.isFinite(importe) || importe < 0 || !Number.isSafeInteger(importeCentavos)) {
    throw new Error("Revisa el importe aprobado.");
  }
  if (!["MXN", "USD", "EUR"].includes(moneda)) throw new Error("Selecciona una moneda válida.");
  return { proyectoId, importeCentavos, moneda, motivo };
}

module.exports = { abrirDatos, datosCliente, datosProyecto, datosPresupuesto };
