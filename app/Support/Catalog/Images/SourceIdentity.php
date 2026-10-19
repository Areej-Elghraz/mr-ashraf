<?php

namespace App\Support\Catalog\Images;

/**
 * Fresh filesystem identity of a source image from ONE stat() call (the stat cache is cleared
 * first). `ctime` changes on any write or rename and cannot be set back by tools (Linux), and
 * `inode` changes when the file is replaced, so a same-path replacement is detected even when
 * size and mtime are preserved. Never reads file content.
 */
final readonly class SourceIdentity
{
    public function __construct(
        public int $size,
        public int $mtime,
        public int $ctime,
        public int $inode,
    ) {}

    public static function of(string $absolutePath): ?self
    {
        clearstatcache(true, $absolutePath);
        $stat = @stat($absolutePath);

        if ($stat === false || ! is_file($absolutePath)) {
            return null;
        }

        return new self((int) $stat['size'], (int) $stat['mtime'], (int) $stat['ctime'], (int) $stat['ino']);
    }

    public function equals(self $other): bool
    {
        return $this->size === $other->size && $this->mtime === $other->mtime
            && $this->ctime === $other->ctime && $this->inode === $other->inode;
    }

    public function fingerprint(): string
    {
        return "{$this->size}:{$this->mtime}:{$this->ctime}:{$this->inode}";
    }
}
