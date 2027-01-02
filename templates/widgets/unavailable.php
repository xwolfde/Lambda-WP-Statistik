<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($label, $reason)) {
    exit;
}
?>
<div class="sensor-missing">
    <?= escapeAccount($label) ?>
    <details>
        <summary aria-label="<?= escapeAccount($label . ' · ' . $reason) ?>">!<span><?= escapeAccount($reason) ?></span></summary>
    </details>
</div>
