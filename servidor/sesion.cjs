"use strict";
const { randomBytes, scryptSync, timingSafeEqual } = require("node:crypto");

function sesiones(correo, clave) {
  if (!correo || typeof clave !== "string" || clave.length < 12 || clave.length > 256) {
    throw new Error("Configura TRAZA_USUARIO y TRAZA_CLAVE (entre 12 y 256 caracteres).");
  }
  const sal = randomBytes(16);
  const hash = scryptSync(clave, sal, 32);
  const activas = new Map();
  const limite = 8 * 60 * 60;
  let intento = [];
  const cookie = req => /(?:^|;\s*)traza=([a-f0-9]{64})(?:;|$)/.exec(req.headers.cookie || "")?.[1];
  const cabecera = (token, duracion) => `traza=${token}; Path=/; HttpOnly; SameSite=Strict; Max-Age=${duracion}`;
  function vigente(req) {
    const token = cookie(req);
    const vence = activas.get(token);
    if (vence > Date.now()) return true;
    activas.delete(token);
    return false;
  }
  function entrar(req, datos) {
    const ahora = Date.now();
    intento = intento.filter(t => ahora - t < 60_000);
    if (intento.length >= 8) return { estado: 429, error: "Demasiados intentos. Espera un minuto." };
    intento.push(ahora);
    const valida = typeof datos?.clave === "string" && datos.clave.length <= 256 &&
      timingSafeEqual(hash, scryptSync(datos.clave, sal, 32));
    if (!valida || datos.correo !== correo) return { estado: 401, error: "Correo o contraseña incorrectos." };
    intento = [];
    for (const [token, vence] of activas) if (vence <= ahora) activas.delete(token);
    activas.delete(cookie(req));
    const token = randomBytes(32).toString("hex");
    activas.set(token, ahora + limite * 1000);
    return { estado: 200, cookie: cabecera(token, limite) };
  }
  function salir(req) {
    activas.delete(cookie(req));
    return cabecera("", 0);
  }
  return { vigente, entrar, salir };
}

module.exports = { sesiones };
