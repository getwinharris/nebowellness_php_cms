#!/usr/bin/env php
<?php
declare(strict_types=1);

use App\Services\{BlogRevisionStore, BlogService, SiteProfileService};

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$root = $argv[1] ?? dirname(__DIR__);
$slug = $argv[2] ?? '';
require $root . '/app/bootstrap.php';

// doc-read.php uses the same collection, limited to help-category articles.
$guidesOnly = $guidesOnly ?? false;
$isGuide = static fn(array $post): bool => strtolower((string)($post['category'] ?? '')) === 'help';
$dir = SiteProfileService::contentPath('blog/posts');
if (!is_dir($dir) || !is_readable($dir) || realpath($dir) !== $dir) {
    fwrite(STDERR, "Article storage unavailable. Check APP_URL and the installation's posts directory.\n");
    exit(1);
}

$blog = new BlogService();
if ($slug === '') {
    // This is an operator command. Include unpublished articles just like the editor.
    $posts = $blog->all(true);
    if ($guidesOnly) $posts = array_filter($posts, $isGuide);
    usort($posts, static fn(array $a, array $b): int => strcmp($a['slug'], $b['slug']));
    if (!$posts) echo $guidesOnly ? "No customer guides found.\n" : "No blog posts found.\n";
    foreach ($posts as $post) {
        if ($guidesOnly) {
            printf("  %-28s %s\n", $post['slug'], $post['title'] ?? '');
            continue;
        }
        echo '  ' . $post['slug'];
        if (!empty($post['title'])) echo ' — ' . $post['title'];
        if (!empty($post['published_at'])) echo '  (' . $post['published_at'] . ')';
        echo "\n";
    }
    exit(0);
}

if (!BlogService::validSlug($slug)) {
    fwrite(STDERR, "Invalid article slug.\n");
    exit(1);
}
$post = $blog->find($slug);
if (!$post || ($guidesOnly && !$isGuide($post))) {
    fwrite(STDERR, $guidesOnly ? "Customer guide not found: {$slug}\n" : "Blog post not found: {$slug}.md\n");
    exit(1);
}
if ($guidesOnly) {
    // Keep raw guide output, including frontmatter, from the exact validated revision.
    try {
        $raw = BlogRevisionStore::read($dir . '/' . $slug . '.md');
        if (hash('sha256', $raw) !== $post['_revision']) throw new RuntimeException();
        echo $raw;
    } catch (RuntimeException) {
        fwrite(STDERR, "Guide changed or unavailable. Retry the read.\n");
        exit(1);
    }
    exit(0);
}

echo "────────────────────────────────────────\n";
echo "  Title:      " . ($post['title'] ?? 'untitled') . "\n";
echo "  Slug:       {$slug}\n";
echo "  Category:   " . ($post['category'] ?? '—') . "\n";
echo "  Published:  " . var_export($post['published'], true) . "\n";
echo "  Date:       " . ($post['published_at'] ?? '—') . "\n";
echo "  Author:     " . ($post['author'] ?? '—') . "\n";
echo "  Excerpt:    " . ($post['excerpt'] ?? '—') . "\n";
echo "────────────────────────────────────────\n";
echo "\n" . $post['content'] . "\n";
