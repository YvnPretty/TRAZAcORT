import { useSyncExternalStore } from 'react'
import { currentTheme, setTheme, subscribeTheme } from './theme'

export function ThemeSwitch() {
  const theme = useSyncExternalStore(subscribeTheme, currentTheme)
  return <div className="theme-switch" role="group" aria-label="Tema de la interfaz">
    <button type="button" aria-pressed={theme === 'light'} aria-label="Tema claro" onClick={() => setTheme('light')}>
      <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round"><circle cx="12" cy="12" r="4" /><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19m0-14-1.5 1.5m-11 11L5 19" /></svg>
      <span>Claro</span>
    </button>
    <button type="button" aria-pressed={theme === 'dark'} aria-label="Tema oscuro" onClick={() => setTheme('dark')}>
      <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinejoin="round"><path d="M20.6 15.4A9 9 0 0 1 8.6 3.4a9 9 0 1 0 12 12Z" /></svg>
      <span>Oscuro</span>
    </button>
  </div>
}
