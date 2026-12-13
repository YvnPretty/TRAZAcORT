import { useEffect, useEffectEvent } from 'react'
import { api } from './api'

export function useSessionRevocation(session, onReplaced) {
  const notify = useEffectEvent(onReplaced)
  useEffect(() => {
    if (!session) return
    const replaced = event => notify(event.detail)
    const check = () => {
      if (document.visibilityState === 'visible') api('/session').catch(() => {})
    }
    window.addEventListener('trazacost:session-replaced', replaced)
    document.addEventListener('visibilitychange', check)
    const timer = window.setInterval(check, 30000)
    return () => {
      window.removeEventListener('trazacost:session-replaced', replaced)
      document.removeEventListener('visibilitychange', check)
      window.clearInterval(timer)
    }
  }, [session])
}
