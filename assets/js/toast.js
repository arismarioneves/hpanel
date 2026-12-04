import { h, icon } from './h.js';

const ICONS = { info: 'info', ok: 'check', warn: 'alert', danger: 'alert' };

/**
 * Com um diálogo aberto (showModal), o resto da página fica inerte: o aviso vai para um contêiner dentro
 * do diálogo do topo, para o botão de fechar continuar clicável. Fechar o diálogo descarta esses avisos.
 */
function container() {
  const dialog = [...document.querySelectorAll('dialog[open]')].at(-1);
  if (!dialog) return document.getElementById('toasts');
  return dialog.querySelector(':scope > .toasts')
    ?? dialog.appendChild(h('div', { class: 'toasts', popover: 'manual' }));
}

export function toast(message, variant = 'info', ms = 4000) {
  const box = container();
  if (!box) return;
  const el = h('div', { class: `toast toast-${variant}`, role: variant === 'danger' ? 'alert' : 'status' },
    icon(ICONS[variant] || 'info'), h('span', {}, message));
  let gone = false;
  const dismiss = () => {
    if (gone) return;
    gone = true;
    el.classList.add('leaving');
    setTimeout(() => el.remove(), 220);
  };
  el.append(h('button', { type: 'button', class: 'btn btn-ghost btn-icon btn-sm', 'aria-label': 'Fechar', on: { click: dismiss } }, icon('x')));
  box.append(el);
  // Reabrir leva o popover ao topo da camada superior, acima do modal aberto mais recente.
  if (box.matches(':popover-open')) box.hidePopover();
  box.showPopover();
  if (variant !== 'danger') setTimeout(dismiss, ms);
}
