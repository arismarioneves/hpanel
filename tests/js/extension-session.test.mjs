import { test } from 'node:test';
import assert from 'node:assert/strict';
import { cookieExpiry, isUsable, renewIn, secondsLeft } from '../../extension/hostinger.js';

const b64 = (s) => Buffer.from(s).toString('base64url');
const make = (exp) => `${b64('{"typ":"JWT","alg":"RS256"}')}.${b64(JSON.stringify({ exp, sub: 'x' }))}.${b64('assinatura')}`;
const now = () => Math.floor(Date.now() / 1000);

test('jwt_exp em segundos, milissegundos ou data vira timestamp em segundos', () => {
  assert.equal(cookieExpiry('1893456000'), 1893456000);
  assert.equal(cookieExpiry('1893456000123'), 1893456000);
  assert.equal(cookieExpiry('1893456000.75'), 1893456000);
  assert.equal(cookieExpiry('%221893456000%22'), 1893456000);
  assert.equal(cookieExpiry('2030-01-01T00:00:00Z'), 1893456000);
  assert.equal(cookieExpiry('Tue, 01 Jan 2030 00:00:00 GMT'), 1893456000);
});

test('jwt_exp irreconhecível é ignorado', () => {
  for (const raw of [null, undefined, '', '0', 'deleted', 'tomorrow', '-5', '%E0%A4%A']) {
    assert.equal(cookieExpiry(raw), null, String(raw));
  }
});

test('validade da sessão segue o jwt_exp; sem ele, o exp do token', () => {
  const token = make(now() + 3600);
  assert.ok(Math.abs(secondsLeft({ token, expiresAt: now() + 86400 }) - 86400) <= 1);
  assert.ok(Math.abs(secondsLeft({ token, expiresAt: null }) - 3600) <= 1);
});

test('a troca do token segue o que vencer primeiro', () => {
  assert.ok(Math.abs(renewIn({ token: make(now() + 600), expiresAt: now() + 86400 }) - 600) <= 1);
  assert.ok(Math.abs(renewIn({ token: make(now() + 3600), expiresAt: now() + 300 }) - 300) <= 1);
});

test('sessão utilizável: token bem-formado e jwt_exp no futuro', () => {
  assert.equal(isUsable({ token: make(now() - 10), expiresAt: now() + 3600 }), true);
  assert.equal(isUsable({ token: make(now() + 3600), expiresAt: now() - 10 }), false);
  assert.equal(isUsable({ token: 'nao-e-jwt', expiresAt: now() + 3600 }), false);
});
