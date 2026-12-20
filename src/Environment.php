<?php

declare(strict_types=1);

namespace MomentumAmp;

/**
 * Known Momentum AMP API base URLs.
 */
final class Environment
{
    public const PRODUCTION = 'https://api.momentumamp.com/';
    public const STAGING = 'https://staging-api.momentumamp.com/';

    private function __construct()
    {
    }
}
