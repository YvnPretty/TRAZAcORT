const allowed = {
  status: ['all', 'planning', 'active', 'paused', 'completed', 'cancelled'],
  due: ['all', 'next7', 'next30', 'overdue', 'undated'],
  order: ['default', 'delivery', 'name'],
}

export function readPortalPreference(id, key) {
  try {
    const value = sessionStorage.getItem(['trazacost', 'portal', id, key].join(':'))
    if (allowed[key]?.includes(value)) return value
  } catch { /* Storage disabled; use the default. */ }
  return allowed[key][0]
}

export function writePortalPreferences(id, values) {
  try {
    for (const [key, value] of Object.entries(values)) if (allowed[key]?.includes(value)) {
      sessionStorage.setItem(['trazacost', 'portal', id, key].join(':'), value)
    }
  } catch { /* Filters still work without storage. */ }
}
