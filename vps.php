<?php

declare(strict_types=1);

require __DIR__ . '/lib/autoload.php';

use HPanel\View;

$ctx = View::boot();
if (!$ctx->session->isConnected()) {
    View::redirect('');
}
View::render('vps', 'VPS', [], __DIR__ . '/partials/pages/vps.php');
