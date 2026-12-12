import { roles, statuses } from './modules'

export function Field({ field, record, defaults, customers }) {
  const [name, label, type = 'text', required] = field
  const value = record?.[name] ?? defaults[name] ?? ''
  const options = {
    role: Object.entries(roles),
    status: Object.entries(statuses),
    customer: customers.filter((r) => r.active || r.id === record?.customer_id).map((r) => [r.id, r.name]),
  }[type]
  return <label>{label}
    {options ? <select name={name} required={required} defaultValue={value}>
      {type === 'customer' && <option value="">Seleccionar cliente</option>}
      {options.map(([key, text]) => <option key={key} value={key}>{text}</option>)}
    </select> : type === 'checkbox' ? <input type="checkbox" name={name} defaultChecked={Boolean(value)} />
      : <input name={name} type={type} required={required}
        maxLength={type === 'date' ? undefined : type === 'tel' ? 30 : type === 'password' ? 72 : 255}
        minLength={type === 'password' ? 8 : undefined}
        autoComplete={type === 'password' ? 'new-password' : undefined}
        defaultValue={type === 'date' ? String(value).slice(0, 10) : value} />}
  </label>
}
