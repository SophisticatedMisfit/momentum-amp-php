<?php

declare(strict_types=1);

namespace MomentumAmp\Exception;

/**
 * Network-level failure (DNS, timeout, connection reset...).
 */
class TransportException extends \RuntimeException implements MomentumAmpException
{
}
