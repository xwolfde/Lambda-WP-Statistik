<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
?>
<details>
    <summary>Messwerte als Tabelle</summary>
    <div role="region" tabindex="0" aria-label="<?= escapeAccount($track['label']) ?>">
        <table data-unit="<?= escapeAccount($track['unit']) ?>">
            <thead><tr><th>Beginn</th><th>Mittel</th><th>Erfasste Minuten</th></tr></thead>
            <tbody>
                <?php foreach ($points as $i => $value) { ?>
                    <tr><th scope="row"><?= $profileTime->format($start + $step * $i) ?></th>
                        <td><?= $this->metricText($value, $track['unit']) ?></td>
                        <td><?= $track['bins'][$i]['count'] ?></td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</details>
