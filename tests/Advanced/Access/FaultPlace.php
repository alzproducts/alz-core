<?php

declare(strict_types=1);

namespace Tests\Advanced\Access;

/**
 * The header field, claim or step that a fault changes.
 */
enum FaultPlace: string
{
    case Algorithm = 'alg';
    case KeyId = 'kid';
    case Expiry = 'exp';
    case Issuer = 'iss';
    case Audience = 'aud';
    case Signer = 'the signer';
    case Text = 'the signed text';
}
