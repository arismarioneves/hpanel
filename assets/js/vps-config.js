import { get, post } from './api.js';
import { h, icon, clear } from './h.js';
import { errorBlock, emptyBlock, skeletonLines } from './states.js';
import { toast } from './toast.js';
import { openModal, confirmDialog } from './modal.js';
import { badge, iconButton, copyText, section } from './components.js';
import { DNS_PRESETS, generatePassword, passwordChecks, validPassword } from './vps-view.js';

/** Executa um POST com o botão ocupado; devolve true quando a Hostinger aceitou. */
export async function act(button, endpoint, body, success) {
  button?.setAttribute('aria-busy', 'true');
  try {
    const data = await post(endpoint, body);
    toast(success, 'ok');
    return data ?? true;
  } catch (err) {
    toast(err.message, 'danger', 7000);
    return false;
  } finally {
    button?.removeAttribute('aria-busy');
  }
}

function passwordForm(vps) {
  const input = h('input', { class: 'input mono', type: 'password', id: 'rootPassword', autocomplete: 'new-password', spellcheck: 'false', maxlength: '50' });
  const checks = h('ul', { class: 'pw-checks' });
  const submit = h('button', { type: 'submit', class: 'btn btn-primary', disabled: true }, 'Atualizar senha');
  const draw = () => {
    clear(checks).append(...passwordChecks(input.value).map(([label, ok]) =>
      h('li', { class: ok ? 'pw-ok' : '' }, icon(ok ? 'check' : 'x'), label)));
    submit.disabled = !validPassword(input.value);
  };
  const reveal = (show) => { input.type = show ? 'text' : 'password'; };
  input.addEventListener('input', draw);
  draw();
  const form = h('form', { class: 'card form' },
    h('label', { class: 'label', for: 'rootPassword' }, 'Nova senha root'),
    h('div', { class: 'input-group' }, input,
      iconButton('eye', 'Mostrar senha', () => reveal(input.type === 'password')),
      iconButton('copy', 'Copiar senha', () => input.value && copyText(input.value, 'Senha copiada.')),
      h('button', { type: 'button', class: 'btn btn-secondary', on: { click: () => { input.value = generatePassword(); reveal(true); draw(); } } }, 'Gerar')),
    checks,
    h('div', { class: 'modal-actions' }, submit));
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!validPassword(input.value)) return;
    if (!await confirmDialog('Alterar senha root', `A senha root de ${vps.hostname} será trocada. Quem usa a senha atual perde o acesso.`, 'Alterar senha', 'danger')) return;
    if (await act(submit, 'vps-settings', { id: vps.id, action: 'root-password', password: input.value }, 'Senha root enviada à Hostinger.')) {
      input.value = '';
      reveal(false);
      draw();
    }
  });
  return form;
}

const setting = (name, title, text, label, onClick) => h('li', { class: 'setting' },
  icon(name),
  h('div', { class: 'domain-id' }, h('strong', {}, title), h('span', { class: 'muted small' }, text)),
  h('button', { type: 'button', class: 'btn btn-secondary btn-sm', on: { click: (e) => onClick(e.currentTarget) } }, label));

function confirmed(vps, action, title, message, label, success) {
  return async (button) => {
    if (!await confirmDialog(title, message, label, 'danger')) return;
    await act(button, 'vps-settings', { id: vps.id, action }, success);
  };
}

function hostnameModal(vps, reload) {
  const input = h('input', { class: 'input mono', type: 'text', value: vps.hostname, 'aria-label': 'Nome do host', autocomplete: 'off', spellcheck: 'false' });
  const submit = h('button', { type: 'submit', class: 'btn btn-primary' }, 'Salvar');
  const form = h('form', { class: 'form' }, input,
    h('p', { class: 'hint' }, 'Nome completo, como servidor.exemplo.com.'),
    h('div', { class: 'modal-actions' }, submit));
  openModal({
    title: 'Nome do host', content: form,
    onOpen: (close) => form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (await act(submit, 'vps-settings', { id: vps.id, action: 'hostname', hostname: input.value.trim() }, 'Nome do host enviado à Hostinger.')) {
        close(true);
        reload();
      }
    }),
  });
}

function dnsType(vps) {
  const is = (a) => vps.ns1 === a.ns1 && vps.ns2 === a.ns2;
  if (is({ ns1: vps.defaultNs1, ns2: vps.defaultNs2 })) return 'default';
  return Object.keys(DNS_PRESETS).find((k) => is(DNS_PRESETS[k])) || 'custom';
}

const DNS_LABELS = { default: 'Padrão', google: 'Google', cloudflare: 'Cloudflare', custom: 'Personalizado' };

function dnsModal(vps, reload) {
  const current = dnsType(vps);
  const preset = (k) => (k === 'default' ? { ns1: vps.defaultNs1, ns2: vps.defaultNs2 } : DNS_PRESETS[k]);
  const ns1 = h('input', { class: 'input mono', type: 'text', value: vps.ns1 || '', 'aria-label': 'Endereço IP 1', autocomplete: 'off' });
  const ns2 = h('input', { class: 'input mono', type: 'text', value: vps.ns2 || '', 'aria-label': 'Endereço IP 2', autocomplete: 'off' });
  const options = h('div', { class: 'segmented', role: 'radiogroup', 'aria-label': 'Resolvedor' },
    Object.entries(DNS_LABELS).map(([k, label]) => h('label', {},
      h('input', { type: 'radio', name: 'resolver', value: k, checked: k === current }), h('span', {}, label))));
  const fill = () => {
    const k = options.querySelector('input:checked').value;
    ns1.readOnly = ns2.readOnly = k !== 'custom';
    if (k !== 'custom') { ns1.value = preset(k).ns1 || ''; ns2.value = preset(k).ns2 || ''; }
  };
  options.addEventListener('change', fill);
  const submit = h('button', { type: 'submit', class: 'btn btn-primary' }, 'Salvar resolvedores');
  const form = h('form', { class: 'form' },
    h('p', { class: 'muted small' }, 'A troca afeta a resolução de nomes dentro do servidor.'),
    options, ns1, ns2, h('div', { class: 'modal-actions' }, submit));
  fill();
  openModal({
    title: 'Resolvedores DNS', content: form,
    onOpen: (close) => form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (await act(submit, 'vps-settings', { id: vps.id, action: 'nameservers', ns1: ns1.value.trim(), ns2: ns2.value.trim() }, 'Resolvedores enviados à Hostinger.')) {
        close(true);
        reload();
      }
    }),
  });
}

export function renderConfig(p, { vps }, reload) {
  p.append(
    section('Senha do root', passwordForm(vps)),
    section('Configurações do VPS', h('ul', { class: 'domain-list' },
      setting('alert', 'Redefinir configuração do firewall', 'Volta o iptables/ufw do servidor ao padrão, caso seu IP esteja bloqueado.', 'Redefinir',
        confirmed(vps, 'reset-firewall', 'Redefinir firewall do servidor', `As regras de iptables/ufw de ${vps.hostname} serão apagadas.`, 'Redefinir', 'Redefinição do firewall solicitada.')),
      setting('key', 'Redefinir configuração SSH', 'Volta o SSH e o shell do root à configuração padrão.', 'Redefinir',
        confirmed(vps, 'reset-ssh', 'Redefinir SSH', `A configuração SSH de ${vps.hostname} voltará ao padrão, desfazendo ajustes feitos no servidor.`, 'Redefinir', 'Redefinição do SSH solicitada.')),
      setting('server', 'Nome do host', `Atual: ${vps.hostname}`, 'Alterar', () => hostnameModal(vps, reload)),
      setting('trash', 'Excluir logs desnecessários', 'Limpa arquivos de /var/log para liberar espaço em disco.', 'Remover',
        confirmed(vps, 'clean-logs', 'Excluir logs', `Arquivos de /var/log em ${vps.hostname} serão apagados e não podem ser recuperados.`, 'Excluir logs', 'Limpeza de logs solicitada.')),
      setting('globe', 'Resolvedores DNS', `${DNS_LABELS[dnsType(vps)]}: ${[vps.ns1, vps.ns2].filter(Boolean).join(', ') || '—'}`, 'Alterar', () => dnsModal(vps, reload)))));
}

export function renderIps(p, { vps }) {
  p.append(
    h('ul', { class: 'domain-list' }, vps.ips.length
      ? vps.ips.map((ip) => h('li', { class: 'ip-row' },
        badge(ip.type),
        h('div', { class: 'row' }, h('span', { class: 'mono' }, ip.address), iconButton('copy', 'Copiar endereço', () => copyText(ip.address, 'Endereço copiado.'))),
        h('div', { class: 'domain-id' }, h('span', { class: 'muted small' }, 'DNS reverso'), h('span', {}, ip.ptr || '—'))))
      : h('li', {}, emptyBlock('Nenhum endereço informado.'))),
    h('p', { class: 'muted small domain-foot' }, 'Registros PTR (DNS reverso) são alterados no hPanel.'));
}

export function renderSshKeys(p, { vps }) {
  const box = h('div', { class: 'stack' });
  p.append(box);
  const draw = (keys) => {
    clear(box).append(
      h('div', { class: 'row' }, h('button', { type: 'button', class: 'btn btn-primary btn-sm', on: { click: add } }, icon('plus'), 'Adicionar chave SSH')),
      keys.length
        ? h('ul', { class: 'domain-list' }, keys.map(row))
        : emptyBlock('Nenhuma chave SSH neste VPS.', 'Adicione uma chave para acessar o servidor sem senha.'));
  };
  const row = (k) => {
    const name = k.name || k.key.split(' ').slice(2).join(' ') || k.key.split(' ')[0];
    return h('li', { class: 'ip-row' },
      icon('key'),
      h('div', { class: 'domain-id' }, h('strong', {}, name), h('span', { class: 'muted small mono key-text' }, k.key)),
      h('div', { class: 'row' },
        iconButton('copy', 'Copiar chave', () => copyText(k.key, 'Chave copiada.')),
        iconButton('trash', 'Remover chave', async () => {
          if (!await confirmDialog('Remover chave SSH', `A chave "${name}" deixará de dar acesso a ${vps.hostname}.`, 'Remover', 'danger')) return;
          const data = await act(null, 'vps-ssh-keys', { id: vps.id, action: 'delete', key: k.key }, 'Chave removida.');
          if (data) draw(data.keys);
        })));
  };
  const add = () => {
    const input = h('textarea', { class: 'input mono', rows: '5', 'aria-label': 'Conteúdo da chave SSH', spellcheck: 'false', placeholder: 'ssh-ed25519 AAAA… usuario@maquina' });
    const submit = h('button', { type: 'submit', class: 'btn btn-primary' }, 'Salvar');
    const form = h('form', { class: 'form' },
      h('p', { class: 'muted small' }, 'Cole a chave pública. Para gerar uma: ssh-keygen -t ed25519'),
      input, h('div', { class: 'modal-actions' }, submit));
    openModal({
      title: 'Adicionar chave SSH', content: form, wide: true,
      onOpen: (close) => form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const data = await act(submit, 'vps-ssh-keys', { id: vps.id, action: 'add', key: input.value.trim() }, 'Chave adicionada.');
        if (data) { close(true); draw(data.keys); }
      }),
    });
  };
  const load = async () => {
    clear(box).append(...skeletonLines(4));
    try {
      draw((await get('vps-ssh-keys', { id: vps.id })).keys);
    } catch (err) {
      clear(box).append(errorBlock(err, load));
    }
  };
  load();
}
