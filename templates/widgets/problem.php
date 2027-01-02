<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
?>
<section class="widget" data-widget="<?= $key ?>" data-width="<?= $width ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2><?= escapeAccount(DashboardViews::WIDGETS[$key]) ?></h2>
    <?php require __DIR__ . '/range.php'; ?>
    <p><?= escapeAccount($result['problem']) ?></p>
</section>
