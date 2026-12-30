import '../app.js';
import { cached } from '../api.js';
import { sameData } from '../swr.js';
import { h, icon, $, clear, boot } from '../h.js';
import { errorBlock, skeletonLines } from '../states.js';
import { badge, copyText, openExternal } from '../components.js';
import { openModal } from '../modal.js';
import { toast } from '../toast.js';
import { relTime } from '../format.js';
import { powerButton, stateLabel } from '../vps-view.js';
import { renderOverview } from '../vps-overview.js';
import { act, renderConfig, renderIps, renderSshKeys } from '../vps-config.js';
import { renderFirewall } from '../vps-firewall.js';

const { id } = boot();
const TABS = ['visao', 'config', 'ips', 'ssh', 'firewall'];
const RENDER = { visao: renderOverview, config: renderConfig, ips: renderIps, ssh: renderSshKeys, firewall: renderFirewall };
const rendered = new Set();
let detail = null;
let loadError = null;

const currentTab = () => (TABS.includes(location.hash.slice(1)) ? location.hash.slice(1) : 'visao');
const panel = (tab) => $(`#panel-${tab}`);

function highlightTab() {
  const tab = currentTab();
  for (const t of TABS) {
    $(`[data-tab="${t}"]`).setAttribute('aria-selected', String(t === tab));
    panel(t).hidden = t !== tab;
  }
  $(`[data-tab="${tab}"]`).scrollIntoView({ block: 'nearest', inline: 'nearest' });
  return tab;
}

function showTab() {
  const tab = highlightTab();
  if (detail && !rendered.has(tab)) {
    rendered.add(tab);
    RENDER[tab](clear(panel(tab)), detail, () => load(true));
  } else if (!detail && loadError) {
    clear(panel(tab)).append(errorBlock(loadError, () => load()));
  }
}

const settled = (vps) => ({ ...vps, state: null, locked: null, diskUsedMb: null, bandwidthUsedMb: null });

/** `quiet` (acompanhamento em segundo plano) redesenha só o que mudou. */
async function load(refresh = false, quiet = false) {
  const tab = highlightTab();
  loadError = null;
  if (!detail) clear(panel(tab)).append(...skeletonLines(6));
  let shown = quiet ? detail : null;
  try {
    await cached('vps', { id }, (data) => {
      const same = shown && sameData(shown, data);
      // Estado e uso mudam a cada leitura e só aparecem no cabeçalho e na visão geral: as outras abas mantêm o que foi digitado.
      const stale = shown && sameData(settled(shown.vps), settled(data.vps)) ? ['visao'] : TABS;
      shown = data;
      detail = data;
      renderHead();
      if (same) return;
      stale.forEach((t) => { rendered.delete(t); clear(panel(t)); });
      showTab();
    }, { refresh });
  } catch (err) {
    if (shown) return;
    if (detail) { toast(err.message, 'danger'); return; }
    loadError = err;
    clear(panel(currentTab())).append(errorBlock(err, () => load(true)));
    $('#vpsTitle').textContent = 'VPS';
  }
}

const isReady = (vps) => vps.state === 'running' && !vps.locked;
let powering = false;
const POLL_MS = 8000;
const POLL_MAX = 15;

const POWER = {
  start: ['Início solicitado à Hostinger.', 'running'],
  stop: ['Parada solicitada à Hostinger.', 'stopped'],
  restart: ['Reinício solicitado à Hostinger.', 'running'],
};

/** Liga, para ou reinicia e acompanha o estado (até 2 min) para o cabeçalho mostrar o resultado. */
async function power(button, action) {
  const [success, target] = POWER[action];
  if (!await act(button, 'vps-settings', { id, action }, success)) return;
  // O estado novo leva alguns segundos para aparecer: até lá, os botões ficam travados para não repetir a ação.
  powering = true;
  await load(true, true);
  // No reinício, a primeira leitura "em execução" ainda pode ser a de antes de o estado mudar.
  const least = action === 'restart' ? 2 : 0;
  const done = () => detail.vps.state === target && !detail.vps.locked;
  for (let i = 0; i < POLL_MAX && (i < least || !done()); i++) {
    await new Promise((resolve) => setTimeout(resolve, POLL_MS));
    await load(true, true);
  }
  powering = false;
  renderHead();
}

async function choosePower(button, kind) {
  const { vps } = detail;
  const name = h('strong', {}, `${vps.hostname} (${vps.ip || 'sem IP'})`);
  const action = kind === 'start'
    ? await openModal({
      title: 'Iniciar VPS',
      content: h('p', {}, 'Isso vai ligar ', name, ' e deixá-lo disponível.'),
      actions: [{ label: 'Cancelar', value: null }, { label: 'Iniciar', value: 'start', variant: 'primary' }],
    })
    : await openModal({
      title: 'Reiniciar ou parar VPS',
      content: h('div', { class: 'stack' },
        h('p', {}, 'O que você quer fazer com ', name, '?'),
        h('p', { class: 'muted' }, h('strong', {}, 'Reiniciar: '), 'desliga e liga de novo. Sites e serviços ficam fora do ar até ele voltar.'),
        h('p', { class: 'muted' }, h('strong', {}, 'Parar: '), 'desliga o servidor. Tudo o que roda nele fica fora do ar até você clicar em Iniciar.')),
      actions: [
        { label: 'Cancelar', value: null },
        { label: 'Reiniciar', value: 'restart', variant: 'primary' },
        { label: 'Parar', value: 'stop', variant: 'danger' },
      ],
    });
  if (action) await power(button, action);
}

function renderHead() {
  const { vps, location: city, cachedAt } = detail;
  const [state, tone] = stateLabel(vps.state);
  const ready = isReady(vps) && !powering;
  const energy = powerButton(vps);
  document.title = `${vps.label || vps.hostname} · HPanel`;
  clear($('#vpsTitle')).append(vps.label || vps.hostname, ' ', badge(state, tone));
  const meta = clear($('#vpsMeta'));
  meta.append([vps.plan, city].filter(Boolean).join(' · '));
  if (vps.ip) {
    meta.append(' · IP ', h('button', {
      type: 'button', class: 'btn btn-ghost btn-sm mono', 'data-tip': 'Copiar IP',
      on: { click: () => copyText(vps.ip, 'IP copiado.') },
    }, vps.ip, icon('copy')));
  }
  clear($('#vpsActions')).append(...[
    cachedAt ? h('span', { class: 'muted small' }, `Dados ${relTime(cachedAt)}`) : null,
    h('a', {
      class: 'btn btn-secondary btn-sm', target: '_blank', rel: 'noopener noreferrer',
      href: `https://hpanel.hostinger.com/vps/${encodeURIComponent(vps.id)}/overview`,
      'data-tip': 'Backups e sistema operacional ficam no hPanel',
    }, icon('external'), 'Abrir no hPanel'),
    h('button', {
      type: 'button', class: 'btn btn-secondary btn-sm', disabled: !ready,
      on: { click: () => openExternal('vps-console', { id }) },
    }, icon('terminal'), 'Console web'),
    h('button', {
      type: 'button', class: 'btn btn-secondary btn-sm', disabled: powering || !energy.enabled, 'aria-busy': powering ? 'true' : null,
      on: { click: (event) => choosePower(event.currentTarget, energy.kind) },
    }, icon(energy.kind === 'start' ? 'play' : 'power'), energy.kind === 'start' ? 'Iniciar' : 'Reiniciar/Parar'),
    h('button', { type: 'button', class: 'btn btn-secondary btn-sm', on: { click: () => load(true) } }, icon('refresh'), 'Atualizar'),
  ].filter(Boolean));
}

// <base href> faria "#config" navegar para a raiz: a troca de aba só muda o hash desta página.
document.addEventListener('click', (event) => {
  const link = event.target.closest('[data-tab]');
  if (!link) return;
  event.preventDefault();
  location.hash = link.dataset.tab;
});
window.addEventListener('hashchange', showTab);
load();
