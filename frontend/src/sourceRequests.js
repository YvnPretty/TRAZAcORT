import { api } from './api'

export function sourceRequest(cache, endpoint, repository, sha, mode, path = '') {
  const query = new URLSearchParams({ commit: sha, mode, ...(path ? { path } : {}) })
  const url = endpoint + '/source?' + query
  const key = repository + '|' + url
  if (cache.has(key)) return cache.get(key)
  const pending = api(url).catch(error => {
    if (cache.get(key) === pending) cache.delete(key)
    throw error
  })
  cache.set(key, pending)
  if (cache.size > 24) cache.delete(cache.keys().next().value)
  return pending
}

export function groupPaths(paths) {
  const result = new Map()
  for (const [path, type] of Object.entries(paths || {})) {
    const i = path.lastIndexOf('/')
    const parent = i < 0 ? '' : path.slice(0, i)
    if (!result.has(parent)) result.set(parent, [])
    result.get(parent).push({ path, type, name: path.slice(i + 1) })
  }
  for (const entries of result.values()) {
    entries.sort((a, b) => (a.type !== b.type ? a.type === 'dir' ? -1 : 1 : a.name.localeCompare(b.name)))
  }
  return result
}
