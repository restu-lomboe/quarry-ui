<?php

declare(strict_types=1);

namespace DeveloperAwam\Quarry\Tests;

use DeveloperAwam\Quarry\LineDiff;
use PHPUnit\Framework\TestCase;

final class LineDiffTest extends TestCase
{
    public function testIdenticalTextHasNoDiff(): void
    {
        $this->assertSame('', LineDiff::unified("a\nb", "a\nb"));
    }

    public function testChangedLineShowsRemovalThenAddition(): void
    {
        $diff = LineDiff::unified("one\ntwo\nthree", "one\nTWO\nthree");

        $this->assertSame(" one\n-two\n+TWO\n three", $diff);
    }

    public function testDistantChangesAreSeparatedByAGapMarker(): void
    {
        $old = implode("\n", range(1, 20));
        $new = str_replace(["\n2\n", "\n19\n"], ["\nX\n", "\nY\n"], $old);

        $diff = LineDiff::unified($old, $new, 1);

        $this->assertStringContainsString("-2\n+X", $diff);
        $this->assertStringContainsString("-19\n+Y", $diff);
        $this->assertStringContainsString('@@', $diff);
        $this->assertStringNotContainsString(' 10', $diff);
    }
}
