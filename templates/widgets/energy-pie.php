<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($splits[$key])) {
    exit;
}
$split = $splits[$key];
$estimate = in_array($key, ['powerParts','costParts'], true);
$rows = [];
$duration = ($result['end'] - $result['start']) / 60;
if ($estimate) {
    $fields = array_unique(array_merge(array_keys($split->minutes), array_keys($powers)));
    foreach ($fields as $field) {
        if (!preg_match('/^watts_([a-z]+)_(\d+)$/D', $field, $parts) || !isset(EnergySplit::PARTS[$parts[1]])) {
            continue;
        }
        $watts = $powers[$field] ?? null;
        $minutes = $split->minutes[$field] ?? 0;
        $valid = $split->valid[$field] ?? 0;
        $rows[] = [
            'label'=>EnergySplit::PARTS[$parts[1]][1] . ' ' . (int) $parts[2],
            'energy'=>$valid && $watts !== null ? $minutes * (float) $watts / 60000 : null,
            'id'=>$field,
            'note'=>$valid ? $this->metricText($minutes / 60, 'h') . ' · ' . ($watts === null ? 'Wattangabe fehlt' : $this->metricText((float) $watts, 'W'))
                . ' · ' . $this->metricText(100 * $valid / $duration, '%', 1) . ' erfasst' : 'Kein gültiges Signal',
        ];
    }
} else {
    foreach (EnergySplit::MODES as $mode => $label) {
        $rows[] = ['label'=>$label, 'energy'=>$split->meterMinutes ? ($split->modes[$mode] ?? 0) / 3600000 : null,
            'id'=>$mode];
    }
}
$total = array_sum(array_column($rows, 'energy'));
$available = count($rows) - count(array_keys(array_column($rows, 'energy'), null, true));
if (str_starts_with($key, 'cost')) {
    require __DIR__ . '/costs.php';
    return;
}
?>
<section class="widget energy-pie" data-widget="<?= $key ?>" data-width="<?= $width ?>" aria-labelledby="title-<?= $key ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2 id="title-<?= $key ?>"><?= escapeAccount(DashboardViews::WIDGETS[$key]) ?></h2>
    <?php require __DIR__ . '/range.php'; ?>
    <?php if ($estimate) { ?>
        <p>Schätzung aus Laufzeit und Leistung · <?= $available ?> von <?= count($rows) ?> Komponenten berücksichtigt</p>
        <p><a href="./?page=installations">Anlagen</a> → Angaben bearbeiten → Elektrische Leistungen für die Verbrauchsschätzung</p>
    <?php } else { ?>
        <p>Zuordnung der WP-Stromaufnahme nach Betriebszustand · <?= escapeAccount($this->metricText(100 * $split->meterMinutes / $duration, '%', 1)) ?> der Zeit erfasst</p>
    <?php } ?>
    <?php if (!$available) { ?>
        <p><?= $estimate ? 'Für eine Schätzung werden gültige Laufzeitsignale und Wattangaben benötigt.' : 'Keine gültige WP-Stromaufnahme vorhanden.' ?></p>
    <?php } else { ?>
        <strong class="pie-total"><?= escapeAccount($this->metricText($total, 'kWh')) ?></strong>
        <?php if ($total > 0) { ?>
            <svg class="pie-plot" viewBox="-101 -101 202 202" aria-hidden="true">
                <?php
                $angle = -M_PI / 2;
                foreach ($rows as $i => $row) {
                    if ($row['energy'] <= 0) {
                        continue;
                    }
                    $share = $row['energy'] / $total;
                    $next = $angle + $share * 2 * M_PI;
                    $path = sprintf('M0 0 L%.8F %.8F A100 100 0 %d 1 %.8F %.8F Z',
                        100 * cos($angle), 100 * sin($angle), (int) ($share > .5), 100 * cos($next), 100 * sin($next));
                    $angle = $next;
                    ?>
                    <g class="slice-<?= $i % 9 ?>">
                        <title><?= escapeAccount($row['label'] . ' · ' . $this->metricText($row['energy'], 'kWh') . ' · ' . $this->metricText(100 * $share, '%', 1)) ?></title>
                        <?php if ($share >= 1) { ?>
                            <circle r="100"/>
                        <?php } else { ?>
                            <path d="<?= $path ?>"/>
                        <?php } ?>
                    </g>
                <?php } ?>
            </svg>
        <?php } else { ?>
            <p>Im erfassten Zeitraum gibt es keinen positiven Verbrauch aufzuteilen.</p>
        <?php } ?>
    <?php } ?>
    <dl>
        <?php foreach ($rows as $i => $row) { ?>
            <div class="slice-<?= $i % 9 ?>">
                <dt><?= escapeAccount($row['label']) ?></dt>
                <dd><?= escapeAccount($this->metricText($row['energy'], 'kWh')) ?>
                    <?php if ($total > 0 && $row['energy'] !== null) { ?>
                        · <?= escapeAccount($this->metricText(100 * $row['energy'] / $total, '%', 1)) ?>
                    <?php } ?>
                </dd>
                <?php if (isset($row['note'])) { ?><dd class="pie-note"><?= escapeAccount($row['note']) ?></dd><?php } ?>
            </div>
        <?php } ?>
    </dl>
</section>
