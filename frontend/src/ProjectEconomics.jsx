import { money } from './tracking'

const amount = cents => cents == null ? '—' : money(cents)
const inputAmount = cents => cents == null ? '' : (cents / 100).toFixed(2)

export function ProjectEconomics({ record, save, busy }) {
  const { project, economics: stats, totals, workers, milestones } = record
  const { price_cents: price, budget_cents: budget, finance_revision: revision } = project
  const parts = [
    ['Mano de obra', stats.labor], ...stats.technologies.map(t => [t.name, t.cents]),
    ['Otros costos', stats.other], ['Recargos', totals.surcharges],
  ]
  const untracked = milestones.filter(m => m.hours_decision === 'approved' && m.actual_hours > 0 && !m.labor.length)
  const used = budget ? totals.total_cost / budget * 100 : 0
  return <div className="economics">
    <section className="card tracking-card">
      <div className="card-head"><h2>Rentabilidad del proyecto</h2><span className="tag">MXN</span></div>
      <dl className="tracking-totals">
        <div><dt>Precio contratado</dt><dd>{amount(price)}</dd></div>
        <div><dt>Costo acumulado</dt><dd>{amount(totals.total_cost)}</dd></div>
        <div><dt>Utilidad proyectada</dt><dd className={stats.profit < 0 ? 'loss' : 'gain'}>{amount(stats.profit)}</dd></div>
        <div><dt>Margen proyectado</dt><dd>{stats.margin == null ? '—' : stats.margin.toFixed(2) + '%'}</dd></div>
      </dl>
      {budget != null && <div className={'plan-meter' + (stats.remaining < 0 ? ' excess' : '')}>
        <div className="hours-header"><strong>{stats.remaining < 0 ? 'Presupuesto excedido' : 'Presupuesto disponible'} · {amount(Math.abs(stats.remaining))}</strong>
          {budget > 0 && <span>{used.toFixed(1)}% utilizado</span>}</div>
        <progress aria-label="Consumo del presupuesto" value={Math.min(100, budget ? used : totals.total_cost ? 100 : 0)} max="100" />
      </div>}
      {untracked.length > 0 && <p className="alert">Hay {untracked.length} etapas aprobadas sin desglose histórico. Asigna sus horas y revísalas para incluir su costo.</p>}
      <div className="cost-columns"><div><h3>Composición del costo</h3>
        {parts.map(([label, value], i) => <div className="cost-line" key={i}><span>{label}</span><b>{amount(value)}</b></div>)}</div>
        <div><h3>Facturación y cobro</h3>
          {[[stats.over_invoiced ? 'Facturado en exceso' : 'Por facturar', stats.over_invoiced || stats.to_invoice],
            ['Facturado', totals.invoiced], ['Cobrado', totals.collected], ['Por cobrar', totals.balance], ['Saldo a favor', totals.credit]].map(([label, value]) =>
              <div className="cost-line" key={label}><span>{label}</span><b>{amount(value)}</b></div>)}
        </div></div>
      <p className="tracking-muted">La proyección descuenta del precio contratado los costos registrados hasta hoy. Las horas pendientes aún no están incluidas.</p>
    </section>
    <section className="card tracking-card"><h2>Plan financiero</h2>
      <form className="form-grid rate-form" key={revision} onSubmit={e => {
        e.preventDefault()
        save('/plan', 'PUT', { ...Object.fromEntries(new FormData(e.currentTarget)), revision })
      }}>
        <label>Precio contratado (MXN)<input name="price" type="number" step=".01" required min="0" max="9999999999.99" defaultValue={inputAmount(price)} /></label>
        <label>Presupuesto de costos (MXN)<input name="budget" type="number" step=".01" required min="0" max="9999999999.99" defaultValue={inputAmount(budget)} /></label>
        <button className="button primary" disabled={busy}>Guardar plan</button>
      </form>
    </section>
    <section className="card tracking-card"><h2>Tarifas del equipo</h2>
      <p className="tracking-muted">{workers.length ? 'Las tarifas se conservan al capturar las horas. Las actualizaciones aplican a nuevas capturas.' : 'El administrador puede asignar integrantes en Equipo.'}</p>
      {workers.map(w => <form className="form-grid rate-form" key={w.id + '-' + w.hourly_cents} onSubmit={e => {
        e.preventDefault()
        save('/rates/' + w.id, 'PUT', { ...Object.fromEntries(new FormData(e.currentTarget)), previous: w.hourly_cents })
      }}>
        <strong>{w.name}</strong>
        <label>Especialidad<input name="specialty" defaultValue={w.specialty ?? ''} maxLength={80} required /></label>
        <label>MXN por hora<input type="number" name="rate" min=".01" max="999999.99" step=".01" required defaultValue={inputAmount(w.hourly_cents)} /></label>
        <button className="button" disabled={busy}>Guardar tarifa</button>
      </form>)}
    </section>
  </div>
}
