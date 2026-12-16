let csrf = ''

export async function api(path, { method = 'GET', data, retry = true } = {}) {
  const multipart = data instanceof FormData
  const read = method === 'GET' && (['/session','/portal/projects','/requests'].includes(path) ||
    path.endsWith('/payments') || path.endsWith('/gateway-payments'))
  const repeat = () => api(path, { method, data, retry: false })
  let response
  try {
    response = await fetch(`/api${path}`, {
      method,
      signal: read ? globalThis.AbortSignal?.timeout?.(15000) : undefined,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        ...(!multipart && data !== undefined && { 'Content-Type': 'application/json' }),
        ...(!['GET', 'HEAD'].includes(method) && { 'X-CSRF-TOKEN': csrf }),
      },
      body: multipart ? data : JSON.stringify(data),
    })
  } catch {
    if (read && retry) return repeat()
    throw new Error('No hay conexión con TrazaCost.')
  }
  if (response.status === 204) return {}
  const result = await response.json().catch(() => null)
  if (read && retry && response.status >= 500) return repeat()
  if (response.ok && (!result || typeof result !== 'object')) {
    throw new Error('Respuesta incompleta. Intenta actualizar la vista.')
  }
  const body = result ?? {}
  if (body?.csrf) csrf = body.csrf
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
