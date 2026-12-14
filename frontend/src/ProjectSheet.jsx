import { useEffect, useState } from 'react'
import { api } from './api'
import { statuses } from './modules'
import { MilestoneList, Movements, Totals } from './ProjectSummary'
import { MilestoneForm, MovementForm, VoidForm } from './TrackingForms'
import { CurrencyCalculator } from './CurrencyCalculator'
import { ProjectMessages } from './ProjectMessages'
import { ProjectCode } from './ProjectCode'
import { Agreement } from './IntakeForms'
import { ManagerAssignment } from './ManagerAssignment'
import { ProjectTeam } from './ProjectTeam'
import { BudgetVersions } from './BudgetVersions'
import { day } from './tracking'

export function ProjectSheet({ id, close, problem, client = false, collaborator = false, memberRole, audit, openUsers, canManageTeam, managers, returned }) {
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
      if ([401, 419].includes(e.status)) await problem(e)
      return false
    } finally { setBusy(false) }
  }

  const select = value => { setSelected(value); setVersion(v => v + 1) }
  return <div className="tracking">
    <div className="tracking-actions"><button className="button" onClick={close}>{portal ? 'Volver a mis proyectos' : 'Volver a proyectos'}</button>
      {!portal && audit && record && <button className="button" onClick={() => audit(record?.project)}>Ver auditoría</button>}</div>
    {error && <p className="alert" role="alert">{error}</p>}
    {notice && <p role="status">{notice}</p>}
    {record ? <>
      <header className="card tracking-card"><p className="overline">{client ? 'PORTAL DEL CLIENTE' : memberRole === 'usuario' ? 'ESPACIO DEL USUARIO' : collaborator ? 'ESPACIO DEL EQUIPO' : 'FICHA DEL PROYECTO'}</p>
        <h1>{record.project.name}</h1>
        <p>{statuses[record.project.status]} · Inicio: {day(record.project.start_date)} · Entrega: {day(record.project.delivery_date)}</p>
        {record.project.technologies && <p>Tecnologías: {record.project.technologies}</p>}
      </header>
      <nav aria-label="Ficha del proyecto" className="tracking-actions">
        <button className={'button ' + (section === 'seguimiento' ? 'primary' : '')} aria-pressed={section === 'seguimiento'} onClick={() => setSection('seguimiento')}>Seguimiento</button>
        {!collaborator && <button className={'button ' + (section === 'finanzas' ? 'primary' : '')} aria-pressed={section === 'finanzas'} onClick={() => setSection('finanzas')}>{client ? 'Facturas y pagos' : 'Costos y cobros'}</button>}
        {!portal && <button className={'button ' + (section === 'presupuesto' ? 'primary' : '')}
          aria-pressed={section === 'presupuesto'} onClick={() => setSection('presupuesto')}>Presupuestos</button>}
        <button className={'button ' + (section === 'mensajes' ? 'primary' : '')} aria-pressed={section === 'mensajes'} onClick={() => setSection('mensajes')}>Mensajes</button>
        {(!client || record.code) && <button className={'button ' + (section === 'codigo' ? 'primary' : '')} aria-pressed={section === 'codigo'} onClick={() => setSection('codigo')}>Código</button>}
        {canManageTeam && <button className={'button ' + (section === 'equipo' ? 'primary' : '')} aria-pressed={section === 'equipo'} onClick={() => setSection('equipo')}>Equipo</button>}
      </nav>
      {section === 'equipo' && canManageTeam ? <>
          {managers && <ManagerAssignment project={record.project} users={managers} {...{ save, busy }} />}
          <ProjectTeam {...{ id, openUsers }} />
        </>
        : section === 'codigo' && (!client || record.code) ? <ProjectCode {...{ id, portal, client, returned }} />
        : section === 'presupuesto' && !portal ? <BudgetVersions key={id} id={id} totals={record.totals} problem={problem} />
        : section === 'mensajes' ? <ProjectMessages {...{ id, portal, client }} /> : section === 'seguimiento' ? <div className={client ? '' : 'split'}>
        <section className="card tracking-card"><h2>Etapas y entregas</h2><MilestoneList milestones={record.milestones} edit={client ? null : select} /></section>
        {!client && <section className="card tracking-card"><h2>{selected ? 'Editar etapa' : 'Nueva etapa'}</h2>
          <MilestoneForm key={version} milestone={selected} {...{save, busy}} cancel={() => select(null)} /></section>}
      </div> : <>
        {record.agreement && <Agreement value={record.agreement} />}
        <section className="card tracking-card"><h2>Resumen en pesos mexicanos</h2><Totals totals={record.totals} internal={!client} /></section>
        <div className={client ? '' : 'split'}>
          <section className="card tracking-card"><h2>Movimientos</h2><Movements rows={record.movements} internal={!client} selectVoid={setVoiding} /></section>
          {!client && <section className="card tracking-card">
            {voiding ? <VoidForm key={voiding.id} row={voiding} {...{save, busy}} cancel={() => setVoiding(null)} />
              : <><h2>Nuevo movimiento</h2><MovementForm {...{save, busy}} /></>}
          </section>}
        </div>
        {!client && <CurrencyCalculator />}
      </>}
    </> : !error && <p role="status">Cargando ficha…</p>}
  </div>
}
