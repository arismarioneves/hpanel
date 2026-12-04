/**
 * Assistente de IA (Kodee, da Hostinger) num painel lateral. Só existe com sessão: sem o botão
 * `data-action="assistant"` no header, nada é ligado. Na página de um servidor, a pergunta vai
 * com o contexto do site principal dele.
 */
import { stream } from './api.js';
import { $, boot, h, icon, on } from './h.js';
import { renderMarkdown } from './markdown.js';
import { CACHE_PREFIX } from './swr.js';

// No prefixo do cache da aba: a conversa é apagada junto com ele ao conectar, sair ou entrar no demo.
const STORE_KEY = `${CACHE_PREFIX}assistant`;
const MAX_SAVED = 40;
const MAX_LENGTH = 2000;
const SUGGESTIONS = [
  'Por que meu site está lento?',
  'Como aponto meu domínio para a Hostinger?',
  'Como resolvo um erro 500 no WordPress?',
];

const { orderId } = boot();
let dialog, log, empty, input, sendBtn, stopBtn, clearBtn;
let messages = [];
let controller = null;

function loadSaved() {
  try {
    const saved = JSON.parse(sessionStorage.getItem(STORE_KEY) || '[]');
    return Array.isArray(saved) ? saved.filter((m) => m && typeof m.text === 'string' && ['user', 'ai', 'note'].includes(m.role)) : [];
  } catch {
    return [];
  }
}

function save(message) {
  messages.push(message);
  messages = messages.slice(-MAX_SAVED);
  try { sessionStorage.setItem(STORE_KEY, JSON.stringify(messages)); } catch { /* storage cheio ou indisponível */ }
}

const scrollToEnd = () => { log.scrollTop = log.scrollHeight; };

function bubble({ role, text }) {
  if (role === 'user') return h('div', { class: 'chat-msg chat-user' }, text);
  if (role === 'note') return h('p', { class: 'chat-note' }, text);
  return h('div', { class: 'chat-msg chat-ai' }, h('div', { class: 'chat-md' }, renderMarkdown(text)));
}

function syncEmpty() {
  empty.hidden = log.querySelector('.chat-msg, .chat-note') !== null;
}

function setBusy(busy) {
  sendBtn.hidden = busy;
  stopBtn.hidden = !busy;
  clearBtn.disabled = busy;
}

async function ask(question) {
  if (controller || !question) return;
  save({ role: 'user', text: question });
  log.append(bubble({ role: 'user', text: question }));
  syncEmpty();

  const status = h('p', { class: 'chat-status', role: 'status' }, 'Pensando…');
  const tools = h('p', { class: 'chat-tools', hidden: true });
  const body = h('div', { class: 'chat-md' });
  const el = h('div', { class: 'chat-msg chat-ai', 'aria-busy': 'true' }, status, tools, body);
  log.append(el);
  scrollToEnd();

  let answer = '';
  let frame = 0;
  const paint = () => {
    frame = 0;
    body.replaceChildren(...renderMarkdown(answer));
    scrollToEnd();
  };
  const schedule = () => { frame ||= requestAnimationFrame(paint); };
  const toolNames = [];
  let done = false;
  let handoff = false;
  let error = null;

  controller = new AbortController();
  setBusy(true);
  try {
    await stream('assistant', { message: question, ...(orderId ? { orderId } : {}) }, (ev) => {
      switch (ev.type) {
        case 'progress':
          status.textContent = `${ev.label}…`;
          break;
        case 'tool':
          if (!toolNames.includes(ev.name)) toolNames.push(ev.name);
          tools.textContent = `Consultou: ${toolNames.join(' · ')}`;
          tools.hidden = false;
          break;
        case 'text':
          if (ev.reset) answer = '';
          answer += ev.text;
          status.hidden = true;
          schedule();
          break;
        case 'done':
          done = true;
          handoff = ev.handoff;
          if (typeof ev.text === 'string') answer = ev.text;
          break;
        case 'error':
          error = ev.message;
          break;
        default:
      }
    }, controller.signal);
    if (!done && !error) error = 'A resposta terminou antes do fim. Tente de novo.';
  } catch (err) {
    error = err.name === 'AbortError' ? 'Resposta interrompida.' : err.message;
  } finally {
    controller = null;
    setBusy(false);
  }

  cancelAnimationFrame(frame);
  paint();
  el.removeAttribute('aria-busy');
  status.hidden = true;
  if (answer.trim()) save({ role: 'ai', text: answer });
  else el.remove();
  if (error) log.append(h('p', { class: 'chat-note chat-error', role: 'alert' }, error));
  if (handoff) {
    const note = 'A conversa foi transferida para o atendimento humano. Continue pelo chat do hPanel.';
    save({ role: 'note', text: note });
    log.append(bubble({ role: 'note', text: note }));
  }
  syncEmpty();
  scrollToEnd();
  input.focus();
}

function submit() {
  const question = input.value.trim();
  if (!question || controller) return;
  input.value = '';
  ask(question);
}

function clearConversation() {
  messages = [];
  try { sessionStorage.removeItem(STORE_KEY); } catch { /* storage indisponível */ }
  log.querySelectorAll('.chat-msg, .chat-note').forEach((el) => el.remove());
  syncEmpty();
  input.focus();
}

function build() {
  empty = h('div', { class: 'assistant-empty' },
    h('span', { class: 'feature-icon' }, icon('sparkles')),
    h('p', {}, orderId
      ? 'Pergunte sobre este servidor: lentidão, erros, DNS, e-mail, WordPress…'
      : 'Pergunte sobre a sua hospedagem: lentidão, erros, DNS, e-mail, WordPress…'),
    h('div', { class: 'assistant-suggest' }, SUGGESTIONS.map((s) =>
      h('button', { type: 'button', class: 'chip-btn', on: { click: () => ask(s) } }, s))));
  log = h('div', { class: 'assistant-log', role: 'log', 'aria-live': 'polite', 'aria-label': 'Conversa' }, empty);

  input = h('textarea', {
    class: 'input assistant-input', rows: 1, maxlength: MAX_LENGTH, 'aria-label': 'Sua pergunta',
    placeholder: 'Pergunte algo… (Enter envia, Shift+Enter quebra linha)',
  });
  input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
      e.preventDefault();
      submit();
    }
  });
  sendBtn = h('button', { type: 'submit', class: 'btn btn-primary btn-icon', 'aria-label': 'Enviar' }, icon('send'));
  stopBtn = h('button', { type: 'button', class: 'btn btn-secondary btn-icon', 'aria-label': 'Parar resposta', hidden: true,
    on: { click: () => controller?.abort() } }, icon('square'));
  const form = h('form', { class: 'assistant-form' }, input, sendBtn, stopBtn);
  form.addEventListener('submit', (e) => { e.preventDefault(); submit(); });

  clearBtn = h('button', { type: 'button', class: 'btn btn-ghost btn-icon btn-sm', 'aria-label': 'Limpar conversa', 'data-tip': 'Limpar conversa',
    on: { click: clearConversation } }, icon('trash'));
  dialog = h('dialog', { class: 'assistant', 'aria-labelledby': 'assistantTitle' },
    h('header', { class: 'assistant-head' },
      h('span', { class: 'assistant-mark' }, icon('sparkles')),
      h('div', { class: 'assistant-title' },
        h('h2', { id: 'assistantTitle' }, 'Assistente IA'),
        h('span', { class: 'muted small' }, orderId ? 'Kodee, da Hostinger · contexto: este servidor' : 'Kodee, da Hostinger')),
      clearBtn,
      h('button', { type: 'button', class: 'btn btn-ghost btn-icon btn-sm', 'aria-label': 'Fechar', on: { click: () => dialog.close() } }, icon('x'))),
    log,
    form,
    h('p', { class: 'assistant-foot' }, 'Respostas geradas por IA podem conter erros. Confira antes de alterar algo no servidor.'));
  dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });

  messages = loadSaved();
  log.append(...messages.map(bubble));
  syncEmpty();
  document.body.append(dialog);
}

function open() {
  if (!dialog) build();
  if (dialog.open) return;
  dialog.showModal();
  scrollToEnd();
  input.focus();
}

if ($('.topbar [data-action="assistant"]')) on(document, 'assistant', open);
