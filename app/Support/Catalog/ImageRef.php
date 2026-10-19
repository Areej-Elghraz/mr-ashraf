<?php

namespace App\Support\Catalog;

/**
 * Identity of one stored image (public disk) as captured for a catalog snapshot: the path plus
 * the file's size and modification time (null when the file is missing). Never holds bytes.
 */
final readonly class ImageRef
{
    public function __construct(
        public string $path,
        public bool $exists,
        public ?int $size,
        public ?int $lastModified,
    ) {}
}
