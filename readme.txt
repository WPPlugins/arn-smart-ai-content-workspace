=== Contix AI Content Workspace – From Notes to Draft ===
Contributors: arnsmart
Tags: ai writer, ai content, content planning, blog post, writing assistant
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn your own notes into a blog post: see what is missing, edit the plan and each section before the next is written, and save a draft.

== Description ==

**Contix** is for people who already have something to say: notes from a job, a test, a trip or an opinion. It does not start from a keyword and hand you a finished article. First it reads your notes and lists the information they do not give, so you can add it. Then it suggests a plan you can change, and writes one section at a time. Edit a section, and the next one is written to follow your version, not the AI's. The result is a WordPress draft; the plugin never publishes or schedules anything.

This plugin does not browse the web or verify sources. Research is an AI-assisted synthesis of your notes and the model's knowledge, marked unverified. AI can make mistakes; human fact-checking is required.

= ✨ Why Contix? =

* **You steer while it writes** - after the research, the plan and every section the plugin stops. Change what you want; the next step works from your version.
* **Gaps before writing** - you see what your notes leave open while you can still add it.
* **Step by step** - research, plan and each section are separate AI requests you start yourself.
* **Draft only** - the plugin creates a WordPress draft and stops there.
* **Nothing is lost** - every successful stage is saved; a failed request keeps the earlier stages.
* **Admin-only and light** - its screens and stylesheet load only in wp-admin, nothing is added to your public pages, and this plugin schedules no background jobs.
* **No ARN server, no license** - requests go only to the AI provider you choose.

= ✍️ From topic brief to WordPress draft =

* **Topic brief:** topic, audience, goal, content language, target region, source notes and editorial guidelines.
* **Research summary:** questions to answer, key concepts, and evidence and information gaps. Complete your notes before the plan is made.
* **Content plan:** a title, an introduction and 2 to 8 sections, each with a heading and writing instructions. Change, add or remove sections until they are written.
* **Section-by-section writing:** each section follows the plan and the full text of the earlier sections, with your changes in it.
* **Your view stays yours:** for an opinion or a personal piece, the AI follows the view and the tone you describe.
* **Review and edit:** change the title, the introduction, the headings and every section before saving. A save from an older browser tab is refused instead of overwriting newer text.
* **Save as WordPress draft:** saving again returns to the same draft and never overwrites what you changed there.

= 🤖 AI providers =

The AI connection is set up once on **Settings → ARN Free AI**, the shared AI screen of ARN Free plugins.

* **WordPress AI first:** on WordPress 7.0 or later the plugin uses WordPress's own AI Client and the provider connected under Settings → Connectors by default.
* **Direct providers (optional):** OpenAI, Anthropic Claude, Google Gemini, DeepSeek, Kimi (Moonshot AI), xAI Grok, Mistral or an OpenAI-compatible HTTPS endpoint, with your own API key.
* **Cost control:** token prices, usage history and monthly limits in one place; the connection can be switched off per plugin.
* **Explicit consent:** AI requests stay off until an administrator agrees under AI Content Workspace → AI settings.

= ⭐ Go further with ARN Smart Contix =

[ARN Smart Contix](https://arnsmart.com/contix/) is a separate product for sites that need more: source pages compared with the article, project and brand memory, content analysis, SEO fields and campaigns.
This plugin stays free and works fully without it.

= 🔗 More from ARN Smart =

Free on WordPress.org, usable alone or together:

* **[Vendix Site Utilities](https://wordpress.org/plugins/arn-smart-site-utilities-for-elementor/)** - Elementor widgets, header & footer builder, SEO and schema.
* **[Visioix Visitor Intent](https://wordpress.org/plugins/arn-smart-visitor-intent/)** - visitor-intent capture, triggers, analytics and contact actions.
* **[WebPix Image Optimizer](https://wordpress.org/plugins/arn-smart-image-optimizer/)** - local WebP and AVIF image optimization.
* **[Clonex Duplicate Post & Page](https://wordpress.org/plugins/arn-smart-content-toolkit/)** - controlled draft preparation, duplication and find and replace.
* **[Linkix URL Manager](https://wordpress.org/plugins/arnsmart-url-manager/)** - short links, redirects, QR codes and local analytics.
* **[DualFix Database Cleanup](https://wordpress.org/plugins/arn-smart-cleanup-and-recovery/)** - database cleanup with preview and recovery.

== Installation ==

1. Go to **Plugins → Add Plugin**, search for **Contix AI Content Workspace – From Notes to Draft**, then install and activate it.
2. Open **Settings → ARN Free AI**. On WordPress 7.0 or later, connect a provider under **Settings → Connectors**. Before WordPress 7.0, or if you prefer it, choose **Direct provider** and enter your own API key and a model that supports JSON output. Click **Test connection** and save.
3. Open **AI Content Workspace → AI settings**, read the service disclosure and enable consent.
4. Create a workspace with a topic and your notes, then click **Create research summary**.
5. Read the gaps, complete your notes and click **Create content plan**.
6. Change the plan if you like and click **Write next section**. Edit the section and click again until the text is complete.
7. Review the whole text, then click **Save as WordPress draft**.

== Frequently Asked Questions ==

= Do I need ARN Smart Contix or a license key? =

No. This plugin is free and works on its own; you only need your own AI provider. It can run next to ARN Smart Contix and does not read or change its data.

= Does it work on WordPress Multisite? =

Yes. Each site keeps its own workspaces, AI settings and uninstall choice. A Super Admin can share one AI connection with chosen sites; those sites never see the API key.

= What happens to my data when I delete the plugin? =

Nothing is removed unless the uninstall cleanup option is on under AI Content Workspace → AI settings. With it on, the plugin's settings and workspaces are removed and your WordPress drafts are kept. The shared ARN Free AI settings, API keys and usage history are removed too, but only when no other installed ARN Free plugin still uses them.

= Which languages can it write in? =

The language you enter in the Content language field, as far as your AI model supports it. The plugin interface is translated into 11 languages.

= Who can use the workspace? =

Administrators only. The plugin adds no roles or capabilities.

== Screenshots ==

1. New workspace: the topic, the audience and your own notes.
2. The gaps in your notes: see what is missing and add it before the plan is made.
3. The plan: change the title, headings and instructions, or add and remove sections.
4. Section by section: edit a written section, then write the next one from your version.
5. Review: read and change the whole text before you save it.
6. The result: a WordPress draft in the editor. Nothing is published automatically.
7. Settings → ARN Free AI: WordPress AI or your own provider, usage and monthly limits.
8. About Contix: reviews, support and other ARN Smart products.

== External services ==

This plugin does not contact any ARN server. AI features are off until a site administrator enables the external-service consent under AI Content Workspace > AI settings. The plugin is free; provider API usage may cost money.

On WordPress 7.0 or later the plugin uses WordPress AI by default: requests go through the provider connected in WordPress (Settings > Connectors) under that provider's terms. On a multisite network a Super Admin can share one connection with chosen sites. Optionally, an administrator can choose a direct provider under Settings > ARN Free AI and enter their own API key; then the plugin sends the text needed for the requested task to that provider only, at the moment the task runs. The API key is stored encrypted in the WordPress database. No data is sent to any other provider.

Requests are sent only when an administrator clicks Create research summary, Create content plan or Write next section with the consent enabled, or clicks "Test connection" (a fixed test prompt, no site content) or "Load models" (the provider's model list) under Settings > ARN Free AI. Sent data: topic, audience, goal, language, region, source and editorial notes, the research summary, the plan, previous draft sections and the current date. No images are sent. Nothing is sent on activation, page view or cron. The API key is sent only in the request headers to the chosen provider, never in URLs or front-end HTML. Keys are encrypted with authenticated AES-256-GCM using a random key created for the site on the first saved key; changing the WordPress security keys does not affect saved API keys. A key can also be set in wp-config.php with an ARNSMART_FREE_AI_<PROVIDER>_KEY constant (for example ARNSMART_FREE_AI_OPENAI_KEY). On a multisite network these constants are used only by the connection a Super Admin shares. For an OpenAI-compatible endpoint, add its address there too, as ARNSMART_FREE_AI_COMPATIBLE_ENDPOINT; the key is used only with that address.

- OpenAI: https://openai.com/policies/terms-of-use , https://openai.com/policies/privacy-policy
- Anthropic (Claude): https://www.anthropic.com/legal/commercial-terms , https://www.anthropic.com/legal/privacy
- Google Gemini: https://ai.google.dev/gemini-api/terms , https://policies.google.com/privacy
- DeepSeek: https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html , https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html
- Moonshot AI (Kimi): https://platform.kimi.ai/docs/agreement/modeluse , https://platform.kimi.ai/docs/agreement/userprivacy
- xAI (Grok): https://x.ai/legal/terms-of-service , https://x.ai/legal/privacy-policy
- Mistral AI: https://legal.mistral.ai/terms , https://legal.mistral.ai/terms/privacy-policy
- OpenAI-compatible endpoint: requests go to the address the administrator enters; that service's own terms apply.

= Stored data =

The plugin keeps its settings in the arnsmtaicw_settings option and each workspace in a private arnsmtaicw_work post (post meta _arnsmtaicw_state). A draft it creates carries the ID of its workspace (post meta _arnsmtaicw_workspace_id). Locks and notices named arnsmtaicw_* are temporary.

The bundled ARN Free AI module keeps its settings in the arnsmart_free_ai_settings, arnsmart_free_ai_schema and arnsmart_free_ai_legacy options, the site's encryption key in the arnsmart_free_ai_vault_key option and daily AI usage totals (no prompts, answers or keys) in the {prefix}arnsmart_free_ai_usage table. A connection shared on a multisite network is stored encrypted in the arnsmart_free_ai_network network option, with its key in the main site's arnsmart_free_ai_network_vault_key option. If another ARN Free plugin offers AI agent abilities and an administrator turns them on, the module also keeps a call log and pending changes for 30 days in the {prefix}arnsmart_free_ai_ability_log and {prefix}arnsmart_free_ai_changes tables; this plugin offers none.

Do not send personal, confidential or third-party data without authority.

== Upgrade Notice ==

= 1.0.0 =
First release.

== Changelog ==

= 1.0.0 =
* First release.
* AI writing in stages: topic brief, research summary, content plan, section-by-section writing, review and WordPress draft. You can complete the notes, change the plan and edit each section before the next step. Every successful stage is saved; nothing is published automatically.
* AI through WordPress AI (Settings → Connectors) on WordPress 7.0 or later, or through a direct provider with your own API key, stored encrypted.
* Translations for German, Spanish, French, Italian, Japanese, Dutch, Polish, Brazilian Portuguese, Russian, Turkish and Arabic. A site or user set to another variant of one of these languages, such as Portuguese (Portugal) or Spanish (Mexico), sees the same translation instead of English.
* An About Contix screen links to reviews, support, Contix Pro and other ARN Smart products for WordPress. It loads nothing from another server.
* One row in Tools → Site Health compares the server settings with the minimum values ARN Smart plugins need. It reads settings only.
