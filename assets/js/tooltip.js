/**
 * Tooltip de `[data-tip]`: um único popover posicionado dentro da janela. Como popover ele fica na camada
 * superior (acima de modais) e não ocupa espaço no layout, então nunca cria rolagem perto das bordas.
 * Só em dispositivos com hover; some ao clicar e quando o elemento abre um menu (`aria-expanded="true"`).
 */
import { h } from './h.js';

const GAP = 6;
const MARGIN = 8;

let tip = null;
let anchor = null;
const watcher = new MutationObserver(() => (anchor && anchor.dataset.tip ? place() : hide()));

function show(el) {
  if (el.getAttribute('aria-expanded') === 'true') return;
  tip ??= document.body.appendChild(h('div', { class: 'tip', popover: 'manual', role: 'presentation', 'aria-hidden': 'true' }));
  anchor = el;
  watcher.disconnect();
  watcher.observe(el, { attributes: true, attributeFilter: ['data-tip', 'aria-expanded'] });
  // Reabrir leva o popover ao topo da pilha, acima de um modal aberto depois dele.
  if (tip.matches(':popover-open')) tip.hidePopover();
  tip.showPopover();
  place();
}

function place() {
  if (!anchor.isConnected || anchor.getAttribute('aria-expanded') === 'true') return hide();
  tip.textContent = anchor.dataset.tip;
  const r = anchor.getBoundingClientRect();
  const { width, height } = tip.getBoundingClientRect();
  const maxX = document.documentElement.clientWidth - width - MARGIN;
  const left = Math.max(MARGIN, Math.min(r.left + r.width / 2 - width / 2, maxX));
  const below = r.bottom + GAP;
  const top = below + height <= document.documentElement.clientHeight - MARGIN ? below : r.top - GAP - height;
  tip.style.left = `${Math.round(left)}px`;
  tip.style.top = `${Math.round(Math.max(MARGIN, top))}px`;
}

function hide() {
  watcher.disconnect();
  anchor = null;
  if (tip?.matches(':popover-open')) tip.hidePopover();
}

if (matchMedia('(hover: hover)').matches) {
  document.addEventListener('pointerover', (e) => {
    const el = e.target.closest?.('[data-tip]');
    if (el === anchor) return;
    if (el) show(el);
    else hide();
  });
  document.addEventListener('pointerdown', hide, true);
  document.addEventListener('scroll', hide, true);
  window.addEventListener('blur', hide);
}
