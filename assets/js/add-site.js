import { get, post } from './api.js';
import { h, icon, clear } from './h.js';
import { toast } from './toast.js';
import { openModal } from './modal.js';
import { copyText } from './components.js';
import { accountDomains, mergeDomains, siteName } from './domains-view.js';

const POLL_MS = 4000;
const WATCH_LIMIT_MS = 240000;
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Adicionar site (vazio) a um servidor. "Da conta": domínio da conta, opcionalmente com um subdomínio na
 * frente (`loja.` + `meusite.com`), que a Hostinger vincula sozinha ao domínio da conta; "Outro domínio":
 * qualquer nome digitado. Antes de criar, pergunta à Hostinger se o domínio pode ser usado (domínio de outra
 * conta exige um registro TXT). Depois acompanha a criação; `onCreated()` roda quando o site aparece.
 * `orderId` fixa o servidor; sem ele, escolhe-se entre `servers`. `domain` pré-seleciona o domínio da conta
 * (ou preenche "Outro domínio"); `subdomain` põe o foco no campo de subdomínio.
 */
export function openAddSiteModal({ orderId = null, servers = [], domain = '', subdomain = false, onCreated = () => {} }) {
  const serverSelect = orderId ? null : h('select', { class: 'input', 'aria-label': 'Servidor' },
    servers.map((s) => h('option', { value: s.orderId }, s.title || `Servidor ${s.orderId}`)));

  // Campo com busca (datalist): contas com centenas de domínios não cabem num select.
  const ownedList = h('datalist', { id: 'addSiteDomains' });
  const owned = h('input', {
    type: 'text', class: 'input', list: 'addSiteDomains', 'aria-label': 'Domínio da conta', placeholder: 'Carregando domínios…',
    autocomplete: 'off', spellcheck: 'false', inputmode: 'url', disabled: true,
  });
  /** domínio da conta → já tem site */
  let accountSites = new Map();
  const sub = h('input', {
    type: 'text', class: 'input sub-input', placeholder: 'subdomínio (opcional)', 'aria-label': 'Subdomínio (opcional)',
    autocomplete: 'off', spellcheck: 'false',
  });
  const ownedRow = h('div', { class: 'input-group' }, sub, h('span', { class: 'muted', 'aria-hidden': 'true' }, '.'), owned, ownedList);
  const typed = h('input', {
    type: 'text', class: 'input', placeholder: 'meusite.com.br ou loja.meusite.com.br', 'aria-label': 'Domínio',
    autocomplete: 'off', spellcheck: 'false', inputmode: 'url', value: domain,
  });
  const modeOwned = h('input', { type: 'radio', name: 'addSiteMode', value: 'owned', checked: !domain });
  const modeTyped = h('input', { type: 'radio', name: 'addSiteMode', value: 'typed', checked: Boolean(domain) });
  const mode = () => (modeOwned.checked ? 'owned' : 'typed');
  const syncMode = () => {
    ownedRow.hidden = mode() !== 'owned';
    typed.hidden = mode() !== 'typed';
  };

  const txtBox = h('div', { class: 'stack', hidden: true });
  const status = h('p', { class: 'field-status', role: 'status' });
  const submit = h('button', { type: 'submit', class: 'btn btn-primary' }, icon('plus'), 'Criar site');
  // Trocar de domínio descarta a verificação TXT pendente do anterior.
  const resetCheck = () => {
    txtBox.hidden = true;
    status.className = 'field-status';
    status.textContent = '';
    clear(submit).append(icon('plus'), 'Criar site');
  };
  for (const [el, ev] of [[modeOwned, 'change'], [modeTyped, 'change'], [owned, 'input'], [sub, 'input'], [typed, 'input']]) {
    el.addEventListener(ev, () => { syncMode(); resetCheck(); });
  }

  const form = h('form', { class: 'form' },
    serverSelect ? h('div', {}, h('label', { class: 'label' }, 'Servidor'), serverSelect) : null,
    h('div', {},
      h('span', { class: 'label' }, 'Domínio'),
      h('div', { class: 'segmented', role: 'radiogroup', 'aria-label': 'Origem do domínio' },
        h('label', {}, modeOwned, h('span', {}, 'Da conta')),
        h('label', {}, modeTyped, h('span', {}, 'Outro domínio'))),
    ),
    ownedRow,
    typed,
    h('p', { class: 'hint' }, 'O site é criado vazio (pasta public_html). Com um subdomínio (ex.: loja.meusite.com), a Hostinger vincula o site ao domínio da conta. Domínio registrado fora da Hostinger só responde depois de apontar os nameservers (ou o registro A) para a Hostinger.'),
    txtBox,
    h('div', { class: 'modal-actions' }, status, submit));
  syncMode();

  let close = () => {};
  openModal({ title: orderId ? 'Adicionar site' : 'Adicionar site a um servidor', content: form, onOpen: (fn) => { close = fn; } });
  loadOwned({ input: owned, list: ownedList, modeOwned, modeTyped, syncMode, preset: domain })
    .then((map) => {
      accountSites = map;
      if (subdomain && mode() === 'owned') sub.focus();
    });
  if (domain && !subdomain) typed.focus();

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const target = orderId ?? Number(serverSelect.value);
    const fail = (message) => {
      status.className = 'field-status field-status-error';
      status.textContent = message;
    };
    let name;
    if (mode() === 'owned') {
      const base = owned.value.trim().toLowerCase();
      if (!accountSites.has(base)) return fail('Escolha um domínio da conta: digite para buscar e selecione na lista.');
      name = siteName(sub.value, base);
      if (!name) return fail('Subdomínio inválido. Use letras, números e hífen, como "loja".');
      if (name === base && accountSites.get(base)) {
        return fail('Esse domínio já tem site. Informe um subdomínio (ex.: loja) para criar outro site.');
      }
    } else {
      name = typed.value.trim().toLowerCase();
      if (!name) return fail('Informe o domínio.');
    }
    submit.disabled = true;
    submit.setAttribute('aria-busy', 'true');
    status.className = 'field-status';
    status.textContent = 'Verificando o domínio…';
    try {
      const check = await post('domains', { action: 'verify', domain: name });
      if (check.hostedOn) {
        throw new Error(`Esse domínio já tem site${check.hostedOn.serverTitle ? ` em “${check.hostedOn.serverTitle}”` : ' nesta conta'}.`);
      }
      if (check.txt) {
        showTxt(txtBox, name, check.txt);
        status.textContent = 'Crie o registro TXT e clique em “Verificar de novo”.';
        clear(submit).append(icon('refresh'), 'Verificar de novo');
        submit.disabled = false;
        return;
      }
      if (!check.accessible) throw new Error('A Hostinger não liberou esse domínio para esta conta.');
      txtBox.hidden = true;
      status.textContent = 'Criando o site…';
      await post('new-site', { orderId: target, domain: name });
      toast(`Criando ${name}. A Hostinger pode levar alguns minutos.`, 'info');
      status.textContent = 'A Hostinger está configurando o site; você pode fechar esta janela.';
      watch(target, name, onCreated, () => close(null));
      return;
    } catch (err) {
      status.className = 'field-status field-status-error';
      status.textContent = err.message;
    } finally {
      submit.removeAttribute('aria-busy');
    }
    submit.disabled = false;
  });
}

/**
 * Domínios da conta (registrados ativos ou com site) como sugestões da busca; os que já têm site servem para
 * subdomínios. Sem nenhum, o formulário fica em "Outro domínio".
 * @returns {Promise<Map<string, boolean>>} domínio → já tem site
 */
async function loadOwned({ input, list, modeOwned, modeTyped, syncMode, preset }) {
  const sites = new Map();
  try {
    const { registered, hosted } = await get('domains');
    for (const r of accountDomains(mergeDomains(registered, hosted))) sites.set(r.domain, r.sites.length > 0);
  } catch {
    input.placeholder = 'Não foi possível carregar os domínios';
    return sites;
  }
  clear(list).append(...[...sites].map(([domain, hasSite]) => h('option', { value: domain, label: hasSite ? 'já tem site' : null })));
  input.disabled = sites.size === 0;
  input.placeholder = sites.size ? `Buscar entre ${sites.size} domínios da conta` : 'Nenhum domínio na conta';
  if (sites.has(preset)) {
    input.value = preset;
    modeOwned.checked = true;
  } else if (!sites.size) {
    modeTyped.checked = true;
  }
  syncMode();
  return sites;
}

function showTxt(box, domain, value) {
  clear(box).append(
    h('p', {}, 'Esse domínio pertence a outra conta da Hostinger. Para usá-lo aqui, crie este registro no DNS dele:'),
    h('dl', { class: 'facts facts-compact' },
      h('div', {}, h('dt', {}, 'Tipo'), h('dd', {}, 'TXT')),
      h('div', {}, h('dt', {}, 'Nome'), h('dd', {}, `@ (${domain})`))),
    h('div', { class: 'input-group' },
      h('code', { class: 'input mono txt-value' }, value),
      h('button', { type: 'button', class: 'btn btn-secondary btn-sm', on: { click: () => copyText(value, 'Valor copiado.') } }, icon('copy'), 'Copiar')),
    h('p', { class: 'hint' }, 'A propagação do DNS pode levar alguns minutos.'));
  box.hidden = false;
}

/** Acompanha a criação até o site aparecer no servidor; avisa por toast (a janela pode já estar fechada). */
async function watch(orderId, domain, onCreated, closeModal) {
  for (let waited = 0; waited < WATCH_LIMIT_MS; waited += POLL_MS) {
    await sleep(POLL_MS);
    let state;
    try {
      ({ state } = await get('new-site', { orderId, domain }));
    } catch {
      continue;
    }
    if (state === 'ready') {
      closeModal();
      toast(`Site ${domain} criado.`, 'ok');
      onCreated(domain);
      return;
    }
    if (state === 'failed') {
      toast(`A Hostinger não conseguiu criar ${domain}. Tente de novo ou confira no hPanel.`, 'danger');
      return;
    }
  }
  toast(`A Hostinger ainda está configurando ${domain}. Ele aparece no servidor quando terminar.`, 'info', 8000);
}
