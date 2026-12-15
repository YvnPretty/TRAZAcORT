import { test } from 'node:test'
import assert from 'node:assert/strict'
import { passwordError, confirmationError } from '../src/password.js'

test('Cuenta caracteres Unicode y mide el límite en bytes', () => {
  for (const value of ['', '        ', 'abc1234', '😀'.repeat(7), 'a'.repeat(73), 'ñ'.repeat(37), 'abcdefg\0']) {
    assert.ok(passwordError(value))
  }
  for (const value of ['12345678', 'ñ'.repeat(36), '😀'.repeat(18)]) assert.equal(passwordError(value), '')
})

test('La confirmación debe coincidir exactamente, sin recortar espacios', () => {
  assert.ok(confirmationError('', 'abcdefgh'))
  assert.ok(confirmationError('abcdefgh ', 'abcdefgh'))
  assert.equal(confirmationError('abcdefgh', 'abcdefgh'), '')
})
