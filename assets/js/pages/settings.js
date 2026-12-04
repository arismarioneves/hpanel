import '../app.js';
import { clearCache, get, post } from '../api.js';
import { renewViaExtension } from '../extension.js';
import { h, icon, $, $$, clear } from '../h.js';
import { setThemeMode, themeMode } from '../theme.js';
import * as favs from '../favorites.js';
import { clearRecent } from '../palette.js';
import { toast } from '../toast.js';
import { confirmDialog } from '../modal.js';
import { exitButton, renderManagingBar, switchAccount, watchAccess } from '../managing.js';

const state = $('#connState');

function busy(button, isBusy) {
  button.disabled = isBusy;
  button.setAttribute('aria-busy', String(isBusy));
}

const statusLine = (dot, text, detail) => h('div', { class: 'stack' },
  h('div', { class: 'conn-status' }, h('span', { class: `dot ${dot}` }), text),
  detail ? h('span', { class: 'muted small' }, detail) : null);

function renewButton(viaExtension) {
  const button = h('button', { type: 'button', class: 'btn btn-secondary btn-sm' }, icon('refresh'), 'Renovar agora');
  button.addEventListener('click', async () => {
    busy(button, true);
    try {
      await (viaExtension ? renewViaExtension() : post('renew'));
      toast('Token renovado.', 'ok');
      refresh();
    } catch (err) {
      toast(err.message, 'danger');
    } finally {
      busy(button, false);
    }
  });
  return button;
}

function logoutButton() {
  const button = h('button', { type: 'button', class: 'btn btn-danger-ghost btn-sm' }, icon('logout'), 'Sair');
  button.addEventListener('click', async () => {
    if (!(await confirmDialog('Sair da conta?', 'O token é apagado deste servidor. Para voltar, será preciso conectar de novo.', 'Sair', 'danger'))) return;
    busy(button, true);
    try {
      await post('logout');
      clearCache();
      location.assign('./');
    } catch (err) {
      toast(err.message, 'danger');
      busy(button, false);
    }
  });
  return button;
}

const connectLink = (label, primary) => h('a', { class: `btn ${primary ? 'btn-primary' : 'btn-secondary'} btn-sm`, href: 'connect' }, label);

async function refresh() {
  let s;
  try {
    s = await get('session');
  } catch (err) {
    clear(state).append(h('p', {}, err.message));
    return;
  }
  if (!s.connected) {
    location.assign('./');
    return;
  }

  if (s.demo) {
    clear(state).append(
      statusLine('dot-warn', 'Modo demonstração', 'Você está vendo dados fictícios. Nada aqui vem da Hostinger.'),
      h('div', { class: 'row' },
        connectLink('Conectar sua conta', true),
        h('button', { type: 'button', class: 'btn btn-secondary btn-sm', 'data-action': 'logout' }, icon('logout'), 'Sair do demo')));
    return;
  }

  if (s.expired) {
    clear(state).append(
      statusLine('dot-warn', 'Sessão expirada', 'Conecte de novo com um token novo para continuar.'),
      h('div', { class: 'row' }, connectLink('Reconectar', true), logoutButton()));
    return;
  }

  const minutes = s.minutesLeft;
  const near = minutes !== null && minutes <= 15;
  const viaExtension = s.via === 'extension';
  const renewal = viaExtension
    ? 'renovado pela extensão, junto com o seu login no hPanel'
    : 'renovado automaticamente enquanto você usa o painel';
  clear(state).append(
    statusLine(near ? 'dot-warn' : 'dot-ok', viaExtension ? 'Conectado à Hostinger via extensão' : 'Conectado à Hostinger', minutes === null
      ? 'Validade do token desconhecida.'
      : `Token válido por ${minutes} min · ${renewal}.`),
    h('div', { class: 'row' }, renewButton(viaExtension), connectLink('Trocar conta', false), logoutButton()));
}

// Contas compartilhadas: o bloco só aparece com acesso disponível ou com outra conta sendo gerenciada.
const accessCard = $('#accessCard');
const accessBody = $('#accessBody');

function manageButton(access) {
  const button = h('button', { type: 'button', class: 'btn btn-secondary btn-sm' }, 'Gerenciar serviços');
  button.addEventListener('click', () => switchAccount(button, access.id));
  return button;
}

function renderAccess(state) {
  renderManagingBar(state);
  if (state.managing) {
    clear(accessBody).append(h('div', { class: 'conn' },
      statusLine('dot-info', 'Gerenciando outra conta', `Você está gerenciando os serviços de ${state.managing}. Saia para voltar à sua conta.`),
      h('div', { class: 'row' }, exitButton())));
    accessCard.hidden = false;
    return;
  }
  if (!state.accesses.length) {
    accessCard.hidden = true;
    return;
  }
  clear(accessBody).append(
    h('p', { class: 'hint' }, 'Contas Hostinger que deram a você acesso aos serviços delas. Ao gerenciar uma, o painel passa a mostrar os servidores dela até você sair.'),
    h('ul', { class: 'access-list' }, state.accesses.map((access) => h('li', { class: 'access' },
      h('span', { class: 'access-info' },
        h('strong', {}, access.email),
        h('span', { class: 'muted small' }, `${access.services} ${access.services === 1 ? 'serviço' : 'serviços'}`)),
      manageButton(access)))));
  accessCard.hidden = false;
}

watchAccess(renderAccess);

// Tema: claro / escuro / sistema.
const radios = $$('input[name="theme"]');
const syncTheme = () => {
  const mode = themeMode();
  radios.forEach((r) => { r.checked = r.value === mode; });
};
radios.forEach((r) => r.addEventListener('change', () => { if (r.checked) setThemeMode(r.value); }));
document.addEventListener('hp:theme', syncTheme); // tema trocado pelo botão do topo, pela paleta ou aqui
syncTheme();

// Favoritos e itens recentes guardados neste navegador.
$('#clearFavs').addEventListener('click', async () => {
  if (!(await confirmDialog('Limpar favoritos e recentes?', 'Os sites favoritos e os itens abertos recentemente na busca são esquecidos neste navegador.', 'Limpar', 'danger'))) return;
  favs.clear();
  clearRecent();
  toast('Favoritos e recentes apagados.', 'ok');
});

refresh();
