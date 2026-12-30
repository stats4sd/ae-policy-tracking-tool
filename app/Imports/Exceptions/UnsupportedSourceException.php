<?php

namespace App\Imports\Exceptions;

use RuntimeException;

/**
 * The file cannot be imported (wrong kind of file, unknown version, damaged). The message is written for a person
 * and may be shown on screen or printed by the artisan command.
 */
class UnsupportedSourceException extends RuntimeException
{
    /** Exception code for an unknown format version: callers that tolerate a damaged part must still stop on this one. */
    public const VERSION = 1;

    public static function unknownFormat(string $format, array $known): self
    {
        return new self(sprintf(
            'Unknown import format "%s". Available formats: %s.',
            $format,
            $known === [] ? 'none' : implode(', ', $known),
        ));
    }

    public static function notAProject(string $format, string $reason): self
    {
        return new self("This file is not a supported {$format} project: {$reason}");
    }

    /** @param  array<int, string>  $supported */
    public static function unsupportedVersion(string $format, string $version, array $supported): self
    {
        return new self(sprintf(
            'The %s file version "%s" is not supported. Supported: %s. Send the file to the development team so the version can be checked and added.',
            $format,
            $version,
            implode(', ', $supported),
        ), self::VERSION);
    }

    public static function nothingToImport(string $format, string $reason): self
    {
        return new self("There is nothing to import from this {$format} project: {$reason}");
    }

    public static function damaged(string $format, string $reason): self
    {
        return new self("The {$format} file is damaged or has an unexpected structure: {$reason}");
    }
}
