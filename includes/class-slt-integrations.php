<?php
/**
 * Third-party plugin integrations.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bridges to the plugins this site already runs.
 *
 * Every integration is optional and feature-detected, so the plugin degrades to
 * plain WordPress behaviour if one of them is deactivated.
 */
class SLT_Integrations {

	/**
	 * Languages.
	 *
	 * @var SLT_Languages
	 */
	private $languages;

	/**
	 * Settings.
	 *
	 * @var SLT_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param SLT_Languages $languages Languages.
	 * @param SLT_Settings  $settings  Settings.
	 */
	public function __construct( SLT_Languages $languages, SLT_Settings $settings ) {
		$this->languages = $languages;
		$this->settings  = $settings;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_filter( 'slt_default_post_types', array( $this, 'add_learndash_post_types' ) );

		if ( $this->has_complianz() ) {
			add_filter( 'cmplz_known_cookies', array( $this, 'declare_cookies' ) );
		}
	}

	/**
	 * Polylang is active.
	 *
	 * @return bool
	 */
	public function has_polylang() {
		return function_exists( 'pll_current_language' );
	}

	/**
	 * LearnDash is active.
	 *
	 * @return bool
	 */
	public function has_learndash() {
		return defined( 'LEARNDASH_VERSION' ) || class_exists( 'SFWD_LMS' );
	}

	/**
	 * UsersWP is active.
	 *
	 * @return bool
	 */
	public function has_userswp() {
		return function_exists( 'uwp_get_option' ) || defined( 'USERSWP_VERSION' );
	}

	/**
	 * Complianz is active.
	 *
	 * @return bool
	 */
	public function has_complianz() {
		return defined( 'cmplz_plugin' ) || defined( 'CMPLZ_VERSION' ) || function_exists( 'cmplz_get_value' );
	}

	/**
	 * Elementor is active.
	 *
	 * @return bool
	 */
	public function has_elementor() {
		return did_action( 'elementor/loaded' ) > 0;
	}

	/**
	 * Locale of the page currently being rendered.
	 *
	 * Polylang is authoritative when present, because the site locale does not
	 * change per translated page on every configuration.
	 *
	 * @return string
	 */
	public function current_locale() {
		if ( $this->has_polylang() ) {
			$locale = pll_current_language( 'locale' );
			if ( $locale ) {
				return $locale;
			}
		}
		return determine_locale();
	}

	/**
	 * Sign language to offer on the current request.
	 *
	 * Order of precedence: an explicit signed-in preference, then the language
	 * of the page being viewed, then the site default.
	 *
	 * @return string Sign language code, or an empty string when none is enabled.
	 */
	public function current_sign_language() {
		if ( is_user_logged_in() ) {
			$preferred = (string) get_user_meta( get_current_user_id(), 'slt_preferred_language', true );
			if ( $preferred && $this->languages->is_enabled( $preferred ) ) {
				return $preferred;
			}
		}

		$resolved = $this->languages->for_locale( $this->current_locale() );
		return $resolved ? $resolved : '';
	}

	/**
	 * The signed-in learner's saved playback speed.
	 *
	 * @return float
	 */
	public function current_speed() {
		if ( is_user_logged_in() ) {
			$speed = get_user_meta( get_current_user_id(), 'slt_preferred_speed', true );
			if ( '' !== $speed ) {
				return min( 2.0, max( 0.5, (float) $speed ) );
			}
		}
		return (float) $this->settings->get( 'default_speed', 1.0 );
	}

	/**
	 * Add LearnDash content types to the default translatable set.
	 *
	 * Course material is the whole point of the platform, so these are opt-out
	 * rather than opt-in.
	 *
	 * @param array $types Post type slugs.
	 * @return array
	 */
	public function add_learndash_post_types( $types ) {
		if ( ! $this->has_learndash() ) {
			return $types;
		}

		$learndash = array( 'sfwd-courses', 'sfwd-lessons', 'sfwd-topic', 'sfwd-quiz', 'sfwd-certificates', 'groups' );

		foreach ( $learndash as $type ) {
			if ( post_type_exists( $type ) && ! in_array( $type, $types, true ) ) {
				$types[] = $type;
			}
		}

		return $types;
	}

	/**
	 * Declare the plugin's client-side storage to Complianz.
	 *
	 * The player stores a language and speed preference. Both are functional and
	 * carry no identifier, but they are declared so the site's cookie policy
	 * stays accurate.
	 *
	 * @param array $cookies Known cookies.
	 * @return array
	 */
	public function declare_cookies( $cookies ) {
		$cookies['slt_preferences'] = array(
			'name'            => 'slt_prefs',
			'retention'       => __( 'Until the visitor clears their browser storage', 'ai-sign-language-tool' ),
			'type'            => 'localstorage',
			'serviceName'     => __( 'AI Sign Language Tool', 'ai-sign-language-tool' ),
			'purpose'         => __( 'Remembers the chosen sign language, playback speed and panel position so the signing avatar opens the same way on the next visit.', 'ai-sign-language-tool' ),
			'isMembersOnly'   => false,
			'collectedPersonalData' => '',
			'sync'            => false,
		);

		return $cookies;
	}

	/**
	 * Whether the player must wait for cookie consent before loading.
	 *
	 * @return bool
	 */
	public function requires_consent() {
		return (bool) $this->settings->get( 'require_consent' ) && $this->has_complianz();
	}
}
