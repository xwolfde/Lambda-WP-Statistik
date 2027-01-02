<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($status, $key, PlantStatus::TITLES[$key])) {
    exit;
}
$modules = $status['modules'][$key] ?? [];
?>
<section class="widget status-card" data-widget="<?= $key ?>" data-width="<?= $width ?>" aria-labelledby="title-<?= $key ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2 id="title-<?= $key ?>"><?= escapeAccount(PlantStatus::TITLES[$key]) ?></h2>
    <?php if (isset($status['time'])) { ?>
        <p class="status-time">Letzte Logmessung · <?= escapeAccount($profileTime->format($status['time'])) ?></p>
    <?php } ?>
    <?php if (!$modules) { ?>
        <p><?= escapeAccount($status['error'] ?? 'Keine Messwerte für diesen Anlagenteil im letzten Datensatz.') ?></p>
    <?php } ?>
    <?php foreach ($modules as $number => $rows) { ?>
        <?php if (count($modules) > 1 || $key === 'status_circuit') { ?>
            <h3><?= escapeAccount(PlantStatus::TITLES[$key]) ?> <?= (int) $number ?></h3>
        <?php } ?>
        <dl>
            <?php foreach ($rows as [$name, $kind, $reading]) { ?>
                <div>
                    <dt>
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                            <?php if ($kind === '°C') { ?>
                                <path d="M9 13V5a3 3 0 0 1 6 0v8a5 5 0 1 1-6 0ZM12 8v10"/>
                            <?php } elseif ($kind === 'kW') { ?>
                                <path d="M14 2 4 14h7l-1 8 10-13h-7Z"/>
                            <?php } else { ?>
                                <path d="M2 12Q12 -2 22 12Q12 26 2 12Z"/><circle cx="12" cy="12" r="3"/>
                            <?php } ?>
                        </svg>
                        <?= escapeAccount($name) ?>
                    </dt>
                    <dd><?= escapeAccount($reading ?? '–') ?></dd>
                </div>
            <?php } ?>
        </dl>
    <?php } ?>
</section>
