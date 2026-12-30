<?php

use HPanel\View;

/** @var bool $connected @var string $page @var bool $demo */
?>
<header class="topbar">
    <div class="container topbar-inner">
        <a href="./" class="brand" aria-label="HPanel — início">
            <span class="brand-mark" aria-hidden="true">H</span>
            <span class="brand-name">HPanel</span>
        </a>
        <nav class="topbar-actions" aria-label="Principal">
            <?php if ($connected): ?>
                <div class="session-slot" data-session-pill hidden></div>
                <button type="button" class="btn btn-ghost btn-icon" data-action="palette" aria-label="Buscar sites e comandos" aria-haspopup="dialog" aria-keyshortcuts="Control+K Meta+K /" data-tip="Buscar · Ctrl K"<?= $demo ? ' data-demo' : '' ?>><?= View::icon('search') ?></button>
                <button type="button" class="btn btn-ghost btn-icon" data-action="assistant" aria-label="Assistente de IA" aria-haspopup="dialog" data-tip="Assistente IA"><?= View::icon('sparkles') ?></button>
                <span class="topbar-sep" aria-hidden="true"></span>
                <a href="./" class="btn btn-ghost btn-icon" aria-label="Servidores" data-tip="Servidores"<?= $page === 'dashboard' ? ' aria-current="page"' : '' ?>><?= View::icon('home') ?></a>
                <a href="domains" class="btn btn-ghost btn-icon" aria-label="Domínios" data-tip="Domínios"<?= $page === 'domains' ? ' aria-current="page"' : '' ?>><?= View::icon('globe') ?></a>
                <a href="vps" class="btn btn-ghost btn-icon" aria-label="VPS" data-tip="VPS"<?= in_array($page, ['vps', 'vps-server'], true) ? ' aria-current="page"' : '' ?>><?= View::icon('server') ?></a>
                <span class="topbar-sep" aria-hidden="true"></span>
            <?php endif; ?>
            <button type="button" class="btn btn-ghost btn-icon" data-action="toggle-theme" aria-label="Alternar tema claro/escuro" data-tip="Tema">
                <?= View::icon('moon', 'i only-light') ?><?= View::icon('sun', 'i only-dark') ?>
            </button>
            <?php if ($connected): ?>
                <a href="settings" class="btn btn-ghost btn-icon" aria-label="Configurações" data-tip="Configurações"<?= $page === 'settings' ? ' aria-current="page"' : '' ?>><?= View::icon('settings') ?></a>
            <?php endif; ?>
            <?php if ($page === 'landing'): ?>
                <a href="connect" class="btn btn-primary btn-sm topbar-cta">Entrar</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
