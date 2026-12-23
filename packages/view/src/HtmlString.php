<?php

declare(strict_types=1);

namespace Exora\View;

use Stringable;

class HtmlString implements Htmlable, Stringable
{
    public function __construct(protected string $html)
    {
    }

    public function toHtml(): string
    {
        return $this->html;
    }

    public function __toString(): string
    {
        return $this->html;
    }
}
