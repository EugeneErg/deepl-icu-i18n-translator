<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * DeepL answered something this package does not understand.
 */
final class InvalidResponseException extends RuntimeException implements DeepLExceptionInterface
{
}
