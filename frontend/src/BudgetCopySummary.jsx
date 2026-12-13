import { useState } from 'react'
import { money } from './tracking'

export function BudgetCopySummary({ base, target, targetLabel }) {
  const [notice, setNotice] = useState('')
  async function copy() {
    const delta = target.total_cost - base.totals.total_cost
    const summary = [
      'TrazaCost · variación de presupuesto',
      'Base: V' + base.number + ' · ' + base.label + ' · ' + money(base.totals.total_cost),
      'Comparación: ' + targetLabel + ' · ' + money(target.total_cost),
      'Variación: ' + (delta > 0 ? '+' : '') + money(delta),
    ].join('\n')
    try {
      await navigator.clipboard.writeText(summary)
      setNotice('Resumen copiado.')
    } catch {
      setNotice('No se pudo copiar. Puedes descargar el CSV.')
    }
  }
  return <div>
    <button type="button" className="button" onClick={copy}>Copiar resumen de costos</button>
    {notice && <p role="status">{notice}</p>}
  </div>
}
