<?php use HPanel\View; ?>
<a href="vps" class="back"><?= View::icon('arrow-left') ?>VPS</a>

<section class="page-head">
    <div>
        <h1 id="vpsTitle"><span class="skeleton skeleton-title"></span></h1>
        <p class="muted" id="vpsMeta"></p>
    </div>
    <div class="row" id="vpsActions"></div>
</section>

<nav class="tabs" role="tablist" aria-label="Seções do VPS">
    <a role="tab" href="#visao" data-tab="visao" aria-controls="panel-visao">Visão geral</a>
    <a role="tab" href="#config" data-tab="config" aria-controls="panel-config">Configurações</a>
    <a role="tab" href="#ips" data-tab="ips" aria-controls="panel-ips">Endereços IP</a>
    <a role="tab" href="#ssh" data-tab="ssh" aria-controls="panel-ssh">Chaves SSH</a>
    <a role="tab" href="#firewall" data-tab="firewall" aria-controls="panel-firewall">Firewall</a>
</nav>

<section id="panel-visao" role="tabpanel" hidden></section>
<section id="panel-config" role="tabpanel" hidden></section>
<section id="panel-ips" role="tabpanel" hidden></section>
<section id="panel-ssh" role="tabpanel" hidden></section>
<section id="panel-firewall" role="tabpanel" hidden></section>
