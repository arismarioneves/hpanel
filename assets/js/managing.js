import { cached, clearCache, post } from './api.js';
import { switchViaExtension } from './extension.js';
import { h, icon, clear } from './h.js';
import { CACHE_PREFIX } from './swr.js';
import { toast } from './toast.js';

// Faixa "Você está gerenciando os serviços de …" (só existe no layout de sessão real conectada).
const bar = document.querySelector('[data-managing-bar]');
// Sempre `refresh=1`: o servidor consulta a Hostinger a cada página (é assim que um token invalidado ou uma troca feita
// no hPanel aparecem); o cache da aba só cobre a espera.
const ACCESS_PARAMS = { refresh: 1 };
const ACCESS_CACHE = `${CACHE_PREFIX}account-access?${new URLSearchParams(ACCESS_PARAMS)}`;
// Conta cujos serviços esta página exibe (e-mail gerenciado ou null); undefined enquanto não conferida.
let shown;
// A sessão com a Hostinger terminou com esta página aberta: o que está na tela pode ser de outra conta.
let expired = false;

function reloadClean() {
  clearCache();
  location.reload();
}

/**
 * Entra no gerenciamento do acesso `id` ou, sem `id`, volta para a própria conta. A Hostinger troca o token e a conta
 * por trás dele: o cache da aba é descartado e o painel recomeça pelo dashboard. Conectado pela extensão, a troca
 * roda no navegador (o token é o do login no hPanel).
 */
export async function switchAccount(button, id) {
  button.disabled = true;
  button.setAttribute('aria-busy', 'true');
  try {
    if (document.body.dataset.via === 'extension') await switchViaExtension(id ?? null);
    else await post('account-access', id ? { action: 'manage', id } : { action: 'exit' });
    clearCache();
    location.assign('./');
  } catch (err) {
    button.disabled = false;
    button.setAttribute('aria-busy', 'false');
    toast(err.message, 'danger');
  }
}

export function exitButton() {
  const button = h('button', { type: 'button', class: 'btn btn-secondary btn-sm' }, icon('logout'), 'Sair');
  button.addEventListener('click', () => switchAccount(button));
  return button;
}

export function renderManagingBar(state) {
  if (!bar) return;
  if (!state?.managing) {
    bar.hidden = true;
    clear(bar);
    return;
  }
  clear(bar).append(h('div', { class: 'container manage-bar-inner' },
    h('span', {}, icon('info'), h('span', {}, 'Você está gerenciando os serviços de ', h('strong', {}, state.managing))),
    exitButton()));
  bar.hidden = false;
}

/**
 * Acompanha a conta em uso: busca o estado agora e de novo a cada token novo vindo da extensão (login refeito,
 * troca feita no hPanel). Se a conta mudou, o que está na tela (e no cache da aba) é da anterior: recarrega limpo.
 */
export function watchAccess(render) {
  const load = () => cached('account-access', ACCESS_PARAMS, (state, { stale }) => {
    const managing = state.managing ?? null;
    if (!stale && shown !== undefined && shown !== managing) {
      reloadClean();
      return;
    }
    shown = managing;
    render(state);
  }).catch(() => { /* sem o estado, a faixa (e o bloco) só não aparecem */ });
  load();
  // Depois de uma sessão encerrada (logout no hPanel), o login novo pode ser outra conta ou estado: recomeça limpo.
  window.addEventListener('hp:session-renewed', () => (expired ? reloadClean() : load()));
}

// Sessão encerrada na Hostinger (logout ou token invalidado): não dá para afirmar de quem são os serviços.
window.addEventListener('hp:session-expired', () => {
  expired = true;
  try { sessionStorage.removeItem(ACCESS_CACHE); } catch { /* armazenamento indisponível */ }
  renderManagingBar(null);
});

// Em Configurações quem acompanha o estado é a própria página, que também repassa para a faixa.
if (bar && document.body.dataset.page !== 'settings') watchAccess(renderManagingBar);
