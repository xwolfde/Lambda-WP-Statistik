<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this, $descriptions)) {
    exit;
}
?>
<section class="widget installation-card" data-widget="<?= $key ?>" data-width="<?= $width ?>" aria-labelledby="title-<?= $key ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2 id="title-<?= $key ?>">Anlage</h2>
    <?php PlantDiagram::render($diagramName, $imageToken, $diagramDevice); ?>
    <dl class="description-list">
        <?php foreach ($descriptions as $label => $value) { ?>
            <div>
                <dt><?= escapeAccount($label) ?></dt>
                <dd><?= escapeAccount((string) $value === '' ? '–' : (string) $value) ?></dd>
            </div>
        <?php } ?>
    </dl>
</section>
