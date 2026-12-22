<?php
namespace App\Services;

/**
 * Turns "/create-blog preparing for a consultation" into a filled-in form the owner can check.
 *
 * The agent does not create anything. It drafts, and hands the owner a form pre-filled
 * with what it wrote, posting to the same save route the normal admin screens use.
 * Nothing reaches the site until the owner reads it and presses Save — an agent that
 * published on its own would put unreviewed text on a live site.
 *
 * It also answers "what do you need from me?": with no model configured, or when the
 * model returns nothing usable, the form still comes back with every field the owner
 * has to fill and which of them are required.
 */
final class AgentDraftService
{
    /**
     * A field the owner will see. `required` marks what a save genuinely needs;
     * `hint` is what the agent could not know and the owner must supply.
     */
    private const BLOG_FIELDS = [
        ['name' => 'title',       'label' => 'Title',        'type' => 'text',     'required' => true],
        ['name' => 'slug',        'label' => 'URL slug',     'type' => 'text',     'required' => true],
        ['name' => 'category',    'label' => 'Category',     'type' => 'text',     'required' => true],
        ['name' => 'excerpt',     'label' => 'Excerpt',      'type' => 'textarea', 'required' => false],
        ['name' => 'content',     'label' => 'Content',      'type' => 'markdown', 'required' => true],
        ['name' => 'seo_title',   'label' => 'SEO title',    'type' => 'text',     'required' => false],
        ['name' => 'seo_description', 'label' => 'SEO description', 'type' => 'textarea', 'required' => false],
        ['name' => 'og_image',    'label' => 'Image',        'type' => 'media',    'required' => false,
         'hint' => 'Pick from the media library, or write @filename in the chat.'],
    ];

    public function __construct(
        private ?AiClient $ai = null
    ) {
        $this->ai ??= new AiClient();
    }

    /** True when the message opens with a draft command. */
    public static function command(string $message): ?string
    {
        if (preg_match('/^\s*\/(create-blog|add-product)\b/i', $message, $m)) {
            return strtolower($m[1]);
        }
        return null;
    }

    /** The subject after the command, e.g. "/create-blog rudraksha" => "rudraksha". */
    public static function subject(string $message): string
    {
        return trim((string)preg_replace('/^\s*\/(?:create-blog|add-product)\b/i', '', $message));
    }

    /**
     * @return array{mode:string, kind:string, action:string, title:string, fields:array, note:string}
     */
    public function draft(string $command, string $subject, string $attachments = ''): array
    {
        if ($command !== 'create-blog') throw new \InvalidArgumentException('Retail drafting is retired in bapXcms.');
        $fields = self::BLOG_FIELDS;
        $values = [];
        $note = '';

        if ($subject === '') {
            $example = 'preparing for a first visit';
            $note = 'Tell me what to write about and I will fill this in — for example "/'
                . $command . ' ' . $example . '". Or fill the form in yourself.';
        } elseif (!$this->ai->configured()) {
            $note = 'No AI key is configured, so I could not draft this. The fields below are what a save needs.';
        } else {
            $answer = $this->ai->completeOrNull($this->prompt($fields, $subject, $attachments), 2400, 0.4, true);
            $values = $answer !== null ? $this->parse($answer, $fields) : [];
            $note = $values === []
                ? 'The model did not return anything I could use. The fields below are what a save needs.'
                : 'Here is a draft. Review and save it as a hidden article; publish it separately in the Blog editor.';
        }

        if (($values['slug'] ?? '') === '' && ($values['title'] ?? '') !== '') {
            $values['slug'] = $this->slugify($values['title']);
        }

        foreach ($fields as &$field) {
            $field['value'] = (string)($values[$field['name']] ?? '');
        }
        unset($field);

        return [
            'mode' => $subject === '' ? 'manual' : ($values === [] ? 'unavailable' : 'generated'),
            'kind' => 'blog',
            'action' => '/admin/blog/save',
            'title' => 'Draft blog post',
            'fields' => $fields,
            'note' => $note,
        ];
    }

    private function prompt(array $fields, string $subject, string $attachments): string
    {
        $keys = array_column(array_filter($fields, static fn(array $field): bool => !isset($field['hint'])), 'name');
        return "Write an article for this website about: {$subject}\n"
            . "Return ONLY a JSON object, no prose and no code fence, with exactly these keys: "
            . implode(', ', $keys) . ".\n"
            . "content must be markdown, at least four paragraphs, with ## subheadings. Do not put a title heading in content.\n"
            . "slug must be lowercase words joined by hyphens. Use the requested language and preserve clinical boundaries. "
            . "Do not invent an organization name, claims, links, prices, images, image paths or credentials.\n"
            . $attachments
            . "\nJSON:";
    }

    /** @return array<string,string> */
    private function parse(string $answer, array $fields): array
    {
        // Accept a single JSON object (with an optional enclosing JSON code fence).
        $answer=trim($answer);
        if (preg_match('/^\x60{3}(?:json)?\s*([\s\S]*?)\s*\x60{3}$/iD',$answer,$m)) $answer=trim($m[1]);
        if (!str_starts_with($answer,'{') || !str_ends_with($answer,'}')) return [];
        $decoded=json_decode($answer,true);
        if (!is_array($decoded)) return [];

        $allowed = array_column(array_filter($fields,static fn(array $field):bool=>!isset($field['hint'])), 'name');
        $values = [];
        foreach ($decoded as $key => $value) {
            if (!in_array($key, $allowed, true)) continue;
            if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || strlen($value)>BlogDraftService::MAX_ARTICLE_BYTES) continue;
            $values[$key] = trim((string)$value);
        }
        if (isset($values['content'])) {
            try {
                $values['content']=BlogDraftService::reviewable('content','',$values['content'],true);
                $values['title']=BlogDraftService::reviewable('title','',$values['title']??'');
            } catch (\InvalidArgumentException) { return []; }
        } elseif (in_array('content',$allowed,true)) return [];
        if (isset($values['slug']) && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$values['slug'])) unset($values['slug']);
        return array_filter($values, fn(string $v): bool => $v !== '');
    }

    private function slugify(string $text): string
    {
        $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $text), '-'));
        return $slug !== '' ? $slug : 'untitled';
    }
}
