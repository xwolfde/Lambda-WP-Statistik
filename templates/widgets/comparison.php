<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
$periods = $this->periods($days);
$modes = $this->visibleModes($periods['Gesamt'][1]);
if (!$modes) {
    echo '<p>Keine auswertbaren Vergleichswerte.</p>';
    return;
}
?>
<div class="comparison-tools">
    <span>Stand <?= $periods['Letzter Messtag'][0] ?></span>
    <button type="button" data-export-report="<?= array_key_last($days) ?>" hidden
            aria-label="Betrieb im Zeitvergleich als CSV">CSV</button>
</div>
<div class="comparison-grid">
    <?php foreach ($modes as $mode => $label) { ?>
        <div role="region" tabindex="0" aria-label="<?= $label ?>">
            <table>
                <caption><?= $label ?></caption>
                <thead><tr><th>Messgröße</th>
                    <?php foreach ($periods as $period => [$caption]) { ?>
                        <th scope="col"><?= $period ?>
                            <?php if ($caption !== null) { ?><small>(<?= $caption ?>)</small><?php } ?>
                        </th>
                    <?php } ?>
                </tr></thead>
                <tbody>
                    <?php foreach ($this->cells([]) as $field => $unused) { ?>
                        <tr><th scope="row"><?= $field ?></th>
                            <?php foreach ($periods as [, $values]) {
                                $number = $this->cells($values[$mode] ?? [])[$field]; ?>
                                <td><?= $number === null ? '–' : $this->metricText($number, '', $field === 'Starts' ? 0 : 2) ?></td>
                            <?php } ?>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>
