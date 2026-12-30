import { get } from './api.js';
import { h, icon, clear } from './h.js';
import { errorBlock, emptyBlock, skeletonLines } from './states.js';
import { openModal, confirmDialog } from './modal.js';
import { badge, iconButton } from './components.js';
import { act } from './vps-config.js';
import { PROTOCOLS, allowsSsh } from './vps-view.js';

const ACTIONS = { accept: 'Aceitar', drop: 'Descartar' };

export function renderFirewall(p, { vps }) {
  const box = h('div', { class: 'stack' });
  p.append(box);
  let data = null;

  const load = async () => {
    clear(box).append(...skeletonLines(5));
    try {
      data = await get('vps-firewall', { id: vps.id });
      draw();
    } catch (err) {
      clear(box).append(errorBlock(err, load));
    }
  };

  /** Mutação: a resposta já é a lista atualizada. */
  const run = async (button, body, success) => {
    const next = await act(button, 'vps-firewall', { id: vps.id, ...body }, success);
    if (next) { data = next; draw(); }
    return Boolean(next);
  };

  /** Criar (sem `fw`) ou renomear um firewall. */
  const nameModal = (fw = null) => {
    const input = h('input', {
      class: 'input', id: 'firewallName', type: 'text', value: fw?.name || '', maxlength: '64',
      placeholder: 'Nome do firewall', autocomplete: 'off', 'aria-describedby': 'firewallNameHint',
    });
    const submit = h('button', { type: 'submit', class: 'btn btn-primary' }, fw ? 'Salvar' : 'Criar');
    const cancel = h('button', { type: 'button', class: 'btn btn-ghost' }, 'Cancelar');
    const sync = () => { submit.disabled = !input.value.trim(); };
    input.addEventListener('input', sync);
    sync();
    const form = h('form', { class: 'form' },
      fw ? null : h('p', { class: 'muted' }, 'Em seguida, você adicionará as regras. Depois, poderá ativar o firewall em qualquer VPS da sua conta.'),
      h('div', {},
        h('label', { class: 'label', for: 'firewallName' }, 'Nome'),
        input,
        h('p', { class: 'hint', id: 'firewallNameHint' }, 'Use um nome que indique o que ele permite, como "Servidor Web" ou "Somente SSH".')),
      h('div', { class: 'modal-actions' }, cancel, submit));
    openModal({
      title: fw ? 'Renomear firewall' : 'Criar firewall', content: form,
      onOpen: (close) => {
        input.focus();
        cancel.addEventListener('click', () => close(null));
        form.addEventListener('submit', async (event) => {
          event.preventDefault();
          const name = input.value.trim();
          const body = fw ? { action: 'rename', firewallId: fw.id, name } : { action: 'create', name };
          if (await run(submit, body, fw ? 'Firewall renomeado.' : 'Firewall criado. Agora adicione as regras.')) close(true);
        });
      },
    });
  };

  const ruleModal = (fw, rule) => {
    const select = (label, options, value) => {
      const el = h('select', { class: 'input', 'aria-label': label }, options.map(([v, text]) => h('option', { value: v }, text)));
      el.value = value;
      return el;
    };
    const action = select('Ação', Object.entries(ACTIONS), rule?.action || 'accept');
    const protocol = select('Protocolo', Object.keys(PROTOCOLS).map((k) => [k, k]), rule?.protocol || 'TCP');
    const port = h('input', { class: 'input mono', type: 'text', value: rule?.port || '', 'aria-label': 'Porta', placeholder: '8080 ou 8000:8100' });
    const source = select('Origem', [['any', 'Qualquer lugar'], ['custom', 'Personalizada']], rule?.source || 'any');
    const detail = h('input', { class: 'input mono', type: 'text', value: rule && rule.source === 'custom' ? rule.sourceDetail : '', 'aria-label': 'IP ou faixa de origem', placeholder: '203.0.113.0/24' });
    let typed = port.value;
    port.addEventListener('input', () => { typed = port.value; });
    const sync = () => {
      const fixed = PROTOCOLS[protocol.value];
      port.disabled = fixed !== null;
      port.value = fixed ?? typed;
      detail.hidden = source.value !== 'custom';
    };
    protocol.addEventListener('change', sync);
    source.addEventListener('change', sync);
    sync();
    const submit = h('button', { type: 'submit', class: 'btn btn-primary' }, 'Salvar regra');
    const field = (label, ...el) => h('div', {}, h('span', { class: 'label' }, label), ...el);
    const form = h('form', { class: 'form' },
      field('Ação', action), field('Protocolo', protocol), field('Porta', port), field('Origem', source), detail,
      h('div', { class: 'modal-actions' }, submit));
    openModal({
      title: rule ? `Editar regra · ${fw.name}` : `Nova regra · ${fw.name}`, content: form,
      onOpen: (close) => form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const body = {
          action: 'rule-save', firewallId: fw.id, ruleId: rule?.id ?? null, ruleAction: action.value,
          protocol: protocol.value, port: port.value.trim(), source: source.value, sourceDetail: detail.value.trim(),
        };
        if (await run(submit, body, 'Regra salva.')) close(true);
      }),
    });
  };

  const activate = async (button, fw) => {
    const warning = allowsSsh(fw.rules)
      ? `O tráfego de entrada em ${vps.hostname} passa a seguir as regras de "${fw.name}"; o que nenhuma regra aceita é bloqueado.`
      : `ATENÇÃO: "${fw.name}" não aceita SSH (porta 22). Ao ativar em ${vps.hostname}, você pode perder o acesso ao servidor.`;
    if (await confirmDialog('Ativar firewall', warning, 'Ativar', 'danger')) {
      await run(button, { action: 'activate', firewallId: fw.id }, 'Ativação solicitada.');
    }
  };

  const card = (fw) => {
    const active = data.activeId === fw.id;
    const button = (label, onClick, variant = 'secondary') =>
      h('button', { type: 'button', class: `btn btn-${variant} btn-sm`, on: { click: (e) => onClick(e.currentTarget) } }, label);
    return h('article', { class: 'card stack' },
      h('div', { class: 'cron-toolbar' },
        h('div', { class: 'row' }, h('h2', {}, fw.name),
          active ? badge('Ativo neste VPS', 'ok') : null,
          fw.synced ? null : badge('Alterações não sincronizadas', 'warn')),
        h('div', { class: 'row' },
          active
            ? [
              fw.synced ? null : button('Sincronizar', (b) => run(b, { action: 'sync', firewallId: fw.id }, 'Sincronização solicitada.'), 'primary'),
              button('Desativar', async (b) => {
                if (await confirmDialog('Desativar firewall', `${vps.hostname} ficará sem o firewall "${fw.name}".`, 'Desativar', 'danger')) {
                  await run(b, { action: 'deactivate', firewallId: fw.id }, 'Desativação solicitada.');
                }
              }),
            ]
            : button('Ativar neste VPS', (b) => activate(b, fw)),
          iconButton('settings', 'Renomear', () => nameModal(fw)),
          iconButton('trash', 'Excluir firewall', async () => {
            const scope = fw.vpsCount > 0 ? ` Ele está em uso em ${fw.vpsCount} VPS.` : '';
            if (await confirmDialog('Excluir firewall', `"${fw.name}" e suas regras serão excluídos da conta.${scope}`, 'Excluir', 'danger')) {
              await run(null, { action: 'delete', firewallId: fw.id }, 'Firewall excluído.');
            }
          }))),
      fw.rules.length
        ? h('ul', { class: 'domain-list' }, fw.rules.map((r) => h('li', { class: 'rule-row' },
          badge(ACTIONS[r.action] || r.action, r.action === 'accept' ? 'ok' : 'danger'),
          h('strong', {}, r.protocol),
          h('span', { class: 'mono small' }, r.port === 'any' ? 'todas as portas' : `porta ${r.port}`),
          h('span', { class: 'muted small' }, r.source === 'any' ? 'Qualquer origem' : r.sourceDetail),
          h('div', { class: 'row' },
            iconButton('settings', 'Editar regra', () => ruleModal(fw, r)),
            iconButton('trash', 'Excluir regra', async () => {
              if (await confirmDialog('Excluir regra', `A regra ${r.protocol} será removida de "${fw.name}", em todos os VPS que o usam.`, 'Excluir', 'danger')) {
                await run(null, { action: 'rule-delete', firewallId: fw.id, ruleId: r.id }, 'Regra excluída.');
              }
            })))))
        : h('p', { class: 'muted small' }, 'Sem regras. Ativado assim, ele bloqueia todo o tráfego de entrada.'),
      h('div', { class: 'row' }, button([icon('plus'), 'Adicionar regra'], () => ruleModal(fw, null))));
  };

  function draw() {
    clear(box).append(
      h('div', { class: 'cron-toolbar' },
        h('p', { class: 'muted small' }, 'Os firewalls são da conta: uma mudança vale para todos os VPS que usam o mesmo firewall.'),
        h('button', {
          type: 'button', class: 'btn btn-primary btn-sm',
          on: { click: () => nameModal() },
        }, icon('plus'), 'Criar firewall')),
      ...(data.firewalls.length
        ? data.firewalls.map(card)
        : [emptyBlock('Crie um firewall para proteger seu VPS.', 'Adicione regras para escolher qual tráfego pode chegar ao servidor.')]));
  }

  load();
}
