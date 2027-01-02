<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
?>
<section class="widget key-cards" data-widget="<?= $key ?>" data-width="<?= $width ?>" aria-labelledby="title-<?= $key ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2 id="title-<?= $key ?>"><?= escapeAccount(DashboardViews::WIDGETS[$key]) ?></h2>
    <?php [$reading, $unit, $digits, $note] = $tile; ?>
    <div class="stat-tile">
        <?php if ($reading !== null) {
            $compact = abs($reading) >= 10000;
            ?>
            <div class="stat-value"><?= $this->metricText($compact ? $reading / 1000 : $reading, '', $compact ? 1 : $digits) ?>
                <span><?= $compact ? 'Tsd. ' : '' ?><?= $unit ?></span></div>
        <?php } else { ?>
            <div class="stat-value">–</div>
        <?php } ?>
        <small><?= escapeAccount($note ?: ($reading === null ? 'Keine ausreichenden Daten' : '')) ?></small>
    </div>
    <small>Erfasster Zeitraum · <?= escapeAccount($this->metricText($metrics['coverage'], '%', 1)) ?> Abdeckung</small>
</section>
