import { test } from 'node:test';
import assert from 'node:assert/strict';
import { parseMarkdown, parseInline } from '../../assets/js/markdown.js';

const text = (t) => ({ type: 'text', text: t });

test('parágrafos, título e lista numerada logo após uma linha de texto', () => {
  assert.deepEqual(parseMarkdown('## Passos\nFaça assim:\n1. Abra\n2) Salve\n\nFim\nde linha'), [
    { type: 'heading', inline: [text('Passos')] },
    { type: 'p', lines: [[text('Faça assim:')]] },
    { type: 'ol', items: [[text('Abra')], [text('Salve')]] },
    { type: 'p', lines: [[text('Fim')], [text('de linha')]] },
  ]);
});

test('lista com marcadores variados e linha recuada que continua o item', () => {
  assert.deepEqual(parseMarkdown('- um\n  continua\n* dois\n• três'), [
    { type: 'ul', items: [[text('um continua')], [text('dois')], [text('três')]] },
  ]);
});

test('bloco de código guarda o texto cru; sem fechamento vai até o fim (resposta chegando)', () => {
  assert.deepEqual(parseMarkdown('```bash\ncurl **x** <b>\n```\ndepois'), [
    { type: 'code', text: 'curl **x** <b>' },
    { type: 'p', lines: [[text('depois')]] },
  ]);
  assert.deepEqual(parseMarkdown('Rode:\n```\nls -la\n# não é título'), [
    { type: 'p', lines: [[text('Rode:')]] },
    { type: 'code', text: 'ls -la\n# não é título' },
  ]);
});

test('inline: código, negrito com itálico dentro, links markdown e URLs soltas sem a pontuação final', () => {
  assert.deepEqual(parseInline('Use `wp cache flush` e **leia *isto* antes**.'), [
    text('Use '), { type: 'code', text: 'wp cache flush' }, text(' e '),
    { type: 'strong', children: [text('leia '), { type: 'em', children: [text('isto')] }, text(' antes')] }, text('.'),
  ]);
  assert.deepEqual(parseInline('Veja [a ajuda](https://support.hostinger.com/x) ou https://hpanel.hostinger.com/websites.'), [
    text('Veja '), { type: 'link', text: 'a ajuda', href: 'https://support.hostinger.com/x' }, text(' ou '),
    { type: 'link', text: 'https://hpanel.hostinger.com/websites', href: 'https://hpanel.hostinger.com/websites' }, text('.'),
  ]);
});

test('só http(s) vira link; asteriscos soltos e HTML ficam como texto', () => {
  assert.deepEqual(parseInline('[x](javascript:alert(1)) 2 * 3 * 4 <img src=x onerror=alert(1)>'), [
    text('[x](javascript:alert(1)) 2 * 3 * 4 <img src=x onerror=alert(1)>'),
  ]);
});
