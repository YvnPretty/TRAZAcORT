import { useEffect, useState } from 'react'
import { api } from './api'
import { day } from './tracking'
import { SourceBrowser } from './SourceBrowser'

export function ProjectCode({ id }) {
  const endpoint = '/projects/' + id + '/repository'
  const [link, setLink] = useState(undefined)
  const [selected, setSelected] = useState(null)
  const [feed, setFeed] = useState(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [edit, setEdit] = useState(false)

  useEffect(() => {
    let alive = true
    api(endpoint).then(({ link: saved }) => {
      if (!alive) return
      setLink(saved)
      if (!saved) return
      setLoading(true)
      return api(endpoint + '/commits').then(data => { if (alive) setFeed(data) })
    }).catch(e => { if (alive) setError(e.message) })
      .finally(() => { if (alive) setLoading(false) })
    return () => { alive = false }
  }, [endpoint])

  async function refresh() {
    setLoading(true); setError('')
    try { setFeed(await api(endpoint + '/commits')) }
    catch (e) { setError(e.message) }
    finally { setLoading(false) }
  }

  async function save(e) {
    e.preventDefault()
    setSaving(true); setError(''); setNotice('')
    try {
      const data = Object.fromEntries(new FormData(e.currentTarget))
      const result = await api(endpoint, { method: 'PUT', data })
      setLink(result.link); setEdit(false); setFeed(null); setNotice('Repositorio vinculado.')
      await refresh()
    } catch (e) { setError(e.message) }
    finally { setSaving(false) }
  }

  if (selected && link) return <SourceBrowser key={selected.sha} endpoint={endpoint} commit={selected}
    repository={link.repository} close={() => setSelected(null)} />
  return <section className="card tracking-card">
    <p className="overline">CÓDIGO · VISTA INTERNA</p><h2>Commits de GitHub</h2>
    <p>Suban el código a GitHub con su propia cuenta. Aquí verás los commits de la rama vinculada.</p>
    {error && <p className="alert" role="alert">{error}</p>}
    {notice && <p role="status">{notice}</p>}
    {link === undefined && !error && <p role="status">Cargando repositorio…</p>}
    {(link === null || edit) && <form className="form-grid" onSubmit={save}>
      <label>Repositorio público de GitHub<input name="repository" required maxLength={165} placeholder="https://github.com/equipo/proyecto" defaultValue={link?.repository} /></label>
      <label>Rama<input name="branch" required maxLength={100} defaultValue={link?.branch || 'main'} /></label>
      <button className="button primary" disabled={saving}>{saving ? 'Validando…' : 'Vincular repositorio'}</button>
      {edit && <button type="button" className="button" onClick={() => setEdit(false)} disabled={saving}>Cancelar</button>}
    </form>}
    {link && !edit && <>
      <div className="tracking-actions repo-actions">
        <a className="button primary" href={'https://github.com/' + link.repository} target="_blank" rel="noreferrer">Abrir repositorio en GitHub</a>
        <button className="button" disabled={loading} onClick={refresh}>{loading ? 'Consultando GitHub…' : 'Actualizar commits'}</button>
        <button className="button" disabled={loading} onClick={() => setEdit(true)}>Cambiar vínculo</button>
      </div>
      <p>{link.repository} · Rama <strong>{link.branch}</strong></p>
      <p className="tracking-muted">Se muestran los 12 más recientes. Los cambios pueden tardar alrededor de un minuto en reflejarse.</p>
      {feed && !feed.commits.length && <p>La rama no tiene commits para mostrar.</p>}
      {feed && feed.commits.length > 0 && <ul className="tracking-stages">
        {feed.commits.map(item => <li key={item.sha}><div>
          <a href={item.url} target="_blank" rel="noreferrer"><strong>{item.title}</strong></a>
          <p>{item.author}{item.github_login ? ' (@' + item.github_login + ')' : ''} · {day(item.date)}</p>
        </div><div className="tracking-actions"><code>{item.sha.slice(0, 7)}</code>
          <button className="button" onClick={() => setSelected(item)} aria-label={'Ver código de ' + item.sha.slice(0, 7)}>Ver código</button></div></li>)}
      </ul>}
    </>}
  </section>
}
