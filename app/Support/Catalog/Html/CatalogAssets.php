<?php

namespace App\Support\Catalog\Html;

use RuntimeException;

/**
 * The committed, approved design files used as-is (catalog-templates/ is the single source and
 * stays unchanged): catalog.css + print.css with the four font files inlined as data URIs (in
 * memory only), and the platform logo. fileList() is every file that affects the rendered output,
 * for the content fingerprint (S5).
 */
class CatalogAssets
{
    private ?string $css = null;

    private ?string $logo = null;

    private ?string $defaultSupplierCover = null;

    public const DEFAULT_SUPPLIER_COVER = 'assets/images/default-supplier-cover.webp';

    public function root(): string
    {
        return base_path('catalog-templates');
    }

    public function css(): string
    {
        if ($this->css !== null) {
            return $this->css;
        }

        $css = $this->read('css/catalog.css')."\n".$this->read('css/print.css');
        $css = preg_replace_callback("#url\\('\\.\\./assets/fonts/([A-Za-z0-9._-]+)'\\)#", function (array $m) {
            $mime = str_ends_with($m[1], '.woff2') ? 'font/woff2' : 'font/ttf';

            return "url('data:{$mime};base64,".base64_encode($this->read('assets/fonts/'.$m[1]))."')";
        }, $css, -1, $fonts);

        if ($fonts !== 4) {
            throw new RuntimeException("Expected 4 font references in catalog.css, found {$fonts}.");
        }

        return $this->css = $css;
    }

    public function logoDataUri(): string
    {
        return $this->logo ??= 'data:image/png;base64,'.base64_encode($this->read('assets/images/logo.png'));
    }

    /**
     * The approved default Supplier catalog cover (a Supplier without its own catalog_cover),
     * embedded unchanged: a WebP already at the A4 cover ratio. Required like the logo, so a
     * missing file fails closed (no content key, no PDF) instead of rendering without a cover.
     */
    public function defaultSupplierCoverDataUri(): string
    {
        return $this->defaultSupplierCover ??= 'data:image/webp;base64,'.base64_encode($this->read(self::DEFAULT_SUPPLIER_COVER));
    }

    /**
     * Absolute paths of the files the rendering cannot work without: both stylesheets, every font
     * catalog.css references, the platform logo, the default Supplier cover and every Blade view the builder renders. They
     * may be missing on disk — CatalogAssetFingerprint checks them and fails closed.
     *
     * @return list<string>
     */
    public function requiredFiles(): array
    {
        $css = (string) @file_get_contents($this->root().'/css/catalog.css');
        preg_match_all("#url\\('\\.\\./assets/fonts/([A-Za-z0-9._-]+)'\\)#", $css, $fonts);

        $views = array_map(fn (string $view) => resource_path('views/catalog/'.$view.'.blade.php'), [
            'partials/document-start', 'partials/header', 'partials/footer', 'partials/spec-icon',
            'pages/cover', 'pages/toc', 'pages/category_cover', 'pages/products', 'pages/featured', 'pages/closing',
        ]);

        return array_values(array_unique([
            $this->root().'/css/catalog.css',
            $this->root().'/css/print.css',
            ...array_map(fn (string $font) => $this->root().'/assets/fonts/'.$font, $fonts[1]),
            $this->root().'/assets/images/logo.png',
            $this->root().'/'.self::DEFAULT_SUPPLIER_COVER,
            ...$views,
        ]));
    }

    /**
     * Absolute paths of every file that changes the output (design, views, catalog code).
     *
     * @return list<string>
     */
    public function fileList(): array
    {
        $files = array_merge(
            glob($this->root().'/css/*.css') ?: [],
            glob($this->root().'/assets/fonts/*') ?: [],
            [$this->root().'/assets/images/logo.png', $this->root().'/'.self::DEFAULT_SUPPLIER_COVER],
            $this->recursive(resource_path('views/catalog')),
            $this->recursive(app_path('Support/Catalog')),
        );
        sort($files);

        return array_values(array_filter($files, 'is_file'));
    }

    private function read(string $relative): string
    {
        $contents = @file_get_contents($this->root().'/'.$relative);
        if ($contents === false) {
            throw new RuntimeException("Missing catalog design file: {$relative}");
        }

        return $contents;
    }

    /** @return list<string> */
    private function recursive(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = $file->getPathname();
        }

        return $files;
    }
}
