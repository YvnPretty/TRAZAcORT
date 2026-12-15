import { useEffect, useState } from 'react'
import { api } from './api'
import { Icon } from './Brand'
import { day } from './tracking'
import { SourceBrowser } from './SourceBrowser'
import { GitHubPicker } from './GitHubPicker'
import { RepositoryProposals } from './RepositoryProposals'
import { sourceRequest } from './sourceRequests'

export function ProjectCode({ id, portal, client, returned }) {
  const endpoint = (portal ? '/portal/projects/' : '/projects/') + id + '/repository'
  const [link, setLink] = useState(undefined)
  const [selected, setSelected] = useState(null)
  const [feed, setFeed] = useState(null)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [edit, setEdit] = useState(false)
  const [search, setSearch] = useState('')
  const [cache] = useState(() => new Map())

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

  const firstSha = feed?.commits?.[0]?.sha
  useEffect(() => {
    if (firstSha && link?.repository) {
      sourceRequest(cache, endpoint, link.repository, firstSha, 'index').catch(() => {})
    }
  }, [cache, endpoint, firstSha, link?.repository])

  async function linked(value) {
    setSearch(''); setLink(value); setEdit(false); setFeed(null)
    await refresh()
  }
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
      data.client_visible = data.client_visible === 'on'
      const result = await api(endpoint, { method: 'PUT', data })
      setSearch(''); setLink(result.link); setEdit(false); setFeed(null); setNotice('Repositorio vinculado.')
      await refresh()
    } catch (e) { setError(e.message) }
    finally { setSaving(false) }
  }

  if (selected && link) return <SourceBrowser key={selected.sha} endpoint={endpoint} commit={selected}
    repository={link.repository} cache={cache} close={() => setSelected(null)} />
  const commits = feed?.commits.filter(item => [item.sha, item.title, item.github_login, item.author]
    .some(v => v?.toLowerCase().includes(search.trim().toLowerCase()))) || []
  return <div className="git-space">
    <section className="card tracking-card git-log">
    <div className="hours-header"><h2><Icon name="git" /> {link?.repository || 'Repositorio del proyecto'}</h2>
      {link && <code className="branch">{link.branch}</code>}</div>
    <p className="tracking-muted">{client ? 'Código compartido con el cliente' : 'Historial de GitHub'} · Solo lectura</p>
    {error && <p className="alert" role="alert">{error}</p>}
    {notice && <p role="status">{notice}</p>}
    {link === undefined && !error && <p role="status">Cargando repositorio…</p>}
    {link === null && portal && <p>No hay un repositorio disponible para este proyecto.</p>}
    {!portal && (link === null || edit) && <form className="form-grid" onSubmit={save}>
      <label>Repositorio público de GitHub<input name="repository" required maxLength={165} placeholder="https://github.com/equipo/proyecto" defaultValue={link?.repository} /></label>
      <label>Rama<input name="branch" required maxLength={100} defaultValue={link?.branch || 'main'} /></label>
      <label><input name="client_visible" type="checkbox" defaultChecked={!!link?.client_visible} /> Mostrar código y commits al cliente asignado</label>
      <button className="button primary" disabled={saving}>{saving ? 'Validando…' : edit ? 'Guardar configuración' : 'Vincular repositorio'}</button>
      {edit && <button type="button" className="button" onClick={() => setEdit(false)} disabled={saving}>Cancelar</button>}
    </form>}
    {link && !edit && <>
      <div className="tracking-actions repo-actions">
        <a className="button primary" href={'https://github.com/' + link.repository} target="_blank" rel="noreferrer">Abrir repositorio en GitHub</a>
        <button className="button" disabled={loading} onClick={refresh}>{loading ? 'Consultando GitHub…' : 'Actualizar commits'}</button>
        {!portal && <button className="button" disabled={loading} onClick={() => setEdit(true)}>Configurar acceso</button>}
      </div>
      {!portal && <p className="tracking-muted">{link.client_visible ? 'Visible para el cliente' : 'Solo el equipo'}</p>}
      {feed?.commits.length > 0 && <label className="commit-search">Últimos {feed.commits.length} commits
        <input type="search" placeholder="Buscar por autor, mensaje o SHA" value={search} onChange={e => setSearch(e.target.value)} />
      </label>}
      {feed?.commits.length > 0 && !commits.length && <p role="status">Ningún commit coincide con tu búsqueda.</p>}
      {feed && !feed.commits.length && <p>La rama no tiene commits para mostrar.</p>}
      {feed && feed.commits.length > 0 && <ul className="commit-list">
        {commits.map(item => <li key={item.sha}><div>
          <a href={item.url} target="_blank" rel="noreferrer"><strong>{item.title}</strong></a>
          <p>{item.author}{item.github_login ? ' (@' + item.github_login + ')' : ''} · {day(item.date)}</p>
        </div><div className="tracking-actions"><code>{item.sha.slice(0, 7)}</code>
          <button className="button" onClick={() => setSelected(item)} aria-label={'Ver código de ' + item.sha.slice(0, 7)}>Ver código</button></div></li>)}
      </ul>}
    </>}
  </section>
    {!client && <aside className="git-settings">
      {!portal && <RepositoryProposals endpoint={endpoint} onLinked={linked} />}
      <GitHubPicker {...{ id, returned }} collaborator={portal} onLinked={linked} />
    </aside>}
  </div>
}
