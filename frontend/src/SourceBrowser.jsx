import { useEffect, useState } from 'react'
import { api } from './api'

export function SourceBrowser({ endpoint, commit, repository, close }) {
  const [path, setPath] = useState('')
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  useEffect(() => {
    let alive = true
    const query = new URLSearchParams({ commit: commit.sha, path })
    api(endpoint + '/source?' + query).then(value => { if (alive) setResult(value) })
      .catch(e => { if (alive) setError(e.message) })
    return () => { alive = false }
  }, [endpoint, commit.sha, path])

  const segments = path ? path.split('/') : []
  function open(value) {
    if (value === path) return
    setPath(value); setError(''); setResult(null)
  }
  const kind = result?.kind === 'file' ? '/blob/' : '/tree/'
  const url = 'https://github.com/' + repository + kind + commit.sha +
    (path ? '/' + segments.map(encodeURIComponent).join('/') : '')

  return <section className="card tracking-card source-card" aria-label="Archivos del commit">
    <div className="tracking-actions">
      <button className="button" type="button" onClick={close}>Volver a los commits</button>
      <a className="button" href={url} target="_blank" rel="noreferrer">Abrir árbol en GitHub</a>
    </div>
    <h3>Archivos del commit <code>{commit.sha.slice(0, 7)}</code></h3>
    <p>{commit.title}</p>
    <nav className="tracking-actions source-crumb" aria-label="Ruta de archivos">
      <button className="button" onClick={() => open('')}>Raíz</button>
      {segments.map((part, i) => <button className="button" key={i} onClick={() => open(segments.slice(0, i + 1).join('/'))}>{part}</button>)}
    </nav>
    {error ? <p role="alert" className="alert">{error}</p> : !result ? <p role="status">Leyendo archivos…</p>
      : result.kind === 'directory' ? <>
        {result.limited && <p>La lista se acortó. Abre el árbol en GitHub para ver todo el directorio.</p>}
        {!result.entries.length && <p>No hay archivos visibles aquí.</p>}
        <ul className="tracking-stages">{result.entries.map(item => <li key={item.path}>
          <button className="button" onClick={() => open(item.path)}>{item.name}</button><span>{item.type === 'dir' ? 'Carpeta' : 'Archivo'}</span>
        </li>)}</ul>
      </> : result.kind === 'file' ? <pre className="source-code"><code>{result.text}</code></pre>
        : <p>La vista previa solo admite archivos de texto UTF-8 de hasta 150 kB.</p>}
  </section>
}
