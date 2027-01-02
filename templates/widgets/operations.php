<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
?>
<p><?= $track['starts'] ?> belegte Starts · <?= $this->metricText($track['minutes'] / 60, 'h') ?> aktiv</p>
<?php if ($track['phases']) { ?>
    <details>
        <summary>Betriebsphasen · bis zu <?= static::LIMIT ?> letzte Abschnitte</summary>
        <p>Ein Stern kennzeichnet eine offene Grenze am Rand des Zeitraums oder an einer Datenlücke.</p>
        <div role="region" tabindex="0" aria-label="<?= escapeAccount($track['label']) ?>">
            <table data-unit="%">
                <thead><tr><th>Von</th><th>Bis</th><th>Minuten</th><th>Maximum</th></tr></thead>
                <tbody>
                    <?php foreach (array_reverse($track['phases']) as $phase) { ?>
                        <tr><th scope="row"><?= $profileTime->format($phase['from']) ?><?= $phase['known'] ? '' : ' *' ?></th>
                            <td><?= $profileTime->format($phase['until']) ?><?= $phase['closed'] ? '' : ' *' ?></td>
                            <td><?= ($phase['until'] - $phase['from']) / 60 ?></td>
                            <td><?= $this->metricText($phase['peak'], '%') ?></td></tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </details>
<?php } ?>
