<?php

declare(strict_types=1);

namespace EugeneErg\DeepLIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * DeepL could not be reached or refused: a network error or an HTTP error status, its code the status
 * (456: the character quota of the plan is used up).
 */
final class TransportException extends RuntimeException implements DeepLExceptionInterface
{
}
