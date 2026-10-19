<?php

namespace App\Support\Catalog;

use App\Support\Catalog\Images\SourceIdentity;

/**
 * Identity of one stored image (public disk) as captured for a catalog snapshot: the path plus
 * the file's size, modification time, ctime and inode from ONE stat() call (all null when the
 * file is missing). Never holds bytes.
 *
 * `ctime` / `inode` are null when the reference was built without them (older callers); then
 * only size and mtime are compared. `pathIsValid` is false when the stored path breaks
 * CatalogImagePath (never resolved on disk; readiness reports it as invalid_image_paths).
 *
 * Known limitation: an in-place overwrite that keeps the size within the same second keeps the
 * same identity (stat() has 1-second resolution and the inode is unchanged). The application
 * never overwrites stored images (random names, old files deleted after commit), so only
 * outside tampering can do this.
 */
final readonly class ImageRef
{
    public function __construct(
        public string $path,
        public bool $exists,
        public ?int $size,
        public ?int $lastModified,
        public ?int $ctime = null,
        public ?int $inode = null,
        public bool $pathIsValid = true,
    ) {}

    public static function of(string $path, SourceIdentity $identity): self
    {
        return new self($path, true, $identity->size, $identity->mtime, $identity->ctime, $identity->inode);
    }

    /** Whether a fresh identity is the one captured here (ctime / inode only when captured). */
    public function matches(SourceIdentity $identity): bool
    {
        return $this->exists
            && $identity->size === $this->size
            && $identity->mtime === $this->lastModified
            && ($this->ctime === null || $identity->ctime === $this->ctime)
            && ($this->inode === null || $identity->inode === $this->inode);
    }
}
