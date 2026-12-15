import { lazy, Suspense, useEffect, useState } from 'react'
import { api, referenceData } from './api'
import './References.css'

const ReferencePdf = lazy(() => import("./ReferencePdf"))

const size = bytes => bytes < 1048576 ? Math.ceil(bytes / 1024) + ' KB' : (bytes / 1048576).toFixed(1) + ' MB'

export function ReferenceFields() {
  const [files, setFiles] = useState([])
  function choose(e) {
    const input = e.target
    const selected = Array.from(input.files)
    const warning = selected.length > 3 ? 'Selecciona hasta tres archivos.'
      : selected.some(f => f.size > 8388608) ? 'Cada archivo debe pesar 8 MB o menos.' : ''
    input.setCustomValidity(warning)
    if (warning) input.reportValidity()
    setFiles(selected)
  }
  return <div className="ref-fields">
    <label className="ref-picker">Archivos de referencia (opcional)
      <input type="file" multiple name="files[]" onChange={choose} accept=".pdf,.pptx,.png,.jpg,.jpeg" />
      <small>PDF, PowerPoint (.pptx), PNG o JPG · Hasta 3 archivos de 8 MB por envío</small>
    </label>
    {files.map((file, i) => <small key={i}>{file.name} · {size(file.size)}</small>)}
    <label>Repositorio de GitHub (opcional)
      <input type="url" name="github" placeholder="https://github.com/usuario/proyecto" autoComplete="off" maxLength={230} />
    </label>
    <small>Comparte solo el enlace. Si es privado, concede acceso al equipo en GitHub.</small>
  </div>
}

function ReferenceItem({ item, path }) {
  const [preview, show] = useState(false)
  const url = '/api' + path + '/' + item.id
  const link = ['github', 'link'].includes(item.kind)
  const github = item.kind === 'github'
  return <div className="ref-item">
    <div className="ref-row">
      <span className="ref-kind">{github ? 'GitHub' : link ? 'Enlace' : item.kind.toUpperCase()}</span>
      <div className="ref-name"><strong>{github ? item.name.split('/').slice(3).join('/') : item.name}</strong>
        <small>{!link && size(item.bytes) + ' · '}{item.created_at.slice(0, 10)}</small></div>
      {link ? <a href={item.name} target="_blank" rel="noopener noreferrer">{github ? 'Abrir en GitHub ↗' : 'Abrir enlace ↗'}</a> : <>
        {item.kind !== 'pptx' && <button type="button" aria-expanded={preview} onClick={() => show(!preview)}>{preview ? 'Cerrar vista' : 'Vista previa'}</button>}
        <a href={url} download={item.name}>Descargar</a>
      </>}
    </div>
    {preview && (item.kind === 'pdf' ? <Suspense fallback={<small>Abriendo PDF…</small>}><ReferencePdf name={item.name} url={url + "?preview=1"} /></Suspense>
      : <img src={url + '?preview=1'} alt={item.name} />)}
  </div>
}

export function References({ path, client, project, expanded = false }) {
  const [items, setItems] = useState(null)
  const [error, fail] = useState('')
  const [busy, setBusy] = useState(true)
  const [adding, setAdding] = useState(expanded)
  const [updated, setUpdated] = useState(false)
  const [version, reload] = useState(0)
  useEffect(() => {
    let active = true
    api(path).then(data => { if (active) setItems(data.items) })
      .catch(e => { if (active) fail(e.message) })
      .finally(() => { if (active) setBusy(false) })
    return () => { active = false }
  }, [path, version])

  async function submit(e) {
    e.preventDefault()
    const data = referenceData(e.currentTarget)
    setBusy(true)
    fail('')
    try {
      const result = await api(path, { method: 'POST', data })
      setItems(result.items)
      setAdding(false)
      setUpdated(true)
    } catch (e) { fail(e.message) }
    finally { setBusy(false) }
  }

  return <section className="ref-panel" aria-label="Referencias del cliente">
    <div className="ref-row">
      <h3>{client ? 'Mis referencias' : 'Referencias del cliente'} {items?.length > 0 && ' · ' + items.length}</h3>
      <button type="button" disabled={busy} onClick={() => { fail(''); setBusy(true); reload(v => v + 1) }}>Actualizar referencias</button>
    </div>
    {items?.length === 0 && <p>{client ? 'Comparte ejemplos visuales o un repositorio para explicar tu idea.' : 'El cliente aún no ha compartido referencias.'}</p>}
    {error && <p role="alert" className="alert">{error}</p>}
    {updated && <small role="status">Referencias guardadas.</small>}
    {client && !adding && <button type="button" className="button primary" onClick={() => { setAdding(true); setUpdated(false) }}>Subir archivos o vincular GitHub</button>}
    {client && adding && <form className="request-form" onSubmit={submit}>
      <ReferenceFields />
      <small>Podrán verlas administración y {project ? 'el equipo asignado' : 'quien cotice y el equipo asignado'}. El límite total es de 20 referencias y 40 MB.</small>
      <div className="request-actions">
        <button className="button primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar referencias'}</button>
        <button type="button" className="button" disabled={busy} onClick={() => { setAdding(false); fail('') }}>Cancelar</button>
      </div>
    </form>}
    {items?.map(item => <ReferenceItem key={item.id} item={item} path={path} />)}
  </section>
}
