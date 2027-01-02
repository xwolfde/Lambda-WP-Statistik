<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
[$energy, $cost, $totalHours] = $this->figures($yearTotal, (bool) $tariff);
$peak = 1;
foreach ($months as $values) {
    $peak = max($peak, $this->figures($values, false)[0] ?? 0);
}
?>
<div role="region" tabindex="0" aria-label="Verbrauch und Kosten">
    <table>
        <thead><tr><th>Monat</th><th>Verbrauch</th><th data-column="Strom (kWh)">Strom</th><th data-column="Kosten (€)">Kosten</th><th data-column="Erfasst (h)">Erfasst</th></tr></thead>
        <tbody>
            <?php foreach ($months as $month => $values) {
                [$amount, $price, $hours] = $this->figures($values, (bool) $tariff); ?>
                <tr><th scope="row"><?= static::MONTHS[$month - 1] ?></th>
                    <td data-skip-export><?php if ($amount !== null) { ?><progress aria-hidden="true" max="<?= $peak ?>" value="<?= $amount ?>"></progress><?php } ?></td>
                    <td><?= $this->metricText($amount, 'kWh') ?></td>
                    <td><?= $price === null ? '–' : $this->metricText($price, '€') ?></td>
                    <td><?= $this->metricText($hours, 'h') ?></td>
                </tr>
            <?php } ?>
        </tbody>
        <tfoot>
            <tr><th scope="row">Summe</th>
                <td data-skip-export></td>
                <td><?= $this->metricText($energy, 'kWh') ?></td>
                <td><?= $cost === null ? '–' : $this->metricText($cost, '€') ?></td>
                <td><?= $this->metricText($totalHours, 'h') ?></td>
            </tr>
        </tfoot>
    </table>
</div>
<p class="metric-note">Kosten ohne Grundpreis. Ein Strich steht für fehlende Messwerte oder Tarifzeiten.</p>
