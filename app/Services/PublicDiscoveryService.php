<?php
namespace App\Services;

final class PublicDiscoveryService {
    public static function readRegistry(): NativeAbilityRegistry {
        $store = new DatabaseService();
        return new NativeAbilityRegistry($store,'public-http',(new SettingsService($store))->strictModules());
    }

    /** Synthetic examples stay independent of customer and owner records. */
    private static function readExample(string $name): array {
        $programme = ['title'=>'Example coaching', 'summary'=>'Example programme for teams.',
            'duration'=>'Four weeks', 'url'=>'/campaigns/team-coaching'];
        return match ($name) {
            'published_site_identity'=>['name'=>'Example Clinic','short_name'=>'Example','tagline'=>'','description'=>'',
                'public_email'=>'','address'=>'','hours_weekday'=>'','hours_weekend'=>'','organization_type'=>'Organization',
                'phones'=>[],'whatsapp'=>[],'source'=>SiteProfileService::IDENTITY_SOURCE],
            'search_clinic_knowledge'=>['matches'=>[],'method'=>'lexical title and passage matching','scope'=>'Published clinic records only'],
            'search_articles'=>['found'=>0,'articles'=>[]],
            'published_programmes'=>['programmes'=>[$programme]],
            'published_programme_detail'=>$programme + ['body'=>'Example programme overview.'],
            'published_programme_form'=>[
                'url'=>$programme['url'].'#campaign-enquiry', 'email_verification_required'=>true,
                'programme_fee_paise'=>null, 'next_step'=>CampaignPageService::FORM_HANDOFF,
                'fields'=>[
                    ['group'=>'standard','key'=>'name','label'=>'Name','type'=>'text','required'=>true,'options'=>[],'max_length'=>150],
                    ['group'=>'standard','key'=>'email','label'=>'Email','type'=>'email','required'=>true,'options'=>[],'max_length'=>254],
                    ['group'=>'custom','key'=>'format','label'=>'Format','type'=>'select','required'=>false,
                        'options'=>['Remote','In person'],'max_length'=>CampaignPageService::MAX_OPTION_LENGTH],
                ],
            ],
            'published_practitioners'=>['practitioners'=>[]],
            'published_consultation_fees'=>['fees'=>[],'inclusions'=>[],'source'=>ConsultationFeeService::SOURCE,
                'scope'=>ConsultationFeeService::PUBLIC_SCOPE],
        };
    }

    /** Keep HTTP documentation and the optional browser adapter on the same native contracts. */
    public static function readOperations(): array {
        $registry = self::readRegistry();
        $paths = [];
        $error = ['type'=>'object','additionalProperties'=>false,'required'=>['error'],
            'properties'=>['error'=>['type'=>'string']]];
        foreach (ProjectMapService::PUBLIC_READS as $name=>[$path]) {
            $definition = $registry->inspect($name);
            if ($definition === null) continue;
            $input = $definition['input_schema'];
            $output = $definition['output_schema'];
            $description = $definition['description'];
            $operation = ['operationId'=>$name, 'summary'=>$description, 'security'=>[],
                'x-webmcp'=>['name'=>$name,'description'=>$description,'inputSchema'=>$input,'outputSchema'=>$output],
                'responses'=>['200'=>['description'=>'Published data. Resolve relative links against the site origin.',
                    'content'=>['application/json'=>['schema'=>$output,'example'=>self::readExample($name)]]]]];
            if (in_array('query',$input['required'],true)) {
                $operation['parameters'] = [['name'=>'query','in'=>'query','required'=>true,
                    'description'=>'Search public topics only. Omit personal information.',
                    'schema'=>$input['properties']['query'],'example'=>'coaching']];
            }
            if (in_array('slug',$input['required'],true)) {
                $operation['parameters'] = [['name'=>'slug','in'=>'path','required'=>true,
                    'description'=>'Use the final path segment of a published programme URL.',
                    'schema'=>$input['properties']['slug'],'example'=>'team-coaching']];
            }
            foreach ([400=>'Invalid parameter or unexpected query', 404=>'Read unavailable or programme not found',
                405=>'Read-only operation', 429=>'Too many requests', 503=>'Published information temporarily unavailable'] as $status=>$message) {
                $operation['responses'][$status] = ['description'=>$message,
                    'content'=>['application/json'=>['schema'=>$error, 'example'=>['error'=>$message]]]];
            }
            $paths[$path] = ['get'=>$operation];
        }
        return $paths;
    }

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
        if ($modules['campaigns']) $links += ['Programs' => '/#programs', 'Services' => '/campaigns', 'Service FAQs' => '/campaigns#faq'];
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
        if (isset($pages['/campaigns'])) {
            $text .= '- [Service FAQs]('.SeoService::publicUrl('/campaigns#faq').")\n";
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
            '{{mcp_version}}' => McpReadService::VERSION, '{{mcp_legacy_version}}' => McpReadService::LEGACY_VERSION]);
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
