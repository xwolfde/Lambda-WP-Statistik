<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
$title = DashboardViews::WIDGETS[$key];
$rows = $diagnostics[$key] ?? null;
?>
<section class="widget interval-table report" data-widget="<?= $key ?>" data-width="<?= $width ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2><?= escapeAccount($title) ?></h2>
    <?php require __DIR__ . '/range.php'; ?>
    <?php if (!$rows) { ?>
        <p><?= $rows === null ? 'Das Minutenarchiv ist nicht verfügbar.' : escapeAccount($diagnosticHints[$key]) ?></p>
    <?php } else {
        $peak = max(array_column($rows, 'count'));
        $total = array_sum(array_column($rows, 'count'));
        ?>
        <p><?= $this->metricText($total, static::COUNT, 0) ?> · Mittel <?= $this->metricText(array_sum(array_column($rows, 'sum')) / $total, static::UNIT) ?></p>
        <div role="region" tabindex="0" aria-label="<?= escapeAccount($title) ?>">
            <table>
                <caption>Häufigkeit und Werte in <?= static::UNIT ?></caption>
                <thead><tr><th scope="col"><?= static::GROUP ?></th><th scope="col"><?= static::COUNT ?></th>
                    <th scope="col" data-unit="<?= escapeAccount(static::UNIT) ?>">Mittel</th><th scope="col" data-unit="<?= escapeAccount(static::UNIT) ?>">Min.</th><th scope="col" data-unit="<?= escapeAccount(static::UNIT) ?>">Max.</th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $row) { ?>
                        <tr>
                            <th scope="row"><?= escapeAccount($row['label']) ?></th>
                            <td><?= $this->metricText($row['count'], '', 0) ?><br>
                                <progress aria-hidden="true" max="<?= $peak ?>" value="<?= $row['count'] ?>"></progress></td>
                            <td><?= $this->metricText($row['sum'] / $row['count']) ?></td>
                            <td><?= $this->metricText($row['min']) ?></td>
                            <td><?= $this->metricText($row['max']) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</section>
