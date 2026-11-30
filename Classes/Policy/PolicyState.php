<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Policy;

/**
 * Tri-state value of a single policy setting.
 */
enum PolicyState: string
{
    case Inherit = 'inherit';
    case Allow = 'allow';
    case Deny = 'deny';
}
