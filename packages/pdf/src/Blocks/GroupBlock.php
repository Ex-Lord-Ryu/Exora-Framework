<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Content;
use Exora\Pdf\Engine\Flow;

/**
 * @internal
 */
final class GroupBlock implements Block
{
    public function __construct(private readonly Content $content)
    {
    }

    public function draw(Flow $flow): void
    {
        $this->content->drawOn($flow);
    }
}
