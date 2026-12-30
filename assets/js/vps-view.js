/** Regras puras das telas de VPS (sem DOM). */

export const ROOT_SYMBOLS = "-().&@?'#,/;+";

/** Todos os estados que o hPanel conhece. */
const STATES = {
  running: ['Em execução', 'ok'],
  stopped: ['Parado', 'danger'],
  stopping: ['Parando', 'warn'],
  starting: ['Iniciando', 'warn'],
  recreating: ['Recriando', 'warn'],
  maintenance: ['Em manutenção', 'warn'],
  initial: ['Aguardando configuração', 'warn'],
  creating: ['Criando', 'warn'],
  installing: ['Instalando', 'warn'],
  updating: ['Atualizando', 'warn'],
  transferring: ['Transferindo', 'warn'],
  restoring: ['Restaurando', 'warn'],
  recovery: ['Modo de emergência', 'warn'],
  error: ['Com erro', 'danger'],
  suspended: ['Suspenso', 'danger'],
  destroying: ['Excluindo', 'danger'],
  destroyed: ['Excluído', 'danger'],
  deleted: ['Excluído', 'danger'],
};

/** `[rótulo, tom]` do estado do VPS; estado desconhecido aparece como veio. */
export const stateLabel = (state) => STATES[state] || [state || 'Desconhecido', 'warn'];

/** Botão de energia: `start` com o VPS parado (ou ligando), senão `restart-stop`; só habilitado em estado final e sem ação em andamento. */
export const powerButton = ({ state, locked }) => ({
  kind: state === 'stopped' || state === 'starting' ? 'start' : 'restart-stop',
  enabled: !locked && (state === 'stopped' || state === 'running'),
});

/** Requisitos da senha root, na ordem exibida. */
export const passwordChecks = (p) => [
  ['De 12 a 50 caracteres, sem espaços', p.length >= 12 && p.length <= 50 && !/\s/.test(p)],
  ['Letra maiúscula', /[A-Z]/.test(p)],
  ['Letra minúscula', /[a-z]/.test(p)],
  ['Número', /\d/.test(p)],
  [`Um símbolo: ${ROOT_SYMBOLS}`, [...p].some((c) => ROOT_SYMBOLS.includes(c))],
  ['Só letras, números e esses símbolos', [...p].every((c) => /[A-Za-z0-9]/.test(c) || ROOT_SYMBOLS.includes(c))],
];

export const validPassword = (p) => passwordChecks(p).every(([, ok]) => ok);

/** Senha de 20 caracteres que cumpre todos os requisitos. `random(n)` devolve um inteiro em [0, n). */
export function generatePassword(random = (n) => crypto.getRandomValues(new Uint32Array(1))[0] % n) {
  const pool = `ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789${ROOT_SYMBOLS}`;
  for (;;) {
    const p = Array.from({ length: 20 }, () => pool[random(pool.length)]).join('');
    if (validPassword(p)) return p;
  }
}

export function formatBytes(bytes) {
  const n = Number(bytes) || 0;
  const units = ['B', 'KB', 'MB', 'GB', 'TB'];
  const i = n > 0 ? Math.min(units.length - 1, Math.floor(Math.log(n) / Math.log(1024))) : 0;
  return `${(n / 1024 ** i).toLocaleString('pt-BR', { maximumFractionDigits: i ? 1 : 0 })} ${units[i]}`;
}

/** Franquia de tráfego em MB; o plano conta 1 TB = 1000 GB (4096000 MB = "4 TB"). */
export function formatBandwidth(mb) {
  const gb = (Number(mb) || 0) / 1024;
  const [n, unit] = gb >= 1000 ? [gb / 1000, 'TB'] : [gb, 'GB'];
  return `${n.toLocaleString('pt-BR', { maximumFractionDigits: 1 })} ${unit}`;
}

export function uptimeLabel(seconds) {
  if (seconds == null) return '—';
  const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
  if (seconds >= 86400) return plural(Math.floor(seconds / 86400), 'dia');
  if (seconds >= 3600) return plural(Math.floor(seconds / 3600), 'hora');
  return plural(Math.floor(seconds / 60), 'minuto');
}

export const backupLabel = (days) => ({ 1: 'Diariamente', 7: 'Semanalmente' }[days] || (days ? `A cada ${days} dias` : '—'));

/** Data de validade só quando ainda não passou: a Hostinger pode devolver a do ciclo anterior. */
export function futureDate(text, now = Date.now()) {
  const d = text ? new Date(text.replace(' ', 'T')) : null;
  return d && d.getTime() > now ? d.toLocaleDateString('pt-BR') : null;
}

export const DNS_PRESETS = {
  google: { ns1: '8.8.8.8', ns2: '8.8.4.4' },
  cloudflare: { ns1: '1.1.1.1', ns2: '1.0.0.1' },
};

/** Protocolos do firewall: porta `null` = escolhida pelo usuário; texto = fixa. */
export const PROTOCOLS = {
  TCP: null, UDP: null,
  SSH: '22', HTTP: '80', HTTPS: '443', MySQL: '3306', PostgreSQL: '5432',
  ICMP: 'any', ICMPv6: 'any', GRE: 'any', ESP: 'any', AH: 'any',
};

/** Há regra que deixa o SSH (porta 22) passar? */
export const allowsSsh = (rules) => rules.some((r) => {
  if (r.action !== 'accept') return false;
  if (r.protocol === 'SSH') return true;
  if (r.protocol !== 'TCP') return false;
  const [from, to = from] = r.port.split(':').map(Number);
  return from <= 22 && to >= 22;
});
