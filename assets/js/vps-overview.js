import { h, icon } from './h.js';
import { fact, meter, section, iconButton, copyText, badge } from './components.js';
import { areaChart } from './chart.js';
import { formatMb } from './format.js';
import { backupLabel, formatBandwidth, formatBytes, futureDate, uptimeLabel } from './vps-view.js';

const num = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 });
const time = (unix) => new Date(unix * 1000).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

function chartCard(title, now, foot, points, format, limit = 0) {
  return h('div', { class: 'chart-card' },
    h('div', { class: 'chart-head' }, h('span', {}, title)),
    h('div', { class: 'chart-now' }, h('strong', {}, now)),
    areaChart(points, { limit, format, formatTime: time, label: `${title}: ${now}` }),
    h('div', { class: 'chart-foot' }, h('span', {}, foot)));
}

function meterCard(title, used, total, format = 'mb') {
  return h('div', { class: 'chart-card meter-card' }, meter(title, used, total, format));
}

function resources(vps, metrics) {
  const cards = [];
  if (metrics?.points.length) {
    const points = (i) => metrics.points.map((p) => [p[0], p[i], 0]);
    const last = metrics.points.at(-1);
    const sum = (i) => metrics.points.reduce((total, p) => total + p[i], 0);
    const memoryPct = metrics.memoryTotal ? (last[2] / metrics.memoryTotal) * 100 : 0;
    cards.push(
      chartCard('Uso da CPU', `${num.format(last[1])} %`, 'Últimas 24 horas', points(1), (v) => `${num.format(v)} %`, 100),
      chartCard('Uso de memória', `${num.format(memoryPct)} %`, `${formatBytes(last[2])} de ${formatBytes(metrics.memoryTotal)}`, points(2), formatBytes, metrics.memoryTotal),
      meterCard('Uso do disco', vps.diskUsedMb, vps.diskMb),
      chartCard('Tráfego de entrada', formatBytes(sum(3)), 'Total nas últimas 24 horas', points(3), formatBytes),
      chartCard('Tráfego de saída', formatBytes(sum(4)), 'Total nas últimas 24 horas', points(4), formatBytes));
  } else {
    cards.push(meterCard('Uso do disco', vps.diskUsedMb, vps.diskMb));
  }
  cards.push(meterCard('Largura de banda no mês', vps.bandwidthUsedMb, vps.bandwidthMb, formatBandwidth));
  return h('div', { class: 'chart-grid' }, cards);
}

function chip(label, value, href) {
  const content = [h('span', { class: 'muted' }, label), h('strong', {}, value)];
  return href ? h('a', { class: 'status-chip status-link', href }, content, icon('chevron-down', 'i chip-next')) : h('span', { class: 'status-chip' }, content);
}

const copyable = (label, value) => h('div', {}, h('dt', {}, label),
  h('dd', { class: 'row' }, h('span', { class: 'mono' }, value || '—'),
    value ? iconButton('copy', `Copiar ${label}`, () => copyText(value, `${label} copiado.`)) : null));

export function renderOverview(p, { vps, location: city, overview }) {
  const { stats, metrics, backupDays, malware } = overview;
  const self = `vps-server?id=${encodeURIComponent(vps.id)}`;
  p.append(
    h('div', { class: 'status-strip' },
      chip('Chaves SSH', 'Gerenciar', `${self}#ssh`),
      chip('Regras de firewall', stats ? String(stats.firewallRules) : '—', `${self}#firewall`),
      chip('Snapshots e backups', stats ? String(stats.snapshots + stats.backups) : '—'),
      chip('Detector de malware', malware == null ? '—' : malware ? 'Instalado' : 'Não instalado'),
      vps.locked ? badge('Há uma ação em andamento', 'warn') : null),
    resources(vps, metrics),
    section('Detalhes do VPS', h('dl', { class: 'facts' },
      fact('Localização do servidor', city),
      fact('Sistema operacional', vps.os),
      fact('Nome do host', vps.hostname),
      fact('Uptime', uptimeLabel(metrics?.uptime)),
      copyable('Acesso SSH', vps.ip ? `ssh root@${vps.ip}` : null),
      fact('Usuário SSH', 'root'),
      copyable('IPv4', vps.ip),
      fact('Cronograma de backup', backupLabel(backupDays)))),
    section('Detalhes do plano', h('dl', { class: 'facts' },
      fact('Plano atual', vps.plan),
      fact('Data de validade', futureDate(vps.expiresAt) || 'Ver no hPanel'),
      fact('Núcleos de CPU', vps.cpus),
      fact('Memória', formatMb(vps.memoryMb)),
      fact('Espaço em disco', formatMb(vps.diskMb)),
      fact('Largura de banda', formatBandwidth(vps.bandwidthMb)))));
}
