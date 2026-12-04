<?php use HPanel\View; ?>
<section class="page-head">
    <div>
        <h1>Domínios</h1>
        <p class="muted">Registrados na Hostinger e com site nos seus servidores.</p>
    </div>
    <div class="row">
        <a class="btn btn-secondary" href="https://hpanel.hostinger.com/domains" target="_blank" rel="noopener noreferrer"><?= View::icon('external') ?>Registrar no hPanel</a>
        <button type="button" class="btn btn-secondary" data-action="refresh"><?= View::icon('refresh') ?>Atualizar</button>
        <button type="button" class="btn btn-primary" data-action="add-site"><?= View::icon('plus') ?>Adicionar site</button>
    </div>
</section>

<div id="domains" aria-live="polite"></div>
