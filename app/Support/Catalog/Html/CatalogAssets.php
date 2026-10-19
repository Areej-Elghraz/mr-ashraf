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
     * Absolute paths of every file that changes the output (design, views, catalog code).
     *
     * @return list<string>
     */
    public function fileList(): array
    {
        $files = array_merge(
            glob($this->root().'/css/*.css') ?: [],
            glob($this->root().'/assets/fonts/*') ?: [],
            [$this->root().'/assets/images/logo.png'],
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
