<?php

declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

/**
 * Thrown when CSRF validation fails.
 */
final class CsrfException extends RuntimeException
{
}
