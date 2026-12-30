<?php
/**
 * Settings → ARN Free AI screen, and Network Admin → Settings → ARN Free AI (1.0.8).
 *
 * Returns the function that draws the screen; ARNSmart_Free_AI_Admin::render() and render_network() call it with
 * the settings, providers, registered plugins, notice and scope. Every variable of the screen
 * stays inside that function. No saved key or ciphertext is ever printed.
 *
 * Scopes: "site" (the site's own connection), "shared" (a site that uses the network's connection: the connection,
 * prices and limits are read-only, only the "AI allowed" switches are saved) and "network" (the network's connection
 * and the sites it is given to; no usage and no plugin list, which stay per site).
 *
 * @package ARNSmart_Free_AI
 */

defined( 'ABSPATH' ) || exit;

return static function ( $arnsmart_free_ai_settings, $arnsmart_free_ai_providers, $arnsmart_free_ai_products, $arnsmart_free_ai_notice, $arnsmart_free_ai_scope = 'site' ) {
	$arnsmart_free_ai_caps    = array(
		'yes'   => __( 'Text + Image', 'arn-smart-ai-content-workspace' ),
		'no'    => __( 'Text only', 'arn-smart-ai-content-workspace' ),
		'model' => __( 'Text + Image on some models', 'arn-smart-ai-content-workspace' ),
	);
	$arnsmart_free_ai_sources = array(
		'saved'      => __( 'Key saved', 'arn-smart-ai-content-workspace' ),
		'none'       => __( 'No key yet', 'arn-smart-ai-content-workspace' ),
		'constant'   => __( 'Key from wp-config.php', 'arn-smart-ai-content-workspace' ),
		'unreadable' => __( 'Key cannot be read — enter it again', 'arn-smart-ai-content-workspace' ),
	);
	$arnsmart_free_ai_engine  = ARNSmart_Free_AI::engine( $arnsmart_free_ai_settings );
	$arnsmart_free_ai_wp      = ARNSmart_Free_AI_WordPress::available();
	$arnsmart_free_ai_runner  = basename( dirname( __DIR__, 2 ) );
	$arnsmart_free_ai_network = 'network' === $arnsmart_free_ai_scope;
	$arnsmart_free_ai_shared  = 'shared' === $arnsmart_free_ai_scope;
	$arnsmart_free_ai_action  = $arnsmart_free_ai_network ? 'arnsmart_free_ai_network_save' : 'arnsmart_free_ai_save';

	$arnsmart_free_ai_money = static function ( $usd ) {
		$usd = (float) $usd;

		return '$' . number_format_i18n( $usd, $usd > 0 && $usd < 0.01 ? 4 : 2 );
	};

	$arnsmart_free_ai_features = array(
		'test'     => __( 'Connection tests', 'arn-smart-ai-content-workspace' ),
		'imported' => __( 'Imported from the plugin', 'arn-smart-ai-content-workspace' ),
		'other'    => __( 'Other', 'arn-smart-ai-content-workspace' ),
	);
	foreach ( $arnsmart_free_ai_products as $arnsmart_free_ai_product ) {
		foreach ( $arnsmart_free_ai_product['features'] as $arnsmart_free_ai_feature => $arnsmart_free_ai_label ) {
			$arnsmart_free_ai_features[ sanitize_key( $arnsmart_free_ai_feature ) ] = (string) $arnsmart_free_ai_label;
		}
	}

	// A shared site lists only the prices the network entered; the network screen has no usage of its own to list.
	$arnsmart_free_ai_pairs = array_keys( (array) $arnsmart_free_ai_settings['prices'] );
	if ( ! $arnsmart_free_ai_shared ) {
		foreach ( $arnsmart_free_ai_providers as $arnsmart_free_ai_id => $arnsmart_free_ai_info ) {
			$arnsmart_free_ai_config = (array) ( $arnsmart_free_ai_settings['providers'][ $arnsmart_free_ai_id ] ?? array() );
			$arnsmart_free_ai_used   = 'none' !== ARNSmart_Free_AI_Vault::key_source( $arnsmart_free_ai_id, $arnsmart_free_ai_settings )
				|| $arnsmart_free_ai_id === $arnsmart_free_ai_settings['text_provider']
				|| $arnsmart_free_ai_id === $arnsmart_free_ai_settings['image_provider'];
			foreach ( array( 'model', 'image_model' ) as $arnsmart_free_ai_field ) {
				if ( $arnsmart_free_ai_used && ! empty( $arnsmart_free_ai_config[ $arnsmart_free_ai_field ] ) ) {
					$arnsmart_free_ai_pairs[] = $arnsmart_free_ai_id . ':' . $arnsmart_free_ai_config[ $arnsmart_free_ai_field ];
				}
			}
		}
	}
	if ( 'site' === $arnsmart_free_ai_scope ) {
		$arnsmart_free_ai_pairs = array_merge( $arnsmart_free_ai_pairs, ARNSmart_Free_AI_Usage::recent_models() );
	}
	$arnsmart_free_ai_pairs = array_unique( $arnsmart_free_ai_pairs );
	sort( $arnsmart_free_ai_pairs );

	// The monthly limit fields of the site screen and the network screen.
	$arnsmart_free_ai_limit_fields = static function () use ( $arnsmart_free_ai_settings ) {
		?>
		<p class="arn-free-ai__limits">
			<label>
				<?php esc_html_e( 'Tokens per month', 'arn-smart-ai-content-workspace' ); ?>
				<input type="text" inputmode="numeric" class="small-text" name="arnsmart_free_ai[limits][tokens]" value="<?php echo esc_attr( $arnsmart_free_ai_settings['limits']['tokens'] ? (string) $arnsmart_free_ai_settings['limits']['tokens'] : '' ); ?>" placeholder="500000">
			</label>
			<label>
				<?php esc_html_e( 'US dollars per month', 'arn-smart-ai-content-workspace' ); ?>
				<input type="text" inputmode="decimal" class="small-text" name="arnsmart_free_ai[limits][usd]" value="<?php echo esc_attr( $arnsmart_free_ai_settings['limits']['usd'] ? (string) $arnsmart_free_ai_settings['limits']['usd'] : '' ); ?>" placeholder="5">
			</label>
		</p>
		<?php
	};

	$arnsmart_free_ai_table = static function ( array $rows, callable $name ) use ( $arnsmart_free_ai_money ) {
		?>
		<table class="widefat striped arn-free-ai__table">
			<thead>
				<tr>
					<th scope="col"></th>
					<th scope="col"><?php esc_html_e( 'Requests', 'arn-smart-ai-content-workspace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Failed', 'arn-smart-ai-content-workspace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Input tokens', 'arn-smart-ai-content-workspace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Output tokens', 'arn-smart-ai-content-workspace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Cost', 'arn-smart-ai-content-workspace' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $name( $row['label'] ) ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $row['requests'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['failed'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['input_tokens'] ) ); ?></td>
						<td>
							<?php echo esc_html( number_format_i18n( $row['output_tokens'] ) ); ?>
							<?php if ( $row['estimated'] ) : ?>
								<small><?php esc_html_e( '(part estimated)', 'arn-smart-ai-content-workspace' ); ?></small>
							<?php endif; ?>
						</td>
						<td>
							<?php
							if ( ! $row['priced'] ) {
								echo '—';
							} else {
								echo esc_html( '≈' . $arnsmart_free_ai_money( $row['cost'] ) . ( $row['priced'] < $row['requests'] ? ' *' : '' ) );
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	};
	?>
	<div class="wrap arn-free-ai">
		<h1>ARN Free AI</h1>
		<?php if ( $arnsmart_free_ai_shared ) : ?>
			<div class="notice notice-info">
				<p><?php esc_html_e( 'This site uses the AI connection of the network administrator.', 'arn-smart-ai-content-workspace' ); ?></p>
				<?php if ( current_user_can( 'manage_network_options' ) ) : ?>
					<p><a href="<?php echo esc_url( ARNSmart_Free_AI_Admin::network_url() ); ?>"><?php esc_html_e( 'Manage the network AI connection', 'arn-smart-ai-content-workspace' ); ?></a></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $arnsmart_free_ai_network ) : ?>
			<p class="arn-free-ai__intro"><?php esc_html_e( 'One AI connection that you can give to chosen sites of this network. Those sites use it for their ARN Free plugins; their administrators see it read-only and never see the API keys. Other sites keep their own AI settings. Nothing is sent to ARN.', 'arn-smart-ai-content-workspace' ); ?></p>
		<?php else : ?>
			<p class="arn-free-ai__intro"><?php esc_html_e( 'One AI connection for the ARN Free plugins on this site. Requests go only to the AI provider you choose here, with your own API key. Nothing is sent to ARN.', 'arn-smart-ai-content-workspace' ); ?></p>
		<?php endif; ?>

		<?php $arnsmart_free_ai_message = ARNSmart_Free_AI_Admin::notice( $arnsmart_free_ai_notice ); ?>
		<?php if ( $arnsmart_free_ai_message ) : ?>
			<div class="notice notice-<?php echo esc_attr( $arnsmart_free_ai_message[0] ); ?>"><p><?php echo esc_html( $arnsmart_free_ai_message[1] ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! $arnsmart_free_ai_shared && ! ARNSmart_Free_AI_Vault::available() ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'This server cannot encrypt API keys (OpenSSL with AES-256-GCM is missing), so keys cannot be saved here. Put the key in wp-config.php instead, for example define( \'ARNSMART_FREE_AI_OPENAI_KEY\', \'…\' );', 'arn-smart-ai-content-workspace' ); ?></p></div>
		<?php endif; ?>

		<?php foreach ( $arnsmart_free_ai_products as $arnsmart_free_ai_product_id => $arnsmart_free_ai_product ) : ?>
			<?php
			$arnsmart_free_ai_migrated = (array) ( $arnsmart_free_ai_settings['migrated'][ $arnsmart_free_ai_product_id ] ?? array() );
			$arnsmart_free_ai_state    = (string) ( $arnsmart_free_ai_migrated['state'] ?? '' );
			?>
			<?php if ( 'conflict' === $arnsmart_free_ai_state ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: plugin name, 2: provider names. */
								__( '%1$s had its own API key for %2$s, but ARN Free AI already had a different key saved, so the saved key was kept. The plugin still stores its old key. If you want to use that key, enter it below and save. Then remove the old settings of the plugin.', 'arn-smart-ai-content-workspace' ),
								$arnsmart_free_ai_product['label'],
								implode(
									', ',
									array_map(
										static function ( $provider ) use ( $arnsmart_free_ai_providers ) {
											return $arnsmart_free_ai_providers[ $provider ]['label'] ?? (string) $provider;
										},
										(array) ( $arnsmart_free_ai_migrated['conflicts'] ?? array() )
									)
								)
							)
						);
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="arnsmart_free_ai_cleanup">
						<input type="hidden" name="product" value="<?php echo esc_attr( $arnsmart_free_ai_product_id ); ?>">
						<?php wp_nonce_field( 'arnsmart_free_ai_cleanup' ); ?>
						<p><button type="submit" class="button"><?php esc_html_e( 'Remove the old settings of the plugin', 'arn-smart-ai-content-workspace' ); ?></button></p>
					</form>
				</div>
			<?php elseif ( '' !== $arnsmart_free_ai_state && 'done' !== $arnsmart_free_ai_state ) : ?>
				<div class="notice notice-info">
					<p>
						<?php
						/* translators: %s: plugin name. */
						echo esc_html( sprintf( __( 'Moving the old AI settings of %s is not finished yet. It continues when you open another admin page.', 'arn-smart-ai-content-workspace' ), $arnsmart_free_ai_product['label'] ) );
						?>
					</p>
				</div>
			<?php endif; ?>
			<?php foreach ( ARNSmart_Free_AI_Migration::old_constants( $arnsmart_free_ai_product_id ) as $arnsmart_free_ai_old => $arnsmart_free_ai_new ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						/* translators: 1: old constant name, 2: new constant name. */
						echo esc_html( sprintf( __( 'wp-config.php still defines %1$s. ARN Free AI does not read it. Rename it to %2$s, or remove the line and save the key below.', 'arn-smart-ai-content-workspace' ), $arnsmart_free_ai_old, $arnsmart_free_ai_new ) );
						?>
					</p>
				</div>
			<?php endforeach; ?>
		<?php endforeach; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arn-free-ai__form" data-arnsmart-free-ai-form>
			<input type="hidden" name="action" value="<?php echo esc_attr( $arnsmart_free_ai_action ); ?>">
			<input type="hidden" name="revision" value="<?php echo esc_attr( (string) $arnsmart_free_ai_settings['revision'] ); ?>" data-arnsmart-free-ai-revision>
			<?php wp_nonce_field( $arnsmart_free_ai_action ); ?>

			<?php if ( $arnsmart_free_ai_network ) : ?>
				<?php $arnsmart_free_ai_record = ARNSmart_Free_AI::network(); ?>
				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Sharing', 'arn-smart-ai-content-workspace' ); ?></h2>
					<p>
						<label>
							<input type="checkbox" name="arnsmart_free_ai[enabled]" value="1" <?php checked( $arnsmart_free_ai_record['enabled'] ); ?>>
							<?php esc_html_e( 'Share this AI connection with the sites ticked below', 'arn-smart-ai-content-workspace' ); ?>
						</label>
					</p>
					<fieldset class="arn-free-ai__sites">
						<legend><?php esc_html_e( 'Sites', 'arn-smart-ai-content-workspace' ); ?></legend>
						<?php foreach ( ARNSmart_Free_AI_Admin::network_sites() as $arnsmart_free_ai_site ) : ?>
							<label>
								<input type="checkbox" name="arnsmart_free_ai[sites][]" value="<?php echo esc_attr( (string) $arnsmart_free_ai_site->blog_id ); ?>" <?php checked( in_array( (int) $arnsmart_free_ai_site->blog_id, $arnsmart_free_ai_record['sites'], true ) ); ?>>
								<code><?php echo esc_html( $arnsmart_free_ai_site->domain . $arnsmart_free_ai_site->path ); ?></code>
							</label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Only ticked sites use this connection, and only while sharing is on. Their own AI settings are kept and used again when they leave the list. Monthly limits apply to each site\'s own usage.', 'arn-smart-ai-content-workspace' ); ?></p>
				</section>
			<?php endif; ?>

			<?php if ( $arnsmart_free_ai_shared ) : ?>
				<?php
				$arnsmart_free_ai_engines = array(
					'wordpress' => __( 'WordPress AI', 'arn-smart-ai-content-workspace' ),
					'direct'    => __( 'Direct provider', 'arn-smart-ai-content-workspace' ),
					'off'       => __( 'Off', 'arn-smart-ai-content-workspace' ),
					''          => __( 'Not set up yet', 'arn-smart-ai-content-workspace' ),
				);
				$arnsmart_free_ai_text_id  = (string) $arnsmart_free_ai_settings['text_provider'];
				$arnsmart_free_ai_image_id = in_array( (string) $arnsmart_free_ai_settings['image_provider'], array( '', 'same' ), true ) ? '' : (string) $arnsmart_free_ai_settings['image_provider'];

				// One provider of the shared connection: its name, model and where its key comes from, never the key.
				$arnsmart_free_ai_summary = static function ( $id, $field ) use ( $arnsmart_free_ai_settings, $arnsmart_free_ai_providers, $arnsmart_free_ai_sources ) {
					$config = (array) ( $arnsmart_free_ai_settings['providers'][ $id ] ?? array() );
					$model  = (string) ( $config[ $field ] ?? '' );
					if ( '' === $model ) {
						$model = (string) ( $config['model'] ?? '' );
					}
					$source = 'constant' === ARNSmart_Free_AI_Vault::key_source( $id, $arnsmart_free_ai_settings ) ? $arnsmart_free_ai_sources['constant'] : __( 'Key managed by the network', 'arn-smart-ai-content-workspace' );
					?>
					<?php echo esc_html( $arnsmart_free_ai_providers[ $id ]['label'] ?? __( 'None chosen', 'arn-smart-ai-content-workspace' ) ); ?>
					<?php if ( '' !== $model ) : ?>
						<code><?php echo esc_html( $model ); ?></code>
					<?php endif; ?>
					<?php if ( isset( $arnsmart_free_ai_providers[ $id ] ) ) : ?>
						<span class="arn-free-ai__badge"><?php echo esc_html( $source ); ?></span>
					<?php endif; ?>
					<?php
				};
				?>
				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Connection', 'arn-smart-ai-content-workspace' ); ?></h2>
					<table class="widefat striped arn-free-ai__table">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'AI engine', 'arn-smart-ai-content-workspace' ); ?></th>
								<td><?php echo esc_html( $arnsmart_free_ai_engines[ $arnsmart_free_ai_engine ] ); ?></td>
							</tr>
							<?php if ( 'wordpress' === $arnsmart_free_ai_engine ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Provider', 'arn-smart-ai-content-workspace' ); ?></th>
									<td><?php esc_html_e( 'The provider connected under Settings → Connectors of this site', 'arn-smart-ai-content-workspace' ); ?></td>
								</tr>
							<?php elseif ( 'direct' === $arnsmart_free_ai_engine ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Provider for text', 'arn-smart-ai-content-workspace' ); ?></th>
									<td><?php $arnsmart_free_ai_summary( $arnsmart_free_ai_text_id, 'model' ); ?></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Provider for images', 'arn-smart-ai-content-workspace' ); ?></th>
									<td>
										<?php if ( '' === $arnsmart_free_ai_image_id ) : ?>
											<?php esc_html_e( 'Same as text', 'arn-smart-ai-content-workspace' ); ?>
											<?php if ( '' !== (string) ( $arnsmart_free_ai_settings['providers'][ $arnsmart_free_ai_text_id ]['image_model'] ?? '' ) ) : ?>
												<code><?php echo esc_html( (string) $arnsmart_free_ai_settings['providers'][ $arnsmart_free_ai_text_id ]['image_model'] ); ?></code>
											<?php endif; ?>
										<?php else : ?>
											<?php $arnsmart_free_ai_summary( $arnsmart_free_ai_image_id, 'image_model' ); ?>
										<?php endif; ?>
									</td>
								</tr>
							<?php endif; ?>
						</tbody>
					</table>
				</section>
			<?php else : ?>
				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Connection', 'arn-smart-ai-content-workspace' ); ?></h2>
					<fieldset class="arn-free-ai__engines">
						<legend class="screen-reader-text"><?php esc_html_e( 'AI engine', 'arn-smart-ai-content-workspace' ); ?></legend>
						<?php // 1.0.7 (AI-031): WordPress AI first and recommended, the default while no engine is chosen; a direct provider is optional. ?>
						<label>
							<input type="radio" name="arnsmart_free_ai[engine]" value="wordpress" data-arnsmart-free-ai-engine <?php checked( 'wordpress', $arnsmart_free_ai_engine ); ?> <?php disabled( ! $arnsmart_free_ai_wp ); ?>>
							<?php esc_html_e( 'WordPress AI — use the provider connected under Settings → Connectors', 'arn-smart-ai-content-workspace' ); ?>
							<?php if ( $arnsmart_free_ai_wp ) : ?>
								<strong><?php esc_html_e( '(recommended)', 'arn-smart-ai-content-workspace' ); ?></strong>
							<?php else : ?>
								<span class="description"><?php esc_html_e( '(needs WordPress 7.0 or later)', 'arn-smart-ai-content-workspace' ); ?></span>
							<?php endif; ?>
						</label>
						<label>
							<input type="radio" name="arnsmart_free_ai[engine]" value="direct" data-arnsmart-free-ai-engine <?php checked( 'direct', $arnsmart_free_ai_engine ); ?>>
							<?php esc_html_e( 'Direct provider — use your own API key with one of the providers below', 'arn-smart-ai-content-workspace' ); ?>
							<span class="description"><?php esc_html_e( '(optional)', 'arn-smart-ai-content-workspace' ); ?></span>
						</label>
						<label>
							<input type="radio" name="arnsmart_free_ai[engine]" value="off" data-arnsmart-free-ai-engine <?php checked( 'off', $arnsmart_free_ai_engine ); ?>>
							<?php esc_html_e( 'Off — no AI requests are sent', 'arn-smart-ai-content-workspace' ); ?>
						</label>
					</fieldset>

					<div class="arn-free-ai__panel" data-arnsmart-free-ai-panel="wordpress">
						<p class="description"><?php esc_html_e( 'WordPress keeps the provider key under Settings → Connectors; ARN Free AI does not ask for it or store it. Usage is counted here from what WordPress reports.', 'arn-smart-ai-content-workspace' ); ?></p>
						<p class="arn-free-ai__actions" data-arnsmart-free-ai-card="wordpress">
							<button type="button" class="button button-primary" data-arnsmart-free-ai-action="test" <?php disabled( ! $arnsmart_free_ai_wp ); ?>><?php esc_html_e( 'Test connection', 'arn-smart-ai-content-workspace' ); ?></button>
							<span class="arn-free-ai__status" role="status" aria-live="polite" data-arnsmart-free-ai-status></span>
						</p>
					</div>

					<div class="arn-free-ai__panel" data-arnsmart-free-ai-panel="direct">
						<p class="arn-free-ai__choice">
							<label for="arnsmart-free-ai-text-provider"><strong><?php esc_html_e( 'Provider for text', 'arn-smart-ai-content-workspace' ); ?></strong></label>
							<select id="arnsmart-free-ai-text-provider" name="arnsmart_free_ai[text_provider]" data-arnsmart-free-ai-text>
								<option value=""><?php esc_html_e( 'Choose a provider', 'arn-smart-ai-content-workspace' ); ?></option>
								<?php foreach ( $arnsmart_free_ai_providers as $arnsmart_free_ai_id => $arnsmart_free_ai_info ) : ?>
									<option value="<?php echo esc_attr( $arnsmart_free_ai_id ); ?>" <?php selected( $arnsmart_free_ai_id, $arnsmart_free_ai_settings['text_provider'] ); ?>><?php echo esc_html( $arnsmart_free_ai_info['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<p class="arn-free-ai__choice">
							<label for="arnsmart-free-ai-image-provider"><strong><?php esc_html_e( 'Provider for images', 'arn-smart-ai-content-workspace' ); ?></strong></label>
							<select id="arnsmart-free-ai-image-provider" name="arnsmart_free_ai[image_provider]" data-arnsmart-free-ai-image>
								<option value="same"><?php esc_html_e( 'Same as text', 'arn-smart-ai-content-workspace' ); ?></option>
								<?php foreach ( $arnsmart_free_ai_providers as $arnsmart_free_ai_id => $arnsmart_free_ai_info ) : ?>
									<?php if ( 'no' !== $arnsmart_free_ai_info['image'] ) : ?>
										<option value="<?php echo esc_attr( $arnsmart_free_ai_id ); ?>" <?php selected( $arnsmart_free_ai_id, $arnsmart_free_ai_settings['image_provider'] ); ?>><?php echo esc_html( $arnsmart_free_ai_info['label'] ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
							<span class="description"><?php esc_html_e( 'Used by features that look at pictures, such as alt text. Each provider keeps its own key and model.', 'arn-smart-ai-content-workspace' ); ?></span>
						</p>

						<?php foreach ( $arnsmart_free_ai_providers as $arnsmart_free_ai_id => $arnsmart_free_ai_info ) : ?>
							<?php
							$arnsmart_free_ai_config = (array) ( $arnsmart_free_ai_settings['providers'][ $arnsmart_free_ai_id ] ?? array() );
							$arnsmart_free_ai_source = ARNSmart_Free_AI_Vault::key_source( $arnsmart_free_ai_id, $arnsmart_free_ai_settings );
							$arnsmart_free_ai_name   = 'arnsmart_free_ai[providers][' . $arnsmart_free_ai_id . ']';
							$arnsmart_free_ai_dom    = 'arnsmart-free-ai-' . $arnsmart_free_ai_id;
							?>
							<div class="arn-free-ai__card" data-arnsmart-free-ai-card="<?php echo esc_attr( $arnsmart_free_ai_id ); ?>">
								<h3>
									<?php echo esc_html( $arnsmart_free_ai_info['label'] ); ?>
									<span class="arn-free-ai__badge"><?php echo esc_html( $arnsmart_free_ai_caps[ $arnsmart_free_ai_info['image'] ] ); ?></span>
									<span class="arn-free-ai__badge arn-free-ai__badge--<?php echo esc_attr( $arnsmart_free_ai_source ); ?>" data-arnsmart-free-ai-key-badge><?php echo esc_html( $arnsmart_free_ai_sources[ $arnsmart_free_ai_source ] ); ?></span>
								</h3>

								<p>
									<label for="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-key"><?php esc_html_e( 'API key', 'arn-smart-ai-content-workspace' ); ?></label><br>
									<input type="password" class="regular-text" id="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-key" name="<?php echo esc_attr( $arnsmart_free_ai_name ); ?>[key]" value="" autocomplete="new-password" data-arnsmart-free-ai-field="key">
									<span class="description"><?php esc_html_e( 'Leave empty to keep the saved key.', 'arn-smart-ai-content-workspace' ); ?></span>
									<?php if ( '' !== $arnsmart_free_ai_info['key_url'] ) : ?>
										<a href="<?php echo esc_url( $arnsmart_free_ai_info['key_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Where do I get a key?', 'arn-smart-ai-content-workspace' ); ?></a>
									<?php endif; ?>
								</p>

								<?php if ( 'compatible' === $arnsmart_free_ai_id ) : ?>
									<p>
										<label for="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-endpoint"><?php esc_html_e( 'Endpoint', 'arn-smart-ai-content-workspace' ); ?></label><br>
										<input type="url" class="regular-text" id="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-endpoint" name="<?php echo esc_attr( $arnsmart_free_ai_name ); ?>[endpoint]" value="<?php echo esc_attr( ARNSmart_Free_AI_Vault::endpoint( $arnsmart_free_ai_settings ) ); ?>"<?php echo 'constant' === $arnsmart_free_ai_source ? ' readonly' : ''; ?> placeholder="https://example.com/v1/chat/completions" data-arnsmart-free-ai-field="endpoint">
										<span class="description"><?php esc_html_e( 'The full HTTPS chat-completions address of your service.', 'arn-smart-ai-content-workspace' ); ?></span>
										<?php if ( ARNSmart_Free_AI_Vault::endpoint_missing( $arnsmart_free_ai_settings ) ) : ?>
											<span class="description">
												<?php
												/* translators: %s: constant name. */
												echo esc_html( sprintf( __( 'To use the key in wp-config.php, add this address there too, as %s.', 'arn-smart-ai-content-workspace' ), ARNSmart_Free_AI_Vault::ENDPOINT_CONSTANT ) );
												?>
											</span>
										<?php endif; ?>
									</p>
								<?php endif; ?>

								<p>
									<label for="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-model"><?php esc_html_e( 'Model ID', 'arn-smart-ai-content-workspace' ); ?></label><br>
									<input type="text" class="regular-text" id="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-model" name="<?php echo esc_attr( $arnsmart_free_ai_name ); ?>[model]" value="<?php echo esc_attr( (string) ( $arnsmart_free_ai_config['model'] ?? '' ) ); ?>" list="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-models" autocomplete="off" data-arnsmart-free-ai-field="model">
									<datalist id="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-models" data-arnsmart-free-ai-models></datalist>
									<span class="description"><?php esc_html_e( 'Model names change often: click "Load models" to see the ones your key can use.', 'arn-smart-ai-content-workspace' ); ?></span>
								</p>

								<?php if ( 'no' !== $arnsmart_free_ai_info['image'] ) : ?>
									<p>
										<label for="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-image-model"><?php esc_html_e( 'Image model ID (optional)', 'arn-smart-ai-content-workspace' ); ?></label><br>
										<input type="text" class="regular-text" id="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-image-model" name="<?php echo esc_attr( $arnsmart_free_ai_name ); ?>[image_model]" value="<?php echo esc_attr( (string) ( $arnsmart_free_ai_config['image_model'] ?? '' ) ); ?>" list="<?php echo esc_attr( $arnsmart_free_ai_dom ); ?>-models" autocomplete="off">
										<span class="description"><?php esc_html_e( 'Leave empty to use the model above for images too.', 'arn-smart-ai-content-workspace' ); ?></span>
									</p>
								<?php endif; ?>

								<?php if ( 'model' === $arnsmart_free_ai_info['image'] ) : ?>
									<p>
										<label>
											<input type="checkbox" name="<?php echo esc_attr( $arnsmart_free_ai_name ); ?>[image_supported]" value="1" <?php checked( ! empty( $arnsmart_free_ai_config['image_supported'] ) ); ?>>
											<?php esc_html_e( 'The image model I entered can read images', 'arn-smart-ai-content-workspace' ); ?>
										</label>
									</p>
								<?php endif; ?>

								<p class="arn-free-ai__actions">
									<button type="button" class="button" data-arnsmart-free-ai-action="models"><?php esc_html_e( 'Load models', 'arn-smart-ai-content-workspace' ); ?></button>
									<button type="button" class="button button-primary" data-arnsmart-free-ai-action="test"><?php esc_html_e( 'Test connection', 'arn-smart-ai-content-workspace' ); ?></button>
									<?php if ( 'saved' === $arnsmart_free_ai_source || 'unreadable' === $arnsmart_free_ai_source ) : ?>
										<button type="button" class="button-link button-link-delete" data-arnsmart-free-ai-action="remove_key"><?php esc_html_e( 'Remove saved key', 'arn-smart-ai-content-workspace' ); ?></button>
									<?php endif; ?>
									<span class="arn-free-ai__status" role="status" aria-live="polite" data-arnsmart-free-ai-status></span>
								</p>
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<section class="arn-free-ai__section">
				<h2><?php esc_html_e( 'Prices', 'arn-smart-ai-content-workspace' ); ?></h2>
				<?php if ( $arnsmart_free_ai_shared ) : ?>
					<p class="description"><?php esc_html_e( 'Set by the network administrator (US dollars per 1 million tokens). The cost of this site\'s usage is estimated from them.', 'arn-smart-ai-content-workspace' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Optional. Copy the price of each model from the provider\'s pricing page (US dollars per 1 million tokens). Without a price, usage shows tokens only. 0 means free.', 'arn-smart-ai-content-workspace' ); ?></p>
				<?php endif; ?>
				<?php if ( $arnsmart_free_ai_pairs ) : ?>
					<table class="widefat striped arn-free-ai__table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Provider and model', 'arn-smart-ai-content-workspace' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Input $ per 1M tokens', 'arn-smart-ai-content-workspace' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Output $ per 1M tokens', 'arn-smart-ai-content-workspace' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $arnsmart_free_ai_pairs as $arnsmart_free_ai_pair ) : ?>
								<?php $arnsmart_free_ai_price = (array) ( $arnsmart_free_ai_settings['prices'][ $arnsmart_free_ai_pair ] ?? array() ); ?>
								<tr>
									<th scope="row"><code><?php echo esc_html( $arnsmart_free_ai_pair ); ?></code></th>
									<?php if ( $arnsmart_free_ai_shared ) : ?>
										<td><?php echo esc_html( '' !== (string) ( $arnsmart_free_ai_price['input'] ?? '' ) ? (string) $arnsmart_free_ai_price['input'] : '—' ); ?></td>
										<td><?php echo esc_html( '' !== (string) ( $arnsmart_free_ai_price['output'] ?? '' ) ? (string) $arnsmart_free_ai_price['output'] : '—' ); ?></td>
									<?php else : ?>
										<td><input type="text" inputmode="decimal" class="small-text" name="arnsmart_free_ai[prices][<?php echo esc_attr( $arnsmart_free_ai_pair ); ?>][input]" value="<?php echo esc_attr( (string) ( $arnsmart_free_ai_price['input'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Input price', 'arn-smart-ai-content-workspace' ); ?>"></td>
										<td><input type="text" inputmode="decimal" class="small-text" name="arnsmart_free_ai[prices][<?php echo esc_attr( $arnsmart_free_ai_pair ); ?>][output]" value="<?php echo esc_attr( (string) ( $arnsmart_free_ai_price['output'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Output price', 'arn-smart-ai-content-workspace' ); ?>"></td>
									<?php endif; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php elseif ( $arnsmart_free_ai_shared ) : ?>
					<p><?php esc_html_e( 'The network administrator has entered no prices.', 'arn-smart-ai-content-workspace' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Models appear here after you enter a model ID and save, or after the first requests.', 'arn-smart-ai-content-workspace' ); ?></p>
				<?php endif; ?>
			</section>

			<?php if ( $arnsmart_free_ai_network ) : ?>
				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Monthly limit', 'arn-smart-ai-content-workspace' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Optional. Each site that uses this connection gets this limit for its own usage of the month: when either limit is reached on a site, that site sends no new AI request until next month. Requests sent at the same moment can go slightly over. Leave empty for no limit.', 'arn-smart-ai-content-workspace' ); ?></p>
					<?php $arnsmart_free_ai_limit_fields(); ?>
				</section>
			<?php else : ?>
				<?php
				// The site's own usage, also on a site that uses the network's connection; the limits may be the network's.
				$arnsmart_free_ai_month = ARNSmart_Free_AI_Usage::totals( wp_date( 'Y-m-01' ), wp_date( 'Y-m-t' ) );
				$arnsmart_free_ai_limit = ARNSmart_Free_AI_Usage::limit_error( $arnsmart_free_ai_settings );
				?>
				<section class="arn-free-ai__section" data-arnsmart-free-ai-usage>
					<h2><?php esc_html_e( 'Usage and limits', 'arn-smart-ai-content-workspace' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Counted from every request the ARN Free plugins send. Token numbers come from the provider; when it reports none they are estimated from the text length. Cost is an estimate from the prices above; your provider bill is the final word.', 'arn-smart-ai-content-workspace' ); ?></p>
					<div class="arn-free-ai__metrics">
						<div><strong data-arnsmart-free-ai-empty="<?php echo esc_attr( number_format_i18n( 0 ) ); ?>"><?php echo esc_html( number_format_i18n( $arnsmart_free_ai_month['requests'] ) ); ?></strong><span><?php esc_html_e( 'Requests this month', 'arn-smart-ai-content-workspace' ); ?></span></div>
						<div><strong data-arnsmart-free-ai-empty="<?php echo esc_attr( number_format_i18n( 0 ) ); ?>"><?php echo esc_html( number_format_i18n( $arnsmart_free_ai_month['input_tokens'] + $arnsmart_free_ai_month['output_tokens'] ) ); ?></strong><span><?php esc_html_e( 'Tokens this month', 'arn-smart-ai-content-workspace' ); ?></span></div>
						<div><strong data-arnsmart-free-ai-empty="—"><?php echo esc_html( $arnsmart_free_ai_month['priced'] ? '≈' . $arnsmart_free_ai_money( $arnsmart_free_ai_month['cost'] ) : '—' ); ?></strong><span><?php esc_html_e( 'Cost this month', 'arn-smart-ai-content-workspace' ); ?></span></div>
						<div><strong data-arnsmart-free-ai-empty="<?php echo esc_attr( number_format_i18n( 0 ) ); ?>"><?php echo esc_html( number_format_i18n( $arnsmart_free_ai_month['failed'] ) ); ?></strong><span><?php esc_html_e( 'Failed this month', 'arn-smart-ai-content-workspace' ); ?></span></div>
					</div>
					<?php if ( $arnsmart_free_ai_limit ) : ?>
						<div class="notice notice-warning inline" data-arnsmart-free-ai-usage-report><p><?php esc_html_e( 'The monthly limit is reached: AI requests are paused until next month (connection tests still work).', 'arn-smart-ai-content-workspace' ); ?></p></div>
					<?php endif; ?>

					<?php
					$arnsmart_free_ai_from = wp_date( 'Y-m-01' );
					$arnsmart_free_ai_to   = wp_date( 'Y-m-t' );
					$arnsmart_free_ai_sets = array(
						'product'  => array(
							__( 'This month by plugin', 'arn-smart-ai-content-workspace' ),
							static function ( $label ) use ( $arnsmart_free_ai_products ) {
								if ( ARNSmart_Free_AI::TEST_PRODUCT === $label ) {
									return __( 'Connection tests', 'arn-smart-ai-content-workspace' );
								}

								return $arnsmart_free_ai_products[ $label ]['label'] ?? $label;
							},
						),
						'feature'  => array(
							__( 'This month by feature', 'arn-smart-ai-content-workspace' ),
							static function ( $label ) use ( $arnsmart_free_ai_features ) {
								return $arnsmart_free_ai_features[ $label ] ?? $label;
							},
						),
						'provider' => array(
							__( 'This month by model', 'arn-smart-ai-content-workspace' ),
							static function ( $label ) {
								return $label;
							},
						),
					);
					?>
					<?php foreach ( $arnsmart_free_ai_sets as $arnsmart_free_ai_group => $arnsmart_free_ai_set ) : ?>
						<?php
						$arnsmart_free_ai_rows = ARNSmart_Free_AI_Usage::report(
							array(
								'from'  => $arnsmart_free_ai_from,
								'to'    => $arnsmart_free_ai_to,
								'group' => $arnsmart_free_ai_group,
							)
						);
						?>
						<?php if ( $arnsmart_free_ai_rows ) : ?>
							<details class="arn-free-ai__fold" data-arnsmart-free-ai-usage-report>
								<summary><?php echo esc_html( $arnsmart_free_ai_set[0] ); ?></summary>
								<?php $arnsmart_free_ai_table( $arnsmart_free_ai_rows, $arnsmart_free_ai_set[1] ); ?>
							</details>
						<?php endif; ?>
					<?php endforeach; ?>

					<?php
					$arnsmart_free_ai_months = ARNSmart_Free_AI_Usage::report(
						array(
							'from'  => wp_date( 'Y-m-01', strtotime( '-11 months' ) ),
							'group' => 'month',
						)
					);
					?>
					<?php if ( count( $arnsmart_free_ai_months ) > 1 ) : ?>
						<details class="arn-free-ai__fold" data-arnsmart-free-ai-usage-report>
							<summary><?php esc_html_e( 'Last 12 months', 'arn-smart-ai-content-workspace' ); ?></summary>
							<?php
							$arnsmart_free_ai_table(
								$arnsmart_free_ai_months,
								static function ( $label ) {
									return $label;
								}
							);
							?>
						</details>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( '* Some requests in this row had no price, so the cost covers only part of them.', 'arn-smart-ai-content-workspace' ); ?></p>

					<h3><?php esc_html_e( 'Monthly limit', 'arn-smart-ai-content-workspace' ); ?></h3>
					<?php if ( $arnsmart_free_ai_shared ) : ?>
						<p class="description"><?php esc_html_e( 'Set by the network administrator; it applies to this site\'s own usage of the month.', 'arn-smart-ai-content-workspace' ); ?></p>
						<p>
							<?php esc_html_e( 'Tokens per month', 'arn-smart-ai-content-workspace' ); ?>:
							<strong><?php echo esc_html( $arnsmart_free_ai_settings['limits']['tokens'] ? number_format_i18n( $arnsmart_free_ai_settings['limits']['tokens'] ) : __( 'No limit', 'arn-smart-ai-content-workspace' ) ); ?></strong>
							<br>
							<?php esc_html_e( 'US dollars per month', 'arn-smart-ai-content-workspace' ); ?>:
							<strong><?php echo esc_html( $arnsmart_free_ai_settings['limits']['usd'] ? $arnsmart_free_ai_money( $arnsmart_free_ai_settings['limits']['usd'] ) : __( 'No limit', 'arn-smart-ai-content-workspace' ) ); ?></strong>
						</p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Optional. When either limit is reached, no new AI request is sent until next month; connection tests still work. Requests sent at the same moment can go slightly over. Leave empty for no limit.', 'arn-smart-ai-content-workspace' ); ?></p>
						<?php $arnsmart_free_ai_limit_fields(); ?>
					<?php endif; ?>
					<?php if ( ! $arnsmart_free_ai_shared ) : ?>
						<p class="arn-free-ai__actions" data-arnsmart-free-ai-card="usage">
							<button type="button" class="button" data-arnsmart-free-ai-action="clear_usage"><?php esc_html_e( 'Clear usage history', 'arn-smart-ai-content-workspace' ); ?></button>
							<span class="arn-free-ai__status" role="status" aria-live="polite" data-arnsmart-free-ai-status></span>
						</p>
					<?php endif; ?>
				</section>

				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Plugins', 'arn-smart-ai-content-workspace' ); ?></h2>
					<?php if ( $arnsmart_free_ai_products ) : ?>
						<table class="widefat striped arn-free-ai__table">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Plugin', 'arn-smart-ai-content-workspace' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Version', 'arn-smart-ai-content-workspace' ); ?></th>
									<th scope="col"><?php esc_html_e( 'AI allowed', 'arn-smart-ai-content-workspace' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $arnsmart_free_ai_products as $arnsmart_free_ai_product_id => $arnsmart_free_ai_product ) : ?>
									<?php $arnsmart_free_ai_allowed = $arnsmart_free_ai_settings['products'][ $arnsmart_free_ai_product_id ]['allowed'] ?? true; ?>
									<tr>
										<th scope="row"><?php echo esc_html( $arnsmart_free_ai_product['label'] ); ?></th>
										<td><?php echo esc_html( $arnsmart_free_ai_product['version'] ); ?></td>
										<td>
											<label>
												<input type="checkbox" name="arnsmart_free_ai[products][<?php echo esc_attr( $arnsmart_free_ai_product_id ); ?>]" value="1" <?php checked( (bool) $arnsmart_free_ai_allowed ); ?>>
												<span class="screen-reader-text"><?php echo esc_html( $arnsmart_free_ai_product['label'] ); ?></span>
											</label>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
					<p class="description">
						<?php
						/* translators: 1: module version, 2: plugin folder name. */
						echo esc_html( sprintf( __( 'ARN Free AI %1$s is running from the "%2$s" plugin. When several ARN Free plugins are installed, the newest copy runs.', 'arn-smart-ai-content-workspace' ), ARNSmart_Free_AI::VERSION, $arnsmart_free_ai_runner ) );
						?>
					</p>
				</section>
			<?php endif; ?>

			<?php submit_button( __( 'Save settings', 'arn-smart-ai-content-workspace' ) ); ?>
		</form>

		<?php if ( ! $arnsmart_free_ai_network && ARNSmart_Free_AI_Abilities::offered() ) : ?>
			<?php // AI agents (abilities bridge): site settings, also on a site that uses the network's connection. ?>
			<section class="arn-free-ai__section">
				<h2><?php esc_html_e( 'AI agents', 'arn-smart-ai-content-workspace' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Let AI agents (MCP clients and tools that use the WordPress Abilities API) use the abilities of your ARN Free plugins. An agent connects as a WordPress user, usually with an application password, and every ability runs with that user\'s permissions. Agents can read and create drafts or pending changes; publishing and applying changes stay with a person in wp-admin. Nothing is sent to ARN.', 'arn-smart-ai-content-workspace' ); ?></p>
				<?php if ( ! ARNSmart_Free_AI_Abilities::supported() ) : ?>
					<p><strong><?php esc_html_e( 'AI agent abilities need WordPress 6.9 or later.', 'arn-smart-ai-content-workspace' ); ?></strong></p>
				<?php else : ?>
					<?php
					$arnsmart_free_ai_agents  = ARNSmart_Free_AI_Abilities::settings();
					$arnsmart_free_ai_catalog = ARNSmart_Free_AI_Abilities::catalog( true );
					$arnsmart_free_ai_mcp     = class_exists( 'WP\MCP\Core\McpAdapter' ) || defined( 'WP_MCP_VERSION' );
					$arnsmart_free_ai_modes   = array(
						'read'  => __( 'reads', 'arn-smart-ai-content-workspace' ),
						'draft' => __( 'creates drafts', 'arn-smart-ai-content-workspace' ),
						'plan'  => __( 'creates pending changes', 'arn-smart-ai-content-workspace' ),
					);
					?>
					<table class="widefat striped arn-free-ai__table">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'WordPress', 'arn-smart-ai-content-workspace' ); ?></th>
								<td>
									<?php
									/* translators: %s: WordPress version. */
									echo esc_html( sprintf( __( 'Abilities API available (WordPress %s).', 'arn-smart-ai-content-workspace' ), get_bloginfo( 'version' ) ) );
									?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'MCP Adapter', 'arn-smart-ai-content-workspace' ); ?></th>
								<td>
									<?php if ( $arnsmart_free_ai_mcp ) : ?>
										<?php esc_html_e( 'Active. Default MCP server address:', 'arn-smart-ai-content-workspace' ); ?>
										<code><?php echo esc_html( rest_url( 'mcp/mcp-adapter-default-server' ) ); ?></code>
									<?php else : ?>
										<?php esc_html_e( 'MCP Adapter is not active. To show the abilities to MCP clients, install the official MCP Adapter plugin.', 'arn-smart-ai-content-workspace' ); ?>
										<a href="https://wordpress.org/plugins/mcp-adapter/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'MCP Adapter on WordPress.org', 'arn-smart-ai-content-workspace' ); ?></a>
									<?php endif; ?>
									<br>
									<?php esc_html_e( 'Abilities REST address:', 'arn-smart-ai-content-workspace' ); ?>
									<code><?php echo esc_html( rest_url( 'wp-abilities/v1/abilities' ) ); ?></code>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Application passwords', 'arn-smart-ai-content-workspace' ); ?></th>
								<td>
									<?php if ( wp_is_application_passwords_available() ) : ?>
										<a href="<?php echo esc_url( admin_url( 'profile.php#application-passwords-section' ) ); ?>"><?php esc_html_e( 'Create an application password for the WordPress user the agent connects as', 'arn-smart-ai-content-workspace' ); ?></a>
									<?php else : ?>
										<?php esc_html_e( 'Application passwords are not available on this site.', 'arn-smart-ai-content-workspace' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>
					<?php if ( has_filter( 'wp_pre_execute_ability' ) ) : ?>
						<div class="notice notice-info inline"><p><?php esc_html_e( 'Other code on this site can answer ability calls before they run (the wp_pre_execute_ability filter). Calls answered that way never reach ARN Free AI and are not in the log below.', 'arn-smart-ai-content-workspace' ); ?></p></div>
					<?php endif; ?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="arnsmart_free_ai_abilities_save">
						<input type="hidden" name="revision" value="<?php echo esc_attr( (string) $arnsmart_free_ai_settings['revision'] ); ?>" data-arnsmart-free-ai-revision>
						<?php wp_nonce_field( 'arnsmart_free_ai_abilities_save' ); ?>
						<p>
							<label>
								<input type="checkbox" name="arnsmart_free_ai_abilities[enabled]" value="1" <?php checked( $arnsmart_free_ai_agents['enabled'] ); ?>>
								<strong><?php esc_html_e( 'Allow AI agents on this site', 'arn-smart-ai-content-workspace' ); ?></strong>
							</label>
							<br>
							<span class="description"><?php esc_html_e( 'Only the families ticked below are offered to agents, and only while this box is ticked. Unticked abilities are not registered with WordPress at all.', 'arn-smart-ai-content-workspace' ); ?></span>
						</p>

						<?php foreach ( $arnsmart_free_ai_catalog as $arnsmart_free_ai_product_id => $arnsmart_free_ai_entry ) : ?>
							<div class="arn-free-ai__card">
								<h3>
									<?php echo esc_html( $arnsmart_free_ai_entry['label'] ); ?>
									<?php if ( '' !== $arnsmart_free_ai_entry['namespace'] ) : ?>
										<code><?php echo esc_html( $arnsmart_free_ai_entry['namespace'] ); ?></code>
									<?php endif; ?>
								</h3>
								<?php if ( '' !== $arnsmart_free_ai_entry['error'] ) : ?>
									<p><?php echo esc_html( $arnsmart_free_ai_entry['error'] ); ?></p>
								<?php else : ?>
									<?php
									$arnsmart_free_ai_families = array();
									foreach ( $arnsmart_free_ai_entry['abilities'] as $arnsmart_free_ai_local => $arnsmart_free_ai_definition ) {
										$arnsmart_free_ai_families[ $arnsmart_free_ai_definition['family'] ][ $arnsmart_free_ai_local ] = $arnsmart_free_ai_definition;
									}
									?>
									<?php foreach ( $arnsmart_free_ai_families as $arnsmart_free_ai_family => $arnsmart_free_ai_members ) : ?>
										<fieldset class="arn-free-ai__family">
											<legend>
												<label>
													<input type="checkbox" name="arnsmart_free_ai_abilities[families][<?php echo esc_attr( $arnsmart_free_ai_product_id ); ?>][<?php echo esc_attr( $arnsmart_free_ai_family ); ?>]" value="1" <?php checked( ! empty( $arnsmart_free_ai_agents['families'][ $arnsmart_free_ai_product_id ][ $arnsmart_free_ai_family ] ) ); ?>>
													<strong><?php echo esc_html( $arnsmart_free_ai_family ); ?></strong>
												</label>
											</legend>
											<ul>
												<?php foreach ( $arnsmart_free_ai_members as $arnsmart_free_ai_local => $arnsmart_free_ai_definition ) : ?>
													<li>
														<code><?php echo esc_html( $arnsmart_free_ai_entry['namespace'] . '/' . $arnsmart_free_ai_local ); ?></code>
														<?php echo esc_html( $arnsmart_free_ai_definition['label'] . ' (' . $arnsmart_free_ai_modes[ $arnsmart_free_ai_definition['mode'] ] . ')' ); ?>
													</li>
												<?php endforeach; ?>
											</ul>
										</fieldset>
									<?php endforeach; ?>
									<?php if ( $arnsmart_free_ai_entry['refused'] ) : ?>
										<p><?php esc_html_e( 'Abilities that were refused and are never registered:', 'arn-smart-ai-content-workspace' ); ?></p>
										<ul>
											<?php foreach ( $arnsmart_free_ai_entry['refused'] as $arnsmart_free_ai_local => $arnsmart_free_ai_reason ) : ?>
												<li><code><?php echo esc_html( $arnsmart_free_ai_local ); ?></code> <?php echo esc_html( $arnsmart_free_ai_reason ); ?></li>
											<?php endforeach; ?>
										</ul>
									<?php endif; ?>
									<?php if ( '' !== $arnsmart_free_ai_entry['agent_changes'] ) : ?>
										<p><a href="<?php echo esc_url( $arnsmart_free_ai_entry['agent_changes'] ); ?>"><?php esc_html_e( 'Review and apply pending changes', 'arn-smart-ai-content-workspace' ); ?></a></p>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>

						<h3><?php esc_html_e( 'Hourly limits', 'arn-smart-ai-content-workspace' ); ?></h3>
						<p class="description"><?php esc_html_e( 'Calls over a limit are refused until the oldest call of the last hour is an hour old. Refused calls count for the user who sends them.', 'arn-smart-ai-content-workspace' ); ?></p>
						<p class="arn-free-ai__limits">
							<label>
								<?php esc_html_e( 'Reading calls per user', 'arn-smart-ai-content-workspace' ); ?>
								<input type="number" min="1" max="<?php echo esc_attr( (string) ARNSmart_Free_AI_Abilities::MAX_LIMIT ); ?>" class="small-text" name="arnsmart_free_ai_abilities[limits][read]" value="<?php echo esc_attr( (string) $arnsmart_free_ai_agents['limits']['read'] ); ?>">
							</label>
							<label>
								<?php esc_html_e( 'Draft and pending change calls per user', 'arn-smart-ai-content-workspace' ); ?>
								<input type="number" min="1" max="<?php echo esc_attr( (string) ARNSmart_Free_AI_Abilities::MAX_LIMIT ); ?>" class="small-text" name="arnsmart_free_ai_abilities[limits][write]" value="<?php echo esc_attr( (string) $arnsmart_free_ai_agents['limits']['write'] ); ?>">
							</label>
							<label>
								<?php esc_html_e( 'All calls on this site', 'arn-smart-ai-content-workspace' ); ?>
								<input type="number" min="1" max="<?php echo esc_attr( (string) ARNSmart_Free_AI_Abilities::MAX_LIMIT ); ?>" class="small-text" name="arnsmart_free_ai_abilities[limits][site]" value="<?php echo esc_attr( (string) $arnsmart_free_ai_agents['limits']['site'] ); ?>">
							</label>
						</p>

						<?php submit_button( __( 'Save AI agent settings', 'arn-smart-ai-content-workspace' ) ); ?>
					</form>

					<?php
					$arnsmart_free_ai_results    = array(
						'ok'           => __( 'Done', 'arn-smart-ai-content-workspace' ),
						'denied'       => __( 'Refused', 'arn-smart-ai-content-workspace' ),
						'invalid'      => __( 'Invalid', 'arn-smart-ai-content-workspace' ),
						'rate_limited' => __( 'Over the limit', 'arn-smart-ai-content-workspace' ),
						'failed'       => __( 'Failed', 'arn-smart-ai-content-workspace' ),
					);
					$arnsmart_free_ai_transports = array(
						'rest' => 'REST',
						'mcp'  => 'MCP',
						'cli'  => 'WP-CLI',
						'php'  => 'PHP',
					);
					$arnsmart_free_ai_calls      = ARNSmart_Free_AI_Ability_Log::recent( 50 );
					?>
					<h3><?php esc_html_e( 'Recent calls', 'arn-smart-ai-content-workspace' ); ?></h3>
					<p class="description"><?php esc_html_e( 'The last 50 calls, kept for 30 days. The log holds no input, output or content: only who called which ability, how, the result and the objects or pending change it reported.', 'arn-smart-ai-content-workspace' ); ?></p>
					<?php if ( $arnsmart_free_ai_calls ) : ?>
						<table class="widefat striped arn-free-ai__table">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Time (UTC)', 'arn-smart-ai-content-workspace' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Ability', 'arn-smart-ai-content-workspace' ); ?></th>
									<th scope="col"><?php esc_html_e( 'User', 'arn-smart-ai-content-workspace' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Access', 'arn-smart-ai-content-workspace' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Result', 'arn-smart-ai-content-workspace' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Objects', 'arn-smart-ai-content-workspace' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Pending change', 'arn-smart-ai-content-workspace' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $arnsmart_free_ai_calls as $arnsmart_free_ai_call ) : ?>
									<?php $arnsmart_free_ai_user = get_userdata( (int) $arnsmart_free_ai_call['user_id'] ); ?>
									<tr>
										<td><?php echo esc_html( (string) $arnsmart_free_ai_call['created_at'] ); ?></td>
										<td><code><?php echo esc_html( (string) $arnsmart_free_ai_call['ability'] ); ?></code></td>
										<td><?php echo esc_html( $arnsmart_free_ai_user ? $arnsmart_free_ai_user->user_login : '#' . (int) $arnsmart_free_ai_call['user_id'] ); ?></td>
										<td>
											<?php echo esc_html( $arnsmart_free_ai_transports[ $arnsmart_free_ai_call['transport'] ] ?? (string) $arnsmart_free_ai_call['transport'] ); ?>
											<?php if ( '' !== (string) $arnsmart_free_ai_call['app_password'] ) : ?>
												<br><small><?php esc_html_e( 'application password', 'arn-smart-ai-content-workspace' ); ?> <code><?php echo esc_html( substr( (string) $arnsmart_free_ai_call['app_password'], 0, 8 ) ); ?></code></small>
											<?php endif; ?>
										</td>
										<td>
											<?php echo esc_html( $arnsmart_free_ai_results[ $arnsmart_free_ai_call['result'] ] ?? (string) $arnsmart_free_ai_call['result'] ); ?>
											<?php if ( '' !== (string) $arnsmart_free_ai_call['error_code'] ) : ?>
												<br><code><?php echo esc_html( (string) $arnsmart_free_ai_call['error_code'] ); ?></code>
											<?php endif; ?>
										</td>
										<td><?php echo esc_html( '' !== (string) $arnsmart_free_ai_call['objects'] ? str_replace( ',', ', ', (string) $arnsmart_free_ai_call['objects'] ) : '—' ); ?></td>
										<td><?php echo esc_html( '' !== (string) $arnsmart_free_ai_call['change_id'] ? (string) $arnsmart_free_ai_call['change_id'] : '—' ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php else : ?>
						<p><?php esc_html_e( 'No calls yet.', 'arn-smart-ai-content-workspace' ); ?></p>
					<?php endif; ?>

					<?php
					$arnsmart_free_ai_changes = ARNSmart_Free_AI_Changes::screen_rows();
					$arnsmart_free_ai_open    = isset( $_GET['arnsmart_free_ai_change'] ) && is_string( $_GET['arnsmart_free_ai_change'] ) ? sanitize_text_field( wp_unslash( $_GET['arnsmart_free_ai_change'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: which change to open, from the review address an agent received.
					$arnsmart_free_ai_states  = array(
						'pending'          => __( 'Waiting for review', 'arn-smart-ai-content-workspace' ),
						'applied'          => __( 'Applied', 'arn-smart-ai-content-workspace' ),
						'outdated'         => __( 'Outdated', 'arn-smart-ai-content-workspace' ),
						'expired'          => __( 'Expired', 'arn-smart-ai-content-workspace' ),
						'undone'           => __( 'Undone', 'arn-smart-ai-content-workspace' ),
						'partially_undone' => __( 'Partly undone', 'arn-smart-ai-content-workspace' ),
					);
					?>
					<h3 id="arnsmart-free-ai-changes"><?php esc_html_e( 'Agent changes', 'arn-smart-ai-content-workspace' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Settings changes that agents planned. Nothing changes until a person applies it here. An applied change can be undone for the settings that were not changed again since. Pending changes expire after 7 days; changes are kept for 30 days.', 'arn-smart-ai-content-workspace' ); ?></p>
					<?php if ( $arnsmart_free_ai_changes ) : ?>
						<?php foreach ( $arnsmart_free_ai_changes as $arnsmart_free_ai_change ) : ?>
							<?php $arnsmart_free_ai_author = get_userdata( (int) $arnsmart_free_ai_change['user_id'] ); ?>
							<details class="arn-free-ai__fold" <?php echo $arnsmart_free_ai_open === $arnsmart_free_ai_change['change_id'] ? 'open' : ''; ?>>
								<summary>
									<code><?php echo esc_html( (string) $arnsmart_free_ai_change['ability'] ); ?></code>
									<?php echo esc_html( ( $arnsmart_free_ai_states[ $arnsmart_free_ai_change['state'] ] ?? (string) $arnsmart_free_ai_change['state'] ) . ' · ' . (string) $arnsmart_free_ai_change['created_at'] . ' UTC' ); ?>
									<?php if ( '' !== (string) $arnsmart_free_ai_change['summary'] ) : ?>
										— <?php echo esc_html( (string) $arnsmart_free_ai_change['summary'] ); ?>
									<?php endif; ?>
								</summary>
								<p>
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: target, 2: user, 3: UTC time. */
											__( 'Target: %1$s. Planned by: %2$s. Expires: %3$s UTC.', 'arn-smart-ai-content-workspace' ),
											(string) $arnsmart_free_ai_change['target'],
											$arnsmart_free_ai_author ? $arnsmart_free_ai_author->user_login : '#' . (int) $arnsmart_free_ai_change['user_id'],
											(string) $arnsmart_free_ai_change['expires_at']
										)
									);
									?>
								</p>
								<table class="widefat striped arn-free-ai__table">
									<thead>
										<tr>
											<th scope="col"><?php esc_html_e( 'Setting', 'arn-smart-ai-content-workspace' ); ?></th>
											<th scope="col"><?php esc_html_e( 'Before', 'arn-smart-ai-content-workspace' ); ?></th>
											<th scope="col"><?php esc_html_e( 'Planned', 'arn-smart-ai-content-workspace' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $arnsmart_free_ai_change['data']['fields'] as $arnsmart_free_ai_key => $arnsmart_free_ai_field ) : ?>
											<tr>
												<th scope="row"><?php echo esc_html( (string) ( $arnsmart_free_ai_field['label'] ?? $arnsmart_free_ai_key ) ); ?> <code><?php echo esc_html( (string) $arnsmart_free_ai_key ); ?></code></th>
												<td><code><?php echo esc_html( ARNSmart_Free_AI_Changes::text( $arnsmart_free_ai_field['from'] ?? null ) ); ?></code></td>
												<td><code><?php echo esc_html( ARNSmart_Free_AI_Changes::text( $arnsmart_free_ai_field['to'] ?? null ) ); ?></code></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
								<?php if ( ! empty( $arnsmart_free_ai_change['data']['undo']['kept'] ) ) : ?>
									<p><?php echo esc_html( __( 'Kept because they were changed again:', 'arn-smart-ai-content-workspace' ) . ' ' . implode( ', ', array_map( 'strval', (array) $arnsmart_free_ai_change['data']['undo']['kept'] ) ) ); ?></p>
								<?php endif; ?>
								<?php if ( '' !== (string) $arnsmart_free_ai_change['data']['preview_url'] ) : ?>
									<p><a href="<?php echo esc_url( (string) $arnsmart_free_ai_change['data']['preview_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Preview', 'arn-smart-ai-content-workspace' ); ?></a></p>
								<?php endif; ?>
								<?php
								$arnsmart_free_ai_operation = array(
									'pending' => array( 'apply', __( 'Apply this change', 'arn-smart-ai-content-workspace' ) ),
									'applied' => array( 'undo', __( 'Undo this change', 'arn-smart-ai-content-workspace' ) ),
								)[ $arnsmart_free_ai_change['state'] ] ?? null;
								?>
								<?php if ( $arnsmart_free_ai_operation ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="arnsmart_free_ai_change">
										<input type="hidden" name="change" value="<?php echo esc_attr( (string) $arnsmart_free_ai_change['change_id'] ); ?>">
										<input type="hidden" name="operation" value="<?php echo esc_attr( $arnsmart_free_ai_operation[0] ); ?>">
										<?php wp_nonce_field( 'arnsmart_free_ai_change_' . $arnsmart_free_ai_operation[0] . '_' . $arnsmart_free_ai_change['change_id'] ); ?>
										<p><button type="submit" class="button<?php echo 'apply' === $arnsmart_free_ai_operation[0] ? ' button-primary' : ''; ?>"><?php echo esc_html( $arnsmart_free_ai_operation[1] ); ?></button></p>
									</form>
								<?php endif; ?>
							</details>
						<?php endforeach; ?>
					<?php else : ?>
						<p><?php esc_html_e( 'No agent changes yet.', 'arn-smart-ai-content-workspace' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<?php if ( $arnsmart_free_ai_network ) : ?>
			<section class="arn-free-ai__section arn-free-ai__danger">
				<h2><?php esc_html_e( 'Delete network AI settings', 'arn-smart-ai-content-workspace' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="arnsmart_free_ai_network_delete">
					<?php wp_nonce_field( 'arnsmart_free_ai_network_delete' ); ?>
					<p>
						<label>
							<input type="checkbox" name="confirm" value="1" required>
							<?php esc_html_e( 'Delete the network AI connection, its saved keys and the network key. The sites keep their own AI settings and use them again.', 'arn-smart-ai-content-workspace' ); ?>
						</label>
					</p>
					<p><button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete network AI settings', 'arn-smart-ai-content-workspace' ); ?></button></p>
				</form>
			</section>
		<?php else : ?>
			<section class="arn-free-ai__section arn-free-ai__danger">
				<h2><?php esc_html_e( 'Delete all data', 'arn-smart-ai-content-workspace' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="arnsmart_free_ai_delete_all">
					<?php wp_nonce_field( 'arnsmart_free_ai_delete_all' ); ?>
					<p>
						<label>
							<input type="checkbox" name="confirm" value="1" required>
							<?php echo esc_html( $arnsmart_free_ai_shared ? __( 'Delete every ARN Free AI setting and saved key on this site.', 'arn-smart-ai-content-workspace' ) : __( 'Delete every ARN Free AI setting, saved key and usage row on this site.', 'arn-smart-ai-content-workspace' ) ); ?>
						</label>
					</p>
					<p><button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete all ARN Free AI data', 'arn-smart-ai-content-workspace' ); ?></button></p>
				</form>
			</section>
		<?php endif; ?>
	</div>
	<?php
};
