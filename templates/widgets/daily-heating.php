<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this, $points)) {
    exit;
}
$plot = max(600, count($points) * 24);
$dx = $plot / count($points);
$zero = 230 + 40 * $low / $step;
?>
<section class="widget daily-heating" data-widget="<?= $key ?>" data-width="<?= $width ?>" aria-labelledby="daily-title">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2 id="daily-title"><?= escapeAccount(DashboardViews::WIDGETS[$key]) ?></h2>
    <?php if (!$temps && !$ratios) { ?>
        <p>Keine auswertbaren Tageswerte vorhanden.</p>
    <?php } else { ?>
        <p class="daily-legend"><span>━ Arbeitszahl Heizen</span> <span>▮ Ø Außentemperatur (°C)</span></p>
        <div class="daily-scroll" tabindex="0" role="region" aria-label="Tagesverlauf">
            <svg viewBox="0 0 <?= $plot + 100 ?> 270" width="<?= $plot + 100 ?>" role="img" aria-label="Arbeitszahl links, Außentemperatur rechts. Einzelwerte in der Tabelle.">
                <?php for ($i = 0; $i <= 5; $i++) {
                    $y = 230 - $i * 40; ?>
                    <line x1="50" y1="<?= $y ?>" x2="<?= $plot + 50 ?>" y2="<?= $y ?>"/>
                    <text x="24" y="<?= $y + 4 ?>"><?= $base + $unit * $i ?></text>
                    <text x="<?= $plot + 76 ?>" y="<?= $y + 4 ?>"><?= number_format($low + $step * $i, 1, ',') ?></text>
                <?php } ?>
                <?php foreach ($points as $i => $point) {
                    $x = 50 + ($i + .5) * $dx;
                    if ($point['temp'] !== null) {
                        $height = $point['temp'] * 40 / $step;
                        $bar = min(40, $dx * .7); ?>
                        <rect x="<?= $x - $bar / 2 ?>" y="<?= min($zero, $zero - $height) ?>" width="<?= $bar ?>" height="<?= abs($height) ?>" class="<?= $point['full'] ? 'full' : 'partial' ?>"><title><?= $point['date'] ?> · <?= $this->metricText($point['temp'], '°C', 1) ?></title></rect>
                    <?php }
                    if ($i % ceil(76 / $dx) === 0) { ?>
                        <text x="<?= $x ?>" y="255"><?= $point['date'] ?></text>
                    <?php }
                }
                $prev = null;
                foreach ($points as $i => $point) {
                    if ($point['az'] === null) {
                        $prev = null;
                        continue;
                    }
                    $x = 50 + ($i + .5) * $dx;
                    $y = 230 - ($point['az'] - $base) * 40 / $unit;
                    if ($prev !== null) { ?>
                        <line class="trend" x1="<?= $x - $dx ?>" y1="<?= $prev ?>" x2="<?= $x ?>" y2="<?= $y ?>"/>
                    <?php }
                    $prev = $y; ?>
                    <circle cx="<?= $x ?>" cy="<?= $y ?>" r="4" class="<?= $point['full'] ? 'full' : 'partial' ?>"><title><?= $point['date'] ?> · <?= $this->metricText($point['az']) ?></title></circle>
                    <?php if (isset($point['extreme'])) { ?>
                        <text class="extreme" x="<?= $x ?>" y="<?= $y - 11 ?>"><?= $this->metricText($point['az']) ?></text>
                    <?php }
                } ?>
            </svg>
        </div>
        <?php if (!$ratios) { ?><p>Keine Heizminuten mit auswertbarer Arbeitszahl.</p><?php } ?>
        <details><summary>Tageswerte</summary><div class="daily-scroll">
            <table><thead><tr><th>Datum</th><th>Arbeitszahl Heizen</th><th>Ø Außen (°C)</th><th>Daten</th></tr></thead><tbody>
            <?php foreach ($points as $point) { ?>
                <tr><th scope="row"><?= $point['date'] ?></th><td><?= $this->metricText($point['az']) ?></td>
                <td><?= $this->metricText($point['temp'], '', 1) ?></td><td><?= $point['full'] ? 'Vollständig' : 'Unvollständig' ?></td></tr>
            <?php } ?>
            </tbody></table>
        </div></details>
    <?php } ?>
</section>
