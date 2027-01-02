<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

abstract class Widget {
    private const TYPES = Widgets\Diagnostics::TYPES + [
        'alerts'=>Widgets\Alerts::class,
        'dailyHeating'=>Widgets\DailyHeating::class,
        'installation'=>Widgets\Installation::class,
        'ratioFrost'=>Widgets\Scop::class,
        'ratioMild'=>Widgets\Scop::class,
        'ratioWarm'=>Widgets\Scop::class,
        'ratioHeating'=>Widgets\Scop::class,
        'ratioWater'=>Widgets\Scop::class,
        'ratioTotal'=>Widgets\Scop::class,
        'totalPower'=>Widgets\StatTiles::class,
        'totalHeat'=>Widgets\StatTiles::class,
        'totalCost'=>Widgets\StatTiles::class,
        'meanOutdoor'=>Widgets\StatTiles::class,
        'runPerStart'=>Widgets\StatTiles::class,
        'heatingDaily'=>Widgets\StatTiles::class,
        'startsDaily'=>Widgets\StatTiles::class,
        'defrostCycles'=>Widgets\StatTiles::class,
        'operations'=>Widgets\Operations::class,
        'bufferPower'=>Widgets\BufferPower::class,
        'comparison'=>Widgets\Comparison::class,
        'monthly'=>Widgets\Monthly::class,
        'annual'=>Widgets\Annual::class,
        'uptime'=>Widgets\Uptime::class,
        'costModes'=>Widgets\CostModes::class,
        'costParts'=>Widgets\CostParts::class,
        'heatmap'=>Widgets\Heatmap::class,
        'powerModes'=>Widgets\PowerModes::class,
        'powerParts'=>Widgets\PowerParts::class,
        'outdoor'=>Widgets\Outdoor::class,
        'spread'=>Widgets\Spread::class,
        'load'=>Widgets\Load::class,
        'defrost'=>Widgets\Defrost::class,
        'buffer'=>Widgets\Buffer::class,
        'net'=>Widgets\Net::class,
        'ratio'=>Widgets\Ratio::class,
        'runtime'=>Widgets\Runtime::class,
        'coverage'=>Widgets\Coverage::class,
        'temperatures'=>Widgets\Temperatures::class,
        'intervals'=>Widgets\Intervals::class,
        'heating'=>Widgets\Heating::class,
        'water'=>Widgets\Water::class,
        'charge'=>Widgets\Charge::class,
        'status_ambient'=>Widgets\StatusAmbient::class,
        'status_heatpump'=>Widgets\StatusHeatpump::class,
        'status_circuit'=>Widgets\StatusCircuit::class,
        'status_boiler'=>Widgets\StatusBoiler::class,
        'status_buffer'=>Widgets\StatusBuffer::class,
        'status_emanager'=>Widgets\StatusEmanager::class,
    ];

    protected function data(array $context, array $window): array {
        return [];
    }

    /** Describe the normal rendering, independent of data availability. */
    public static function editorTitle(string $key): string {
        $class = self::TYPES[$key];
        $type = match ($class::TEMPLATE) {
            'metric' => 'Infocard',
            'stat-tiles' => 'Kennzahlkachel',
            'status' => 'Statuskarte',
            'scop' => 'Tacho',
            'installation' => 'Beschreibungsliste',
            'alerts' => 'Meldungsliste',
            'intervals', 'report' => 'Tabelle',
            'diagnostics' => 'Tabelle mit Balken',
            'temperatures' => 'Liniendiagramm und Tabelle',
            'daily-heating' => 'Balken- und Liniendiagramm mit Tabelle',
            'timeline' => 'Balkendiagramm und Tabelle',
            'energy-pie' => str_starts_with($key, 'cost') ? 'Kostenübersicht' : 'Kreisdiagramm',
            'heatmap' => 'Heatmap',
            'uptime' => 'Jahresleiste',
        };
        return DashboardViews::WIDGETS[$key] . ' (' . $type . ')';
    }

    public static function display(string $key, int $width, array $context): void {
        $class = self::TYPES[$key];
        (new $class())->render($key, $width, $context);
    }

    private function render(string $key, int $width, array $context): void {
        extract($context, EXTR_SKIP);
        $result = $widgetData[$key] ?? $overview;
        $metrics = $result['summary'] ?? ['boundary'=>true];
        $intervals = $result['intervals'] ?? [];
        $template = static::TEMPLATE;
        if (isset($result['problem']) && !in_array($template, ['status','uptime','report','installation'], true)) {
            $template = 'problem';
        }
        if ($template !== 'problem') {
            extract($this->data(['widgetKey'=>$key] + $context, $result), EXTR_SKIP);
        }
        require __DIR__ . '/../templates/widgets/' . $template . '.php';
    }

    protected function widgetTools(string $key, array $metrics): void {
        $title = DashboardViews::WIDGETS[$key];
        ?>
        <button hidden type="button" class="widget-info" aria-haspopup="dialog" aria-controls="info-<?= $key ?>"
                title="Informationen zu <?= escapeAccount($title) ?>" aria-label="Informationen zu <?= escapeAccount($title) ?>">
            <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                <circle cx="8" cy="8" r="6.5"/><line x1="8" y1="7" x2="8" y2="12"/><line x1="8" y1="4" x2="8" y2="5.5"/>
            </svg>
        </button>
        <?php require __DIR__ . '/../templates/widgets/info.php';
    }

    protected function metricText(int|float|null $value, string $unit = '', int $digits = 2): string {
        if ($value === null) {
            return 'Keine Daten';
        }
        $number = number_format($value, $digits, ',', '.');
        if ($unit === '%' && $value < 100 && round($value, $digits) === 100.0) {
            $number = '< 100';
        }
        return $number . ($unit === '' ? '' : ' ' . $unit);
    }
}
