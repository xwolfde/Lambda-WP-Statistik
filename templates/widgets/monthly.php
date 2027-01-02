<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
$modes = $this->visibleModes($yearTotal);
if (!$modes) {
    echo '<p>Keine auswertbaren Monatswerte.</p>';
    return;
}
?>
<div role="region" tabindex="0" aria-label="Monatswerte nach Betriebsart">
    <table>
        <thead>
            <tr><th rowspan="2" scope="col">Monat</th>
                <?php foreach ($modes as $label) { ?><th colspan="5" scope="colgroup"><?= $label ?></th><?php } ?>
            </tr>
            <tr><?php foreach ($modes as $label) {
                foreach ($this->cells([]) as $field => $unused) { ?>
                    <th scope="col" data-column="<?= $label . ' · ' . $field ?>"><?= $field ?></th>
                <?php }
            } ?></tr>
        </thead>
        <tbody>
            <?php foreach ($this->periods($months, $yearTotal) as $period => $values) { ?>
                <tr><th scope="row"><?= $period ?></th>
                <?php foreach ($modes as $mode => $label) {
                    foreach ($this->cells($values[$mode] ?? []) as $field => $number) { ?>
                        <td><?= $number === null ? '–' : $this->metricText($number, '', $field === 'Starts' ? 0 : 2) ?></td>
                    <?php }
                } ?></tr>
            <?php } ?>
        </tbody>
    </table>
</div>
