import { test } from 'node:test';
import assert from 'node:assert/strict';
import { POLL_DELAYS, WATCH_LIMIT_MS, formatLastRun, pollDelay, runState } from '../../assets/js/cron-run.js';

const BEFORE = '2026-12-04T00:00:06+00:00';
const job = (status, lastRunAt = BEFORE) => ({ id: 'a', status, lastRunAt });

test('em execução continua; ao sair de running depois de ter rodado, terminou', () => {
  assert.equal(runState(job('running'), { before: BEFORE, sawRunning: false, attempts: 1 }), 'running');
  assert.equal(runState(job('idle'), { before: BEFORE, sawRunning: true, attempts: 3 }), 'finished');
});

test('execução rápida demais para ser vista como running: lastRunAt novo basta', () => {
  assert.equal(runState(job('idle', '2026-12-04T17:10:00+00:00'), { before: BEFORE, sawRunning: false, attempts: 1 }), 'finished');
  assert.equal(runState(job('idle', '2026-12-04T17:10:00+00:00'), { before: null, sawRunning: false, attempts: 1 }), 'finished');
});

test('sem sinal de execução: espera uma leitura, desiste na segunda', () => {
  assert.equal(runState(job('idle'), { before: BEFORE, sawRunning: false, attempts: 1 }), 'running');
  assert.equal(runState(job('idle'), { before: BEFORE, sawRunning: false, attempts: 2 }), 'not_started');
  assert.equal(runState(job('never_ran', null), { before: null, sawRunning: false, attempts: 2 }), 'not_started');
});

test('tarefa sumiu da lista ou sem status: desconhecido (para de acompanhar)', () => {
  assert.equal(runState(undefined, { before: BEFORE, sawRunning: true, attempts: 1 }), 'unknown');
  assert.equal(runState(job(null), { before: BEFORE, sawRunning: false, attempts: 1 }), 'unknown');
});

test('intervalos crescem e repetem o último até o limite', () => {
  assert.deepEqual([0, 1, 2, 3, 4, 9].map(pollDelay), [2000, 4000, 8000, 15000, 15000, 15000]);
  assert.ok(POLL_DELAYS.reduce((a, b) => a + b) < WATCH_LIMIT_MS);
});

test('última execução no formato brasileiro; data inválida → null', () => {
  assert.match(formatLastRun('2026-12-04T15:00:06+00:00'), /^04\/12\/2026,? \d{2}:\d{2}$/);
  assert.equal(formatLastRun(null), null);
  assert.equal(formatLastRun('ontem'), null);
});
