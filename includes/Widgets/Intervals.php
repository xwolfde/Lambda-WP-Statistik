<?php

declare(strict_types=1);

namespace Xwolf\Lambda\Widgets;

use Xwolf\Lambda\Widget;

final class Intervals extends Widget {
    protected const INFO = 'Die Tabelle zeigt dieselben Zeitabschnitte wie die kleinen Verlaufsgrafiken. Fehlende Minuten werden nicht ergänzt. Die Arbeitszahl verwendet nur Zeiten mit gleichzeitig gültigen Wärme- und Stromwerten.';
    protected const TEMPLATE = 'intervals';
}
