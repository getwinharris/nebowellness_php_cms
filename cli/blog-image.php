#!/usr/bin/env php
<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }

$root = $argv[1] ?? dirname(__DIR__);
$slug = trim((string)($argv[2] ?? ''));
$source = trim((string)($argv[3] ?? ''));
$dryRun = in_array('--dry-run', $argv, true);
$sourceUrl = '';
$imageAlt = '';
foreach ($argv as $index => $argument) {
    if ($argument === '--source-url') $sourceUrl = trim((string)($argv[$index + 1] ?? ''));
    if ($argument === '--alt') $imageAlt = trim((string)($argv[$index + 1] ?? ''));
}

if ($slug === '' || $source === '') {
    fwrite(STDERR, "Usage: bapXcms blog:image <slug> <screenshot-or-image> [--source-url /path] [--alt text] [--dry-run]\n");
    exit(1);
}
if (!preg_match('/^[a-z0-9-]+$/', $slug) || !is_file($source)) {
    fwrite(STDERR, "Provide a valid blog slug and local screenshot/image path.\n");
    exit(1);
}
if (!extension_loaded('gd')) {
    fwrite(STDERR, "The PHP GD extension is required for screenshot cropping.\n");
    exit(1);
}

require $root . '/app/bootstrap.php';

$bytes = file_get_contents($source);
$image = $bytes === false ? false : @imagecreatefromstring($bytes);
if ($image === false) {
    fwrite(STDERR, "Unsupported or unreadable image. Use PNG, JPEG, or WebP.\n");
    exit(1);
}

$sourceWidth = imagesx($image);
$sourceHeight = imagesy($image);
$targetWidth = 1200;
$targetHeight = 675;
$sourceRatio = $sourceWidth / $sourceHeight;
$targetRatio = $targetWidth / $targetHeight;
if ($sourceRatio > $targetRatio) {
    $cropHeight = $sourceHeight;
    $cropWidth = (int)round($sourceHeight * $targetRatio);
    $sourceX = (int)round(($sourceWidth - $cropWidth) / 2);
    $sourceY = 0;
} else {
    $cropWidth = $sourceWidth;
    $cropHeight = (int)round($sourceWidth / $targetRatio);
    $sourceX = 0;
    $sourceY = (int)round(($sourceHeight - $cropHeight) / 2);
}

$blog = new \App\Services\BlogService();
$post = $blog->find($slug);
if ($post === null) {
    fwrite(STDERR, "Blog post not found.\n");
    exit(1);
}
// Address the actual encoded crop so a changed encoder or crop policy
// cannot replace an image that an older Markdown revision still references.
$canvas = imagecreatetruecolor($targetWidth, $targetHeight);
if (!$canvas || !imagecopyresampled($canvas, $image, 0, 0, $sourceX, $sourceY, $targetWidth, $targetHeight, $cropWidth, $cropHeight)) {
    fwrite(STDERR, "Unable to crop the image.\n");
    exit(1);
}
ob_start();
try {
    $encoded = imagewebp($canvas, null, 88);
    $webp = ob_get_contents();
} finally {
    ob_end_clean();
}
$info = $encoded && is_string($webp) ? @getimagesizefromstring($webp) : false;
if (!$info || $info[2] !== IMAGETYPE_WEBP || $info[0] !== $targetWidth || $info[1] !== $targetHeight || !@imagecreatefromstring($webp)) {
    fwrite(STDERR, "Unable to encode a valid WebP image.\n");
    exit(1);
}
$hash = hash('sha256', $webp);
$relative = "/assets/images/blog/{$slug}-{$hash}.webp";
$target = $root . $relative;
printf("Source: %dx%d\nCrop: %dx%d at %d,%d\nTarget: %s\n", $sourceWidth, $sourceHeight, $cropWidth, $cropHeight, $sourceX, $sourceY, $relative);
if ($dryRun) {
    echo "DRY RUN: no files changed.\n";
    exit(0);
}

$directory = dirname($target);
try {
    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the image directory.');
    }
    if (is_link($directory)) throw new RuntimeException('Unsafe image directory.');
    $tmp = tempnam($directory, '.crop-');
    if ($tmp === false) throw new RuntimeException('Unable to stage the image.');
    try {
        if (dirname($tmp) !== realpath($directory) || file_put_contents($tmp, $webp) !== strlen($webp) || !chmod($tmp, 0644)) {
            throw new RuntimeException('Unable to stage the image.');
        }
        // Reuse identical bytes on repeat imports. Never truncate, rename
        // over or follow a destination left by another writer.
        if (!@link($tmp, $target)) {
            clearstatcache(true, $target);
            if (is_link($target) || !is_file($target) || hash_file('sha256', $target) !== $hash) {
                throw new RuntimeException('Unable to publish the image without replacing an existing file.');
            }
        }
    } finally {
        @unlink($tmp);
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Image not saved: ".$error->getMessage()."\n");
    exit(1);
}
$post['og_image'] = $relative;
if ($sourceUrl !== '') $post['source_url'] = $sourceUrl;
if ($imageAlt !== '') $post['image_alt'] = $imageAlt;
try {$blog->save($post,$post['_revision']);}
catch(Throwable $error){fwrite(STDERR,"Article image reference not saved; staged image retained. ".$error->getMessage()."\n");exit(1);}
echo "Updated {$slug} to use the cropped image for its card and article hero.\n";
