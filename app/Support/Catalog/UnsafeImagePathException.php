<?php

namespace App\Support\Catalog;

use InvalidArgumentException;

/** A stored image path that breaks CatalogImagePath (the message never contains file content). */
class UnsafeImagePathException extends InvalidArgumentException
{
    public function __construct(public readonly string $path)
    {
        parent::__construct('Unsafe catalog image path.');
    }
}
