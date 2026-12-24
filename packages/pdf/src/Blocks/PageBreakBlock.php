<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;

/**
 * @internal
 */
final class PageBreakBlock implements Block
{
    public function draw(Flow $flow): void
    {
        $flow->newPage();
    }
}
