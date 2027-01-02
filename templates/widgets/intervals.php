<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($overview)) {
    exit;
}
?>
<section class="widget interval-table" data-widget="intervals" data-width="<?= $width ?>" aria-labelledby="interval-title">
<?php $this->widgetTools('intervals', $metrics); ?>
    <h2 id="interval-title"><?= escapeAccount(DashboardViews::WIDGETS['intervals']) ?></h2>
    <?php require __DIR__ . '/range.php'; ?>
    <p><?= escapeAccount($this->metricText($metrics['conflicts'], 'h', 0)) ?> mit Quellenkonflikten · <?= escapeAccount($this->metricText($metrics['unknown'], 'h', 0)) ?> mit unsicherem Ereignisbeginn</p>
    <div tabindex="0" role="region" aria-label="Zeitabschnitte">
        <table>
            <caption>Werte je Abschnitt bis zur nächsten Grenze, Endzeit ausgenommen</caption>
            <thead><tr><th scope="col">Beginn</th><th scope="col" data-unit="kWh">Nettowärme</th><th scope="col" data-unit="kWh">Strom</th><th scope="col">Arbeitszahl</th><th scope="col" data-unit="%">Gemeinsam erfasst</th><th scope="col" data-unit="h">Laufzeit</th><th scope="col">Starts</th><th scope="col" data-unit="%">Abdeckung</th></tr></thead>
            <tbody>
                <?php foreach ($intervals as $bin) { ?>
                    <tr><th scope="row"><?= escapeAccount($bin['from']) ?></th>
                        <?php foreach (['net'=>'kWh','power'=>'kWh','ratio'=>'','pairedCoverage'=>'%','runtime'=>'h','cycles'=>'','coverage'=>'%'] as $field => $suffix) { ?>
                            <td><?= escapeAccount($this->metricText($bin[$field], $suffix, $field === 'cycles' ? 0 : 2)) ?></td>
                        <?php } ?>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</section>
