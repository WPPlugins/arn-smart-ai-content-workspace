<?php
defined('ABSPATH') || exit;

final class ARNSMTAICW_Workflow {
    public const TYPE = 'arnsmtaicw_work';
    public const META = '_arnsmtaicw_state';
    private ARNSMTAICW_Provider $provider;

    public function __construct(?ARNSMTAICW_Provider $provider = null) {
        $this->provider = $provider ?: new ARNSMTAICW_Provider();
    }

    public static function register(): void {
        // Own capability type: core paths such as XML-RPC must not treat workspaces as ordinary
        // posts, so every primitive capability of this type requires manage_options.
        register_post_type(self::TYPE, [
            'label' => 'AI Content Workspace',
            'public' => false,
            'show_ui' => false,
            'show_in_rest' => false,
            'supports' => ['title'],
            'capability_type' => ['arnsmtaicw_work', 'arnsmtaicw_works'],
            'capabilities' => [
                'edit_posts' => 'manage_options',
                'edit_others_posts' => 'manage_options',
                'edit_private_posts' => 'manage_options',
                'edit_published_posts' => 'manage_options',
                'delete_posts' => 'manage_options',
                'delete_others_posts' => 'manage_options',
                'delete_private_posts' => 'manage_options',
                'delete_published_posts' => 'manage_options',
                'read_private_posts' => 'manage_options',
                'publish_posts' => 'manage_options',
                'create_posts' => 'manage_options',
            ],
            'map_meta_cap' => true,
        ]);
    }

    private static function permission(): void {
        if (!current_user_can('manage_options') || !current_user_can('edit_posts')) {
            throw new RuntimeException(esc_html__('You do not have permission to perform this action.', 'arn-smart-ai-content-workspace'));
        }
    }

    /**
     * Limits are counted in characters so they match the maxlength of the form fields.
     */
    public static function text($value, int $limit = 3000): string {
        if (!is_string($value) || mb_strlen($value, 'UTF-8') > $limit) {
            throw new InvalidArgumentException(esc_html__('A text field is invalid or too long.', 'arn-smart-ai-content-workspace'));
        }

        return self::clean_text($value);
    }

    /**
     * sanitize_textarea_field() removes every "%" followed by two hex digits ("%50 indirim"
     * became "indirim"); the "%" signs are kept with a placeholder.
     */
    public static function clean_text(string $value): string {
        $marker = "\u{E000}";

        return str_replace($marker, '%', sanitize_textarea_field(str_replace([$marker, '%'], ['', $marker], $value)));
    }

    /**
     * A text field of an AI answer. The prompt states the limit, but a longer answer has already
     * been paid for, so it is cut at the last space before the limit instead of failing the step.
     */
    private static function ai_text($value, int $limit = 3000): string {
        if (!is_string($value)) {
            return '';
        }
        if (mb_strlen($value, 'UTF-8') > $limit) {
            $cut = mb_substr($value, 0, $limit, 'UTF-8');
            // Counted in bytes: WordPress has no replacement for mb_strrpos() on servers without mbstring.
            $space = strrpos($cut, ' ');
            $value = $space !== false && $space > strlen($cut) / 2 ? substr($cut, 0, $space) : $cut;
        }

        return self::text($value, $limit);
    }

    /** A list of an AI answer: at most 20 items of at most 1500 characters each. */
    private static function strings($values): array {
        if (!is_array($values)) {
            return [];
        }

        $lines = array_map(static function ($value): string {
            return self::ai_text($value, 1500);
        }, array_slice(array_values($values), 0, 20));

        return array_values(array_filter($lines, 'strlen'));
    }

    public static function clean_html($value): string {
        if (!is_string($value) || mb_strlen($value, 'UTF-8') > 24000) {
            throw new InvalidArgumentException(esc_html__('The section content is invalid or too long.', 'arn-smart-ai-content-workspace'));
        }

        $allowed = [
            'p' => [],
            'h3' => [],
            'ul' => [],
            'ol' => [],
            'li' => [],
            'strong' => [],
            'em' => [],
            'blockquote' => [],
            'br' => [],
            'a' => ['href' => true],
        ];

        return wp_kses($value, $allowed, ['http', 'https']);
    }

    public function create(array $input): int {
        self::permission();

        $brief = [];
        $limits = [
            'topic' => 250,
            'audience' => 500,
            'goal' => 800,
            'language' => 80,
            'region' => 120,
            'notes' => 18000,
        ];
        foreach ($limits as $name => $limit) {
            $brief[$name] = self::text($input[$name] ?? '', $limit);
        }
        if ($brief['topic'] === '' || $brief['language'] === '') {
            throw new InvalidArgumentException(esc_html__('Topic and content language are required.', 'arn-smart-ai-content-workspace'));
        }

        $settings = ARNSMTAICW_Settings::get();
        if (empty($settings['consent']) || !ARNSmart_Free_AI::ready('text', 'contix')) {
            throw new RuntimeException(esc_html__('Set up AI under Settings → ARN Free AI and consent to the external service in the AI settings first.', 'arn-smart-ai-content-workspace'));
        }

        // The provider and model are taken from the result of each successful stage.
        $state = [
            'brief' => $brief,
            'stage' => 'brief',
            'research' => [],
            'plan' => [],
            'sections' => [],
            'tokens' => 0,
            'provider' => '',
            'model' => '',
            'draft_id' => 0,
        ];
        $id = wp_insert_post(wp_slash([
            'post_type' => self::TYPE,
            'post_status' => 'private',
            'post_title' => $brief['topic'],
            'post_author' => get_current_user_id(),
            'meta_input' => [self::META => $state],
        ]), true);
        if (is_wp_error($id) || !$id) {
            throw new RuntimeException(esc_html__('The workspace could not be saved.', 'arn-smart-ai-content-workspace'));
        }

        return (int) $id;
    }

    public function read(int $id): array {
        self::permission();

        $post = get_post($id);
        if (!$post || $post->post_type !== self::TYPE || $post->post_status !== 'private' || !current_user_can('edit_post', $id)) {
            throw new RuntimeException(esc_html__('The workspace was not found or you do not have access to it.', 'arn-smart-ai-content-workspace'));
        }

        $state = get_post_meta($id, self::META, true);
        if (!is_array($state) || !isset($state['brief'], $state['stage'], $state['sections'])) {
            throw new RuntimeException(esc_html__('The workspace record is corrupted.', 'arn-smart-ai-content-workspace'));
        }

        return $state;
    }

    public function run(int $id, string $operation, array $input = []): array {
        self::permission();
        $this->read($id);

        global $wpdb;
        $lock = 'arnsmtaicw_lock_' . $id;
        $token = time() . '|' . wp_generate_uuid4();
        $observed = get_option($lock, '');
        if (is_string($observed) && $observed !== '' && (int) $observed < time() - 180) {
            // Compare-and-delete: only the stale lock value that was read is removed.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- No WordPress API deletes an option only when its value still matches.
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $lock, $observed));
        }
        // INSERT IGNORE adds the lock row only when it is missing. add_option() runs INSERT … ON
        // DUPLICATE KEY UPDATE, so two requests at the same moment (a double click) could both
        // take the lock and both send a paid AI request.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- No WordPress API adds an option only when it is missing.
        $taken = 1 === (int) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $lock, $token));
        wp_cache_delete($lock, 'options');
        wp_cache_delete('notoptions', 'options');
        if (!$taken) {
            throw new RuntimeException(esc_html__('Another action is running in this workspace. Try again shortly.', 'arn-smart-ai-content-workspace'));
        }

        try {
            $state = $this->read($id);
            if ($operation === 'delete') {
                if (!in_array($input['confirm_delete'] ?? null, ['1', 1], true)) {
                    throw new InvalidArgumentException(esc_html__('Select the confirmation checkbox to delete the workspace record.', 'arn-smart-ai-content-workspace'));
                }
                if (!wp_delete_post($id, true)) {
                    throw new RuntimeException(esc_html__('The workspace record could not be deleted.', 'arn-smart-ai-content-workspace'));
                }

                return []; // Generated WordPress drafts are intentionally retained.
            } elseif ($operation === 'draft') {
                $state['draft_id'] = $this->save_draft($id, $state);
                $state['stage'] = 'saved';
            } elseif ($operation === 'notes') {
                $state = $this->apply_notes($state, $input);
            } elseif ($operation === 'edit') {
                $state = $this->apply_edit($state, $input);
            } else {
                $rate = 'arnsmtaicw_rate_' . get_current_user_id();
                if (get_transient($rate)) {
                    throw new RuntimeException(esc_html__('Wait a few seconds before sending another AI request.', 'arn-smart-ai-content-workspace'));
                }
                set_transient($rate, 1, 3);

                $state = $this->advance($state, $operation);
            }

            if (get_option($lock) !== $token) {
                throw new RuntimeException(esc_html__('The action lock expired; the workspace record was not changed.', 'arn-smart-ai-content-workspace'));
            }
            update_post_meta($id, self::META, wp_slash($state));

            return $state;
        } finally {
            if (get_option($lock) === $token) {
                delete_option($lock);
            }
        }
    }

    /**
     * Version of the editable text (source notes, plan, sections). The edit forms carry the
     * version they were opened with, so an older tab or a second administrator cannot overwrite
     * changes saved in the meantime.
     */
    public static function text_version(array $state): string {
        return md5((string) wp_json_encode([$state['brief']['notes'] ?? '', $state['plan'] ?? [], $state['sections'] ?? []]));
    }

    private static function check_version(array $state, array $input): void {
        if (!is_string($input['text_version'] ?? null) || !hash_equals(self::text_version($state), $input['text_version'])) {
            throw new RuntimeException(esc_html__('The text was changed in another tab or by another administrator after this page was opened. Your changes were not saved; reload the page and make them again.', 'arn-smart-ai-content-workspace'));
        }
    }

    /** The author completes the source notes after reading the research summary and its gaps. */
    private function apply_notes(array $state, array $input): array {
        if ($state['stage'] !== 'research') {
            throw new RuntimeException(esc_html__('This action is not available at this stage.', 'arn-smart-ai-content-workspace'));
        }
        self::check_version($state, $input);
        $state['brief']['notes'] = self::text($input['notes'] ?? '', 18000);

        return $state;
    }

    /**
     * The author's changes to the plan and the written sections, before every next section and at
     * the end. The next section request carries the saved plan and sections, so it follows them.
     */
    private function apply_edit(array $state, array $input): array {
        if (!in_array($state['stage'], ['writing', 'ready'], true)) {
            throw new RuntimeException(esc_html__('This action is not available at this stage.', 'arn-smart-ai-content-workspace'));
        }
        self::check_version($state, $input);

        $state['plan']['title'] = self::text($input['title'] ?? '', 250);
        $state['plan']['intro'] = self::clean_html($input['intro'] ?? '');
        if ($state['plan']['title'] === '' || trim(wp_strip_all_tags($state['plan']['intro'])) === '') {
            throw new InvalidArgumentException(esc_html__('Title and introduction cannot be empty.', 'arn-smart-ai-content-workspace'));
        }

        $edits = $input['sections'] ?? [];
        if (!is_array($edits) || count($edits) !== count($state['sections'])) {
            throw new InvalidArgumentException(esc_html__('The number of sections cannot be changed.', 'arn-smart-ai-content-workspace'));
        }
        foreach ($state['sections'] as $i => $section) {
            $state['sections'][$i] = self::clean_html($edits[$i] ?? '');
            if (trim(wp_strip_all_tags($state['sections'][$i])) === '') {
                throw new InvalidArgumentException(esc_html__('A section cannot be empty.', 'arn-smart-ai-content-workspace'));
            }
        }

        $state['plan']['sections'] = self::edited_plan($state, $input['headings'] ?? null, $input['briefs'] ?? null);
        $state['stage'] = count($state['sections']) === count($state['plan']['sections']) ? 'ready' : 'writing';

        return $state;
    }

    /**
     * The planned sections after an edit. A written section keeps its place and its brief; an
     * unwritten one is removed when both of its fields are empty. The form has one extra row for a
     * new section.
     */
    private static function edited_plan(array $state, $headings, $briefs): array {
        if (!is_array($headings) || (!is_array($briefs) && $briefs !== null)) {
            throw new InvalidArgumentException(esc_html__('The section plan is invalid.', 'arn-smart-ai-content-workspace'));
        }

        $sections = [];
        $written = count($state['sections']);
        for ($i = 0; $i <= count($state['plan']['sections']); $i++) {
            $heading = self::text($headings[$i] ?? '', 250);
            $brief = $i < $written ? $state['plan']['sections'][$i]['brief'] : self::text($briefs[$i] ?? '', 2000);
            if ($heading === '' && $brief === '') {
                continue;
            }
            if ($heading === '' || $brief === '') {
                throw new InvalidArgumentException(esc_html__('A section heading or brief is missing.', 'arn-smart-ai-content-workspace'));
            }
            $sections[] = [
                'heading' => $heading,
                'brief' => $brief,
            ];
        }
        if (count($sections) < 2 || count($sections) > 8) {
            throw new InvalidArgumentException(esc_html__('The plan must contain 2 to 8 sections.', 'arn-smart-ai-content-workspace'));
        }

        return $sections;
    }

    private function advance(array $state, string $operation): array {
        $context = ['brief' => $state['brief']];

        if ($operation === 'research' && $state['stage'] === 'brief') {
            $result = $this->provider->generate(
                'research',
                'Create a preliminary research brief from supplied notes, not verified web research. '
                . 'Shape: {"summary":"text","questions":["question"],"gaps":["evidence still needed"],"concepts":["concept"]}. '
                . 'Include at least one question and one uncertainty gap. Limits: summary at most 3000 characters; at most 20 items in each list, each at most 1500 characters.',
                $context
            );
            $data = $result['data'];
            $state['research'] = [
                'summary' => self::ai_text($data['summary'] ?? ''),
                'questions' => self::strings($data['questions'] ?? null),
                'gaps' => self::strings($data['gaps'] ?? null),
                'concepts' => self::strings($data['concepts'] ?? null),
            ];
            if ($state['research']['summary'] === '' || !$state['research']['questions'] || !$state['research']['gaps']) {
                throw new RuntimeException(esc_html__('The research response is missing required fields.', 'arn-smart-ai-content-workspace'));
            }
            $state['stage'] = 'research';
        } elseif ($operation === 'plan' && $state['stage'] === 'research') {
            $context['research'] = $state['research'];
            $result = $this->provider->generate(
                'plan',
                'Create a focused content plan respecting audience and goal. '
                . 'The author may have added to the source notes after the research; treat a gap the notes now answer as closed. '
                . 'Shape: {"title":"article title","intro":"short introduction in HTML paragraphs","sections":[{"heading":"section heading","brief":"writing instructions"}]}. '
                . 'Use 2 to 8 distinct sections. Limits: title and each heading at most 250 characters, each brief at most 2000 characters. No SEO metadata, schema, publishing plan, quality score or verification claim.',
                $context
            );
            $data = $result['data'];
            $sections = $data['sections'] ?? null;
            if (!is_array($sections) || count($sections) < 2 || count($sections) > 8) {
                throw new RuntimeException(esc_html__('The plan must contain 2 to 8 sections.', 'arn-smart-ai-content-workspace'));
            }

            $plan = [
                'title' => self::ai_text($data['title'] ?? '', 250),
                'intro' => self::clean_html($data['intro'] ?? ''),
                'sections' => [],
            ];
            foreach ($sections as $section) {
                if (!is_array($section)) {
                    throw new RuntimeException(esc_html__('The section plan is invalid.', 'arn-smart-ai-content-workspace'));
                }

                $heading = self::ai_text($section['heading'] ?? '', 250);
                $brief = self::ai_text($section['brief'] ?? '', 2000);
                if ($heading === '' || $brief === '') {
                    throw new RuntimeException(esc_html__('A section heading or brief is missing.', 'arn-smart-ai-content-workspace'));
                }
                $plan['sections'][] = [
                    'heading' => $heading,
                    'brief' => $brief,
                ];
            }
            if ($plan['title'] === '' || trim(wp_strip_all_tags($plan['intro'])) === '') {
                throw new RuntimeException(esc_html__('The plan title or introduction is missing.', 'arn-smart-ai-content-workspace'));
            }

            $state['plan'] = $plan;
            $state['stage'] = 'writing';
        } elseif ($operation === 'section' && $state['stage'] === 'writing') {
            $i = count($state['sections']);
            if (!isset($state['plan']['sections'][$i])) {
                throw new RuntimeException(esc_html__('No section is left to write.', 'arn-smart-ai-content-workspace'));
            }

            $context['research'] = $state['research'];
            $context['plan'] = $state['plan'];
            $context['section'] = $state['plan']['sections'][$i];
            $context['previous_sections'] = $state['sections'];
            $result = $this->provider->generate(
                'section',
                'Write only the specified section, approximately 250–450 words. Shape: {"html":"section body"}. '
                . 'Use p, h3, ul, ol, li, strong and em tags; no h1 or h2. Do not repeat the introduction or previous sections. '
                . 'The plan and the previous sections are the author\'s current version; follow their facts, terms and tone. '
                . 'Do not add fabricated citations or unprovided links.',
                $context
            );
            $html = self::clean_html($result['data']['html'] ?? '');
            if (trim(wp_strip_all_tags($html)) === '') {
                throw new RuntimeException(esc_html__('The section response is empty.', 'arn-smart-ai-content-workspace'));
            }

            $state['sections'][] = $html;
            if (count($state['sections']) === count($state['plan']['sections'])) {
                $state['stage'] = 'ready';
            }
        } else {
            throw new RuntimeException(esc_html__('This action is not available at this stage.', 'arn-smart-ai-content-workspace'));
        }

        $state['tokens'] += $result['tokens'];
        // ARN Free AI chooses the provider and model; the workspace shows the ones of its last stage.
        $state['provider'] = $result['provider'];
        $state['model'] = $result['model'];

        return $state;
    }

    private function save_draft(int $workspace, array $state): int {
        if (!in_array($state['stage'], ['ready', 'saved'], true) || count($state['sections']) !== count($state['plan']['sections'])) {
            throw new RuntimeException(esc_html__('Incomplete content cannot be saved as a draft.', 'arn-smart-ai-content-workspace'));
        }

        $id = (int) $state['draft_id'];
        if (!$id) {
            // Recovers a draft that was inserted while the workspace state could not be updated.
            // Runs only on an explicit save without a stored draft ID and returns at most one ID.
            $existing = get_posts([
                'post_type' => 'post',
                'post_status' => 'any',
                'numberposts' => 1,
                'fields' => 'ids',
                'meta_key' => '_arnsmtaicw_workspace_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Rare recovery lookup, see above.
                'meta_value' => $workspace, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Rare recovery lookup, see above.
            ]);
            if ($existing) {
                $id = (int) $existing[0];
            }
        }

        if ($id) {
            $post = get_post($id);
            if (!$post || $post->post_type !== 'post' || $post->post_status !== 'draft' || !current_user_can('edit_post', $id) || (int) get_post_meta($id, '_arnsmtaicw_workspace_id', true) !== $workspace) {
                throw new RuntimeException(esc_html__('The previous draft was deleted or is no longer a draft. The plugin does not change this post.', 'arn-smart-ai-content-workspace'));
            }

            return $id; // Saving again never overwrites subsequent editor changes.
        }

        $content = $state['plan']['intro'];
        foreach ($state['plan']['sections'] as $i => $section) {
            $content .= "\n<h2>" . esc_html($section['heading']) . "</h2>\n" . $state['sections'][$i];
        }

        $id = wp_insert_post(wp_slash([
            'post_type' => 'post',
            'post_status' => 'draft',
            'post_title' => $state['plan']['title'],
            'post_content' => $content,
            'post_author' => get_current_user_id(),
            'meta_input' => ['_arnsmtaicw_workspace_id' => $workspace],
        ]), true);
        if (is_wp_error($id) || !$id) {
            throw new RuntimeException(esc_html__('The WordPress draft could not be saved.', 'arn-smart-ai-content-workspace'));
        }

        return (int) $id;
    }
}
