<?php
/**
 * Front-end asset loading and markup.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Puts the player on the page.
 *
 * The panel markup is printed server-side so the launcher is present and
 * keyboard reachable before any JavaScript runs; the script then upgrades it.
 */
class SLT_Frontend {

	/**
	 * Settings.
	 *
	 * @var SLT_Settings
	 */
	private $settings;

	/**
	 * Languages.
	 *
	 * @var SLT_Languages
	 */
	private $languages;

	/**
	 * Integrations.
	 *
	 * @var SLT_Integrations
	 */
	private $integrations;

	/**
	 * Constructor.
	 *
	 * @param SLT_Settings     $settings     Settings.
	 * @param SLT_Languages    $languages    Languages.
	 * @param SLT_Integrations $integrations Integrations.
	 */
	public function __construct( SLT_Settings $settings, SLT_Languages $languages, SLT_Integrations $integrations ) {
		$this->settings     = $settings;
		$this->languages    = $languages;
		$this->integrations = $integrations;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'render_panel' ), 20 );
		add_shortcode( 'sign_language', array( $this, 'shortcode' ) );
	}

	/**
	 * Post types the tool is active on.
	 *
	 * @return string[]
	 */
	private function active_post_types() {
		$types = (array) $this->settings->get( 'post_types', array( 'post', 'page' ) );

		/**
		 * Filter the post types the signing tool is offered on.
		 *
		 * @param string[] $types Post type slugs.
		 */
		return array_values( array_unique( apply_filters( 'slt_default_post_types', $types ) ) );
	}

	/**
	 * Whether the player should load on this request.
	 *
	 * @return bool
	 */
	public function should_load() {
		if ( is_admin() || is_feed() || is_embed() ) {
			return false;
		}

		if ( empty( $this->languages->enabled() ) ) {
			return false;
		}

		$active = $this->active_post_types();

		if ( is_singular() ) {
			$load = in_array( get_post_type(), $active, true );
		} elseif ( is_home() || is_archive() || is_search() || is_front_page() ) {
			$load = ! empty( $active );
		} else {
			$load = false;
		}

		/**
		 * Filter whether the signing player loads on the current request.
		 *
		 * @param bool $load Decision.
		 */
		return (bool) apply_filters( 'slt_should_load', $load );
	}

	/**
	 * Enqueue styles and scripts.
	 */
	public function enqueue() {
		if ( ! $this->should_load() ) {
			return;
		}

		wp_enqueue_style(
			'slt-player',
			SLT_URL . 'assets/css/slt-player.css',
			array(),
			SLT_VERSION
		);

		wp_enqueue_script(
			'slt-player',
			SLT_URL . 'assets/js/slt-player.js',
			array(),
			SLT_VERSION,
			true
		);

		wp_localize_script( 'slt-player', 'SLT_CONFIG', $this->config() );
	}

	/**
	 * Configuration handed to the browser.
	 *
	 * @return array
	 */
	private function config() {
		$current = $this->integrations->current_sign_language();
		$engine  = $this->settings->get( 'engine', 'clips' );

		$config = array(
			'restUrl'    => esc_url_raw( rest_url( SLT_Rest::NAMESPACE_V1 ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'loggedIn'   => is_user_logged_in(),
			'postId'     => is_singular() ? get_the_ID() : 0,
			'locale'     => $this->integrations->current_locale(),
			'engine'     => $engine,
			'languages'  => $this->languages->to_array(),
			'current'    => $current,
			'speed'      => $this->integrations->current_speed(),
			'maxChars'   => (int) $this->settings->get( 'max_chars', 1200 ),
			'selectors'  => array(
				'root'    => (string) $this->settings->get( 'content_root' ),
				'block'   => (string) $this->settings->get( 'block_selector' ),
				'exclude' => (string) $this->settings->get( 'exclude_selector' ),
			),
			'triggers'   => array(
				'block'     => (bool) $this->settings->get( 'trigger_block_click' ),
				'selection' => (bool) $this->settings->get( 'trigger_selection' ),
				'page'      => (bool) $this->settings->get( 'trigger_page_button' ),
			),
			'panel'      => array(
				'position' => (string) $this->settings->get( 'panel_position' ),
				'size'     => (string) $this->settings->get( 'panel_size' ),
			),
			'showGloss'  => (bool) $this->settings->get( 'show_gloss' ),
			'showSource' => (bool) $this->settings->get( 'show_source_text' ),
			'feedback'   => (bool) $this->settings->get( 'allow_feedback' ),
			'consent'    => array(
				'required' => $this->integrations->requires_consent(),
				'category' => (string) $this->settings->get( 'consent_category' ),
			),
			'sigml'      => array(
				'baseUrl' => (string) $this->settings->get( 'sigml_base_url' ),
				'avatar'  => (string) $this->settings->get( 'sigml_avatar' ),
			),
			'disclaimer' => $this->settings->disclaimer(),
			'i18n'       => $this->strings(),
		);

		/**
		 * Filter the front-end configuration object.
		 *
		 * @param array $config Configuration.
		 */
		return apply_filters( 'slt_frontend_config', $config );
	}

	/**
	 * Translatable UI strings.
	 *
	 * @return array<string,string>
	 */
	private function strings() {
		$label = trim( (string) $this->settings->get( 'launcher_label' ) );

		return array(
			'launcher'      => '' !== $label ? $label : __( 'Sign language', 'ai-sign-language-tool' ),
			'launcherHint'  => __( 'Open the sign language player, then select any text to have it signed.', 'ai-sign-language-tool' ),
			'panelTitle'    => __( 'Sign language', 'ai-sign-language-tool' ),
			'close'         => __( 'Close', 'ai-sign-language-tool' ),
			'play'          => __( 'Play', 'ai-sign-language-tool' ),
			'pause'         => __( 'Pause', 'ai-sign-language-tool' ),
			'replay'        => __( 'Replay', 'ai-sign-language-tool' ),
			'previous'      => __( 'Previous sign', 'ai-sign-language-tool' ),
			'next'          => __( 'Next sign', 'ai-sign-language-tool' ),
			'speed'         => __( 'Speed', 'ai-sign-language-tool' ),
			'language'      => __( 'Sign language', 'ai-sign-language-tool' ),
			'signThisPage'  => __( 'Sign this page', 'ai-sign-language-tool' ),
			'signSelection' => __( 'Sign selected text', 'ai-sign-language-tool' ),
			'signBlock'     => __( 'Sign this text', 'ai-sign-language-tool' ),
			'idle'          => __( 'Select any text on the page to have it signed.', 'ai-sign-language-tool' ),
			'loading'       => __( 'Preparing translation…', 'ai-sign-language-tool' ),
			'error'         => __( 'The translation could not be prepared.', 'ai-sign-language-tool' ),
			'nothing'       => __( 'There is no signable text here.', 'ai-sign-language-tool' ),
			'noSigns'       => __( 'No signs are available for this text yet. It has been added to the list of signs still needed.', 'ai-sign-language-tool' ),
			'partial'       => __( 'Some words in this text have no sign yet and were skipped.', 'ai-sign-language-tool' ),
			'unavailable'   => __( 'sign not available', 'ai-sign-language-tool' ),
			'glossLabel'    => __( 'Gloss', 'ai-sign-language-tool' ),
			'sourceLabel'   => __( 'Text being signed', 'ai-sign-language-tool' ),
			'report'        => __( 'Report a problem with this translation', 'ai-sign-language-tool' ),
			'reportSent'    => __( 'Thank you — a reviewer will look at this translation.', 'ai-sign-language-tool' ),
			'reportReason'  => __( 'What is wrong?', 'ai-sign-language-tool' ),
			'reasonWrong'   => __( 'A sign is wrong', 'ai-sign-language-tool' ),
			'reasonMissing' => __( 'A sign is missing', 'ai-sign-language-tool' ),
			'reasonOrder'   => __( 'The order is wrong', 'ai-sign-language-tool' ),
			'reasonUnclear' => __( 'It is unclear', 'ai-sign-language-tool' ),
			'reasonOther'   => __( 'Something else', 'ai-sign-language-tool' ),
			'send'          => __( 'Send report', 'ai-sign-language-tool' ),
			'cancel'        => __( 'Cancel', 'ai-sign-language-tool' ),
			'consentNotice' => __( 'The signing avatar needs functional cookies. Please accept them to use it.', 'ai-sign-language-tool' ),
			'unverified'    => __( 'Unverified', 'ai-sign-language-tool' ),
			'verified'      => __( 'Reviewed by a Deaf signer', 'ai-sign-language-tool' ),
			'dragHandle'    => __( 'Move the player', 'ai-sign-language-tool' ),
		);
	}

	/**
	 * Print the launcher and the player shell in the footer.
	 */
	public function render_panel() {
		if ( ! $this->should_load() ) {
			return;
		}

		$strings  = $this->strings();
		$position = esc_attr( (string) $this->settings->get( 'panel_position' ) );
		$size     = esc_attr( (string) $this->settings->get( 'panel_size' ) );
		?>
		<div class="slt-root" data-position="<?php echo $position; ?>" data-size="<?php echo $size; ?>">
			<?php if ( $this->settings->get( 'trigger_page_button' ) ) : ?>
			<button type="button" class="slt-launcher" aria-expanded="false" aria-controls="slt-panel">
				<span class="slt-launcher__icon" aria-hidden="true">
					<svg viewBox="0 0 24 24" width="26" height="26" focusable="false">
						<path fill="currentColor" d="M11 2.75a1.25 1.25 0 0 1 2.5 0v6.5h.75v-5a1.25 1.25 0 0 1 2.5 0v5h.75V6.5a1.25 1.25 0 0 1 2.5 0v7.75a7.25 7.25 0 0 1-7.25 7.25h-1.2a6.8 6.8 0 0 1-5.3-2.55L3.1 15.2a1.3 1.3 0 0 1 1.9-1.75l2.25 2.1a.4.4 0 0 0 .67-.29V4.25a1.25 1.25 0 0 1 2.5 0z"/>
					</svg>
				</span>
				<span class="slt-launcher__label"><?php echo esc_html( $strings['launcher'] ); ?></span>
			</button>
			<?php endif; ?>

			<section
				id="slt-panel"
				class="slt-panel"
				role="dialog"
				aria-modal="false"
				aria-label="<?php echo esc_attr( $strings['panelTitle'] ); ?>"
				hidden>
				<header class="slt-panel__head">
					<h2 class="slt-panel__title"><?php echo esc_html( $strings['panelTitle'] ); ?></h2>
					<div class="slt-panel__head-actions">
						<label class="slt-field slt-field--inline">
							<span class="screen-reader-text"><?php echo esc_html( $strings['language'] ); ?></span>
							<select class="slt-language" aria-label="<?php echo esc_attr( $strings['language'] ); ?>">
								<?php foreach ( $this->languages->to_array() as $language ) : ?>
									<option value="<?php echo esc_attr( $language['code'] ); ?>">
										<?php echo esc_html( $language['abbr'] . ' — ' . $language['native'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
						<button type="button" class="slt-close" aria-label="<?php echo esc_attr( $strings['close'] ); ?>">
							<span aria-hidden="true">&times;</span>
						</button>
					</div>
				</header>

				<div class="slt-stage">
					<div class="slt-stage__media" data-engine="<?php echo esc_attr( (string) $this->settings->get( 'engine' ) ); ?>"></div>
					<p class="slt-stage__status" role="status" aria-live="polite"><?php echo esc_html( $strings['idle'] ); ?></p>
				</div>

				<div class="slt-controls">
					<button type="button" class="slt-btn slt-play" aria-label="<?php echo esc_attr( $strings['play'] ); ?>" disabled>
						<span class="slt-icon slt-icon--play" aria-hidden="true"></span>
					</button>
					<button type="button" class="slt-btn slt-replay" aria-label="<?php echo esc_attr( $strings['replay'] ); ?>" disabled>
						<span class="slt-icon slt-icon--replay" aria-hidden="true"></span>
					</button>
					<label class="slt-field slt-field--speed">
						<span class="slt-field__label"><?php echo esc_html( $strings['speed'] ); ?></span>
						<input type="range" class="slt-speed" min="0.5" max="1.75" step="0.25"
							value="<?php echo esc_attr( (string) $this->integrations->current_speed() ); ?>">
						<output class="slt-speed__value">1&times;</output>
					</label>
				</div>

				<div class="slt-readout">
					<?php if ( $this->settings->get( 'show_gloss' ) ) : ?>
						<p class="slt-gloss" hidden>
							<span class="slt-readout__label"><?php echo esc_html( $strings['glossLabel'] ); ?>:</span>
							<span class="slt-gloss__value"></span>
						</p>
					<?php endif; ?>
					<?php if ( $this->settings->get( 'show_source_text' ) ) : ?>
						<p class="slt-source" hidden>
							<span class="slt-readout__label"><?php echo esc_html( $strings['sourceLabel'] ); ?>:</span>
							<span class="slt-source__value"></span>
						</p>
					<?php endif; ?>
				</div>

				<footer class="slt-panel__foot">
					<p class="slt-disclaimer"><?php echo esc_html( $this->settings->disclaimer() ); ?></p>
					<?php if ( $this->settings->get( 'allow_feedback' ) ) : ?>
						<button type="button" class="slt-report-open" disabled><?php echo esc_html( $strings['report'] ); ?></button>
					<?php endif; ?>
				</footer>
			</section>
		</div>
		<?php
	}

	/**
	 * `[sign_language]` shortcode: an inline button that signs its own content.
	 *
	 * @param array  $atts    Attributes.
	 * @param string $content Enclosed content.
	 * @return string
	 */
	public function shortcode( $atts, $content = '' ) {
		if ( ! $this->should_load() ) {
			return do_shortcode( (string) $content );
		}

		$atts = shortcode_atts(
			array(
				'text'  => '',
				'label' => '',
				'sl'    => '',
			),
			$atts,
			'sign_language'
		);

		$text = '' !== $atts['text'] ? $atts['text'] : wp_strip_all_tags( do_shortcode( (string) $content ) );
		if ( '' === trim( $text ) ) {
			return '';
		}

		$label = '' !== $atts['label'] ? $atts['label'] : __( 'Sign this text', 'ai-sign-language-tool' );

		return sprintf(
			'<button type="button" class="slt-inline-trigger" data-slt-text="%1$s" data-slt-sl="%2$s">%3$s</button>',
			esc_attr( $text ),
			esc_attr( sanitize_key( $atts['sl'] ) ),
			esc_html( $label )
		);
	}
}
