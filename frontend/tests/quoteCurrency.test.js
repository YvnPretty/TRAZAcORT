import assert from 'node:assert/strict'
import test from 'node:test'
import { calculateQuoteCurrency } from '../src/paymentCurrency.js'

test('convierte el total MXN a moneda elegida, al centavo', () => {
  assert.equal(calculateQuoteCurrency('18000', '18', 'USD'), 100000n)
  assert.equal(calculateQuoteCurrency('20000', '20.5', 'EUR'), 97561n)
  assert.equal(calculateQuoteCurrency('18000.05', '', 'MXN'), 1800005n)
  assert.equal(calculateQuoteCurrency('0.03', '2', 'USD'), 2n)
})
test('rechaza monedas, importes o tasas inválidos y límites extremos', () => {
  for (const input of [['10', '18', 'GBP'], ['0', '18', 'EUR'], ['10', '0', 'USD'],
    ['10.001', '18', 'USD'], ['0.01', '100', 'USD'], ['9999999999.99', '0.000001', 'USD']]) {
    assert.equal(calculateQuoteCurrency(...input), null)
  }
})
