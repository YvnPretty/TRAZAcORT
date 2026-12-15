export function passwordError(value) {
  if (!value.trim()) return 'Escribe una contraseña.'
  if (value.includes('\0')) return 'La contraseña contiene un carácter no válido.'
  if ([...value].length < 8) return 'Usa al menos 8 caracteres.'
  if (new TextEncoder().encode(value).length > 72) return 'Máximo 72 bytes. Los acentos y emojis pueden ocupar varios bytes.'
  return ''
}

export function confirmationError(value, password) {
  if (!value) return 'Confirma tu contraseña.'
  return value === password ? '' : 'Las contraseñas no coinciden.'
}
