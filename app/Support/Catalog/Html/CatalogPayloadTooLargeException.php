<?php

namespace App\Support\Catalog\Html;

use RuntimeException;

/** The assembled HTML would exceed catalog.max_html_bytes. */
class CatalogPayloadTooLargeException extends RuntimeException {}
