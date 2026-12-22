<?php

declare(strict_types=1);

namespace Exora\Core\Container;

use Psr\Container\ContainerExceptionInterface;
use RuntimeException;

class BindingResolutionException extends RuntimeException implements ContainerExceptionInterface
{
}
