<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Console;

trait FormatsResults
{
    protected function statusLabel(string $status): string
    {
        return match ($status) {
            'created', 'updated', 'overwritten', 'added', 'up-to-date' => "<fg=green>{$status}</>",
            'exists', 'modified', 'missing', 'update-available' => "<fg=yellow>{$status}</>",
            default => $status,
        };
    }

    /** @param list<array{component: string, file: string, status: string}> $results */
    protected function printResults(array $results): void
    {
        $current = null;

        foreach ($results as $result) {
            if ($result['component'] !== $current) {
                $current = $result['component'];
                $this->line("  <options=bold>{$current}</>");
            }

            $this->components->twoColumnDetail($result['file'], $this->statusLabel($result['status']));
        }
    }
}
