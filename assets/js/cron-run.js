/** Acompanhamento de "Executar agora" — lógica pura, mesmo ritmo do hPanel. */

/** Espera antes de cada nova leitura da lista (ms); a última se repete. */
export const POLL_DELAYS = [2000, 4000, 8000, 15000];
/** Depois disso, desiste de acompanhar (a tarefa segue rodando na Hostinger). */
export const WATCH_LIMIT_MS = 120000;

export const pollDelay = (attempt) => POLL_DELAYS[Math.min(attempt, POLL_DELAYS.length - 1)];

/**
 * Situação de uma execução disparada, a cada leitura da lista.
 * `before`: `lastRunAt` antes do disparo; `sawRunning`: já houve leitura com `running`; `attempts`: leituras feitas.
 * → `running` (continuar), `finished`, `not_started` (duas leituras sem sinal de execução) ou `unknown` (sem status).
 */
export function runState(job, { before, sawRunning, attempts }) {
  if (!job?.status) return 'unknown';
  if (job.status === 'running') return 'running';
  if (sawRunning || job.lastRunAt !== before) return 'finished';
  return attempts >= 2 ? 'not_started' : 'running';
}

/** "Última execução: 09/10/2026 12:05" no fuso do navegador; null se a data não for válida. */
export function formatLastRun(iso) {
  const d = iso ? new Date(iso) : null;
  if (!d || Number.isNaN(d.getTime())) return null;
  return d.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
}
