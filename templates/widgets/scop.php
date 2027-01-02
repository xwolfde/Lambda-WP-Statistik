<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($this)) {
    exit;
}
?>
<section class="widget key-cards" data-widget="<?= $key ?>" data-width="<?= $width ?>" aria-labelledby="title-<?= $key ?>">
    <?php $this->widgetTools($key, $metrics); ?>
    <h2 id="title-<?= $key ?>"><?= escapeAccount(DashboardViews::WIDGETS[$key]) ?></h2>
    <div class="gauge">
        <?php
        $divisions = $scopMax % 4 === 0 ? 4 : 5;
        $reading = $gauge['ratio'] === null ? '–' : $this->metricText($gauge['ratio']);
        ?>
        <div class="dial<?= $gauge['ratio'] === null || $gauge['ratio'] == 0 ? ' neutral' : '' ?>">
            <svg viewBox="0 0 330 173" aria-hidden="true">
                <defs>
                    <linearGradient id="scale-<?= $key ?>">
                        <stop class="low" offset="0%"/>
                        <stop class="fair" offset="18%"/>
                        <stop class="good" offset="50%"/>
                        <stop class="lime" offset="77%"/>
                        <stop class="high" offset="100%"/>
                    </linearGradient>
                    <linearGradient id="needle-<?= $key ?>" x1="0" y1="1" x2="0" y2="0">
                        <stop offset="0" stop-opacity="0"/>
                        <stop offset="40%"/>
                    </linearGradient>
                    <clipPath id="segments-<?= $key ?>">
                        <?php for ($segment = 0; $segment < 12; $segment++) { ?>
                            <path transform="rotate(<?= $segment * 15 ?> 165 150)"
                                  d="M43 149 Q41 149 41 147 A124 124 0 0 1 44.48 120.84 Q45 119 47 119.5 L62.5 123.6 Q64.5 124 64 126 A104 104 0 0 0 61 147 Q61 149 59 149Z"/>
                        <?php } ?>
                    </clipPath>
                </defs>
                <rect x="41" y="26" width="248" height="124" fill="url(#scale-<?= $key ?>)" clip-path="url(#segments-<?= $key ?>)"/>
                <?php for ($i = 0; $i <= $divisions; $i++) {
                    $angle = 180 * $i / $divisions;
                    $value = $scopMax * $i / $divisions;
                    $x = round(165 - 139 * cos(deg2rad($angle)), 2);
                    $y = round(150 - 139 * sin(deg2rad($angle)), 2);
                    ?>
                    <path class="tick" transform="rotate(<?= $angle ?> 165 150)" d="M67 150H75"/>
                    <text x="<?= $x ?>" y="<?= $y ?>"><?= str_replace('.', ',', (string) $value) ?></text>
                <?php } ?>
                <?php if ($gauge['angle'] !== null) { ?>
                    <path class="pointer" transform="rotate(<?= $gauge['angle'] ?> 165 150)"
                          fill="url(#needle-<?= $key ?>)" d="M161 92L165 23L169 92Z"/>
                <?php } ?>
            </svg>
            <strong class="gauge-number"><?= $reading ?></strong>
        </div>
        <small><?= $gauge['heat'] === null ? 'Keine gemeinsamen Messwerte' :
            $this->metricText($gauge['heat'], 'kWh Wärme', 1) . ' · ' . $this->metricText($gauge['power'], 'kWh Strom', 1) ?></small>
        <?php if ($gauge['power'] === 0 || $gauge['power'] === 0.0) { ?><small>Keine positive Stromsumme</small><?php } ?>
    </div>
    <small>Skala 0 bis <?= $scopMax ?><?= $key === 'ratioTotal' ? '' : ' · Geschätzte Zuordnung' ?></small>
</section>
