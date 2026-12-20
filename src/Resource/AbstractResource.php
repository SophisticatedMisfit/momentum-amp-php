<?php

declare(strict_types=1);

namespace MomentumAmp\Resource;

use MomentumAmp\Client;

/**
 * Base for the typed endpoint groups. Request/response bodies are plain PHP
 * arrays shaped exactly like the JSON in the Momentum AMP API reference.
 */
abstract class AbstractResource
{
    public function __construct(protected readonly Client $client)
    {
    }
}
