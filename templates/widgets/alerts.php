<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
$labels = ['Kritisch','Warnung','Hinweis'];
?>
<section class="widget alert-list" data-widget="<?= $key ?>" data-width="<?= $width ?>" aria-labelledby="alerts-title">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2 id="alerts-title"><?= escapeAccount(DashboardViews::WIDGETS[$key]) ?></h2>
    <?php if (!empty($metrics['conflicts'])) { ?>
        <p><?= (int) $metrics['conflicts'] ?> Stunden mit Quellenkonflikten. Widersprüchliche Minuten wurden ausgeschlossen.</p>
    <?php } ?>
    <?php if (!$alerts) { ?>
        <p>Minutenarchiv nicht verfügbar.</p>
    <?php } elseif (!$alerts['usable']) { ?>
        <p>Keine auswertbaren Daten.</p>
    <?php } else { ?>
        <div class="alert-head">
            <small>Letzte Messung im Zeitraum · <?= $profileTime->format($alerts['last']) ?></small>
            <?php foreach ($alerts['counts'] as $level => $count) {
                if ($count) { ?>
                    <span class="severity-<?= $level ?>"><?php $this->icon($level); ?><?= $labels[$level] ?> · <?= $count ?></span>
                <?php }
            } ?>
        </div>
        <?php if (!$alerts['events']) { ?>
            <p>Keine Auffälligkeiten in den auswertbaren Messdaten.</p>
        <?php } else { ?>
            <?php if (array_sum($alerts['counts']) > count($alerts['events'])) { ?>
                <p>Die ersten <?= count($alerts['events']) ?> Einträge nach Schweregrad und Beginn werden angezeigt.</p>
            <?php } ?>
            <ol tabindex="0" aria-label="Auffälligkeiten nach Schweregrad und Beginn">
                <?php foreach (Widgets\Alerts::groups($alerts['events']) as $group) {
                    $level = $group['severity'];
                    $from = $profileTime->format($group['from']);
                    $until = $profileTime->format($group['until'] - 60);
                    $count = count($group['items']);
                    ?>
                    <li class="severity-<?= $level ?>">
                        <?php $this->icon($level); ?>
                        <div>
                            <small><?= $labels[$level] ?></small>
                            <strong><?= escapeAccount($group['title']) ?><?php if ($group['episodes'] > 1) { ?> · <?= $group['episodes'] ?> Vorgänge<?php } ?><?php if ($count > $group['episodes']) { ?> · <?= $count ?> Abschnitte<?php } ?></strong>
                            <span><?= $from ?><?= $group['until'] === $alerts['last'] + 60 ? ' bis zur letzten Messung' : ' bis ' . $until ?> · <?= $count > 1 ? 'insgesamt ' : '' ?><?= $group['seconds'] / 60 ?> min</span>
                            <details><summary>Details</summary>
                                <?php foreach ($group['items'] as $event) { ?>
                                    <p><?php if ($group['episodes'] > 1) { ?>Vorgang <?= $event['episode'] ?> · <?php } ?>
                                        <?= $profileTime->format($event['from']) ?> bis <?= $profileTime->format($event['until'] - 60) ?>
                                        · <?= ($event['until'] - $event['from']) / 60 ?> min · <?= escapeAccount($event['detail']) ?></p>
                                <?php } ?>
                            </details>
                        </div>
                    </li>
                <?php } ?>
            </ol>
        <?php }
        if ($alerts['missing']) { ?>
            <p>Nicht auswertbar · <?= escapeAccount(implode(', ', $alerts['missing'])) ?></p>
        <?php } ?>
    <?php } ?>
</section>
