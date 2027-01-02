<?php

declare(strict_types=1);

namespace App\CatalogSync\Application\Exception;

/**
 * Story 33.35: an apworld past the size a PHP worker can hold. The source's doing, not ours: the admin reads the
 * message, and no error tracker needs to hear about it (story 33.35 review).
 */
final class ApworldTooLargeException extends \RuntimeException
{
}
