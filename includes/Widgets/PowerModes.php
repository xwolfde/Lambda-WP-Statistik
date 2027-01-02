<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class PowerModes extends EnergyChart {
    protected const INFO = 'Die gemeldete elektrische WP-Aufnahme wird je Minute genau einmal zugeordnet. Abtauen und Kühlen haben Vorrang. Beim Start und im Regelbetrieb zählt der aktive Warmwasser-Ladeausgang, sonst bei ausgeschalteter Warmwasserladung die Puffer- oder Heizkreispumpe. Gleichzeitig aktive Warmwasser- und Pufferladung sowie unklare Signale bleiben nicht zuordenbar. Das Diagramm zeigt, wann Strom verbraucht wurde, nicht die Zählerstände einzelner Geräte.';
}
