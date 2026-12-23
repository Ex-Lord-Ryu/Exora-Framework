<?php

declare(strict_types=1);

namespace Exora\Ai;

class AiException extends \RuntimeException
{
}

class ProviderException extends AiException
{
}

class ToolExecutionException extends AiException
{
}
