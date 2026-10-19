<?php

namespace App\Support\Catalog\Images;

/** A catalog derivative ready to embed (bytes are released once the page is rendered). */
final readonly class PreparedImage
{
    public function __construct(
        public string $mime,
        public int $width,
        public int $height,
        public string $bytes,
        public bool $fromCache,
    ) {}

    public function dataUri(): string
    {
        return 'data:'.$this->mime.';base64,'.base64_encode($this->bytes);
    }
}
