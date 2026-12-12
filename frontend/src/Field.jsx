import { roles, statuses } from './modules'

export function Field({ field, record, defaults, customers, onChange }) {
  const [name, label, type = 'text', required] = field
  const value = record?.[name] ?? defaults[name] ?? ''
  const options = {
    role: Object.entries(roles),
    status: Object.entries(statuses),
    customer: customers.filter((r) => r.active || r.id === record?.customer_id).map((r) => [r.id, r.name]),
  }[type]
  return <label>{label}
    {options ? <select name={name} required={required} defaultValue={value} onChange={onChange ? e => onChange(e.target.value) : undefined}>
      {type === 'customer' && <option value="">{required ? 'Seleccionar cliente' : 'Sin asignar (sin acceso a proyectos)'}</option>}
      {options.map(([key, text]) => <option key={key} value={key}>{text}</option>)}
    </select> : type === 'checkbox' ? <input type="checkbox" name={name} defaultChecked={Boolean(value)} />
      : <input name={name} type={type} required={required}
        pattern={type === 'tel' ? String.raw`(?:[0-9](?:[ \-]?[0-9]){9}|\+[1-9](?:[ \-]?[0-9]){9,14})` : undefined}
        placeholder={type === 'tel' ? '10 dígitos o +código de país y número' : undefined}
        title={type === 'tel' ? 'Usa 10 dígitos o de 10 a 15 con prefijo +. Puedes separar con espacios o guiones.' : undefined}
        onInvalid={type === 'tel' ? e => e.target.setCustomValidity(e.target.validity.valueMissing ? 'El teléfono es obligatorio.' : e.target.title) : undefined}
        onInput={type === 'tel' ? e => e.target.setCustomValidity('') : undefined}
        maxLength={type === 'date' ? undefined : type === 'tel' ? 30 : type === 'password' ? 72 : 255}
        minLength={type === 'password' ? 8 : undefined}
        autoComplete={type === 'password' ? 'new-password' : undefined}
        defaultValue={type === 'date' ? String(value).slice(0, 10) : value} />}
  </label>
}
