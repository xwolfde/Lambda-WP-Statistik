<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Messages must be safe to display without exposing connection details. */
final class DatabaseException extends \RuntimeException {
}
