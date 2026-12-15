const key = 'trazacost:theme'
const listeners = new Set()

function restoreTheme() {
  try {
    const saved = localStorage.getItem(key)
    if (saved === 'light' || saved === 'dark') return saved
  } catch { /* Preferences are optional. */ }
  return 'dark'
}

let theme = restoreTheme()
document.documentElement.dataset.theme = theme

export const currentTheme = () => theme
export const subscribeTheme = (listener) => {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

export function setTheme(next) {
  if (next === theme || !['light', 'dark'].includes(next)) return
  theme = next
  document.documentElement.dataset.theme = next
  try { localStorage.setItem(key, next) } catch { /* Apply it for this page. */ }
  listeners.forEach(listener => listener())
}
