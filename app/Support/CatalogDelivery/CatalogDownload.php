<?php

namespace App\Support\CatalogDelivery;

/**
 * Outcome of CatalogDeliveryService::download(): either an OPEN handle on the verified PDF (the
 * caller streams and closes it) or the public state to answer instead.
 */
final class CatalogDownload
{
    /** @param resource|null $handle */
    private function __construct(
        public readonly ?CatalogPublicState $state,
        private mixed $handle = null,
        public readonly int $bytes = 0,
        public readonly string $contentDisposition = '',
    ) {}

    /** @param resource $handle */
    public static function file(mixed $handle, int $bytes, string $contentDisposition): self
    {
        return new self(null, $handle, $bytes, $contentDisposition);
    }

    public static function instead(CatalogPublicState $state): self
    {
        return new self($state);
    }

    public function isFile(): bool
    {
        return $this->state === null;
    }

    /** Hands the open handle over to the caller (once). @return resource */
    public function takeHandle(): mixed
    {
        $handle = $this->handle;
        $this->handle = null;

        return $handle;
    }

    public function __destruct()
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }
}
