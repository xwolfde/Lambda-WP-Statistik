<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($device, $name)) {
    exit;
}

if (!empty($token)) {
    $src = './?page=installations&amp;diagram=' . escapeAccount($token);
    ?>
    <div class="plant-diagram">
        <figure>
            <figcaption><strong>Schemabild der Anlage</strong> · <?= escapeAccount($name) ?></figcaption>
            <a href="<?= $src ?>"><img src="<?= $src ?>" alt="Eigenes Schemabild für <?= escapeAccount($name) ?> in Originalgröße öffnen"></a>
        </figure>
    </div>
    <?php
    return;
}

// Only explicit configuration establishes presence. Log labels are annotations.
$branches = [];
$unknown = [];
$absent = [];
$count = $device['circuit_count'] ?? '';
if ($count === '') {
    $unknown[] = 'Heizkreise';
} elseif ((int) $count === 0) {
    $absent[] = 'Heizkreise';
} else {
    $branches['heating'] = [(int) $count . ((int) $count === 1 ? ' Heizkreis' : ' Heizkreise'), $device['circuits'] ?? ''];
}
foreach (['buffer'=>['Pufferspeicher','buffers'], 'dhw'=>['Warmwasserspeicher','hot_water']] as $type => [$title, $field]) {
    $state = $device[$type . '_present'] ?? '';
    if ($state === 'yes') {
        $volume = $device[$type . '_litres'] ?? '';
        $branches[$type] = [$title . ($volume !== '' ? ' · ' . $volume . ' l' : ''), $device[$field] ?? ''];
    } elseif ($state === 'no') {
        $absent[] = $title;
    } else {
        $unknown[] = $title;
    }
}
?>
<div class="plant-diagram">
    <figure>
        <figcaption><strong>Schemabild der Anlage</strong><?= $name !== '' ? ' · ' . escapeAccount($name) : '' ?></figcaption>
        <div class="plant-node">
            <svg viewBox="0 0 48 48" aria-hidden="true">
                <rect x="3" y="7" width="42" height="32" rx="4"/>
                <path d="M9 39v3h6v-3m18 0v3h6v-3M35 14h5m-5 5h5m-5 5h5"/>
                <circle cx="19" cy="23" r="12"/>
                <circle cx="19" cy="23" r="2"/>
                <path d="M19 21q-6-9 2-7l-2 7m2 2q9-6 7 2l-7-2m-2 2q6 9-2 7l2-7m-2-2q-9 6-7-2l7 2"/>
            </svg>
            <div><strong>Wärmepumpe</strong><?= escapeAccount($device['label'] ?? '') ?>
                <?= ($device['model'] ?? '') !== '' ? (!empty($device['label']) ? ' · ' : '') . escapeAccount($device['model']) : '' ?>
            </div>
        </div>
        <?php if ($branches) { ?>
            <ul role="list">
                <?php foreach ($branches as $kind => [$heading, $note]) { ?>
                    <li>
                        <div class="plant-node">
                            <svg viewBox="0 0 48 48" aria-hidden="true">
                                <?php if ($kind === 'heating') { ?>
                                    <path d="M3 16h42M3 33h42M11 38v4m26-4v4"/>
                                    <?php for ($x = 6; $x <= 36; $x += 10) { ?>
                                        <rect x="<?= $x ?>" y="10" width="6" height="28" rx="3"/>
                                    <?php } ?>
                                <?php } else { ?>
                                    <rect x="11" y="4" width="26" height="39" rx="8"/>
                                    <path d="M5 14h6m-6 19h6m26-19h6m-6 19h6"/>
                                    <?php if ($kind === 'dhw') { ?>
                                        <path d="M24 13q-7 10-7 13a7 7 0 0 0 14 0q0-3-7-13Z"/>
                                    <?php } else { ?>
                                        <path d="M17 17h14m-14 7h14m-14 7h14"/>
                                    <?php } ?>
                                <?php } ?>
                            </svg>
                            <div><strong><?= escapeAccount($heading) ?></strong><?= escapeAccount($note) ?></div>
                        </div>
                    </li>
                <?php } ?>
            </ul>
        <?php } ?>
        <?php if ($unknown) { ?><p>Unbekannt · <?= implode(', ', $unknown) ?></p><?php } ?>
        <?php if ($absent) { ?><p>Nicht vorhanden · <?= implode(', ', $absent) ?></p><?php } ?>
        <?php if (($device['hydraulics'] ?? '') !== '') { ?>
            <p>Hydraulikschema laut Eingabe · <?= escapeAccount($device['hydraulics']) ?></p>
        <?php } ?>
        <small>Die Linien zeigen, welche Komponenten zur Anlage gehören. Die tatsächliche Rohrführung steht im Hydraulikplan des Fachbetriebs.</small>
    </figure>
</div>
