<?php
defined('ABSPATH') || exit;

final class ARNSMTAICW_Admin {
    private string $screen = '';

    public function register(): void {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_enqueue_scripts', [$this, 'assets']);
        add_action('admin_post_arnsmtaicw_action', [$this, 'handle']);
    }

    public function menu(): void {
        $this->screen = (string) add_menu_page(
            __('Contix AI Content Workspace', 'arn-smart-ai-content-workspace'),
            __('AI Content Workspace', 'arn-smart-ai-content-workspace'),
            'manage_options',
            'arn-smart-ai-content-workspace',
            [$this, 'render'],
            'dashicons-edit-page',
            58
        );
    }

    public function assets(string $hook): void {
        if ($hook === $this->screen) {
            wp_enqueue_style('arnsmtaicw-workspace', ARNSMTAICW_URL . 'assets/workspace.css', [], ARNSMTAICW_VERSION);
        }
    }

    private static function url(array $args = []): string {
        return add_query_arg(array_merge(['page' => 'arn-smart-ai-content-workspace'], $args), admin_url('admin.php'));
    }

    /**
     * Reads a screen-routing query argument. These links only choose which screen is shown,
     * so they carry no nonce; every state change goes through handle() with a nonce.
     */
    private static function query_arg(string $name): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing; nothing is changed.
        return isset($_GET[$name]) && is_scalar($_GET[$name]) ? sanitize_key(wp_unslash($_GET[$name])) : '';
    }

    /**
     * Prints a labelled text field. $label must already be translated.
     */
    private static function field(string $name, string $label, string $value = '', bool $area = false, int $maxlength = 500, bool $required = false): void {
        $id = 'arnsmtaicw-' . $name;
        echo '<label class="arnsmtaicw-field" for="' . esc_attr($id) . '"><span>' . esc_html($label) . '</span>';
        if ($area) {
            echo '<textarea';
            self::control_attributes($id, $name, $maxlength, $required);
            echo ' rows="6">' . esc_textarea($value) . '</textarea>';
        } else {
            echo '<input type="text"';
            self::control_attributes($id, $name, $maxlength, $required);
            echo ' value="' . esc_attr($value) . '">';
        }
        echo '</label>';
    }

    private static function control_attributes(string $id, string $name, int $maxlength, bool $required): void {
        echo ' id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" maxlength="' . esc_attr((string) $maxlength) . '" dir="auto"';
        if ($required) {
            echo ' required';
        }
    }

    private static function form(string $operation, int $id = 0): void {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="arnsmtaicw-form">';
        echo '<input type="hidden" name="action" value="arnsmtaicw_action">';
        echo '<input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
        echo '<input type="hidden" name="workspace" value="' . esc_attr((string) $id) . '">';
        wp_nonce_field('arnsmtaicw_' . $operation . '_' . $id);
    }

    /**
     * Prints the save button and, when $next is given, the button that saves and starts the next AI
     * step, then closes the form. The save button comes first: Enter in a field must not start a
     * paid request. $next must already be translated.
     */
    private static function edit_buttons(string $next): void {
        echo '<p>';
        submit_button(__('Save text changes', 'arn-smart-ai-content-workspace'), $next === '' ? 'primary' : 'secondary', 'submit', false);
        if ($next !== '') {
            echo ' <button type="submit" class="button button-primary" name="next" value="1">' . esc_html($next) . '</button>';
        }
        echo '</p></form>';
    }

    /**
     * Opens an edit form with the version of the text it was opened with; a save after someone
     * else's save is refused.
     */
    private static function edit_form(string $operation, int $id, array $state): void {
        self::form($operation, $id);
        echo '<input type="hidden" name="text_version" value="' . esc_attr(ARNSMTAICW_Workflow::text_version($state)) . '">';
    }

    /**
     * Prints the submit button and closes the form. $label must already be translated.
     */
    private static function button(string $label): void {
        submit_button($label, 'primary', 'submit', false);
        echo '</form>';
    }

    public function handle(): void {
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if ($method !== 'POST' || !current_user_can('manage_options') || !current_user_can('edit_posts')) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'arn-smart-ai-content-workspace'), '', ['response' => 403]);
        }

        // The operation and the workspace name the nonce, so only these two are read before it is checked.
        // "EDIT" is not turned into "edit": its nonce check fails and nothing is changed.
        $operation = isset($_POST['operation']) ? sanitize_text_field(wp_unslash($_POST['operation'])) : '';
        $id = isset($_POST['workspace']) && is_scalar($_POST['workspace']) ? absint(wp_unslash($_POST['workspace'])) : 0;
        check_admin_referer('arnsmtaicw_' . $operation . '_' . $id);

        try {
            $input = [];
            foreach (['consent', 'purge', 'confirm_delete', 'text_version', 'next'] as $field) {
                if (isset($_POST[$field])) {
                    $input[$field] = sanitize_text_field(wp_unslash($_POST[$field]));
                }
            }
            // clean_text() keeps percent signs: sanitize_textarea_field() alone would remove the "%20" of "%20 off".
            foreach (['topic', 'audience', 'goal', 'language', 'region', 'notes', 'title', 'headings', 'briefs'] as $field) {
                if (isset($_POST[$field])) {
                    $input[$field] = filter_var(wp_unslash($_POST[$field]), FILTER_CALLBACK, ['options' => [ARNSMTAICW_Workflow::class, 'clean_text']]);
                }
            }
            // The introduction and the list of sections keep the HTML tags clean_html() allows.
            foreach (['intro', 'sections'] as $field) {
                if (isset($_POST[$field])) {
                    $input[$field] = filter_var(wp_unslash($_POST[$field]), FILTER_CALLBACK, ['options' => [ARNSMTAICW_Workflow::class, 'clean_html']]);
                }
            }

            if ($operation === 'settings') {
                ARNSMTAICW_Settings::save($input);
            } elseif ($operation === 'create') {
                $id = (new ARNSMTAICW_Workflow())->create($input);
            } elseif (in_array($operation, ['research', 'notes', 'edit', 'draft', 'delete'], true)) {
                $workflow = new ARNSMTAICW_Workflow();
                $state = $workflow->run($id, $operation, $input);
                if ($operation === 'delete') {
                    $id = 0;
                }
                // The button of the next AI step saves the form first, so it never works on a text the author has changed.
                $next = ['notes' => 'plan', 'edit' => 'section'][$operation] ?? '';
                if ($next !== '' && ($input['next'] ?? '') === '1' && $state['stage'] !== 'ready') {
                    $workflow->run($id, $next);
                }
            } else {
                throw new InvalidArgumentException(esc_html__('Invalid action.', 'arn-smart-ai-content-workspace'));
            }
            $notice = [
                'type' => 'success',
                'message' => __('Action completed.', 'arn-smart-ai-content-workspace'),
            ];
        } catch (Throwable $e) {
            // Plugin errors use these two exception types; any other error gets a generic message.
            $known = $e instanceof RuntimeException || $e instanceof InvalidArgumentException;
            $notice = [
                'type' => 'error',
                'message' => $known ? $e->getMessage() : __('The action could not be completed. Check the settings and server status.', 'arn-smart-ai-content-workspace'),
            ];
        }
        set_transient('arnsmtaicw_notice_' . get_current_user_id(), $notice, 60);

        if ($operation === 'settings') {
            $args = ['tab' => 'settings'];
        } else {
            $args = $id ? ['workspace' => $id] : [];
        }
        wp_safe_redirect(self::url($args));
        exit;
    }

    public function render(): void {
        if (!current_user_can('manage_options') || !current_user_can('edit_posts')) {
            wp_die(esc_html__('You do not have permission to perform this action.', 'arn-smart-ai-content-workspace'));
        }

        echo '<div class="wrap arnsmtaicw-root">';
        echo '<h1>' . esc_html__('Contix AI Content Workspace', 'arn-smart-ai-content-workspace') . '</h1>';
        $tab = self::query_arg('tab');
        if ($tab !== 'about') {
            echo '<p class="arnsmtaicw-lead">' . esc_html__('Topic → research summary → content plan → sections → WordPress draft', 'arn-smart-ai-content-workspace') . '</p>';
        }
        echo '<nav class="arnsmtaicw-nav" aria-label="' . esc_attr__('Workspace navigation', 'arn-smart-ai-content-workspace') . '">';
        $tabs = [
            '' => __('Workspaces', 'arn-smart-ai-content-workspace'),
            'settings' => __('AI settings', 'arn-smart-ai-content-workspace'),
            'about' => __('About Contix', 'arn-smart-ai-content-workspace'),
        ];
        foreach ($tabs as $key => $label) {
            echo '<a href="' . esc_url(self::url($key === '' ? [] : ['tab' => $key])) . '"' . ($key === $tab ? ' aria-current="page"' : '') . '>' . esc_html($label) . '</a>';
        }
        echo '</nav>';

        $notice = get_transient('arnsmtaicw_notice_' . get_current_user_id());
        if (is_array($notice)) {
            delete_transient('arnsmtaicw_notice_' . get_current_user_id());
            echo '<div class="notice notice-' . ($notice['type'] === 'success' ? 'success' : 'error') . '" role="status">';
            echo '<p>' . esc_html($notice['message']) . '</p>';
            echo '</div>';
        }

        $workspace = absint(self::query_arg('workspace'));
        if ($tab === 'settings') {
            $this->settings();
        } elseif ($tab === 'about') {
            ARNSMTAICW_About::render();
        } elseif ($workspace) {
            try {
                $this->workspace($workspace);
            } catch (Throwable $e) {
                echo '<p role="alert">' . esc_html__('The workspace was not found or you do not have access to it.', 'arn-smart-ai-content-workspace') . '</p>';
            }
        } else {
            $this->index();
        }
        echo '</div>';
    }

    private function settings(): void {
        $s = ARNSMTAICW_Settings::get();
        echo '<section class="arnsmtaicw-card">';
        echo '<h2>' . esc_html__('AI connection', 'arn-smart-ai-content-workspace') . '</h2>';
        echo '<p>' . esc_html__('The plugin is free; API usage with the selected provider may be paid. Requests are sent only when you start a stage.', 'arn-smart-ai-content-workspace') . '</p>';
        echo '<p>' . esc_html__('The AI provider, API key, model and monthly limits are set for all ARN Free plugins under Settings → ARN Free AI. Choose a model that supports JSON object output.', 'arn-smart-ai-content-workspace') . '</p>';
        if (ARNSmart_Free_AI::ready('text', 'contix')) {
            echo '<p>' . esc_html__('AI is set up for text work.', 'arn-smart-ai-content-workspace') . '</p>';
        } else {
            echo '<p>' . esc_html__('AI is not ready for this plugin yet: choose a provider, enter your API key and allow this plugin under Settings → ARN Free AI.', 'arn-smart-ai-content-workspace') . '</p>';
        }
        echo '<p><a class="button" href="' . esc_url(arnsmart_free_ai_url()) . '">' . esc_html__('Open ARN Free AI settings', 'arn-smart-ai-content-workspace') . '</a></p>';
        self::form('settings');

        $checkboxes = [
            'consent' => __('I agree that the topic, audience, source notes and generated sections are sent to the selected AI provider.', 'arn-smart-ai-content-workspace'),
            'purge' => __('Remove settings and workspace records when the plugin is deleted; keep WordPress drafts. ARN Free AI settings and usage are removed too when no other ARN Free plugin uses them.', 'arn-smart-ai-content-workspace'),
        ];
        foreach ($checkboxes as $key => $label) {
            echo '<label class="arnsmtaicw-check">';
            echo '<input type="checkbox" name="' . esc_attr($key) . '" value="1"' . checked(!empty($s[$key]), true, false) . '> ' . esc_html($label);
            echo '</label>';
        }

        echo '<p>' . esc_html__('Do not put confidential or personal data, or data you are not authorized to share, in the source notes.', 'arn-smart-ai-content-workspace') . '</p>';
        echo '<p>' . esc_html__('The data is sent only to the provider chosen under Settings → ARN Free AI, under that provider\'s terms and privacy policy.', 'arn-smart-ai-content-workspace') . '</p>';
        self::button(__('Save settings', 'arn-smart-ai-content-workspace'));
        echo '</section>';
    }

    private function index(): void {
        echo '<section class="arnsmtaicw-card">';
        echo '<h2>' . esc_html__('New workspace', 'arn-smart-ai-content-workspace') . '</h2>';
        echo '<p>' . esc_html__('Research is based on the source notes you provide. There is no automatic web browsing and no claim of verified sources.', 'arn-smart-ai-content-workspace') . '</p>';
        self::form('create');
        self::field('topic', __('Topic / keyword', 'arn-smart-ai-content-workspace'), '', false, 250, true);
        self::field('audience', __('Target audience', 'arn-smart-ai-content-workspace'), '', false, 500);
        self::field('goal', __('Content goal and search intent', 'arn-smart-ai-content-workspace'), '', false, 800);
        self::field('language', __('Content language', 'arn-smart-ai-content-workspace'), __('English', 'arn-smart-ai-content-workspace'), false, 80, true);
        self::field('region', __('Target region', 'arn-smart-ai-content-workspace'), '', false, 120);
        self::field('notes', __('Source notes, links and editorial guidelines', 'arn-smart-ai-content-workspace'), '', true, 18000);
        self::button(__('Create workspace', 'arn-smart-ai-content-workspace'));
        echo '</section>';

        $page = max(1, absint(self::query_arg('paged')));
        // The list shows titles only, so the large workspace state meta is not loaded.
        $query = new WP_Query([
            'post_type' => ARNSMTAICW_Workflow::TYPE,
            'post_status' => 'private',
            'posts_per_page' => 20,
            'paged' => $page,
            'orderby' => 'ID',
            'order' => 'DESC',
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
        echo '<section class="arnsmtaicw-card">';
        echo '<h2>' . esc_html__('Workspaces', 'arn-smart-ai-content-workspace') . '</h2>';
        echo '<ul class="arnsmtaicw-list">';
        foreach ($query->posts as $post) {
            echo '<li><a href="' . esc_url(self::url(['workspace' => $post->ID])) . '" dir="auto">' . esc_html($post->post_title) . '</a></li>';
        }
        if (!$query->posts) {
            echo '<li>' . esc_html__('No workspaces yet.', 'arn-smart-ai-content-workspace') . '</li>';
        }
        echo '</ul>';
        if ($page > 1) {
            echo '<a href="' . esc_url(self::url(['paged' => $page - 1])) . '">' . esc_html__('Previous page', 'arn-smart-ai-content-workspace') . '</a> ';
        }
        if ($page < $query->max_num_pages) {
            echo '<a href="' . esc_url(self::url(['paged' => $page + 1])) . '">' . esc_html__('Next page', 'arn-smart-ai-content-workspace') . '</a>';
        }
        echo '</section>';
    }

    private function workspace(int $id): void {
        $s = (new ARNSMTAICW_Workflow())->read($id);
        echo '<section class="arnsmtaicw-card">';
        echo '<h2 dir="auto">' . esc_html($s['brief']['topic']) . '</h2>';
        $details = [$s['brief']['language']];
        if ($s['provider'] !== '') {
            // The provider and model of the last successful stage; a new workspace has none yet.
            $details[] = $s['provider'] . ' / ' . $s['model'];
        }
        echo '<p>' . esc_html(implode(' · ', $details)) . '</p>';
        $progress = sprintf(
            /* translators: 1: number of written sections, 2: number of planned sections, 3: total tokens used by successful stages. */
            __('Completed sections: %1$d / %2$d · Total tokens of successful stages: %3$d', 'arn-smart-ai-content-workspace'),
            count($s['sections']),
            count($s['plan']['sections'] ?? []),
            $s['tokens']
        );
        echo '<p>' . esc_html($progress) . '</p>';
        echo '<details>';
        echo '<summary>' . esc_html__('Topic and source notes', 'arn-smart-ai-content-workspace') . '</summary>';
        echo '<pre class="arnsmtaicw-notes" dir="auto">' . esc_html($s['brief']['notes']) . '</pre>';
        echo '</details>';

        if ($s['research']) {
            echo '<h3>' . esc_html__('Research summary — not yet verified', 'arn-smart-ai-content-workspace') . '</h3>';
            echo '<p dir="auto">' . esc_html($s['research']['summary']) . '</p>';
            $lists = [
                'questions' => __('Questions to answer', 'arn-smart-ai-content-workspace'),
                'concepts' => __('Concepts', 'arn-smart-ai-content-workspace'),
                'gaps' => __('Evidence and information gaps', 'arn-smart-ai-content-workspace'),
            ];
            foreach ($lists as $key => $label) {
                echo '<h4>' . esc_html($label) . '</h4>';
                echo '<ul>';
                foreach ($s['research'][$key] as $line) {
                    echo '<li dir="auto">' . esc_html($line) . '</li>';
                }
                echo '</ul>';
            }
        }

        if ($s['plan']) {
            echo '<h3 dir="auto">' . esc_html($s['plan']['title']) . '</h3>';
            echo '<div class="arnsmtaicw-preview" dir="auto">' . wp_kses_post($s['plan']['intro']) . '</div>';
            echo '<ol>';
            foreach ($s['plan']['sections'] as $i => $section) {
                echo '<li dir="auto">' . esc_html($section['heading']) . ' — ' . esc_html($section['brief']) . (isset($s['sections'][$i]) ? ' ✓' : '') . '</li>';
            }
            echo '</ol>';
        }

        if ($s['stage'] === 'brief') {
            self::form('research', $id);
            self::button(__('Create research summary', 'arn-smart-ai-content-workspace'));
        } elseif ($s['stage'] === 'research') {
            echo '<h3>' . esc_html__('Complete your notes', 'arn-smart-ai-content-workspace') . '</h3>';
            echo '<p>' . esc_html__('Add what you know about the gaps above. The plan and the sections are written from these notes.', 'arn-smart-ai-content-workspace') . '</p>';
            self::edit_form('notes', $id, $s);
            self::field('notes', __('Source notes, links and editorial guidelines', 'arn-smart-ai-content-workspace'), $s['brief']['notes'], true, 18000);
            self::edit_buttons(__('Create content plan', 'arn-smart-ai-content-workspace'));
        }

        foreach ($s['sections'] as $i => $html) {
            echo '<details class="arnsmtaicw-section">';
            echo '<summary dir="auto">' . esc_html($s['plan']['sections'][$i]['heading']) . '</summary>';
            echo '<div class="arnsmtaicw-preview" dir="auto">' . wp_kses_post($html) . '</div>';
            echo '</details>';
        }

        if ($s['stage'] === 'writing') {
            echo '<h3>' . esc_html__('Edit the plan and the text', 'arn-smart-ai-content-workspace') . '</h3>';
            echo '<p>' . esc_html__('The next section is written from your version. To remove an unwritten section, clear its heading and instructions.', 'arn-smart-ai-content-workspace') . '</p>';
            $this->text_form($id, $s);
        } elseif ($s['stage'] === 'ready') {
            echo '<h3>' . esc_html__('Review the draft', 'arn-smart-ai-content-workspace') . '</h3>';
            echo '<p>' . esc_html__('AI output can contain mistakes. Have a person review the sources and the text. This plugin does not verify or publish content.', 'arn-smart-ai-content-workspace') . '</p>';
            $this->text_form($id, $s);
            self::form('draft', $id);
            self::button(__('Save as WordPress draft', 'arn-smart-ai-content-workspace'));
        } elseif ($s['stage'] === 'saved') {
            $post = get_post((int) $s['draft_id']);
            echo '<p>' . esc_html__('The workflow ends here. Post-draft operations are not included in this plugin.', 'arn-smart-ai-content-workspace') . '</p>';
            if ($post && $post->post_status === 'draft' && current_user_can('edit_post', $post->ID)) {
                echo '<a class="button" href="' . esc_url(get_edit_post_link($post->ID, 'raw')) . '">' . esc_html__('Open WordPress draft', 'arn-smart-ai-content-workspace') . '</a>';
            }
        }

        echo '<details class="arnsmtaicw-section">';
        echo '<summary>' . esc_html__('Remove workspace record', 'arn-smart-ai-content-workspace') . '</summary>';
        self::form('delete', $id);
        echo '<label class="arnsmtaicw-check">';
        echo '<input type="checkbox" name="confirm_delete" value="1" required> ';
        echo esc_html__('I confirm the permanent deletion of this workspace record and its research notes. The WordPress draft will be kept.', 'arn-smart-ai-content-workspace');
        echo '</label>';
        self::button(__('Delete workspace record', 'arn-smart-ai-content-workspace'));
        echo '</details>';
        echo '</section>';
    }

    /**
     * The form with the plan and the written sections, before every next section and at the end.
     */
    private function text_form(int $id, array $s): void {
        self::edit_form('edit', $id, $s);
        self::field('title', __('Title', 'arn-smart-ai-content-workspace'), $s['plan']['title'], false, 250, true);
        self::field('intro', __('Introduction (HTML)', 'arn-smart-ai-content-workspace'), $s['plan']['intro'], true, 24000, true);

        $written = count($s['sections']);
        foreach ($s['plan']['sections'] as $i => $section) {
            /* translators: %d: section number. */
            self::field('headings[' . $i . ']', sprintf(__('Section %d heading', 'arn-smart-ai-content-workspace'), $i + 1), $section['heading'], false, 250, $i < $written);
            if ($i < $written) {
                self::field('sections[' . $i . ']', $section['heading'] . ' (HTML)', $s['sections'][$i], true, 24000, true);
            } else {
                self::field('briefs[' . $i . ']', __('Writing instructions', 'arn-smart-ai-content-workspace'), $section['brief'], true, 2000);
            }
        }
        $new = count($s['plan']['sections']);
        if ($new < 8) {
            self::field('headings[' . $new . ']', __('New section heading (optional)', 'arn-smart-ai-content-workspace'), '', false, 250);
            self::field('briefs[' . $new . ']', __('Writing instructions', 'arn-smart-ai-content-workspace'), '', true, 2000);
        }
        self::edit_buttons($s['stage'] === 'writing' ? __('Write next section', 'arn-smart-ai-content-workspace') : '');
    }
}
