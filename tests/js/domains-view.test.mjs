import { test } from 'node:test';
import assert from 'node:assert/strict';
import { FILTERS, accountDomains, daysUntil, isAvailable, mergeDomains, registrationLabel, siteName } from '../../assets/js/domains-view.js';

const NOW = Date.parse('2026-12-04T12:00:00Z');
const reg = (domain, extra = {}) => ({ domain, kind: 'registered', status: 'active', expiresAt: '2027-06-01', ...extra });
const site = (domain, extra = {}) => ({ domain, type: 'addon', orderId: 1, isSubdomain: false, enabled: true, serverTitle: 'S1', ...extra });

test('um item por domínio, com registro e servidores; subdomínios ficam de fora', () => {
  const rows = mergeDomains(
    [reg('b.com'), reg('a.com')],
    [site('a.com', { type: 'main' }), site('a.com', { orderId: 2, type: 'parked', serverTitle: null }), site('ead.a.com', { isSubdomain: true }), site('fora.com')],
  );
  assert.deepEqual(rows.map((r) => r.domain), ['a.com', 'b.com', 'fora.com']);
  assert.equal(rows[0].sites.length, 2);
  assert.equal(rows[0].sites[1].serverTitle, null);
  assert.equal(rows[2].registration, null);
});

test('disponível = registrado, ativo, sem site e fora de transferência', () => {
  const [hosted, free, pending, transfer] = mergeDomains(
    [reg('a.com'), reg('b.com'), reg('c.com', { kind: 'free', status: 'pending_setup' }), reg('d.com', { kind: 'transfer' })],
    [site('a.com')],
  );
  assert.deepEqual([hosted, free, pending, transfer].map(isAvailable), [false, true, false, false]);
});

test('filtros: sem site, com site, registrados fora e vencendo em até 30 dias', () => {
  const rows = mergeDomains(
    [reg('vence.com', { expiresAt: '2026-12-20' }), reg('livre.com'), reg('usado.com')],
    [site('usado.com'), site('fora.com')],
  );
  const pick = (key) => rows.filter(FILTERS.find((f) => f[0] === key)[2]).map((r) => r.domain);
  assert.deepEqual(pick('available'), ['livre.com', 'vence.com']);
  assert.deepEqual(pick('hosted'), ['fora.com', 'usado.com']);
  assert.deepEqual(pick('external'), ['fora.com']);
  // `expiring` usa a data atual; o caso com data fixa está no teste de registrationLabel.
  assert.equal(pick('all').length, 4);
});

test('vencimento: dias restantes contam até o fim do dia; sem data → null', () => {
  assert.equal(daysUntil('2026-12-04', NOW), 0);
  assert.equal(daysUntil('2026-12-03', NOW), -1);
  assert.equal(daysUntil(null, NOW), null);
  assert.equal(daysUntil('logo', NOW), null);
});

test('rótulo do registro por situação', () => {
  assert.deepEqual(registrationLabel(null, NOW), { text: 'Registrado fora da Hostinger', tone: '' });
  assert.deepEqual(registrationLabel(reg('a.com'), NOW), { text: 'Vence em 01/06/2027', tone: 'ok' });
  assert.deepEqual(registrationLabel(reg('a.com', { expiresAt: '2026-12-20' }), NOW), { text: 'Vence em 20/12/2026', tone: 'warn' });
  assert.deepEqual(registrationLabel(reg('a.com', { expiresAt: '2026-11-01' }), NOW), { text: 'Venceu em 01/11/2026', tone: 'danger' });
  assert.deepEqual(registrationLabel(reg('a.com', { kind: 'free', status: 'pending_setup', expiresAt: null }), NOW), { text: 'Grátis · ainda não ativado', tone: 'warn' });
  assert.deepEqual(registrationLabel(reg('a.com', { kind: 'transfer' }), NOW), { text: 'Em transferência', tone: 'info' });
});

test('domínios da conta para novo site: registrados ativos ou com site; transferência e pendentes ficam de fora', () => {
  const rows = mergeDomains(
    [reg('livre.com'), reg('usado.com'), reg('vindo.com', { kind: 'transfer' }), reg('brinde.com', { kind: 'free', status: 'pending_setup' })],
    [site('usado.com'), site('fora.com')],
  );
  assert.deepEqual(accountDomains(rows).map((r) => r.domain), ['fora.com', 'livre.com', 'usado.com']);
});

test('nome do site: subdomínio opcional, com mais de um nível, e rótulos inválidos recusados', () => {
  assert.equal(siteName('', 'noazul.com'), 'noazul.com');
  assert.equal(siteName('  ABC ', 'noazul.com'), 'abc.noazul.com');
  assert.equal(siteName('loja.sp.', 'noazul.com'), 'loja.sp.noazul.com');
  for (const bad of ['-abc', 'abc-', 'a b', 'a..b', 'ação', 'a_b', 'x'.repeat(64)]) assert.equal(siteName(bad, 'noazul.com'), null, bad);
});
