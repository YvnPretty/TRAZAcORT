let csrf = ''

export async function api(path, { method = 'GET', data } = {}) {
  let response
  try {
    response = await fetch(`/api${path}`, {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        ...(data !== undefined && { 'Content-Type': 'application/json' }),
        ...(!['GET', 'HEAD'].includes(method) && { 'X-CSRF-TOKEN': csrf }),
      },
      body: data === undefined ? undefined : JSON.stringify(data),
    })
  } catch {
    throw new Error('No hay conexión con TrazaCost.')
  }
  const body = await response.json().catch(() => ({}))
  if (!response.ok) {
    const message = Object.values(body.errors || {})[0]?.[0] || body.message
    throw Object.assign(new Error(response.status === 419
      ? 'La sesión venció. Vuelve a iniciar sesión.'
      : message || 'No fue posible completar la operación.'), { status: response.status })
  }
  if (body.csrf) csrf = body.csrf
  return body
}
