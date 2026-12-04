// Sessão do hPanel neste navegador: leitura dos cookies jwt (HttpOnly, só a extensão alcança) e jwt_exp (validade
// da sessão) e padrões de origem.

export const HPANEL = 'https://hpanel.hostinger.com/';
export const HPANEL_PATTERN = `${HPANEL}*`;
// O cookie jwt pode valer para todo o domínio (.hostinger.com); o Chrome só avisa mudanças de cookie (cookies.onChanged)
// nos domínios com permissão, por isso o domínio raiz também está no manifest.
export const HOSTINGER_PATTERNS = [HPANEL_PATTERN, '*://hostinger.com/*'];

const SHAPE = /^eyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/;

/** `exp` do payload (sem validar assinatura: quem valida é a Hostinger) ou null. */
export function expiry(token) {
  try {
    const payload = JSON.parse(atob(token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/')));
    return typeof payload.exp === 'number' ? payload.exp : null;
  } catch {
    return null;
  }
}

/**
 * Validade (timestamp em segundos) do valor do cookie jwt_exp: segundos, milissegundos ou uma data com ano.
 * null se o valor não for reconhecido.
 */
export function cookieExpiry(raw) {
  let v;
  try {
    v = decodeURIComponent(String(raw ?? '')).trim().replace(/^"|"$/g, '');
  } catch {
    return null;
  }
  if (v === '') return null;
  if (/^\d{1,16}(\.\d+)?$/.test(v)) {
    const n = Math.floor(Number(v));
    const seconds = n >= 100_000_000_000 ? Math.floor(n / 1000) : n;
    return seconds > 0 ? seconds : null;
  }
  const ms = /\d{4}/.test(v) ? Date.parse(v) : NaN;
  return Number.isFinite(ms) && ms > 0 ? Math.floor(ms / 1000) : null;
}

// Sessão = `{token, expiresAt}`: `expiresAt` vem do jwt_exp (mais confiável que o `exp` do JWT) ou é null quando
// o navegador não tem esse cookie; aí vale o `exp` do token.
const expiresOf = (session) => session.expiresAt ?? expiry(session.token);

const until = (exp) => (exp === null ? Infinity : exp - Math.floor(Date.now() / 1000));

/** Segundos até a sessão expirar; Infinity quando nem o jwt_exp nem o token informam a validade. */
export const secondsLeft = (session) => until(expiresOf(session));

/**
 * Segundos até o token precisar ser trocado: o que vencer primeiro entre o `exp` do próprio JWT e o jwt_exp.
 * A sessão pode durar mais que cada token; renovar no prazo do token mantém o painel funcionando até o jwt_exp.
 */
export const renewIn = (session) => Math.min(until(expiry(session.token)), secondsLeft(session));

export const isUsable = (session) => typeof session?.token === 'string' && SHAPE.test(session.token) && secondsLeft(session) > 0;

const isHostinger = (cookie) => cookie.domain.replace(/^\./, '').endsWith('hostinger.com');
export const isSessionCookie = (cookie) => (cookie.name === 'jwt' || cookie.name === 'jwt_exp') && isHostinger(cookie);

// Todos os cookies da Hostinger com esse nome que a extensão alcança, de qualquer subdomínio e caminho.
const hostingerCookies = (name) => chrome.cookies.getAll({ domain: 'hostinger.com', name });

/**
 * Sessões candidatas: cada cookie jwt com a validade do jwt_exp do mesmo domínio e caminho. Sem esse par, só um
 * jwt único herda o jwt_exp de maior validade (a Hostinger pode gravá-lo em outro caminho); com vários jwt, um
 * antigo herdaria a validade do atual, então fica com o `exp` do próprio token.
 */
async function candidates() {
  const [jwts, exps] = await Promise.all([hostingerCookies('jwt'), hostingerCookies('jwt_exp')]);
  const parsed = exps.map((c) => ({ domain: c.domain, path: c.path, exp: cookieExpiry(c.value) })).filter((c) => c.exp !== null);
  const latest = jwts.length === 1 ? parsed.reduce((max, c) => (max === null || c.exp > max ? c.exp : max), null) : null;
  return jwts.map((c) => ({
    cookie: c,
    session: { token: c.value, expiresAt: parsed.find((e) => e.domain === c.domain && e.path === c.path)?.exp ?? latest },
  }));
}

/**
 * Sessão do hPanel neste navegador (`{token, expiresAt}`), se houver uma ainda válida. Pode haver mais de um
 * cookie jwt (domínio inteiro e só hpanel, caminhos diferentes, ou um antigo com o JWT já vencido): vale a
 * utilizável de maior validade.
 */
export async function readSession() {
  const usable = (await candidates()).map((c) => c.session).filter(isUsable);
  usable.sort((a, b) => secondsLeft(b) - secondsLeft(a));
  return usable[0] ?? null;
}

/** Resumo dos cookies jwt, sem o valor: domínio, caminho, se há jwt_exp, se é utilizável e minutos restantes. */
export async function describeJwtCookies() {
  return (await candidates()).map(({ cookie, session }) => ({
    domain: cookie.domain,
    path: cookie.path,
    jwtExp: session.expiresAt !== null,
    usable: isUsable(session),
    minutesLeft: secondsLeft(session) === Infinity ? null : Math.floor(secondsLeft(session) / 60),
  }));
}

/** Padrão de permissão de uma origem; sem porta, porque o Chrome ignora a porta ao casar o padrão. */
export function originPattern(url) {
  const u = new URL(url);
  return `${u.protocol}//${u.hostname}/*`;
}

/** Origens de painéis autorizadas pelo usuário (as da Hostinger são fixas no manifest e ficam de fora). */
export async function panelPatterns() {
  const { origins = [] } = await chrome.permissions.getAll();
  return origins.filter((o) => !HOSTINGER_PATTERNS.includes(o));
}
