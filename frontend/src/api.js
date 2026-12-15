let csrf = ''

export async function api(path, { method = 'GET', data } = {}) {
  const multipart = data instanceof FormData
  let response
  try {
    response = await fetch(`/api${path}`, {
      method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        ...(!multipart && data !== undefined && { 'Content-Type': 'application/json' }),
        ...(!['GET', 'HEAD'].includes(method) && { 'X-CSRF-TOKEN': csrf }),
      },
      body: multipart ? data : JSON.stringify(data),
    })
  } catch {
    throw new Error('No hay conexión con TrazaCost.')
  }
  const body = await response.json().catch(() => ({}))
  if (body.csrf) csrf = body.csrf
  if (!response.ok) {
    if (response.status === 401 && body.code === 'SESSION_REPLACED') {
      window.dispatchEvent(new CustomEvent('trazacost:session-replaced', { detail: body.message }))
    }
    const message = response.status === 413 ? "El envío supera el tamaño permitido por el servidor." : Object.values(body.errors || {})[0]?.[0] || body.message
    throw Object.assign(new Error(response.status === 419
      ? 'La sesión venció. Vuelve a iniciar sesión.'
      : message || 'No fue posible completar la operación.'), { status: response.status })
  }
  return body
}

export function referenceData(form) {
  const data = new FormData(form)
  if (!data.get('files[]')?.name) data.delete('files[]')
  return data
}
