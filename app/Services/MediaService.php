<?php
namespace App\Services;

final class MediaService {
    private array $allowed = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'];
    private string $storageDir;

    public function __construct(
        private ImageOptimizerService $optimizer = new ImageOptimizerService(),
        private DatabaseService $store = new DatabaseService()
    ) {
        $this->storageDir = storage_path('media');
    }

    /** Contexts the library knows about. 'blog' was missing, so blog uploads vanished. */
    private const CONTEXTS = ['shared', 'products', 'campaigns', 'consultants', 'blog'];

    /** A private inventory preference, never an upload or an instruction to unlink a file. */
    private const VISIBILITY = 'library-visibility';

    private static function visibilityId(string $url): string {
        return 'lib-' . substr(hash('sha256', $url), 0, 32);
    }

    public function all(?string $context = null, bool $includeArchived = false): array {
        $byPath = [];
        foreach ($context ? [$context] : self::CONTEXTS as $ctx) {
            foreach ($this->readWithAliases($ctx) as $item) {
                $url = $item['url'] ?? $item['path'] ?? '';
                if ($url !== '') $byPath[$url] = $item;
            }
        }
        $visibility = [];
        foreach ($this->store->read('media_files') as $record) {
            $url = $record['url'] ?? '';
            if (!is_string($url) || $url === '') continue;
            if (($record['source'] ?? '') === self::VISIBILITY) {
                if (($record['id'] ?? '') === self::visibilityId($url)) $visibility[$url] = $record;
                continue;
            }
            if ($context !== null && ($record['context'] ?? '') !== $context) continue;
            unset($record['bundled']);
            $record['path'] = $url;
            $byPath[$url] = $record;
        }
        foreach ($this->scanAssetFiles() as $url => $file) {
            if ($context !== null && !isset($byPath[$url]) && $file['context'] !== $context) continue;
            // Keep descriptions and original names from existing inventory, including legacy YAML.
            $item = ($byPath[$url] ?? []) + $file;
            if (!empty($item['archived_at'])) continue;
            $item['id'] = $file['id'];
            $item['bundled'] = true;
            $item['archived_at'] = $visibility[$url]['archived_at'] ?? null;
            $byPath[$url] = $item;
        }
        $merged = array_values($includeArchived ? $byPath : array_filter($byPath, static fn(array $record) => empty($record['archived_at'])));
        usort($merged, static fn($a,$b) => strcmp((string)($b['created_at']??''),(string)($a['created_at']??'')) ?: strcmp($a['url']??'', $b['url']??''));
        return $merged;
    }

    /** All authoring screens share one inventory. Only offer supported local image formats. */
    public function pickerFiles(): array {
        $uploads = new ManagedMediaStore(app_path());
        return array_values(array_filter($this->all(), static function(array $item) use ($uploads): bool {
            $url = $item['url'] ?? '';
            if (!is_string($url) || !CmsSectionRegistry::imagePath($url)) return false;
            $path = app_path($url);
            return (realpath($path) === $path && is_file($path) && is_readable($path))
                || $uploads->resolve($url) !== null;
        }));
    }

    /** Files the page renderer can display. Never expose upload metadata to the editor. */
    public function pageImages(): array {
        $images = [];
        foreach ($this->pickerFiles() as $item) {
            $url = $item['url'] ?? $item['path'] ?? '';
            if (strlen($url) > CmsSectionRegistry::LIMITS['image_url']) continue;
            $name = $item['original_name'] ?? '';
            $images[$url] = is_string($name) && trim($name) !== '' ? mb_substr(trim($name), 0, 160) : basename($url);
        }
        return $images;
    }

    /** Scan the public artwork tree, excluding private, linked and inventory-owned paths. */
    private function scanAssetFiles(): array {
        $root = app_path('assets/images');
        if (!is_dir($root) || realpath($root) !== $root) return [];
        $files = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static function(\SplFileInfo $file) use ($root): bool {
                if ($file->isLink() || str_starts_with($file->getFilename(), '.') || !$file->isReadable()) return false;
                return !in_array($file->getPathname(), [$root.'/media/uploads', $root.'/brand'], true);
            }
        );
        $reference = SiteProfileService::referenceEnabled();
        $out = [];
        foreach (new \RecursiveIteratorIterator($files) as $file) {
            if (!$file->isFile()) continue;
            $relative = substr($file->getPathname(), strlen($root)+1);
            if (!preg_match('~^(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.(?:jpe?g|png|gif|webp|svg|ico|avif)$~iD', $relative)) continue;
            // A fresh installation must not offer clinic artwork in @mentions or pickers.
            if (!$reference && preg_match('~^(?:editorial/)?nebo-~i',$relative)) continue;
            $url = '/assets/images/'.$relative;
            $folder = str_contains($relative,'/') ? explode('/', $relative, 2)[0] : 'site';
            $out[$url] = [
                'id'=>self::visibilityId($url), 'url'=>$url, 'path'=>$url,
                'filename'=>$file->getFilename(), 'context'=>$folder==='media' ? 'shared' : $folder,
                'description'=>'', 'size'=>$file->getSize(), 'created_at'=>date('c',$file->getMTime()),
                'source'=>'file', 'bundled'=>true,
            ];
        }
        return $out;
    }

    public function upload(array $files, string $context = 'shared', ?string $description = null, array $usedIn = []): array {
        if (empty($files['name']) || !is_array($files['name'])) return [];
        if (!in_array($context, self::CONTEXTS, true)) throw new \InvalidArgumentException('Unknown media context.');
        $folder = 'assets/images/media/uploads/' . date('Y/m');
        $dir = app_path($folder);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $uploaded = [];
        foreach ($files['name'] as $i => $original) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
            $ext = strtolower(pathinfo((string)$original, PATHINFO_EXTENSION));
            if (!isset($this->allowed[$ext])) continue;
            $tmp = (string)($files['tmp_name'][$i] ?? '');
            $mime = is_file($tmp) ? (mime_content_type($tmp) ?: '') : '';
            if ($mime !== '' && $mime !== $this->allowed[$ext]) continue;
            $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', pathinfo((string)$original, PATHINFO_FILENAME)), '-')) ?: 'media';
            $filename = $base . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
            $destPath = $dir . '/' . $filename;
            if (!move_uploaded_file($tmp, $destPath)) continue;
            $webpPath = $this->optimizer->optimize($destPath, $dir, ['max_width' => 1920, 'max_height' => 1920, 'quality' => 80]);
            $url = '/' . $folder . '/';
            if ($webpPath && is_file($webpPath)) {
                if ($webpPath !== $destPath) unlink($destPath);
                $webpFilename = basename($webpPath);
                $url .= $webpFilename;
                $record = [
                    'id' => bin2hex(random_bytes(8)),
                    'filename' => $webpFilename,
                    'original_name' => (string)$original,
                    'url' => $url,
                    'description' => $description ?? '',
                    'context' => $context,
                    'mime' => 'image/webp',
                    'used_in' => $usedIn,
                    'created_at' => date('c'),
                ];
            } else {
                $url .= $filename;
                $record = [
                    'id' => bin2hex(random_bytes(8)),
                    'filename' => $filename,
                    'original_name' => (string)$original,
                    'url' => $url,
                    'description' => $description ?? '',
                    'context' => $context,
                    'mime' => $this->allowed[$ext],
                    'used_in' => $usedIn,
                    'created_at' => date('c'),
                ];
            }
            $path = app_path($url);
            try {
                (new ManagedMediaStore(app_path()))->save($url, $path);
            } catch (\RuntimeException $failure) {
                @unlink($path);
                throw new \InvalidArgumentException('Cannot save this image across releases. Check media storage permissions.', 0, $failure);
            } catch (\InvalidArgumentException $failure) {
                @unlink($path);
                throw $failure;
            }
            $record['source'] = 'upload';
            $this->store->upsert('media_files', $record);
            $uploaded[] = $record;
        }
        return $uploaded;
    }

    /** Only uploads created by this service may be archived. Legacy catalogues can include bundled files. */
    public static function isManagedUpload(array $record): bool {
        return ($record['source'] ?? '') === 'upload' && is_string($record['url'] ?? null)
            && (BrandAssetService::isManagedUrl($record['url']) || ManagedMediaStore::accepts($record['url'] ?? ''));
    }

    public function library(bool $archived): array {
        $items = array_values(array_filter($this->all(includeArchived: true), static fn(array $item): bool =>
            $archived === !empty($item['archived_at'])));
        $references = [];
        if (array_filter($items, self::isManagedUpload(...))) $references = $this->references();
        foreach ($items as &$item) {
            $managed = self::isManagedUpload($item);
            $current = $references[$item['url'] ?? ''] ?? [];
            if ($managed) {
                // Upload-time labels are historical. Show them only while the same entity still uses the URL.
                $item['used_in'] = array_values(array_filter($item['used_in'] ?? [], static fn(array $usage): bool =>
                    isset($current[$usage['type'] ?? ''][$usage['id'] ?? ''])));
            }
            $item['managed'] = $managed;
            $item['in_use'] = $managed ? $current !== [] : !empty($item['used_in']);
            $item['selectable'] = !empty($item['bundled']) || ($managed && ($archived || !$item['in_use']));
        }
        return $items;
    }

    private function references(): array {
        $references = [];
        $schema = require app_path('storage/schema/collections.php');
        foreach ($schema['collections'] as $collection => $definition) {
            if (empty($definition['media_fields']) && !in_array($collection, ['settings', 'orders'], true)) continue;
            // An uninstalled page collection has no media references. Read failures still block archiving.
            if ($collection==='cms_pages' && !$this->store->collectionExists($collection)) continue;
            foreach ($this->store->read($collection) as $record) {
                self::collectReferences($references, $record, $collection, (string)($record['id'] ?? ''));
            }
        }
        foreach (new \DirectoryIterator(SiteProfileService::contentPath('blog/posts')) as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'md') continue;
            $text = file_get_contents($file->getPathname());
            if ($text === false) throw new \RuntimeException('Unable to check blog image usage.');
            self::collectReferences($references, $text, 'blog', $file->getBasename('.md'));
        }

        return $references;
    }

    public static function archiveIds(array $ids): array {
        $ids=array_values(array_unique(array_filter($ids,'is_string')));
        if (!$ids||count($ids)>50) throw new \InvalidArgumentException('Select between one and 50 images.');
        return $ids;
    }

    public function setArchived(array $ids,bool $archive): array {
        return $this->store->archiveMedia($ids,$archive);
    }

    /** Internal serving-database operation; DatabaseService holds the CMS/media lock. */
    public function archiveWhileLocked(array $ids, bool $archive): array {
        $ids=self::archiveIds($ids);
        $siteIds = array_filter($ids, static fn($id) => str_starts_with($id, 'lib-'));
        $artwork = $siteIds ? array_column($this->scanAssetFiles(), null, 'id') : [];
        $references = $archive && count($ids) > count($siteIds) ? $this->references() : [];
        $changed = [];
        $blocked = 0;
        $failed = 0;
        foreach ($ids as $id) {
            try {
                $record = $this->store->find('media_files', $id);
                if (isset($artwork[$id])) {
                    // Resolve the ID from the current server inventory, never from a submitted path.
                    $url = $artwork[$id]['url'];
                    if (($record && (($record['source']??'') !== self::VISIBILITY || ($record['url']??'') !== $url))
                        || $archive === !empty($record['archived_at'])) {
                        ++$blocked;
                        continue;
                    }
                    $change = ['id'=>$id,'source'=>self::VISIBILITY,'url'=>$url,'archived_at'=>$archive ? date('c') : null];
                    if ($record) $this->store->upsertIfRevision('media_files',$change,ResourceService::revision($record));
                    else $this->store->upsert('media_files',$change);
                    $changed[] = $id;
                    continue;
                }
                if (str_starts_with($id,'lib-')) { ++$blocked; continue; }
                if (!$record || !self::isManagedUpload($record) || $archive === !empty($record['archived_at'])
                    || ($archive && isset($references[$record['url']]))) {
                    ++$blocked;
                    continue;
                }
                // Keep the bytes at their original URL. Legacy non-CMS editors and
                // external pages are outside the native CMS/media lock.
                $this->store->upsertIfRevision('media_files', ['id'=>$id, 'archived_at'=>$archive ? date('c') : null], ResourceService::revision($record));
                $changed[] = $id;
            } catch (\Throwable) {
                ++$failed;
            }
        }
        return ['changed'=>$changed, 'blocked'=>$blocked, 'failed'=>$failed];
    }

    private static function referencePaths(mixed $value): array {
        $references=[];
        self::collectReferences($references,$value,'cms_pages','candidate');
        return array_keys($references);
    }

    /** Do not add a new managed reference or promote an archived draft image. */
    public function assertCmsReferences(array $before,array $after): void {
        $added=array_diff(self::referencePaths($after),self::referencePaths($before));
        $published=array_diff(self::referencePaths($after['published']??null),self::referencePaths($before['published']??null));
        $needed=array_unique(array_merge($added,$published));
        if ($needed===[]) return;
        $byUrl=[];
        foreach ($this->store->read('media_files') as $row) {
            if (self::isManagedUpload($row)) $byUrl[$row['url']][]=$row;
        }
        foreach ($needed as $url) {
            $matches=$byUrl[$url]??[];
            if (count($matches)!==1||!empty($matches[0]['archived_at'])) {
                throw new \DomainException('A selected managed image is archived or missing from the media library. Restore or replace it before saving.');
            }
        }
    }

    private static function collectReferences(array &$references, mixed $value, string $collection, string $id): void {
        if (is_array($value)) {
            foreach ($value as $child) self::collectReferences($references, $child, $collection, $id);
        } elseif (is_string($value)) {
            preg_match_all('~(?:^|/|\b)(assets/images/media/uploads/[0-9]{4}/[0-9]{2}/[a-z0-9-]+\.(?:png|webp|jpe?g|gif))~i', rawurldecode($value), $matches);
            foreach ($matches[1] as $path) $references['/' . $path][$collection][$id] = true;
            preg_match_all('~(?:^|/|\b)(assets/images/brand/(?:logo|favicon)-[0-9a-f]{32}\.(?:png|jpg|ico))~',rawurldecode($value),$brand);
            foreach ($brand[1] as $path) $references['/'.$path][$collection][$id]=true;
        }
    }

    public function recordUsage(array $mediaRecords, string $entityType, string $entityId, string $entityName): void {
        foreach ($mediaRecords as $media) {
            $record = $this->store->find('media_files', (string)($media['id'] ?? ''));
            if (!$record) continue;
            $usage = $record['used_in'] ?? [];
            foreach ($usage as $entry) {
                if (($entry['type'] ?? '') === $entityType && ($entry['id'] ?? '') === $entityId) continue 2;
            }
            $usage[] = ['type'=>$entityType, 'id'=>$entityId, 'name'=>$entityName];
            $this->store->upsertIfRevision('media_files', ['id'=>$record['id'], 'used_in'=>$usage], ResourceService::revision($record));
        }
    }

    private function filePath(string $context): string {
        return $this->storageDir . '/' . $context . '.yaml';
    }

    private function readYaml(string $context): array {
        $file = $this->filePath($context);
        if (is_file($file)) {
            $yaml = @file_get_contents($file);
            if ($yaml === false || $yaml === '') return [];
            $items = $this->parseYamlItems($yaml);
            return $items;
        }
        return [];
    }

    private function readWithAliases(string $context): array {
        $records = $this->readYaml($context);
        foreach ($records as &$r) {
            if (!isset($r['path']) && isset($r['url'])) {
                $r['path'] = $r['url'];
            }
        }
        return $records;
    }

    private function parseYamlItems(string $yaml): array {
        $items = [];
        $current = null;
        $usedInStack = null;
        $inUsedIn = false;
        foreach (explode("\n", $yaml) as $line) {
            if (preg_match('/^\s*-\s*id:\s*(.+)$/', $line, $m)) {
                if ($current) $items[] = $current;
                $current = ['id' => trim($m[1])];
                $inUsedIn = false;
            } elseif ($current && preg_match('/^\s+(filename|original_name|url|path|description|context|mime|created_at):\s*(.*)$/', $line, $m)) {
                if ($inUsedIn && $m[1] !== 'type' && $m[1] !== 'id' && $m[1] !== 'name') {
                    $inUsedIn = false;
                }
                if (!$inUsedIn) {
                    $current[$m[1]] = $this->unescapeYaml(trim($m[2]));
                }
            } elseif ($current && preg_match('/^\s+used_in:/', $line)) {
                $current['used_in'] = [];
                $inUsedIn = true;
            } elseif ($current && $inUsedIn && preg_match('/^\s+-\s*type:\s*(.+)$/', $line, $m)) {
                $usedInStack = ['type' => trim($m[1])];
            } elseif ($current && $inUsedIn && $usedInStack && preg_match('/^\s+id:\s*(.+)$/', $line, $m)) {
                $usedInStack['id'] = trim($m[1]);
            } elseif ($current && $inUsedIn && $usedInStack && preg_match('/^\s+name:\s*(.*)$/', $line, $m)) {
                $usedInStack['name'] = $this->unescapeYaml(trim($m[2]));
                $current['used_in'][] = $usedInStack;
                $usedInStack = null;
            }
        }
        if ($current) $items[] = $current;
        if (empty($items)) {
            $items = $this->parseLegacyYaml($yaml);
        }
        return $items;
    }

    private function parseLegacyYaml(string $yaml): array {
        // Fallback parser for old flat format
        $lines = explode("\n", $yaml);
        $items = [];
        $current = null;
        $i = 0;
        foreach ($lines as $line) {
            if (preg_match('/^\s*-\s*id:\s*(.+)$/', $line, $m)) {
                if ($current) $items[] = $current;
                $current = ['id' => trim($m[1])];
            } elseif ($current && preg_match('/^\s+(filename|original_name|path|context|mime|created_at):\s*(.*)$/', $line, $m)) {
                $current[$m[1]] = $this->unescapeYaml(trim($m[2]));
            }
        }
        if ($current) $items[] = $current;
        return $items;
    }

    private function unescapeYaml(string $value): string {
        if (strlen($value) >= 2 && $value[0] === '"' && $value[strlen($value)-1] === '"') {
            return str_replace(['\"', '\n'], ['"', "\n"], substr($value, 1, -1));
        }
        return $value;
    }

    public static function migrateFromLegacy(): int {
        $oldFile = storage_path('media.yaml');
        if (!is_file($oldFile)) return 0;
        $yaml = @file_get_contents($oldFile);
        if ($yaml === false || $yaml === '') return 0;
        $service = new self();
        $items = $service->parseLegacyYaml($yaml);
        $grouped = [];
        foreach ($items as $item) {
            $ctx = $item['context'] ?? 'shared';
            if (!isset($item['url']) && isset($item['path'])) {
                $item['url'] = $item['path'];
            }
            $item['description'] = $item['description'] ?? '';
            $item['used_in'] = $item['used_in'] ?? [];
            $grouped[$ctx][] = $item;
        }
        foreach ($grouped as $ctx => $records) {
            foreach ($records as $record) {
                if (empty($record['id']) || $service->store->find('media_files', $record['id'])) continue;
                $service->store->upsert('media_files', $record);
            }
        }
        @rename($oldFile, $oldFile . '.bak');
        return count($items);
    }
}
