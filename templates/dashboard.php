<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

if (empty($dashboard)) {
    exit;
}
?>
<h1>Dashboard</h1>
<?php if ($overview) {
    require __DIR__ . '/widgets.php';
    return;
} ?>
<div class="widget-grid">
    <section class="widget" aria-labelledby="system-info">
        <h2 id="system-info">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="9"/>
                <path d="M12 11v6M12 7v2"/>
            </svg>
            Systeminformation
        </h2>
        <?php if ($guest) { ?>
            <p>Für die freigegebene Ansicht sind keine Daten verfügbar.</p>
        <?php } elseif ($hasData === false) { ?>
            <div class="empty-state">
                <svg aria-hidden="true" viewBox="0 0 32 32" fill="currentColor">
                    <path d="M4 27h24v2H4zM6 15h4v10H6zm8-11h4v21h-4zm8 6h4v15h-4z"/>
                </svg>
                <h3>Noch keine Wärmepumpendaten</h3>
                <p>Für die ersten Auswertungen müssen die Trendlogs deiner Wärmepumpe hochgeladen werden.</p>
                <details>
                    <summary>Welche Dateien brauche ich?</summary>
                    <p>Verwende die täglichen Logdateien aus dem Ordner <code>hds_trendlog</code> des Lambda-Exports, einzeln oder als ZIP.</p>
                </details>
                <a href="./?page=installations&amp;tab=imports">Zum Datenimport</a>
            </div>
        <?php } elseif ($hasData) { ?>
            <p>Wärmepumpendaten wurden importiert. Für die Auswertung fehlen aktuelle Stundenwerte. Ein erneuter <a href="./?page=installations&amp;tab=imports">Datenimport</a> berechnet sie.</p>
        <?php } else { ?>
            <p role="alert">Der Datenbestand konnte nicht abgerufen werden. <a href="./">Erneut versuchen</a></p>
        <?php } ?>
    </section>
</div>
