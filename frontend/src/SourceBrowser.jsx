import { useEffect, useMemo, useState } from 'react'
import { groupPaths, sourceRequest } from './sourceRequests'

export function SourceBrowser({ endpoint, commit, repository, close, cache }) {
  const [wrap, setWrap] = useState(false)
  const [path, setPath] = useState('')
  const [index, setIndex] = useState(null)
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)
  const isFile = index?.paths?.[path] === 'file'
  const grouped = useMemo(() => groupPaths(index?.paths), [index])

  useEffect(() => {
    if (index) return undefined
    let alive = true
    sourceRequest(cache, endpoint, repository, commit.sha, 'index')
      .then(value => { if (alive) setIndex(value) })
      .catch(e => { if (alive) setError(e.message) })
    return () => { alive = false }
  }, [cache, endpoint, repository, commit.sha, index, attempt])

  useEffect(() => {
    if (!isFile) return undefined
    let alive = true
    sourceRequest(cache, endpoint, repository, commit.sha, 'file', path)
      .then(value => { if (alive) setResult(value) })
      .catch(e => { if (alive) setError(e.message) })
    return () => { alive = false }
  }, [cache, endpoint, repository, commit.sha, path, attempt, isFile])

  const segments = path ? path.split('/') : []
  function open(value) {
    if (value === path) return
    setPath(value); setError(''); setResult(null)
  }
  const url = 'https://github.com/' + repository + (isFile ? '/blob/' : '/tree/') + commit.sha +
    (path ? '/' + segments.map(encodeURIComponent).join('/') : '')
  const entries = grouped.get(path) || []

  return <section className="card tracking-card source-card" aria-label="Archivos del commit">
    <div className="tracking-actions">
      <button className="button" type="button" onClick={close}>Volver a los commits</button>
      {isFile && <button className="button" aria-pressed={wrap} onClick={() => setWrap(!wrap)}>{wrap ? 'Líneas originales' : 'Ajustar líneas'}</button>}
      <a className="button" href={url} target="_blank" rel="noreferrer">{isFile ? 'Abrir archivo en GitHub' : 'Abrir árbol en GitHub'}</a>
    </div>
    <h3>Archivos del commit <code>{commit.sha.slice(0, 7)}</code></h3>
    <p>{commit.title}</p>
    <nav className="tracking-actions source-crumb" aria-label="Ruta de archivos">
      <button className="button" aria-current={!path ? 'location' : undefined} onClick={() => open('')}>Raíz</button>
      {segments.map((part, i) => <button className="button" key={i} aria-current={i === segments.length - 1 ? 'location' : undefined}
        onClick={() => open(segments.slice(0, i + 1).join('/'))}>{part}</button>)}
    </nav>
    {error ? <><p role="alert" className="alert">{error}</p>
      <button className="button" onClick={() => { setError(''); setAttempt(n => n + 1) }}>Reintentar</button></>
      : !index ? <p role="status">Preparando carpetas del commit…</p>
      : !isFile ? <>
        {index.limited && <p>La lista se acortó. Abre el árbol en GitHub para ver todo el directorio.</p>}
        {!entries.length && <p>No hay archivos visibles aquí.</p>}
        <ul className="tracking-stages">{entries.map(item => <li key={item.path}>
          <button className="button" onClick={() => open(item.path)}>{item.name}</button><span>{item.type === 'dir' ? 'Carpeta' : 'Archivo'}</span>
        </li>)}</ul>
      </> : !result ? <p role="status">Cargando {segments.at(-1)}…</p>
      : result.kind === 'file' ? <pre tabIndex={0} className={wrap ? "source-code wrapped" : "source-code"}><code>{result.text}</code></pre>
        : <p>La vista previa solo admite archivos de texto UTF-8 de hasta 150 kB.</p>}
  </section>
}
