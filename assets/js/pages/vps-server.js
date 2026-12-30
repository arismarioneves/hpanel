import '../app.js';
import { cached } from '../api.js';
import { sameData } from '../swr.js';
import { h, icon, $, clear, boot } from '../h.js';
import { errorBlock, skeletonLines } from '../states.js';
import { badge, copyText } from '../components.js';
import { relTime } from '../format.js';
import { stateLabel } from '../vps-view.js';
import { renderOverview } from '../vps-overview.js';
import { renderConfig, renderIps, renderSshKeys } from '../vps-config.js';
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

async function load(refresh = false) {
  const tab = highlightTab();
  loadError = null;
  if (!detail) clear(panel(tab)).append(...skeletonLines(6));
  let shown = null;
  try {
    await cached('vps', { id }, (data) => {
      const same = shown && sameData(shown, data);
      // Métricas mudam a cada leitura: só a visão geral depende delas, então as outras abas mantêm o que foi digitado.
      const stale = shown && sameData(shown.vps, data.vps) ? ['visao'] : TABS;
      shown = data;
      detail = data;
      renderHead();
      if (same) return;
      stale.forEach((t) => { rendered.delete(t); clear(panel(t)); });
      showTab();
    }, { refresh });
  } catch (err) {
    if (shown) return;
    loadError = err;
    clear(panel(currentTab())).append(errorBlock(err, () => load(true)));
    if (!detail) $('#vpsTitle').textContent = 'VPS';
  }
}

function renderHead() {
  const { vps, location: city, cachedAt } = detail;
  const [state, tone] = stateLabel(vps.state);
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
      'data-tip': 'Reiniciar, console web, backups e sistema operacional ficam no hPanel',
    }, icon('external'), 'Abrir no hPanel'),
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
