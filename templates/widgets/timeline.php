<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
?>
<section class="widget interval-table timeline" data-widget="<?= $key ?>" data-width="<?= $width ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2><?= DashboardViews::WIDGETS[$key] ?></h2>
    <?php require __DIR__ . '/range.php'; ?>
    <?php if (empty($series)) { ?>
        <p><?= escapeAccount($timelineError ?? 'Keine passenden Kanäle im Zeitraum.') ?></p>
    <?php } else { ?>
        <p><?= $profileTime->format($start) ?> – <?= $profileTime->format($end) ?> · <?= static::PEAK ? 'Maximum' : 'Mittelwert' ?> je <?= $step / 60 ?> min</p>
        <?php if (!static::PEAK) { ?>
            <p>Gleichzeitige Pufferladung und Leistung am Smart Meter sind kein Nachweis für PV-Strom. Jede Spur hat ihre eigene Skala.</p>
        <?php } ?>
        <?php foreach ($series as $id => $track) {
            $points = $this->points($track['bins']); ?>
            <h3><?= escapeAccount($track['label']) ?></h3>
            <?php if (!$points) { ?>
                <p>Keine gültigen Messungen</p>
                <?php continue;
            }
            $low = min(0, min($points));
            $high = $track['unit'] === '%' ? 100 : max(0, max($points));
            $scale = 48 / max(0.001, $high - $low);
            $zero = 1 + $high * $scale;
            ?>
            <small><?= $this->metricText($low, $track['unit']) ?> bis <?= $this->metricText($high, $track['unit']) ?></small>
            <svg class="time-bars" aria-hidden="true" viewBox="0 0 <?= $count ?> 50" preserveAspectRatio="none">
                <?php foreach ($points as $i => $value) {
                    $at = $start + $step * $i; ?>
                    <rect x="<?= $i ?>" width="1" y="<?= round($zero - max(0, $value) * $scale, 3) ?>" height="<?= round(max(0.6, abs($value) * $scale), 3) ?>">
                        <title><?= $profileTime->format($at) ?> · <?= $this->metricText($value, $track['unit']) ?></title>
                    </rect>
                <?php } ?>
            </svg>
            <div class="timeline-axis" aria-hidden="true">
                <span><?= $profileTime->format($start) ?></span>
                <span><?= $profileTime->format($end) ?></span>
            </div>
            <?php require __DIR__ . '/' . static::BODY . '.php'; ?>
        <?php } ?>
    <?php } ?>
</section>
