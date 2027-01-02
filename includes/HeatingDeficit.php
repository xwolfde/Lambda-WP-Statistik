<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** One circuit, ordered UTC minutes. Only confirmed intervals contribute to the duration. */
final class HeatingDeficit {
    private ?int $last = null;
    private ?float $target = null;
    private ?array $segment = null;
    private array $parts = [];

    public function minute(int $time, string $mode, ?float $pump, ?float $target, ?float $actual, bool $ready): ?array {
        $valid = $pump === 1.0 && isset($target, $actual) && in_array($mode, ['heating','defrost'], true);
        $delta = $valid ? round($target - $actual, 6) : 0;
        $active = $valid && $ready && $delta >= 5;
        $broken = !$valid || ($ready && !$active) || $this->last !== $time - 60
            || ($this->target !== null && abs($target - $this->target) > 0.100001);
        $this->last = $time;
        $this->target = $target;
        if (!$active || $broken) {
            $this->closeSegment();
        }
        $completed = null;
        if ($broken || (!$this->segment && $this->parts && $time - $this->parts[array_key_last($this->parts)]['until'] > 1800)) {
            $completed = $this->finish();
        }
        if ($active) {
            $this->segment ??= ['from'=>$time,'peak'=>0,'streak'=>0,'longest'=>0];
            $row = &$this->segment;
            $row['until'] = $time + 60;
            $row['peak'] = max($row['peak'], $delta);
            $row['streak'] = $delta >= 7 ? $row['streak'] + 1 : 0;
            $row['longest'] = max($row['longest'], $row['streak']);
            $row['actual'] = $actual;
            $row['target'] = $target;
        }
        return $completed;
    }

    private function closeSegment(): void {
        if ($this->segment && $this->segment['until'] - $this->segment['from'] >= 3600) {
            $row = $this->segment;
            $row['detail'] = sprintf('Zuletzt %s °C statt %s °C. Größte Abweichung %s K. Längste Folge ab 7 K: %d min.',
                str_replace('.', ',', (string) $row['actual']), str_replace('.', ',', (string) $row['target']),
                str_replace('.', ',', (string) $row['peak']), $row['longest']);
            $this->parts[] = $row;
        }
        $this->segment = null;
    }

    public function finish(): ?array {
        $this->closeSegment();
        if (!$this->parts) {
            return null;
        }
        $items = $this->parts;
        $this->parts = [];
        $seconds = array_sum(array_column($items, 'until')) - array_sum(array_column($items, 'from'));
        $long = $seconds >= 7200;
        $strong = max(array_column($items, 'longest')) >= 60;
        $severity = $long || $strong ? 1 : 2;
        return compact('items','seconds','severity','long','strong') + ['from'=>$items[0]['from'],'until'=>$items[array_key_last($items)]['until']];
    }
}
