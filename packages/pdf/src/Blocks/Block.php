<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;

/**
 * A piece of a document. It draws at the flow's position, moves the position
 * down, and starts new pages when it needs them.
 *
 * @internal
 */
interface Block
{
    public function draw(Flow $flow): void;
}
