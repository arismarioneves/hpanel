/** Domínios da conta — lógica pura: junta registro na Hostinger e sites, filtra e descreve o vencimento. */

const DAY = 86400000;
export const EXPIRING_DAYS = 30;

/**
 * Um item por domínio: `registration` (null = registrado fora da Hostinger) e `sites` (servidores onde tem site).
 * Subdomínios hospedados ficam de fora: são sites, não domínios. Ordem alfabética.
 */
export function mergeDomains(registered, hosted) {
  const rows = new Map();
  const row = (domain) => {
    if (!rows.has(domain)) rows.set(domain, { domain, registration: null, sites: [] });
    return rows.get(domain);
  };
  for (const r of registered) row(r.domain).registration = { kind: r.kind, status: r.status, expiresAt: r.expiresAt };
  for (const s of hosted) {
    if (s.isSubdomain) continue;
    row(s.domain).sites.push({ orderId: s.orderId, type: s.type, serverTitle: s.serverTitle ?? null, enabled: s.enabled });
  }
  return [...rows.values()].sort((a, b) => a.domain.localeCompare(b.domain));
}

/** Dias até a data (AAAA-MM-DD, fim do dia em UTC); negativo = já venceu; null sem data. */
export function daysUntil(date, now = Date.now()) {
  const t = date ? Date.parse(`${date}T23:59:59Z`) : NaN;
  return Number.isNaN(t) ? null : Math.floor((t - now) / DAY);
}

/**
 * Domínios que a conta pode usar em "Adicionar site" (com ou sem subdomínio): registrados na Hostinger e
 * ativos (fora de transferência) ou que já têm site em algum servidor.
 */
export const accountDomains = (rows) =>
  rows.filter((r) => r.sites.length > 0 || (r.registration?.status === 'active' && r.registration.kind !== 'transfer'));

const LABEL = /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/;

/**
 * Nome do site a partir do subdomínio digitado (vazio = o próprio domínio). Aceita mais de um nível
 * (`loja.sp`); null se algum rótulo for inválido.
 */
export function siteName(sub, base) {
  const s = String(sub).trim().toLowerCase().replace(/\.+$/, '');
  if (!s) return base;
  return s.split('.').every((label) => LABEL.test(label)) ? `${s}.${base}` : null;
}

const isActive = (reg) => reg?.status === 'active';

/** Registrado na Hostinger, ativo e sem site em nenhum servidor: pode virar um site novo. */
export const isAvailable = (row) => isActive(row.registration) && row.registration.kind !== 'transfer' && row.sites.length === 0;

export const isExpiring = (row, now = Date.now()) => {
  const d = isActive(row.registration) ? daysUntil(row.registration.expiresAt, now) : null;
  return d !== null && d <= EXPIRING_DAYS;
};

export const FILTERS = [
  ['all', 'Todos', () => true],
  ['available', 'Sem site', isAvailable],
  ['hosted', 'Com site', (r) => r.sites.length > 0],
  ['external', 'Registrados fora', (r) => r.registration === null],
  ['expiring', 'Vencendo', (r) => isExpiring(r)],
];

const formatDay = (date) => date.split('-').reverse().join('/');

/** Texto e tom do registro: `{ text, tone }` (tone '', ok, info, warn ou danger). */
export function registrationLabel(reg, now = Date.now()) {
  if (!reg) return { text: 'Registrado fora da Hostinger', tone: '' };
  if (reg.kind === 'transfer') return { text: 'Em transferência', tone: 'info' };
  if (!isActive(reg)) return { text: reg.kind === 'free' ? 'Grátis · ainda não ativado' : 'Aguardando ativação', tone: 'warn' };
  const days = daysUntil(reg.expiresAt, now);
  if (days === null) return { text: reg.kind === 'free' ? 'Grátis com o plano' : 'Ativo', tone: 'ok' };
  if (days < 0) return { text: `Venceu em ${formatDay(reg.expiresAt)}`, tone: 'danger' };
  const tone = days <= EXPIRING_DAYS ? 'warn' : 'ok';
  return { text: `${reg.kind === 'free' ? 'Grátis · vence' : 'Vence'} em ${formatDay(reg.expiresAt)}`, tone };
}
