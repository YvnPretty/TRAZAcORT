import { useState } from 'react'

export function BudgetCsvDownload({ endpoint, compare }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function download() {
    setBusy(true); setError('')
    try {
      const response = await fetch('/api' + endpoint + '?against=' + encodeURIComponent(compare), {
        credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' },
      })
      if ([401, 403].includes(response.status)) throw new Error('Vuelve a iniciar sesión para descargar la comparación.')
      if (response.status === 429) throw new Error('Espera un momento antes de descargar de nuevo.')
      if (!response.ok) throw new Error('No se pudo descargar la comparación. Actualiza la ficha e inténtalo de nuevo.')
      const url = URL.createObjectURL(await response.blob())
      const link = document.createElement('a')
      link.href = url
      link.download = response.headers.get('Content-Disposition')?.match(/filename="?([^";]+)/i)?.[1]
        ?? 'TrazaCost-comparacion-presupuesto.csv'
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (e) {
      setError(e.message === 'Failed to fetch' ? 'No hay conexión con TrazaCost.' : e.message)
    } finally { setBusy(false) }
  }

  return <div className="budget-export">
    <button type="button" className="button" disabled={busy} onClick={download}>
      {busy ? 'Preparando CSV…' : 'Descargar comparación CSV'}
    </button>
    {error && <p className="alert" role="alert">{error}</p>}
  </div>
}
