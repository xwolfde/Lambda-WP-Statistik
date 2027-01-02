<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($key, $ranges, $query, $viewKey)) {
    exit;
}
if (!DashboardViews::hasRange($key)) {
    return;
}
[$choice, $picked] = array_pad(explode(':', $ranges[$key] ?? 'inherit', 2), 2, null);
$rangeTitle = $choice === 'inherit' ? 'Dashboard · ' . Dashboard::PERIODS[$overview['period']] : Dashboard::RANGES[$choice];
$choices = [];
$kind = $choice === 'year' ? 'year' : 'season';
if ($choice === 'year') {
    foreach ($overview['years'] as $calendarYear) {
        $choices[$calendarYear] = (string) $calendarYear;
    }
    $picked ??= (string) $overview['years'][0];
} elseif (in_array($choice, ['season','currentSeason','lastSeason'], true)) {
    foreach ($overview['seasons'] as $begin => $periodInfo) {
        $choices[$begin] = implode('.', array_reverse(explode('-', $begin))) . ' – '
            . ($periodInfo['open'] ? 'offen' : implode('.', array_reverse(explode('-', $periodInfo['end']))));
        if ($picked === null && ($choice === 'season' || $periodInfo['open'] === ($choice === 'currentSeason'))) {
            $picked = $begin;
        }
    }
}
if (count($choices) === 1 && isset($choices[$picked])) {
    $rangeTitle .= ' · ' . $choices[$picked];
}
?>
<details class="widget-range" id="range-<?= $key ?>" name="widget-periods">
    <summary aria-haspopup="menu" aria-label="<?= escapeAccount(DashboardViews::WIDGETS[$key] . ' – Zeitraum ' . $rangeTitle) ?>">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 2v6m10-6v6M3 11h18"/>
        </svg>
        <?= escapeAccount($rangeTitle) ?>
        <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3,6 8,11 13,6"/></svg>
    </summary>
    <div role="menu" aria-label="Zeitraum für <?= escapeAccount(DashboardViews::WIDGETS[$key]) ?>">
        <?php foreach (Dashboard::RANGES as $preset => $name) {
            $params = ['view'=>$viewKey] + $query;
            if ($preset === 'inherit') {
                unset($params['range'][$key]);
            } else {
                $params['range'][$key] = $preset;
            }
            ?>
            <a role="menuitemradio" aria-checked="<?= $choice === $preset ? 'true' : 'false' ?>"
               href="./?<?= escapeAccount(http_build_query($params)) ?>#range-<?= $key ?>">
                <span aria-hidden="true"><?= $choice === $preset ? '✓' : '' ?></span>
                <?= escapeAccount($preset === 'inherit' ? 'Wie Dashboard' : $name) ?>
            </a>
        <?php } ?>
    </div>
</details>
<?php if (count($choices) > 1 || ($choices && !isset($choices[$picked]))) { ?>
    <form class="widget-period-choice" method="get" action="./#range-<?= $key ?>">
        <input type="hidden" name="view" value="<?= escapeAccount($viewKey) ?>">
        <?php foreach ($query as $field => $value) {
            if (is_string($value)) { ?>
                <input type="hidden" name="<?= escapeAccount($field) ?>" value="<?= escapeAccount($value) ?>">
            <?php }
        }
        foreach ($query['curves'] ?? [] as $curve) { ?>
            <input type="hidden" name="curves[]" value="<?= escapeAccount($curve) ?>">
        <?php }
        foreach ($ranges as $type => $presetValue) {
            if ($type !== $key) { ?>
                <input type="hidden" name="range[<?= escapeAccount($type) ?>]" value="<?= escapeAccount($presetValue) ?>">
            <?php }
        } ?>
        <select name="range[<?= escapeAccount($key) ?>]" required aria-label="<?= escapeAccount(DashboardViews::WIDGETS[$key] . ' – ' . Dashboard::RANGES[$kind]) ?>">
            <?php if (!isset($choices[$picked])) { ?>
                <option value="" selected disabled>Bitte wählen</option>
            <?php } ?>
            <?php foreach ($choices as $identifier => $caption) { ?>
                <option value="<?= $kind . ':' . $identifier ?>"<?= (string) $identifier === $picked ? ' selected' : '' ?>><?= escapeAccount($caption) ?></option>
            <?php } ?>
        </select>
        <button type="submit">Anzeigen</button>
    </form>
<?php } ?>
<?php if ($choice !== 'inherit' && $intervals && $key !== 'temperatures') { ?>
    <small class="range-bounds"><?= escapeAccount($intervals[0]['from']) ?> bis <?= escapeAccount(end($intervals)['until']) ?></small>
<?php } ?>
