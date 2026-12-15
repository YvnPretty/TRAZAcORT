import { useEffect, useRef, useState } from 'react'
import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist'
import worker from 'pdfjs-dist/build/pdf.worker.min.mjs?url'

GlobalWorkerOptions.workerSrc = worker

export default function ReferencePdf({ url, name }) {
  const canvas = useRef(null)
  const [pdf, setPdf] = useState(null)
  const [page, setPage] = useState(1)
  const [error, setError] = useState(false)
  useEffect(() => {
    let alive = true
    const task = getDocument({ url, isEvalSupported: false, useSystemFonts: true, maxImageSize: 20000000 })
    task.promise.then(doc => { if (alive) setPdf(doc) }).catch(() => { if (alive) setError(true) })
    return () => { alive = false; task.destroy() }
  }, [url])

  useEffect(() => {
    if (!pdf) return
    let alive = true
    let render
    pdf.getPage(page).then(current => {
      if (!alive) return
      const base = current.getViewport({ scale: 1 })
      const viewport = current.getViewport({ scale: Math.min(1600 / base.width, 2200 / base.height) })
      const target = canvas.current
      target.width = viewport.width
      target.height = viewport.height
      render = current.render({ canvas: target, viewport })
      return render.promise
    }).catch(() => { if (alive) setError(true) })
    return () => { alive = false; render?.cancel() }
  }, [page, pdf])

  if (error) return <p role="alert">No se pudo mostrar el PDF. Descarga el archivo para abrirlo.</p>
  if (!pdf) return <small role="status">Abriendo PDF…</small>
  return <div className="ref-pdf">
    <div className="ref-row">
      <button type="button" disabled={page === 1} onClick={() => setPage(page - 1)}>Anterior</button>
      <small aria-live="polite">Página {page} de {pdf.numPages}</small>
      <button type="button" disabled={page === pdf.numPages} onClick={() => setPage(page + 1)}>Siguiente</button>
    </div>
    <canvas ref={canvas} aria-label={name + ', página ' + page} />
  </div>
}
