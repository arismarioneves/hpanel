import '../app.js';
import { cached } from '../api.js';
import { sameData } from '../swr.js';
import { h, icon, $, clear, on } from '../h.js';
import { errorBlock, emptyBlock, skeletonLines } from '../states.js';
import { badge, iconButton, copyText } from '../components.js';
import { futureDate, stateLabel } from '../vps-view.js';

const box = $('#vps');
let shown = null;
let query = '';
let list = null;

async function load(refresh = false) {
  if (!shown) clear(box).append(...skeletonLines(8));
  try {
    await cached('vps', undefined, (data) => {
      if (shown && sameData(shown, data)) return;
      shown = data;
      render();
    }, { refresh });
  } catch (err) {
    if (!shown) clear(box).append(errorBlock(err, () => load(true)));
  }
}

function render() {
  if (!list) {
    const input = h('input', { type: 'search', placeholder: 'Buscar por nome ou IP', 'aria-label': 'Buscar VPS', autocomplete: 'off', spellcheck: 'false' });
    input.addEventListener('input', () => { query = input.value.trim().toLowerCase(); draw(); });
    list = h('ul', { class: 'domain-list' });
    clear(box).append(h('div', { class: 'toolbar' }, h('label', { class: 'search-box' }, icon('search'), input)), list);
  }
  draw();
}

function draw() {
  const visible = shown.vps.filter((v) => !query || [v.hostname, v.label, v.ip].some((t) => t?.toLowerCase().includes(query)));
  clear(list);
  if (!visible.length) {
    list.append(h('li', {}, emptyBlock('Nenhum VPS encontrado.', shown.vps.length ? 'Ajuste a busca.' : 'Essa conta não tem servidores VPS.')));
    return;
  }
  list.append(...visible.map(row));
}

function row(v) {
  const [state, tone] = stateLabel(v.state);
  const expires = futureDate(v.expiresAt);
  const href = `vps-server?id=${encodeURIComponent(v.id)}`;
  return h('li', { class: 'vps-row' },
    h('div', { class: 'domain-id' },
      h('a', { class: 'site-domain', href }, v.label || v.hostname),
      h('span', { class: 'domain-reg' }, [v.plan, v.os].filter(Boolean).join(' · '))),
    h('div', { class: 'row' },
      v.ip ? [h('span', { class: 'mono small' }, v.ip), iconButton('copy', 'Copiar IP', () => copyText(v.ip, 'IP copiado.'))] : h('span', { class: 'muted' }, '—')),
    h('div', {}, badge(state, tone)),
    h('span', { class: 'muted small' }, expires ? `Expira em ${expires}` : ''),
    h('a', { class: 'btn btn-secondary btn-sm', href }, 'Gerenciar'));
}

on(document, 'refresh', () => load(true));
load();
