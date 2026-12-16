import { day, money, stageNames } from './tracking'

export function CollaboratorWork({ work, loading, failed, openProject, refresh }) {
  const pending = work?.pending ?? []
  const projects = work?.projects ?? []
  return <section className="card collaborator-work" aria-labelledby="my-work-title">
    <div className="card-head">
      <div><p className="overline">SOLO TÚ · CONFIDENCIAL</p><h2 id="my-work-title">Mis tareas y mi pago</h2></div>
      <button className="button" type="button" disabled={loading} onClick={refresh}>Actualizar</button>
    </div>
    {loading ? <p role="status">Cargando tus asignaciones…</p> : failed ?
      <p role="alert">No se pudo cargar tu trabajo. Vuelve a intentar.</p>
      : !projects.length && !pending.length
        ? <p>Todavía no tienes tareas ni monto asignado. Aparecerán cuando el gestor guarde un plan que te incluya.</p>
        : <div className="portal-grid">{pending.map(p => <WorkCard key={'pending-' + p.id} assignment={p} pending />)}
          {projects.map(p => <WorkCard key={p.id} assignment={p} open={() => openProject(p.id)} />)}</div>}
  </section>
}

function WorkCard({ assignment: a, pending, open }) {
  return <article className="card portal-project">
    <h3>{a.title}</h3>
    <p className="tag">{pending ? 'Por iniciar' : a.is_demo ? 'Proyecto de prueba' : 'Proyecto asignado'}</p>
    <dl><div><dt>{pending || a.payment?.estimated ? 'Monto previsto' : 'Monto acordado'}</dt>
      <dd>{a.payment ? money(a.payment.agreed_cents, a.payment.currency)
        : a.is_demo ? 'Sin pago real' : 'Pendiente de definir'}</dd></div></dl>
    {a.payment?.hourly_cents > 0 && <p>Tarifa por hora · <strong>{money(a.payment.hourly_cents)}</strong>
      {a.payment.currency !== 'MXN' && <> · {money(a.payment.rate, a.payment.currency)}</>}</p>}
    {a.payment && <small>{a.payment.paid_at ? 'Registrado como pagado' : 'Este importe no confirma un depósito.'}</small>}
    <h4>Qué vas a hacer</h4>
    {a.tasks.length ? <ul>{a.tasks.map((t, i) => <li key={t.id ?? i}>
      <strong>{t.title}</strong><small>{stageNames[t.status] ?? 'Pendiente'} · {t.planned_hours == null ? '' : t.planned_hours + ' h · '}
        Entrega: {day(t.due_on)}</small>
    </li>)}</ul> : <p>Aún no hay tareas a tu nombre.</p>}
    {open && <button className="button primary" type="button" onClick={open}>Abrir proyecto</button>}
  </article>
}
