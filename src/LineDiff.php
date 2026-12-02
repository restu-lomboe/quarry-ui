<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry;

/**
 * Tiny line diff (LCS) for `quarry:diff`. Components are small, so O(n*m) is fine.
 * Lines starting with "-" come from $old, lines starting with "+" from $new.
 */
final class LineDiff
{
    public static function unified(string $old, string $new, int $context = 2): string
    {
        if ($old === $new) {
            return '';
        }

        $a = explode("\n", $old);
        $b = explode("\n", $new);
        $n = count($a);
        $m = count($b);

        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j]
                    ? $lcs[$i + 1][$j + 1] + 1
                    : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $ops = [];
        $i = $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $ops[] = [' ', $a[$i]];
                $i++;
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $ops[] = ['-', $a[$i++]];
            } else {
                $ops[] = ['+', $b[$j++]];
            }
        }
        while ($i < $n) {
            $ops[] = ['-', $a[$i++]];
        }
        while ($j < $m) {
            $ops[] = ['+', $b[$j++]];
        }

        $last = count($ops) - 1;
        $keep = array_fill(0, $last + 1, false);
        foreach ($ops as $k => [$sign]) {
            if ($sign === ' ') {
                continue;
            }
            for ($c = max(0, $k - $context); $c <= min($last, $k + $context); $c++) {
                $keep[$c] = true;
            }
        }

        $out = [];
        $skipped = false;
        foreach ($ops as $k => [$sign, $line]) {
            if (! $keep[$k]) {
                $skipped = true;

                continue;
            }
            if ($skipped && $out !== []) {
                $out[] = '@@';
            }
            $skipped = false;
            $out[] = $sign.$line;
        }

        return implode("\n", $out);
    }
}
