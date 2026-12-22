<?php
namespace App\Services;

final class PublicDiscoveryService {
    /** HTML remains the default for browsers and wildcard-only Accept headers. */
    public static function prefersMarkdown(string $accept): bool {
        $qualities = [];
        foreach (explode(',', strtolower($accept)) as $range) {
            $parts = array_map('trim', explode(';', $range));
            $type = array_shift($parts);
            $quality = 1.0;
            foreach ($parts as $parameter) {
                if (str_starts_with($parameter, 'q=')) {
                    $value = substr($parameter, 2);
                    $quality = preg_match('/^(?:0(?:\.\d{0,3})?|1(?:\.0{0,3})?)$/D', $value) ? (float)$value : 0.0;
                }
            }
            $qualities[$type] = max($qualities[$type] ?? 0.0, $quality);
        }
        $markdown = $qualities['text/markdown'] ?? 0.0;
        $html = $qualities['text/html'] ?? $qualities['text/*'] ?? $qualities['*/*'] ?? 0.0;
        return $markdown > 0 && ($markdown > $html || ($markdown === $html && !isset($qualities['text/html'])));
    }

    private static function literal(string $value): string {
        $line = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $value) ?? '');
        return strtr($line, ['\\'=>'\\\\','['=>'\\[',']'=>'\\]','*'=>'\\*','_'=>'\\_',chr(96)=>'\\'.chr(96),
            '#'=>'\\#','!'=>'\\!','|'=>'\\|','<'=>'&lt;','>'=>'&gt;']);
    }

    public static function sendHome(array $modules): void {
        header('Content-Type: text/markdown; charset=utf-8');
        $profile = (new SiteProfileService())->published();
        if ($profile['mode'] === 'unavailable') {
            http_response_code(503);
            echo "# Site information unavailable\n\nPlease try again later.\n";
            return;
        }
        $links = ['About' => '/about', 'Contact' => '/contact'];
        if ($modules['campaigns']) $links += ['Programs' => '/#programs', 'Services' => '/campaigns'];
        if (SiteProfileService::referenceEnabled()) $links['Our Focus Areas'] = '/#focus-areas';
        if ($modules['blog']) $links['Journal'] = '/blog';
        $links += ['Assistant guide' => '/ai-assistants', 'Public directory' => '/llms.txt',
            'Public sitemap' => '/sitemap.xml', 'Public discovery API (OpenAPI)' => '/openapi.json'];
        echo '# ' . self::literal($profile['name']) . "\n\n" . self::literal($profile['description']) . "\n\n";
        foreach ($links as $label => $path) echo '- [' . $label . '](' . SeoService::publicUrl($path) . ")\n";
    }

    /** Use only the existing public projections. A failed source must not shrink the public index silently. */
    public static function publishedPages(): array {
        $modules = (new SettingsService())->strictModules();
        $pages = [];
        foreach (['/' => 'Home', '/about' => 'About', '/contact' => 'Contact', '/terms' => 'Terms',
            '/privacy' => 'Privacy', '/ai-assistants' => 'Assistant guide'] as $path => $title) {
            $pages[$path] = ['title' => $title, 'modified' => null];
        }
        if ($modules['blog']) {
            $pages['/blog'] = ['title' => 'Journal', 'modified' => null];
            foreach ((new BlogService())->all(false, $modules) as $post) {
                if (!BlogService::validSlug($post['slug'])) throw new \UnexpectedValueException('Invalid published article slug.');
                $date = substr((string)($post['updated_at'] ?? $post['published_at'] ?? ''), 0, 10);
                $pages['/blog/'.$post['slug']] = ['title' => $post['title'] ?? $post['slug'],
                    'modified' => BlogService::validDate($date) ? $date : null];
            }
        }
        if ($modules['campaigns']) {
            $pages['/campaigns'] = ['title' => 'Services', 'modified' => null];
            foreach ((new CampaignPageService())->published() as $page) {
                $path = '/campaigns/'.$page['slug'];
                if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $page['slug']) || isset($pages[$path])) {
                    throw new \UnexpectedValueException('Invalid or ambiguous published service slug.');
                }
                $pages[$path] = ['title' => $page['title'], 'modified' => null];
            }
        }
        foreach ((new CmsPageService())->listing(true) as $page) {
            $pages['/pages/'.$page['slug']] = ['title' => $page['title'], 'modified' => null];
        }
        return $pages;
    }

    public static function directory(array $profile, array $pages): string {
        if ($profile['mode'] === 'unavailable') throw new \RuntimeException('Site identity unavailable.');
        $summary = self::literal($profile['description']) ?: 'Published information and service enquiries.';
        $text = '# '.self::literal($profile['name'])."\n\n> ".$summary."\n\n## Public pages\n\n";
        foreach ($pages as $path => $page) {
            $title = self::literal($page['title']) ?: 'Public page';
            $text .= '- ['.$title.']('.SeoService::publicUrl($path).")\n";
        }
        $text .= "\n## Machine-readable resources\n\n";
        foreach (['Assistant instructions' => '/ai-assistants.txt', 'OpenAPI' => '/openapi.json', 'Sitemap' => '/sitemap.xml'] as $label => $path) {
            $text .= '- ['.$label.']('.SeoService::publicUrl($path).")\n";
        }
        return $text."\nPublic HTTP discovery is read-only. MCP requires an authorized bearer grant and HTTPS POST. "
            ."A service enquiry is not a confirmed booking or payment.\n";
    }

    public static function guide(): string {
        $source = @file_get_contents(app_path('content/ai-assistants.md'));
        if ($source === false || trim($source) === '') throw new \RuntimeException('Assistant guide unavailable.');
        return strtr($source, ['](/' => ']('.SeoService::publicUrl('/'), '{{mcp_url}}' => SeoService::publicUrl('/mcp'),
            '{{mcp_version}}' => McpReadService::VERSION]);
    }

    /** Match the visible home cards without exporting complete practitioner or campaign records. */
    public static function homeSchema(array $programs, array $consultants): array {
        $items = [];
        foreach ($programs as $program) {
            $items[] = ['@type' => 'Service', 'name' => $program['title'],
                'url' => SeoService::publicUrl('/campaigns/'.$program['slug'])];
        }
        foreach ($consultants as $consultant) {
            $name = trim((string)($consultant['name'] ?? ''));
            if ($name !== '' && ($consultant['status'] ?? 'visible') === 'visible') {
                $items[] = ['@type' => 'Person', 'name' => $name, 'url' => SeoService::publicUrl('/#team')];
            }
        }
        return $items ? ['@context' => 'https://schema.org', '@graph' => $items] : [];
    }
}
