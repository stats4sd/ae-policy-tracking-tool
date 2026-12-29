<?php

namespace App\Imports\Build;

/** What rolling an import back did, and what it had to leave alone. */
final readonly class RollbackResult
{
    /**
     * @param  list<string>  $documentsKept  documents that someone has added their own extracts to
     * @param  list<string>  $actionsKept  priority actions that the import created and that are used since, or whose code is taken
     */
    public function __construct(
        public int $extractsDeleted,
        public int $documentsDeleted,
        public array $documentsKept,
        public int $actionsRestored,
        public int $actionsDeleted,
        public array $actionsKept,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
