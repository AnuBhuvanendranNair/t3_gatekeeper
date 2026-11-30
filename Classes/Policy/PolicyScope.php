<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Policy;

enum PolicyScope: string
{
    /** The policy page and all its descendants */
    case Tree = 'tree';
    /** The policy page only */
    case Page = 'page';
}
