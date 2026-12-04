import '../app.js';
import { cached } from '../api.js';
import { sameData } from '../swr.js';
import { h, icon, $, clear, on } from '../h.js';
import { errorBlock, emptyBlock, skeletonLines } from '../states.js';
import { badge } from '../components.js';
import { toast } from '../toast.js';
import { FILTERS, accountDomains, isAvailable, mergeDomains, registrationLabel } from '../domains-view.js';
import { openAddSiteModal } from '../add-site.js';

const box = $('#domains');
const SITE_TYPE = { main: 'Principal', addon: 'Addon', parked: 'Estacionado' };
let rows = [];
let servers = [];
let filter = 'all';
let query = '';
let list = null;
let chips = null;
let shown = null;

async function load(refresh = false) {
  if (!shown) clear(box).append(...skeletonLines(8));
  try {
    await Promise.all([
      cached('websites', undefined, (data) => { servers = data.servers; }, { refresh }),
      cached('domains', undefined, (data) => {
        if (shown && sameData(shown, data)) return;
        shown = data;
        rows = mergeDomains(data.registered, data.hosted);
        render();
      }, { refresh }),
    ]);
  } catch (err) {
    if (!shown) clear(box).append(errorBlock(err, () => load(true)));
  }
}

function render() {
  if (!list) mount();
  chips.querySelectorAll('[data-filter]').forEach((b) => {
    const fn = FILTERS.find((f) => f[0] === b.dataset.filter)[2];
    b.querySelector('.count').textContent = String(rows.filter(fn).length);
  });
  draw();
}

function mount() {
  const input = h('input', { type: 'search', placeholder: 'Buscar domínio', 'aria-label': 'Buscar domínio', autocomplete: 'off', spellcheck: 'false' });
  input.addEventListener('input', () => { query = input.value.trim().toLowerCase(); draw(); });
  chips = h('div', { class: 'chips', role: 'group', 'aria-label': 'Filtrar domínios' },
    FILTERS.map(([key, label]) => h('button', {
      type: 'button', class: 'chip-btn', 'aria-pressed': String(key === filter), dataset: { filter: key },
    }, label, h('span', { class: 'count' }, '0'))));
  chips.addEventListener('click', (e) => {
    const b = e.target.closest('[data-filter]');
    if (!b) return;
    filter = b.dataset.filter;
    chips.querySelectorAll('[data-filter]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    draw();
  });
  list = h('ul', { class: 'domain-list' });
  clear(box).append(
    h('div', { class: 'toolbar' }, h('label', { class: 'search-box' }, icon('search'), input), chips),
    list,
    h('p', { class: 'muted small domain-foot' }, 'Subdomínios aparecem como sites dentro de cada servidor.'));
}

function draw() {
  const fn = FILTERS.find((f) => f[0] === filter)[2];
  const visible = rows.filter((r) => fn(r) && (!query || r.domain.includes(query)));
  clear(list);
  if (!visible.length) {
    list.append(h('li', {}, emptyBlock('Nenhum domínio encontrado.', rows.length ? 'Ajuste a busca ou o filtro.' : null)));
    return;
  }
  list.append(...visible.map(domainRow));
}

function domainRow(row) {
  const reg = registrationLabel(row.registration);
  return h('li', { class: 'domain' },
    h('div', { class: 'domain-id' },
      h('a', { class: 'site-domain', href: `https://${row.domain}`, target: '_blank', rel: 'noopener noreferrer' }, row.domain),
      h('span', { class: `domain-reg${reg.tone ? ` domain-reg-${reg.tone}` : ''}` }, reg.text)),
    h('div', { class: 'domain-sites' },
      row.sites.length
        ? row.sites.map((s) => h('div', { class: 'row' },
          badge(SITE_TYPE[s.type] || s.type, s.enabled ? '' : 'danger'),
          s.serverTitle
            ? h('a', { href: `server?orderId=${encodeURIComponent(s.orderId)}#sites` }, s.serverTitle)
            : h('span', { class: 'muted small' }, 'Servidor compartilhado com você')))
        : h('span', { class: 'muted small' }, 'Sem site')),
    h('div', { class: 'domain-actions' }, rowAction(row)));
}

/** Domínio sem site: criar o site nele; domínio da conta que já tem site: criar outro site num subdomínio. */
function rowAction(row) {
  if (isAvailable(row)) {
    return h('button', { type: 'button', class: 'btn btn-secondary btn-sm', on: { click: () => addSite(row.domain) } }, icon('plus'), 'Criar site');
  }
  if (!accountDomains([row]).length) return null;
  return h('button', {
    type: 'button', class: 'btn btn-ghost btn-sm', 'data-tip': `Novo site em um subdomínio de ${row.domain}`,
    on: { click: () => addSite(row.domain, true) },
  }, icon('plus'), 'Subdomínio');
}

function addSite(domain = '', subdomain = false) {
  if (!servers.length) {
    toast('Os servidores ainda estão carregando. Tente de novo em instantes.', 'info');
    return;
  }
  openAddSiteModal({ servers, domain, subdomain, onCreated: () => load(true) });
}

on(document, 'refresh', () => load(true));
on(document, 'add-site', () => addSite());
load();
