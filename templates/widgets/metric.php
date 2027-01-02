<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
[$title, $description, $unit, $icon] = static::CARD;
?>
<section class="widget metric metric-<?= $key ?>" data-widget="<?= $key ?>" data-width="<?= $width ?>" aria-labelledby="title-<?= $key ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2 id="title-<?= $key ?>"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="<?= $icon ?>"/></svg><?= $title ?></h2>
    <?php require __DIR__ . '/range.php'; ?>
    <p class="metric-label"><?= $description ?></p>
    <div class="metric-value">
        <?php if ($metrics[$key] === null) { ?>
            <span><?= $key === 'ratio' ? 'Nicht berechenbar' : 'Keine Daten' ?></span>
        <?php } else { ?>
            <?php
            $value = $metrics[$key];
            $compact = abs($value) >= 10000;
            $text = $this->metricText($compact ? $value / 1000 : $value, $unit === '%' ? '%' : '', $compact ? 1 : 2);
            ?>
            <?= escapeAccount(rtrim($text, ' %')) ?> <?php if ($unit !== '') { ?><span><?= $compact ? 'Tsd. ' : '' ?><?= $unit ?></span><?php } ?>
        <?php } ?>
    </div>
    <div class="trend-slot"><?php $this->metricTrend($intervals, $key); ?></div>
    <dl>
        <?php
        $this->details($metrics, $key, $unit);
        ?>
    </dl>
</section>
