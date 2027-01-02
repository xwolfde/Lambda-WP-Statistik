<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class StatusCircuit extends Status {
    protected const INFO = 'Der Sollvorlauf ist die Zieltemperatur des Heizwassers. Die Mischerrichtung ist aus dem Code allein nicht sicher ableitbar.';
}
