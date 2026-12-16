import { WorkLedger } from './WorkLedger'
import { GatewayPayments } from './GatewayPayments'
import { ProjectCompensation } from './ProjectCompensation'
import { ProjectEconomics } from './ProjectEconomics'
import { References } from './References'
import { Icon } from './Brand'
import './Development.css'
import { HoursReview } from './HoursReview'
import { useEffect, useState } from 'react'
import { api } from './api'
import { statuses } from './modules'
import { MilestoneList, Movements, Totals } from './ProjectSummary'
import { MilestoneForm, MovementForm, VoidForm } from './TrackingForms'
import { CurrencyCalculator } from './CurrencyCalculator'
import { ProjectMessages } from './ProjectMessages'
import { ProjectCode } from './ProjectCode'
import { ProjectTeam } from './ProjectTeam'
import { BudgetVersions } from './BudgetVersions'
import { day } from './tracking'

export function ProjectSheet({ id, close, problem, client = false, collaborator = false, memberRole, audit, openUsers, returned }) {
  const portal = client || collaborator
  const root = (portal ? '/portal/projects/' : '/projects/') + id
  const details = portal ? root : root + '/details'
  const [record, setRecord] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [selected, setSelected] = useState(null)
  const [voiding, setVoiding] = useState(null)
  const [version, setVersion] = useState(0)
  const [section, setSection] = useState(returned ? 'codigo' : 'seguimiento')

  useEffect(() => {
    let active = true
    api(details).then(data => {
      if (active) setRecord(data)
    }).catch(e => { if (active) setError(e.message) })
    return () => { active = false }
  }, [details])

  async function save(path, method, data) {
    setBusy(true); setError(''); setNotice('')
    try {
      await api(root + path, { method, data })
      try { setRecord(await api(details)) }
      catch { setNotice('Se guardó el cambio. Reabre la ficha para actualizarla.'); return true }
      setNotice('Cambios guardados.')
      return true
    } catch (e) {
      setError(e.message)
      if (e.status === 409 && path.startsWith('/milestones/')) {
        try { setRecord(await api(details)); select(null); setError('La etapa cambió. Revisa los datos actualizados antes de continuar.') }
        catch { setError('La etapa cambió. Vuelve a abrir la ficha antes de continuar.') }
      }
      if ([401, 419].includes(e.status)) await problem(e)
      return false
    } finally { setBusy(false) }
  }

  const select = value => { setSelected(value); setVersion(v => v + 1) }
  return <div className="tracking project-space">
    <div className="tracking-actions"><button className="button" onClick={close}>{portal ? 'Volver a mis proyectos' : 'Volver a proyectos'}</button>
      {!portal && audit && record && <button className="button" onClick={() => audit(record?.project)}>Ver auditoría</button>}</div>
    {error && <p className="alert" role="alert">{error}</p>}
    {notice && <p role="status">{notice}</p>}
    {record ? <>
      <header className="card tracking-card project-heading"><p className="overline">{client ? 'PORTAL DEL CLIENTE' : memberRole === 'usuario' ? 'ESPACIO DEL USUARIO' : collaborator ? 'ESPACIO DEL EQUIPO' : 'FICHA DEL PROYECTO'}</p>
        <h1>{record.project.name}</h1>
        <p><span className={"badge badge-" + record.project.status}>{statuses[record.project.status]}</span> · Inicio: {day(record.project.start_date)} · Entrega: {day(record.project.delivery_date)}</p>
        {record.project.is_demo && <p>Proyecto de prueba. No registra cobros, facturas ni costos reales.</p>}
        {record.project.technologies && <p>Tecnologías: {record.project.technologies}</p>}
      </header>
      <nav aria-label="Ficha del proyecto" className="project-tabs">
        {[
          ['seguimiento', 'Seguimiento', 'panel'],
          !client && ['horas', 'Horas', 'time'],
          !portal && !record.project.is_demo && ['plan', 'Rentabilidad', 'trend'],
          !collaborator && !record.project.is_demo && ['finanzas', client ? 'Facturas y pagos' : 'Costos y cobros', 'cash'],
          !portal && !record.project.is_demo && ['presupuesto', 'Presupuestos', 'projects'],
          ['referencias', client ? 'Archivos y referencias' : 'Referencias', client ? 'upload' : 'projects'],
          ['mensajes', 'Chat', 'chat'],
          (!client || record.code) && ['codigo', 'Código y Git', 'git'],
          (collaborator || (openUsers && !record.project.automatic_work)) && !record.project.is_demo && ['pagos-equipo', collaborator ? 'Mi pago' : 'Pagos del equipo', 'cash'],
          openUsers && !record.project.automatic_work && ['equipo', 'Equipo', 'customers'],
        ].filter(Boolean).map(([key, title, icon]) =>
          <button key={key} aria-pressed={section === key} onClick={() => { setSection(key); setNotice(''); setError('') }}>
            <Icon name={icon} />{title}
          </button>)}
      </nav>
      {section === 'equipo' && openUsers ? <ProjectTeam {...{ id, openUsers }} refresh={async () => setRecord(await api(details))} />
        : section === 'pagos-equipo' && (collaborator || openUsers) ? <ProjectCompensation id={id} own={collaborator} />
        : section === 'plan' && !portal ? <ProjectEconomics {...{ record, save, busy }} />
        : section === 'horas' && !client ? <><WorkLedger ledger={record.ledger} /><HoursReview stages={record.milestones} canReview={!portal && !record.project.is_demo} save={save} busy={busy}
          edit={stage => { select(stage); setSection('seguimiento') }} /></>
        : section === 'codigo' && (!client || record.code) ? <ProjectCode {...{ id, portal, client, returned }} />
        : section === 'presupuesto' && !portal ? <BudgetVersions key={id} id={id} totals={record.totals} problem={problem} />
        : section === 'referencias' ? <div className="card tracking-card"><References path={`/projects/${id}/references`} client={client} project expanded={client} /></div>
        : section === 'mensajes' ? <ProjectMessages {...{ id, portal, client }} /> : section === 'seguimiento' ? <div className={client ? '' : 'split'}>
        {collaborator && !record.project.is_demo && <ProjectCompensation id={id} own />}
        <section className="card tracking-card"><h2>{collaborator && record.project.automatic_work ? 'Mis tareas asignadas' : 'Etapas y entregas'}</h2><MilestoneList milestones={record.milestones} edit={client ? null : select} /></section>
        {!client && (!collaborator || !record.project.automatic_work || selected) && <section className="card tracking-card"><h2>{selected ? 'Editar etapa' : 'Nueva etapa'}</h2>
          <MilestoneForm key={version} milestone={selected} workers={record.workers} member={record.member_id} canAssign={record.project.is_demo && !portal} {...{save, busy}} cancel={() => select(null)} /></section>}
      </div> : <>
        {!collaborator && !record.project.is_demo && <GatewayPayments
          endpoint={(client ? '/portal/projects/' : '/projects/') + id + '/gateway-payments'} internal={!client} reconcile={!client} allowPay={client} />}
        <section className="card tracking-card"><h2>Resumen en pesos mexicanos</h2><Totals totals={record.totals} internal={!client} /></section>
        <div className={client ? '' : 'split'}>
          <section className="card tracking-card"><h2>Movimientos</h2><Movements rows={record.movements} internal={!client} selectVoid={setVoiding} /></section>
          {!client && <section className="card tracking-card">
            {voiding ? <VoidForm key={voiding.id} row={voiding} {...{save, busy}} cancel={() => setVoiding(null)} />
              : <><h2>Nuevo movimiento</h2><MovementForm technologies={record.project.technologies} {...{save, busy}} /></>}
          </section>}
        </div>
        {!client && <CurrencyCalculator />}
      </>}
    </> : !error && <p role="status">Cargando ficha…</p>}
  </div>
}
