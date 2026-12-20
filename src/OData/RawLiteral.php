<?php

declare(strict_types=1);

namespace MomentumAmp\OData;

/**
 * A value inserted into an OData filter as-is, without quoting.
 */
final class RawLiteral
{
    public function __construct(public readonly string $value)
    {
    }
}
