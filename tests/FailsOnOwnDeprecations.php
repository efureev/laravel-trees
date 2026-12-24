<?php

declare(strict_types=1);

namespace Fureev\Trees\Tests;

use ErrorException;

/**
 * Laravel logs deprecations and carries on, so one raised by the package on a new PHP would pass
 * unseen. This turns them into exceptions: the ones from `src/` alone, since the lowest versions
 * of the dependencies have plenty of their own.
 *
 * `OWN_DEPRECATIONS=allow` lifts it, for running the tests against the sources of an older release:
 * a deprecation there would fail a test ahead of the defect it is about. See
 * docs/UseCaseMatrix.md.
 */
trait FailsOnOwnDeprecations
{
    private function failOnOwnDeprecations(): void
    {
        if (getenv('OWN_DEPRECATIONS') === 'allow') {
            return;
        }

        $source   = dirname(__DIR__) . '/src/';
        $previous = null;

        $previous = set_error_handler(
            static function (int $level, string $message, string $file, int $line) use ($source, &$previous) {
                $isDeprecation = in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true);

                if ($isDeprecation && str_starts_with($file, $source)) {
                    throw new ErrorException($message, 0, $level, $file, $line);
                }

                return $previous === null ? false : $previous($level, $message, $file, $line);
            }
        );
    }
}
