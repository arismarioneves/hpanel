import test from 'node:test';
import assert from 'node:assert/strict';
import { allowsSsh, futureDate, generatePassword, powerButton, validPassword } from '../../assets/js/vps-view.js';

const rule = (protocol, port = '22', action = 'accept') => ({ protocol, port, action });

test('senha gerada cumpre os requisitos da senha root', () => {
  for (let i = 0; i < 50; i++) assert.ok(validPassword(generatePassword()));
  assert.equal(validPassword('Abcdefgh123"'), false);
});

test('firewall só libera SSH quando uma regra de aceitação cobre a porta 22', () => {
  assert.equal(allowsSsh([rule('SSH')]), true);
  assert.equal(allowsSsh([rule('TCP', '20:30')]), true);
  assert.equal(allowsSsh([rule('TCP', '80'), rule('SSH', '22', 'drop'), rule('UDP', '22')]), false);
});

test('data de validade já vencida não é exibida', () => {
  const now = Date.parse('2026-12-30T12:00:00');
  assert.equal(futureDate('2026-12-13 19:00:22', now), null);
  assert.ok(futureDate('2027-01-13 19:00:22', now));
});

test('botão de energia vira Iniciar com o VPS parado e trava durante transições', () => {
  assert.deepEqual(powerButton({ state: 'running', locked: false }), { kind: 'restart-stop', enabled: true });
  assert.deepEqual(powerButton({ state: 'stopped', locked: false }), { kind: 'start', enabled: true });
  assert.equal(powerButton({ state: 'stopped', locked: true }).enabled, false);
  for (const state of ['starting', 'stopping', 'suspended', 'recovery']) assert.equal(powerButton({ state, locked: false }).enabled, false);
});
