<?php use HPanel\View; ?>
<section class="page-head">
    <div>
        <h1>VPS</h1>
        <p class="muted">Seus servidores virtuais na Hostinger.</p>
    </div>
    <div class="row">
        <a class="btn btn-secondary" href="https://hpanel.hostinger.com/vps" target="_blank" rel="noopener noreferrer"><?= View::icon('external') ?>Abrir no hPanel</a>
        <button type="button" class="btn btn-secondary" data-action="refresh"><?= View::icon('refresh') ?>Atualizar</button>
    </div>
</section>

<div id="vps" aria-live="polite"></div>
