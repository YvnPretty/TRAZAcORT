"use strict";
const http = require("node:http");
const { readFile } = require("node:fs/promises");
const { join } = require("node:path");
const { abrirDatos, datosCliente, datosProyecto, datosPresupuesto } = require("./datos.cjs");
const { sesiones } = require("./sesion.cjs");

const tipos = { html: "text/html", css: "text/css", js: "text/javascript" };
const archivos = /^(?:\/index\.html|\/vistas\/(?:panel|clientes|proyectos|usuarios)\.html|\/assets\/(?:css\/(?:base|vistas)\.css|js\/(?:presupuesto|acceso|clientes|proyectos|panel)\.js))$/;
const base = join(__dirname, "..");
const json = (res, estado, datos) => {
  res.writeHead(estado, { "Content-Type": "application/json; charset=utf-8", "Cache-Control": "no-store" });
  res.end(JSON.stringify(datos));
};

async function leerJson(req) {
  if (req.headers["content-type"]?.split(";")[0] !== "application/json") throw Error("Se requiere JSON.");
  const trozos = [];
  let total = 0;
  for await (const bloque of req) {
    total += bloque.length;
    if (total <= 4096) trozos.push(bloque);
  }
  if (total > 4096) throw Error("La solicitud es demasiado grande.");
  try { return JSON.parse(Buffer.concat(trozos)); }
  catch { throw Error("Solicitud no válida."); }
}

function crearApp({ correo, clave, ruta }) {
  const sesion = sesiones(correo, clave);
  const db = abrirDatos(ruta);
  async function api(req, res, url) {
    const metodo = req.method;
    if (["POST", "PUT", "DELETE"].includes(metodo)) {
      const local = req.socket.localPort;
      if (req.headers.origin && ![`http://127.0.0.1:${local}`, `http://localhost:${local}`].includes(req.headers.origin)) {
        return json(res, 403, { error: "Origen no permitido." });
      }
    }
    if (url === "/api/sesion" && metodo === "GET") return json(res, 200, { activa: sesion.vigente(req) });
    if (url === "/api/sesion" && metodo === "POST") {
      const entrada = sesion.entrar(req, await leerJson(req));
      if (entrada.cookie) res.setHeader("Set-Cookie", entrada.cookie);
      return json(res, entrada.estado, entrada.error ? { error: entrada.error } : { activa: true });
    }
    if (!sesion.vigente(req)) return json(res, 401, { error: "Inicia sesión para continuar." });
    if (url === "/api/salir" && metodo === "POST") {
      await leerJson(req);
      res.setHeader("Set-Cookie", sesion.salir(req));
      return json(res, 200, { activa: false });
    }
    if (url === "/api/clientes" && metodo === "GET") return json(res, 200, db.listar());
    if (url === "/api/clientes" && metodo === "POST") {
      const cliente = datosCliente(await leerJson(req));
      return json(res, 201, db.crear(cliente));
    }
    const clienteId = /^\/api\/clientes\/(\d+)$/.exec(url);
    if (clienteId && metodo === "PUT") {
      const cliente = datosCliente(await leerJson(req));
      const actualizado = db.actualizar(Number(clienteId[1]), cliente);
      return actualizado
        ? json(res, 200, actualizado)
        : json(res, 404, { error: "No se encontró el cliente." });
    }
    if (clienteId && metodo === "DELETE") {
      const id = Number(clienteId[1]);
      if (!db.listar().some(cliente => cliente.id === id)) return json(res, 404, { error: "No se encontró el cliente." });
      if (db.clienteTieneProyectos(id)) {
        return json(res, 409, { error: "No se puede eliminar un cliente con proyectos asociados." });
      }
      db.eliminar(id);
      return json(res, 200, { eliminado: true });
    }
    if (url === "/api/proyectos" && metodo === "GET") return json(res, 200, db.listarProyectos());
    if (url === "/api/proyectos" && metodo === "POST") {
      const proyecto = datosProyecto(await leerJson(req));
      if (!db.clienteExiste(proyecto[1])) return json(res, 400, { error: "Selecciona un cliente registrado." });
      return json(res, 201, db.crearProyecto(proyecto));
    }
    const proyectoId = /^\/api\/proyectos\/(\d+)$/.exec(url);
    if (proyectoId && metodo === "PUT") {
      const proyecto = datosProyecto(await leerJson(req));
      if (!db.clienteExiste(proyecto[1])) return json(res, 400, { error: "Selecciona un cliente registrado." });
      const actualizado = db.actualizarProyecto(Number(proyectoId[1]), proyecto);
      return actualizado
        ? json(res, 200, actualizado)
        : json(res, 404, { error: "No se encontró el proyecto." });
    }
    if (proyectoId && metodo === "DELETE") {
      const id = Number(proyectoId[1]);
      if (!db.obtenerProyecto(id)) return json(res, 404, { error: "No se encontró el proyecto." });
      if (!db.eliminarProyecto(id)) {
        return json(res, 409, { error: "No se puede eliminar un proyecto con historial de presupuestos." });
      }
      return json(res, 200, { eliminado: true });
    }
    if (url === "/api/presupuestos" && metodo === "GET") return json(res, 200, db.listarPresupuestos());
    if (url === "/api/presupuestos" && metodo === "POST") {
      const presupuesto = datosPresupuesto(await leerJson(req));
      if (!db.obtenerProyecto(presupuesto.proyectoId)) return json(res, 400, { error: "Selecciona un proyecto registrado." });
      return json(res, 201, db.crearPresupuesto(presupuesto));
    }
    return json(res, 404, { error: "Ruta no disponible." });
  }
  const server = http.createServer(async (req, res) => {
    res.setHeader("X-Content-Type-Options", "nosniff");
    res.setHeader("Content-Security-Policy", "default-src 'self'; frame-ancestors 'none'; form-action 'self'");
    const path = (req.url || "").split("?")[0];
    if (path.startsWith("/api/")) {
      try { return await api(req, res, path); }
      catch (error) {
        if (error.code) {
          console.error(error.code);
          return json(res, 500, { error: "No se pudo guardar o consultar el registro." });
        }
        return json(res, error.statusCode || 400, { error: error.message });
      }
    }
    const archivo = path === "/" ? "/index.html" : path;
    if (req.method !== "GET" || !archivos.test(archivo)) return json(res, 404, { error: "Página no disponible." });
    try {
      const bytes = await readFile(join(base, archivo));
      res.writeHead(200, { "Content-Type": tipos[archivo.split(".").pop()] + "; charset=utf-8" });
      res.end(bytes);
    } catch { json(res, 404, { error: "Página no disponible." }); }
  });
  server.once("close", db.cerrar);
  return server;
}
module.exports = { crearApp };
