<?php
namespace App\Services;

final class CampaignPageService {
    public const FORM_DEFAULTS = [
        'form_title' => 'Enquire about this program',
        'form_intro' => 'Tell us how to reach you so we can discuss the program with you.',
        'form_button' => 'Request a call back',
    ];
    public const FORM_NOTE = 'Submitting this form sends an enquiry. A session is arranged separately with our team.';
    public const BOOKING_HANDOFF = 'Open the booking page at /book. Choose a consultation there to review availability and any verification requirements.';
    public const FORM_HANDOFF = 'Open the service page to submit an enquiry. The visitor completes any verification there. An enquiry does not reserve a time, confirm a booking or take payment.';
    public const FIELD_TYPES = [
        'text' => 'Short text',
        'email' => 'Email',
        'tel' => 'Phone number',
        'textarea' => 'Long text',
        'select' => 'Dropdown',
        'checkbox' => 'Checkbox',
    ];
    public const MAX_FIELDS = 20;
    public const MAX_OPTIONS = 30;
    public const MAX_LABEL_LENGTH = 80;
    public const MAX_OPTION_LENGTH = 80;

    public const MAX_DETAIL_SECTIONS = CmsSectionRegistry::LIMIT;
    public const MAX_DETAIL_LENGTH = 12000;

    /** Existing editors omit the key. Only an explicit empty JSON list clears saved sections. */
    public static function detailFields(array $input, array $existing = []): array {
        $submitted = array_key_exists('detail_sections', $input);
        if (!$submitted && !array_key_exists('detail_sections', $existing)) return [];
        $sections = array_key_exists('detail_sections', $existing) ? $existing['detail_sections'] : [];
        if ($submitted) {
            $json = $input['detail_sections'];
            if (!is_string($json) || strlen($json) > 2000000 || !str_starts_with(ltrim($json), '[')) {
                throw new \InvalidArgumentException('Send programme sections as a JSON list.');
            }
            try {
                $rows = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new \InvalidArgumentException('Enter a valid programme section list.');
            }
            if (count($rows) > self::MAX_DETAIL_SECTIONS) {
                throw new \InvalidArgumentException('Use at most ' . self::MAX_DETAIL_SECTIONS . ' programme sections.');
            }
            if (!is_array($sections)) throw new \InvalidArgumentException('Invalid saved programme sections.');
            $saved = array_column(CmsSectionRegistry::list($sections), 'type', 'id');
            foreach ($rows as $index => $row) {
                if (!is_array($row) || !is_string($row['id'] ?? null) || !in_array($row['type'] ?? null, ['rich_text', 'faq'], true)) {
                    throw new \InvalidArgumentException('Choose a rich text or FAQ section.');
                }
                if ($row['id'] === '') {
                    $rows[$index]['id'] = CmsSectionRegistry::fresh($row['type'])['id'];
                } elseif (($saved[$row['id']] ?? null) !== $row['type']) {
                    throw new \InvalidArgumentException('The saved section changed. Reload before editing.');
                }
            }
            $sections = $rows;
        }
        $body = $input['body'] ?? $existing['body'] ?? '';
        $record = [
            'body' => is_string($body) ? trim($body) : $body,
            'status' => $input['status'] ?? $existing['status'] ?? 'draft',
            'detail_sections' => $sections,
        ];
        $document = self::detailDocument($record);
        return $submitted ? ['detail_sections' => $document['sections']] : [];
    }

    /** Validate the same ordered document for saving, preview, public display and knowledge. */
    private static function detailDocument(array $record): array {
        $body = $record['body'] ?? '';
        $sections = array_key_exists('detail_sections', $record) ? $record['detail_sections'] : [];
        if (!is_string($body) || !mb_check_encoding($body, 'UTF-8') || !is_array($sections)) {
            throw new \InvalidArgumentException('Invalid programme content.');
        }
        // A programme has its own legacy overview. Unlike a standalone CMS page,
        // it may publish with no extra sections, including when all are hidden.
        $hasVisible = in_array(true, array_column($sections, 'visible'), true);
        $sections = CmsSectionRegistry::list($sections, $hasVisible && ($record['status'] ?? '') === 'published');
        $parts = $body === '' ? [] : [$body];
        foreach ($sections as $section) {
            if (!in_array($section['type'], ['rich_text', 'faq'], true)) {
                throw new \InvalidArgumentException('Only rich text and FAQ sections are supported on programmes.');
            }
            if (!$section['visible']) continue;
            $content = $section['content'];
            $parts[] = ($content['heading'] === '' ? '' : $content['heading'] . "\n") . $content['body'];
        }
        $text = implode("\n\n", $parts);
        if ($hasVisible && mb_strlen($text) > self::MAX_DETAIL_LENGTH) {
            throw new \InvalidArgumentException('Keep the overview and visible programme sections within ' . self::MAX_DETAIL_LENGTH . ' characters.');
        }
        return compact('body', 'sections', 'text');
    }

    /** Publication is selected by findPublished/published. Preview uses the same visible rows. */
    public static function visibleDetail(array $campaign): array {
        try {
            $document = self::detailDocument($campaign);
        } catch (\InvalidArgumentException $error) {
            throw new \DomainException('Programme details are unavailable.', 0, $error);
        }
        $document['sections'] = array_values(array_filter($document['sections'], static fn(array $row): bool => $row['visible']));
        return $document;
    }

    public static function editorialImage(array $campaign): string {
        $default = '/assets/images/nebo-programs.webp';
        $configured = trim((string)($campaign['image_url'] ?? ''));
        $assetPath = parse_url($configured, PHP_URL_PATH) ?: '';
        $missingBundledAsset = str_starts_with($configured, '/assets/images/')
            && !is_file(app_path(rawurldecode($assetPath)))
            && (new ManagedMediaStore(app_path()))->resolve($assetPath) === null;
        if (!$missingBundledAsset && !in_array($configured, ['', $default, '/assets/images/nebo-programs.png'], true)) {
            return $configured;
        }

        if (!SiteProfileService::referenceEnabled()) return '';

        // These three campaigns used the former generic listing and detail artwork.
        return match ($campaign['slug'] ?? '') {
            'maternal-vitality' => '/assets/images/editorial/nebo-maternal-care.webp',
            'gut-restoration' => '/assets/images/blog/gut-health-food.webp',
            default => $default,
        };
    }

    /** Admin amounts arrive in rupees. Only integer paise enter the stored configuration. */
    public static function paymentFields(array $input): array {
        $enabled = $input['payment_enabled'] ?? '0';
        if (!in_array($enabled, ['0', '1'], true)) throw new \InvalidArgumentException('Choose whether to enable online payment.');
        if ($enabled === '0') return ['payment_enabled' => false, 'payment_fee_paise' => 0];
        $fee = ConsultationFeeService::minorUnits($input['payment_fee'] ?? null);
        if ($fee < 100 || $fee > 99999999) throw new \InvalidArgumentException('Enter a programme price between INR 1 and INR 999,999.99.');
        return ['payment_enabled' => true, 'payment_fee_paise' => $fee];
    }

    /** Missing, legacy and malformed records remain enquiry-only. */
    public static function paymentFee(array $record): int {
        $fee = $record['payment_fee_paise'] ?? null;
        return ($record['payment_enabled'] ?? false) === true && is_int($fee) && $fee >= 100 && $fee <= 99999999 ? $fee : 0;
    }

    public static function paymentSnapshot(array $campaign): array {
        $fee = self::paymentFee($campaign);
        return [
            'campaign_id' => (string)($campaign['id'] ?? ''),
            'payment_enabled' => $fee > 0,
            'payment_fee_paise' => $fee,
        ];
    }

    /** An existing request keeps its quoted price. Reusing a slug never transfers permission. */
    public static function paymentAllowed(array $contact, ?array $campaign): bool {
        return ($campaign['status'] ?? '') === 'published'
            && is_string($contact['campaign_id'] ?? null) && $contact['campaign_id'] !== ''
            && $contact['campaign_id'] === ($campaign['id'] ?? null)
            && self::paymentFee($contact) > 0 && self::paymentFee($campaign) > 0;
    }

    /** Home placement is opt-in; unrelated campaigns never become programmes. */
    public static function programFields(array $input): array {
        $enabled = in_array($input['homepage_program'] ?? false, [true, 1, '1', 'on'], true);
        $result = ['homepage_program' => $enabled];
        foreach (['program_area' => 40, 'program_area_label' => 80, 'program_duration' => 80] as $field => $limit) {
            $value = $input[$field] ?? '';
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) throw new \InvalidArgumentException('Enter valid programme details.');
            $value = trim($value);
            if (mb_strlen($value) > $limit || preg_match('/[\x00-\x1f\x7f<>]/u', $value)) throw new \InvalidArgumentException('Programme fields must be bounded plain text.');
            $result[$field] = $value;
        }
        if ($enabled && (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $result['program_area']) || $result['program_area'] === 'all' || $result['program_area_label'] === '')) {
            throw new \InvalidArgumentException('Enter a programme category key and label. Use lowercase letters, numbers and hyphens for the key.');
        }
        $order = $input['program_order'] ?? '';
        if ($order === '') $order = 999;
        $order = filter_var($order, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>9999]]);
        if ($order === false) throw new \InvalidArgumentException('Programme order must be a whole number between 0 and 9999.');
        $result['program_order'] = $order;
        return $result;
    }

    public static function homepagePrograms(array $pages): array {
        $cards = [];
        foreach ($pages as $page) {
            if (($page['status'] ?? '') !== 'published' || !in_array($page['homepage_program'] ?? false, [true, 1, '1'], true)) continue;
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', (string)($page['slug'] ?? '')) || trim((string)($page['title'] ?? '')) === '') continue;
            try { $fields = self::programFields($page); } catch (\InvalidArgumentException) { continue; }
            $image = self::editorialImage($page);
            $size = str_starts_with($image, '/assets/images/') ? @getimagesize(app_path(ltrim($image, '/'))) : false;
            $cards[] = ['title'=>(string)$page['title'], 'slug'=>(string)$page['slug'], 'duration'=>$fields['program_duration'], 'area'=>$fields['program_area'], 'area_label'=>$fields['program_area_label'], 'order'=>$fields['program_order'], 'copy'=>(string)($page['summary'] ?? ''), 'image'=>[$image, (int)($size[0] ?? 1600), (int)($size[1] ?? 900)]];
        }
        usort($cards, static fn(array $a, array $b): int => [$a['order'], $a['slug']] <=> [$b['order'], $b['slug']]);
        return $cards;
    }

    /** One category label per published key, using the first ordered programme. */
    public static function programAreas(array $programs): array {
        $areas = [];
        foreach ($programs as $program) $areas[$program['area']] ??= $program['area_label'];
        return $areas;
    }

    /** Return normalized definitions and any validation errors indexed by editor row. */
    public static function validateFields(array $fields): array {
        $normalized = [];
        $errors = [];
        $usedKeys = [];
        foreach ($fields as $index => $field) {
            if (!$field instanceof \stdClass) {
                $errors[$index][] = 'Enter a field definition.';
                continue;
            }
            $key = $field->key ?? '';
            $label = is_string($field->label ?? null) ? trim($field->label) : '';
            $type = $field->type ?? '';
            $required = $field->required ?? false;
            $options = $field->options ?? [];

            if ($key === '') $key = 'field_' . bin2hex(random_bytes(12));
            if (!is_string($key) || !preg_match('/^[a-z0-9_]{1,50}$/D', $key)) {
                $errors[$index][] = 'The saved field key is invalid. Remove this field and add it again.';
            } elseif (isset($usedKeys[$key])) {
                $errors[$index][] = 'This field has a duplicate saved key. Remove the duplicate and add a new field if needed.';
            } else {
                $usedKeys[$key] = true;
            }
            if ($label === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
                $errors[$index][] = 'Enter a label of 1–' . self::MAX_LABEL_LENGTH . ' characters.';
            }
            if (!is_string($type) || !isset(self::FIELD_TYPES[$type])) {
                $errors[$index][] = 'Choose a supported field type.';
            }
            if (!is_bool($required)) $errors[$index][] = 'Choose whether this field is required.';
            if (!is_array($options) || count($options) > self::MAX_OPTIONS || ($type === 'select' && $options === [])) {
                $errors[$index][] = 'A dropdown needs 1–' . self::MAX_OPTIONS . ' options.';
            } else {
                $validOptions = [];
                foreach ($options as $optionIndex => $option) {
                    $option = is_string($option) ? trim($option) : '';
                    $number = $optionIndex + 1;
                    if ($option === '' || mb_strlen($option) > self::MAX_OPTION_LENGTH) {
                        $errors[$index][] = 'Enter 1–' . self::MAX_OPTION_LENGTH . ' characters for option ' . $number . '.';
                    } elseif (in_array($option, $validOptions, true)) {
                        $errors[$index][] = 'Option ' . $number . ' repeats an earlier option.';
                    } else {
                        $validOptions[] = $option;
                    }
                }
                $options = $validOptions;
            }
            if (!isset($errors[$index])) {
                $normalized[] = ['key' => $key, 'label' => $label, 'type' => $type, 'required' => $required, 'options' => $options];
            }
        }
        return [$normalized, $errors];
    }

    /** Preserve the visitor's question wording even if the campaign is edited later. */
    public static function answerLabel(array $submission, string $key): string {
        $label = $submission['form_labels'][$key] ?? null;
        return is_string($label) && trim($label) !== '' ? $label : ucwords(str_replace('_', ' ', $key));
    }

    public function __construct(private DatabaseService $store = new DatabaseService()) {}

    public function published(): array {
        $pages = $this->publicPages($this->store->read('campaign_pages'));
        usort($pages, static fn(array $a, array $b): int => strcmp((string)$a['title'], (string)$b['title']));
        return $pages;
    }

    public function newestPublished(): array {
        // Use persisted creation order, including records created before this UI.
        // Editing an older offering must not turn it into the newest one.
        $rows = $this->store->query('SELECT id, _data FROM campaign_pages ORDER BY _created_at DESC, id ASC');
        $pages = array_map(static function (array $row): array {
            $data = json_decode((string)($row['_data'] ?? ''), true);
            return is_array($data) ? array_replace($data, ['id' => $row['id']]) : [];
        }, $rows);
        return $this->publicPages($pages);
    }

    private function publicPages(array $pages): array {
        return array_values(array_filter(
            $pages,
            static fn(array $page): bool => ($page['status'] ?? 'draft') === 'published'
                && trim((string)($page['slug'] ?? '')) !== ''
                && trim((string)($page['title'] ?? '')) !== ''
        ));
    }

    /** Only the questions a visitor can see. No tokens, answers or private owner settings. */
    public function publishedForm(string $slug): ?array {
        $settings = new SettingsService($this->store);
        if (empty($settings->strictModules()['campaigns'])) return null;
        $page = $this->findPublished($slug);
        if ($page === null) return null;
        if (AppointmentService::publicLinks($settings->public())['services']) {
            // A link has no enquiry questions. The booking flow owns its own checks and prices.
            return ['url'=>'/book','fields'=>[],'email_verification_required'=>false,
                'programme_fee_paise'=>null,'next_step'=>self::BOOKING_HANDOFF];
        }
        return self::formDefinition($page);
    }

    private static function formDefinition(array $page): array {
        $slug = $page['slug'];
        $fields = [];
        foreach (['name'=>['text',150], 'email'=>['email',254], 'phone'=>['tel',40], 'message'=>['textarea',5000]] as $key=>[$type,$limit]) {
            $mode = in_array($key,['name','email'],true) ? 'required' : ($page['form_'.$key] ?? 'optional');
            if ($mode === 'hidden') continue;
            if (!in_array($mode,['required','optional',''],true)) throw new \DomainException('Invalid public form setting.');
            $fields[] = ['group'=>'standard', 'key'=>$key, 'label'=>ucfirst($key), 'type'=>$type,
                'required'=>$mode==='required', 'options'=>[], 'max_length'=>$limit];
        }
        $custom = $page['form_fields'] ?? [];
        if (!is_array($custom) || !array_is_list($custom) || count($custom) > self::MAX_FIELDS) {
            throw new \DomainException('Invalid public form fields.');
        }
        foreach ($custom as $field) {
            // The editor can create a new key. A read must never invent one.
            if (!is_array($field) || !is_string($field['key'] ?? null) || $field['key'] === '' ||
                !is_array($field['options'] ?? []) || !array_is_list($field['options'] ?? [])) {
                throw new \DomainException('Invalid published question.');
            }
        }
        [$validated,$errors] = self::validateFields(array_map(static fn(array $field): object => (object)$field, $custom));
        if ($errors) throw new \DomainException('Invalid published questions.');
        foreach ($validated as $field) {
            if ($field['type'] !== 'select') $field['options'] = $field['type'] === 'checkbox' ? ['Yes'] : [];
            $field['max_length'] = match ($field['type']) {
                'select'=>self::MAX_OPTION_LENGTH, 'checkbox'=>3, 'tel'=>40, default=>2000,
            };
            $fields[] = ['group'=>'custom'] + $field;
        }
        return ['url'=>'/campaigns/'.$slug.'#campaign-enquiry', 'fields'=>$fields,
            'email_verification_required'=>!empty($page['form_require_otp']),
            'programme_fee_paise'=>self::paymentFee($page) ?: null, 'next_step'=>self::FORM_HANDOFF];
    }

    /** A form is tied to the programme ID, terms, and questions shown at render time. */
    public static function enquirySnapshot(array $page): array {
        $keys = ['slug','title','form_title','form_intro','form_button','form_phone','form_message','form_fields','form_require_otp'];
        return self::paymentSnapshot($page) + [
            'form_revision' => ResourceService::revision(array_intersect_key($page, array_flip($keys))),
        ];
    }

    /** Read the current catalogue once per page, including when several forms share a source. */
    public function pageForms(): array {
        if (empty((new SettingsService($this->store))->strictModules()['campaigns'])) return [];
        return self::indexForms($this->published());
    }

    /** No owner configuration, private drafts, history or submitted data in the view model. */
    public static function indexForms(array $pages): array {
        $unique = [];
        $slugs = [];
        foreach ($pages as $page) {
            if (($page['status'] ?? '') !== 'published' || !is_string($page['slug'] ?? null)) continue;
            $slug = $page['slug'];
            $slugs[$slug] = ($slugs[$slug] ?? 0) + 1;
            $id = $page['id'] ?? null;
            if (!CmsSectionRegistry::campaignId($id)) continue;
            $unique[$id] = array_key_exists($id, $unique) ? null : $page;
        }
        $result = [];
        foreach ($unique as $page) {
            if (!$page || $slugs[$page['slug']] !== 1 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $page['slug'])
                || !is_string($page['title'] ?? null) || trim($page['title']) === '') continue;
            foreach (array_keys(self::FORM_DEFAULTS) as $field) {
                if (isset($page[$field]) && !is_string($page[$field])) continue 2;
            }
            try {
                $definition = self::formDefinition($page);
            } catch (\DomainException) {
                continue;
            }
            $keys = ['id','slug','title','form_title','form_intro','form_button','form_phone','form_message',
                'form_require_otp','form_fields','payment_enabled','payment_fee_paise'];
            $result[$page['id']] = array_intersect_key($page, array_flip($keys)) + ['questions'=>$definition['fields']];
        }
        return $result;
    }

    public function findPublished(string $slug): ?array {
        $matches = array_values(array_filter($this->published(), static fn(array $page): bool => $page['slug'] === $slug));
        return count($matches) === 1 ? $matches[0] : null;
    }
}
