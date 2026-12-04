import { h } from './h.js';

/**
 * Markdown mínimo das respostas do assistente, sem HTML: parágrafos, títulos, listas, blocos de código,
 * `código`, **negrito**, *itálico* e links http(s). Bloco de código sem fechamento (resposta ainda
 * chegando) vai até o fim do texto.
 *
 * Blocos: {type:'p', lines: Inline[][]} | {type:'heading', inline} | {type:'ul'|'ol', items: Inline[][]} | {type:'code', text}
 * Inline: {type:'text'|'code', text} | {type:'strong'|'em', children} | {type:'link', text, href}
 */
export function parseMarkdown(src) {
  const blocks = [];
  let para = null;
  let list = null;
  let code = null;
  const flush = () => { para = null; list = null; };

  for (const line of String(src).replace(/\r\n?/g, '\n').split('\n')) {
    if (code) {
      if (/^\s*```/.test(line)) code = null;
      else code.lines.push(line);
      continue;
    }
    if (/^\s*```/.test(line)) {
      flush();
      code = { type: 'code', lines: [] };
      blocks.push(code);
      continue;
    }
    if (!line.trim()) { flush(); continue; }

    const heading = /^\s{0,3}#{1,6}\s+(.*)$/.exec(line);
    if (heading) {
      flush();
      blocks.push({ type: 'heading', inline: parseInline(heading[1].replace(/\s+#+\s*$/, '')) });
      continue;
    }
    const item = /^\s*(?:([-*•+])|(\d{1,3})[.)])\s+(.*)$/.exec(line);
    if (item) {
      const type = item[1] ? 'ul' : 'ol';
      if (!list || list.type !== type) {
        para = null;
        list = { type, items: [], raw: [] };
        blocks.push(list);
      }
      list.raw.push(item[3]);
      continue;
    }
    if (list && /^\s/.test(line)) {
      // Linha recuada logo após um item continua o item.
      list.raw[list.raw.length - 1] += ` ${line.trim()}`;
      continue;
    }
    list = null;
    if (!para) {
      para = { type: 'p', raw: [] };
      blocks.push(para);
    }
    para.raw.push(line.trim());
  }

  return blocks.map((b) => {
    if (b.type === 'code') return { type: 'code', text: b.lines.join('\n') };
    if (b.type === 'p') return { type: 'p', lines: b.raw.map(parseInline) };
    if (b.type === 'ul' || b.type === 'ol') return { type: b.type, items: b.raw.map(parseInline) };
    return b;
  });
}

const INLINE = new RegExp([
  '`([^`]+)`',
  '\\*\\*(.+?)\\*\\*',
  '\\*([^*\\s](?:[^*]*?[^*\\s])?)\\*',
  '\\[([^\\]]+)\\]\\((https?:\\/\\/[^\\s)]+)\\)',
  '(https?:\\/\\/[^\\s<>()]*[^\\s<>().,;:!?\'"])',
].join('|'), 'g');

export function parseInline(text) {
  const out = [];
  const pushText = (t) => {
    if (!t) return;
    const last = out[out.length - 1];
    if (last?.type === 'text') last.text += t;
    else out.push({ type: 'text', text: t });
  };
  let at = 0;
  for (const m of text.matchAll(INLINE)) {
    pushText(text.slice(at, m.index));
    at = m.index + m[0].length;
    if (m[1] !== undefined) out.push({ type: 'code', text: m[1] });
    else if (m[2] !== undefined) out.push({ type: 'strong', children: parseInline(m[2]) });
    else if (m[3] !== undefined) out.push({ type: 'em', children: parseInline(m[3]) });
    else if (m[4] !== undefined) out.push({ type: 'link', text: m[4], href: m[5] });
    else out.push({ type: 'link', text: m[6], href: m[6] });
  }
  pushText(text.slice(at));
  return out;
}

function inlineNodes(tokens) {
  return tokens.map((t) => {
    switch (t.type) {
      case 'code': return h('code', {}, t.text);
      case 'strong': return h('strong', {}, inlineNodes(t.children));
      case 'em': return h('em', {}, inlineNodes(t.children));
      case 'link': return h('a', { href: t.href, target: '_blank', rel: 'noopener noreferrer' }, t.text);
      default: return t.text;
    }
  });
}

/** Elementos prontos para inserir (texto sempre como text node). */
export function renderMarkdown(src) {
  return parseMarkdown(src).map((b) => {
    switch (b.type) {
      case 'code': return h('pre', {}, h('code', {}, b.text));
      case 'heading': return h('h3', {}, inlineNodes(b.inline));
      case 'ul':
      case 'ol': return h(b.type, {}, b.items.map((item) => h('li', {}, inlineNodes(item))));
      default: return h('p', {}, b.lines.map((line, i) => [i ? h('br') : null, inlineNodes(line)]));
    }
  });
}
