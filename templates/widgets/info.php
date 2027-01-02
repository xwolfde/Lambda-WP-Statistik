<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (!isset($key, $title, $metrics)) {
    exit;
}
$description = is_array(static::INFO) ? static::INFO[$key] : static::INFO;
?>
<dialog class="widget-dialog" id="info-<?= $key ?>" aria-labelledby="info-title-<?= $key ?>">
    <h3 id="info-title-<?= $key ?>"><?= escapeAccount($title) ?></h3>
    <p><?= escapeAccount($description) ?></p>
    <?php if (isset(PlantStatus::TITLES[$key])) { ?>
        <p>Die Statuskarte zeigt die letzte konfliktfreie Messminute im Import, unabhängig vom gewählten Zeitraum. Es gibt keine Live-Verbindung. Ein Strich kennzeichnet fehlende oder ungültige Werte.</p>
    <?php } ?>
    <?php if ($metrics['boundary'] && in_array($key, ['net','ratio','intervals','status_emanager','powerModes','costModes','annual','monthly','comparison'], true)) { ?>
        <h4>Welcher Strom wird mitgezählt?</h4>
        <p>Die elektrische Messgrenze beschreibt, welche Geräte der Stromwert umfasst. Je nach Anschluss können zum Beispiel der Heizstab oder externe Pumpen mitgezählt werden oder einen eigenen Zähler haben.</p>
        <p>Aus dem Trendlog allein geht das nicht hervor. Fehlt etwa der Strom des Heizstabs, obwohl seine Wärme mitgezählt wird, erscheint die Arbeitszahl zu hoch. Prüfe vor einem Vergleich im Stromlaufplan oder beim Fachbetrieb, welche Geräte erfasst sind.</p>
    <?php } ?>
    <form method="dialog"><button autofocus>Schließen</button></form>
</dialog>
