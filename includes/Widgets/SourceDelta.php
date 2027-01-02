<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

final class SourceDelta extends LoadBands {
    protected const INFO = 'Eintritt minus Austritt der Energiequelle. Negative Werte können etwa beim Abtauen auftreten. Es zählen gültige Minuten mit laufendem Verdichter, einschließlich Abtauen und Kühlen. Die obere Grenze jeder Lastklasse ist eingeschlossen.';

    private bool $hasInlet = false;
    private bool $hasOutlet = false;

    public function emptyHint(): string {
        if ($this->hasInlet && !$this->hasOutlet) {
            return 'Bei laufendem Verdichter fehlt eine gültige Austrittstemperatur der Energiequelle (heatpump.3). Für die Spreizung werden Eintritt und Austritt gleichzeitig benötigt.';
        }
        return 'Keine gültigen Temperaturpaare bei laufendem Verdichter im Zeitraum.';
    }

    protected function measure(array $values): ?float {
        $this->hasInlet = $this->hasInlet || isset($values['heatpump.2']);
        $this->hasOutlet = $this->hasOutlet || isset($values['heatpump.3']);
        return isset($values['heatpump.2'], $values['heatpump.3'])
            ? $values['heatpump.2'] - $values['heatpump.3'] : null;
    }
}
