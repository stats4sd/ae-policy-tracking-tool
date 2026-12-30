<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Turns a PDF into the per-page markdown that the platform stores in `policy_document_pages.content`. One place, so
 * the extraction job and the import's anchoring benchmark read a document in exactly the same way.
 */
class PdfPageExtractor
{
    /**
     * Runs the Python script and returns its cleaned output (a line of JSON, possibly after warnings).
     *
     * @throws RuntimeException when the script fails
     */
    public static function run(string $filePath): string
    {
        // An absolute path and an argument array: no dependence on the working directory, and no shell,
        // so a file name cannot be interpreted as a command.
        $process = new Process([
            base_path('venv/bin/python3'),
            base_path('scripts/extract_with_pymupdf.py'),
            '--pages',
            $filePath,
        ], base_path());

        // Large or scanned documents can take a long time. The queue worker's own timeout applies.
        $process->setTimeout(null);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(
                'Page extraction exited with code '.$process->getExitCode().': '
                .mb_strimwidth(trim($process->getErrorOutput()), 0, 500, '...')
            );
        }

        return self::clean($process->getOutput());
    }

    /** Removes the picture placeholders and the text read from pictures, as the extraction job always has. */
    public static function clean(string $output): string
    {
        $output = preg_replace('/==> picture \[\d+ x \d+\] intentionally omitted <==/m', '', $output) ?? $output;

        return preg_replace('/----- Start of picture text -----.*?----- End of picture text -----/s', '', $output) ?? $output;
    }

    /**
     * The script prints its result as a single line of JSON. Libraries it uses can print warnings to the same
     * stream first (for example when Tesseract language data is missing), so look for the JSON line instead of
     * decoding the whole output.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public static function parsePages(string $output): ?array
    {
        // Split on plain line breaks only. `\R` also matches the byte 0x85, which can occur inside a
        // multi-byte UTF-8 character and would cut the JSON line in half.
        foreach (array_reverse(preg_split('/\r\n|\n|\r/', $output) ?: []) as $line) {
            $line = trim($line);

            if ($line === '' || $line[0] !== '[') {
                continue;
            }

            $pages = json_decode($line, true);

            if (is_array($pages)) {
                return $pages;
            }
        }

        return null;
    }
}
