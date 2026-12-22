<?php
declare(strict_types=1);
namespace App\Services;

/** Public raster uploads kept outside the Git release. Inventory stays in media_files. */
final class ManagedMediaStore {
    private const KEY = '~^/assets/images/media/uploads/[0-9]{4}/(?:0[1-9]|1[0-2])/[a-z0-9-]+-[0-9a-f]{8}\.(png|webp|jpg|jpeg|gif)$~D';
    private const TYPES = ['png'=>IMAGETYPE_PNG, 'webp'=>IMAGETYPE_WEBP, 'jpg'=>IMAGETYPE_JPEG,
        'jpeg'=>IMAGETYPE_JPEG, 'gif'=>IMAGETYPE_GIF];
    private string $directory;

    public function __construct(string $appRoot) {
        $root = realpath($appRoot);
        if (!$root || !is_dir($root) || $root === dirname($root)) throw new \RuntimeException('Invalid media root.');
        $this->directory = dirname($root).'/.bapxcms-media-'.substr(hash('sha256', $root), 0, 24);
    }

    public static function accepts(string $url): bool {
        return preg_match(self::KEY, $url) === 1;
    }

    private function valid(string $path, string $url): bool {
        return @realpath($path) === $path && is_file($path) && is_readable($path)
            && (@getimagesize($path)[2] ?? null) === self::TYPES[pathinfo($url, PATHINFO_EXTENSION)];
    }

    public function resolve(string $url): ?string {
        if (!self::accepts($url)) return null;
        $path = $this->directory.'/'.hash('sha256', $url);
        return $this->valid($path, $url) ? $path : null;
    }

    public function save(string $url, string $source): void {
        if (!self::accepts($url) || !$this->valid($source, $url)) {
            throw new \InvalidArgumentException('Choose a valid raster image.');
        }
        $dir = $this->directory;
        if (!@is_dir($dir)) @mkdir($dir, 0700);
        if (@realpath($dir) !== $dir || !is_dir($dir) || (@fileperms($dir) & 0077) !== 0) {
            throw new \RuntimeException('Persistent media storage is unavailable.');
        }
        $destination = $dir.'/'.hash('sha256', $url);
        // Exclusive creation prevents clobbering another upload or following a symlink.
        $out = @fopen($destination, 'xb');
        if (!$out) throw new \RuntimeException('Cannot reserve media file.');
        $saved = false;
        try {
            $in = @fopen($source, 'rb');
            if (!$in) throw new \RuntimeException('Cannot read this image.');
            try {
                $written = stream_copy_to_stream($in, $out);
            } finally {
                fclose($in);
            }
            if (!@chmod($destination, 0600) || !$written || $written !== filesize($source) || !fflush($out)) {
                throw new \RuntimeException('Cannot preserve this image.');
            }
            $saved = true;
        } finally {
            fclose($out);
            if (!$saved) @unlink($destination);
        }
    }
}
