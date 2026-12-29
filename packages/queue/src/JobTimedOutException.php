<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * A job ran past its timeout. An Error, so a job's own "catch (Exception)"
 * does not swallow it.
 */
class JobTimedOutException extends \Error
{
}
