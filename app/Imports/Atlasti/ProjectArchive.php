<?php

namespace App\Imports\Atlasti;

use App\Imports\Exceptions\UnsupportedSourceException;
use ZipArchive;

/**
 * Safe, read-only access to the entries of an .atlasti project (a zip). The archive is never unpacked to disk.
 *
 * The whole file is rejected if any entry name is unsafe (path traversal, duplicates), if an entry is encrypted, or
 * if the sizes look like a zip bomb. Entries whose names are merely unexpected (for example `wordlists/…`) are
 * ignored and never read. Hex digits in `cnt_…` and `a_…` names are uppercase in real files; matching is case-insensitive.
 */
final class ProjectArchive
{
    public const PROJECT_ENTRY = 'project.aprx';

    public const DEFAULT_LIMITS = [
        'maxEntries' => 20000,
        'maxEntryBytes' => 1_073_741_824,   // 1 GiB uncompressed
        'maxProjectBytes' => 268_435_456,   // 256 MiB for project.aprx
        'maxTotalBytes' => 17_179_869_184,  // 16 GiB uncompressed in all
        'maxRatio' => 1000,                 // uncompressed / compressed, checked for entries over 1 MiB
    ];

    private const CNT = '/^cnt_[0-9A-F]{32}_\d+$/i';

    private const ATT = '/^a_[0-9A-F]{32}_\d+$/i';

    /** @var array<string, int> entry name => uncompressed size */
    private array $sizes = [];

    /** @var array<int, string> */
    private array $unexpected = [];

    private bool $closed = false;

    private function __construct(private ZipArchive $zip, private array $limits) {}

    /** @param  array<string, int>  $limits  overrides of DEFAULT_LIMITS (used by tests) */
    public static function open(string $path, array $limits = []): self
    {
        $limits += self::DEFAULT_LIMITS;
        if (! is_file($path) || ! is_readable($path)) {
            throw UnsupportedSourceException::notAProject('Atlas.ti', 'the file cannot be read.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw UnsupportedSourceException::notAProject('Atlas.ti', 'it is not a zip archive.');
        }

        $self = new self($zip, $limits);
        try {
            $self->index();
        } catch (\Throwable $e) {
            $self->close();
            throw $e;
        }

        if (! isset($self->sizes[self::PROJECT_ENTRY])) {
            $self->close();
            throw UnsupportedSourceException::notAProject('Atlas.ti', 'it has no '.self::PROJECT_ENTRY.'.');
        }

        return $self;
    }

    private function index(): void
    {
        $count = $this->zip->numFiles;
        if ($count > $this->limits['maxEntries']) {
            throw UnsupportedSourceException::damaged('Atlas.ti', "it has {$count} entries (limit {$this->limits['maxEntries']}).");
        }

        $total = 0;
        for ($i = 0; $i < $count; $i++) {
            $stat = $this->zip->statIndex($i);
            if ($stat === false) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "entry {$i} cannot be read.");
            }
            $name = $stat['name'];

            if (str_ends_with($name, '/') && $stat['size'] === 0) {
                $this->assertSafeName($name);

                continue; // directory entry
            }
            $this->assertSafeName($name);

            if (isset($this->sizes[$name])) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "the entry name \"{$name}\" appears twice.");
            }
            if (($stat['encryption_method'] ?? 0) !== 0) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "the entry \"{$name}\" is encrypted.");
            }

            $size = (int) $stat['size'];
            $limit = $name === self::PROJECT_ENTRY ? $this->limits['maxProjectBytes'] : $this->limits['maxEntryBytes'];
            if ($size > $limit) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "the entry \"{$name}\" is too large ({$size} bytes).");
            }
            $comp = (int) $stat['comp_size'];
            if ($size > 1_048_576 && $size / max($comp, 1) > $this->limits['maxRatio']) {
                throw UnsupportedSourceException::damaged('Atlas.ti', "the entry \"{$name}\" has an implausible compression ratio.");
            }
            $total += $size;
            if ($total > $this->limits['maxTotalBytes']) {
                throw UnsupportedSourceException::damaged('Atlas.ti', 'the archive is too large when unpacked.');
            }

            $this->sizes[$name] = $size;
            if (! $this->isExpected($name)) {
                $this->unexpected[] = $name;
            }
        }
    }

    private function assertSafeName(string $name): void
    {
        $bad = $name === ''
            || str_contains($name, "\0")
            || str_contains($name, '\\')
            || str_starts_with($name, '/')
            || preg_match('#(^|/)\.\.?(/|$)#', $name) === 1
            || preg_match('#^[A-Za-z]:#', $name) === 1
            || ! mb_check_encoding($name, 'UTF-8');

        if ($bad) {
            throw UnsupportedSourceException::damaged('Atlas.ti', 'it contains an unsafe entry name.');
        }
    }

    private function isExpected(string $name): bool
    {
        if ($name === self::PROJECT_ENTRY) {
            return true;
        }
        $parts = explode('/', $name);

        return count($parts) === 3
            && $parts[0] === 'contents'
            && preg_match(self::CNT, $parts[1]) === 1
            && ($parts[2] === 'content' || preg_match(self::ATT, $parts[2]) === 1);
    }

    public function has(string $name): bool
    {
        return isset($this->sizes[$name]);
    }

    public function size(string $name): int
    {
        return $this->sizes[$name] ?? throw UnsupportedSourceException::damaged('Atlas.ti', "the entry \"{$name}\" is missing.");
    }

    /** Entries that are not part of the expected layout. They are ignored and never read. @return array<int, string> */
    public function unexpectedEntries(): array
    {
        return $this->unexpected;
    }

    /**
     * Entry name for a file inside a `contents/<cnt>/` folder, or null. Both parts come from the project XML, so
     * they are checked against the expected patterns before they are used in a path.
     */
    public function locate(string $folder, string $file): ?string
    {
        if (preg_match(self::CNT, $folder) !== 1) {
            return null;
        }
        if ($file !== 'content' && preg_match(self::ATT, $file) !== 1) {
            return null;
        }
        $name = "contents/{$folder}/{$file}";

        return isset($this->sizes[$name]) ? $name : null;
    }

    /** Whole entry in memory. Use for project.aprx, PLUT and comment entries, not for PDFs. */
    public function read(string $name): string
    {
        $expected = $this->size($name);
        $bytes = $this->zip->getFromName($name);
        if ($bytes === false || strlen($bytes) !== $expected) {
            throw UnsupportedSourceException::damaged('Atlas.ti', "the entry \"{$name}\" cannot be read completely.");
        }

        return $bytes;
    }

    /** First bytes of an entry (to check a PDF signature) without reading all of it. */
    public function head(string $name, int $length): string
    {
        $this->size($name);
        $stream = $this->zip->getStream($name);
        if ($stream === false) {
            throw UnsupportedSourceException::damaged('Atlas.ti', "the entry \"{$name}\" cannot be opened.");
        }
        $bytes = (string) fread($stream, $length);
        fclose($stream);

        return $bytes;
    }

    /**
     * Readable stream of an entry. The caller closes it. The archive object must stay referenced while the stream is used.
     *
     * @return resource
     */
    public function stream(string $name)
    {
        $this->size($name);
        $stream = $this->zip->getStream($name);
        if ($stream === false) {
            throw UnsupportedSourceException::damaged('Atlas.ti', "the entry \"{$name}\" cannot be opened.");
        }

        return $stream;
    }

    public function close(): void
    {
        if (! $this->closed) {
            $this->closed = true;
            $this->zip->close();
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
