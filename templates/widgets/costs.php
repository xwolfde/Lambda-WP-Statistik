<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($tariff, $rows, $split)) {
    exit;
}
$bill = $tariff->costs($split, $estimate, $powers);
?>
<section class="widget costs" data-widget="<?= $key ?>" data-width="<?= $width ?>" aria-labelledby="title-<?= $key ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2 id="title-<?= $key ?>"><?= escapeAccount(DashboardViews::WIDGETS[$key]) ?></h2>
    <?php require __DIR__ . '/range.php'; ?>
    <?php if ($estimate) { ?>
        <p><?= $available ?> von <?= count($rows) ?> Komponenten berücksichtigt. Diese Schätzung nicht zu den WP-Kosten addieren.</p>
        <p><a href="./?page=installations">Anlagen</a> → Angaben bearbeiten → Elektrische Leistungen für die Verbrauchsschätzung</p>
    <?php } else { ?>
        <p><?= escapeAccount($this->metricText(100 * $split->meterMinutes / $duration, '%', 1)) ?> der Zeit erfasst · ohne Grundpreis</p>
    <?php } ?>
    <?php if ($available && !$bill['covered']) { ?>
        <p>Für die erfassten Messzeiten ist kein Stromtarif hinterlegt.</p>
    <?php } elseif ($bill['covered']) { ?>
        <?php if ($bill['missing'] > 0) { ?>
            <p>Teilbetrag · Für <?= $this->metricText($bill['missing'], 'kWh') ?> fehlt ein Tarif. Die Kosten enthalten nur Verbrauch mit bekanntem Preis.</p>
        <?php } ?>
        <strong><?= $this->metricText($bill['euros'], '€') ?></strong>
        <span>für <?= $this->metricText($bill['priced'], 'kWh') ?></span>
        <dl>
            <?php foreach ($bill['rates'] as $entry) {
                $night = $entry['band'] === 'night';
                $rate = $entry['rate'];
                ?>
                <div>
                    <dt><?= $night ? 'Nacht-/WP-Tarif' : 'Normalpreis' ?> · <?= escapeAccount(str_replace('.', ',', $entry['price'])) ?> ct/kWh
                        <small><?= escapeAccount(ElectricityTariff::label($entry['date'])) ?></small>
                        <?php if ($night) { ?>
                            <small><?= escapeAccount($rate['night_from'] . ' – ' . $rate['night_until']) ?> Uhr · Anlagenzeit</small>
                        <?php } ?>
                    </dt>
                    <dd><?= $this->metricText($entry['kwh'], 'kWh') ?> · <?= $this->metricText($entry['cost'], '€') ?></dd>
                </div>
            <?php } ?>
        </dl>
    <?php } elseif (!$estimate) { ?>
        <p>Keine gültige WP-Stromaufnahme vorhanden.</p>
    <?php } ?>
    <?php if ($estimate || $available) { ?>
        <h3><?= $estimate ? 'Nach Verbraucher' : 'Nach Betriebszustand' ?></h3>
        <dl>
            <?php foreach ($rows as $row) { ?>
                <div>
                    <dt><?= escapeAccount($row['label']) ?>
                        <?php if (isset($row['note'])) { ?><small><?= escapeAccount($row['note']) ?></small><?php } ?>
                    </dt>
                    <dd><?= $row['energy'] === null ? 'Keine Daten' : $this->metricText($row['energy'], 'kWh') . ' · '
                        . (!$bill['covered'] || ($row['energy'] > 0 && !isset($bill['items'][$row['id']]))
                            ? 'Kein Tarif' : $this->metricText($bill['items'][$row['id']] ?? 0, '€')) ?></dd>
                </div>
            <?php } ?>
        </dl>
    <?php } ?>
</section>
