export const paymentCurrencies = {
  MXN: 'Pesos mexicanos',
  USD: 'Dólares estadounidenses',
  EUR: 'Euros',
}

const scale = 1000000n
const limit = 999999999999n
function units(input, decimals) {
  const [whole, fraction = ''] = input.split('.')
  return BigInt(whole + fraction.padEnd(decimals, '0'))
}

export function calculateQuoteCurrency(base, rate, currency) {
  if (!Object.hasOwn(paymentCurrencies, currency) || !/^\d{1,10}(?:\.\d{1,2})?$/.test(base)) return null
  if (currency !== 'MXN' && !/^\d{1,3}(?:\.\d{1,6})?$/.test(rate)) return null
  const rateUnits = currency === 'MXN' ? scale : units(rate, 6)
  if (rateUnits === 0n) return null
  const amount = (units(base, 2) * scale + rateUnits / 2n) / rateUnits
  if (amount < 1n || amount > limit) return null
  return amount
}
