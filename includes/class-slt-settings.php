<?php
/**
 * Settings storage, defaults and sanitisation.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Single-option settings store.
 *
 * Everything lives under one option row so a site export/import moves the whole
 * configuration atomically, which matters for the pilot deployments.
 */
class SLT_Settings {

	const OPTION = 'slt_settings';

	/**
	 * Sign languages registry.
	 *
	 * @var SLT_Languages
	 */
	private $languages;

	/**
	 * Memoised settings array.
	 *
	 * @var array|null
	 */
	private $cached = null;

	/**
	 * Constructor.
	 *
	 * @param SLT_Languages $languages Registry.
	 */
	public function __construct( SLT_Languages $languages ) {
		$this->languages = $languages;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'update_option_' . self::OPTION, array( $this, 'flush' ) );
	}

	/**
	 * Drop the memoised copy after an update.
	 */
	public function flush() {
		$this->cached = null;
	}

	/**
	 * Default configuration.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Which sign languages are offered. Empty by default: the site owner
			// must consciously enable a language, because enabling one with no
			// lexicon behind it produces empty output.
			'enabled_languages'   => array(),
			'default_language'    => '',

			// Rendering engine. `clips` concatenates per-sign avatar video and
			// needs no third-party origin, so it is the safe default.
			'engine'              => 'clips',
			'sigml_base_url'      => '',
			'sigml_avatar'        => 'anna',

			// How the user asks for a translation.
			'trigger_block_click' => 1,
			'trigger_selection'   => 1,
			'trigger_page_button' => 1,

			// What counts as a translatable block.
			'content_root'        => 'main, .site-main, .entry-content, #content, .ld-tabs-content, article',
			'block_selector'      => 'p, li, h1, h2, h3, h4, h5, h6, blockquote, dd, dt, figcaption, td, th, .slt-translatable',
			'exclude_selector'    => '.slt-panel, .slt-no-sign, script, style, code, pre, nav, .screen-reader-text',
			'post_types'          => array( 'post', 'page' ),

			// Player presentation.
			'panel_position'      => 'bottom-right',
			'panel_size'          => 'medium',
			'default_speed'       => 1.0,
			'show_gloss'          => 1,
			'show_source_text'    => 1,
			'launcher_label'      => '',

			// Non-negotiable transparency. Exposed as a setting so the wording can
			// be localised, but the notice itself cannot be switched off.
			'disclaimer_text'     => '',
			'allow_feedback'      => 1,

			// Behaviour.
			'fingerspell_unknown' => 1,
			'skip_unknown'        => 0,
			'max_chars'           => 1200,
			'cache_ttl_days'      => 90,

			// Consent. When on, the player will not load until the visitor has
			// accepted the configured Complianz/cookie category.
			'require_consent'     => 0,
			'consent_category'    => 'functional',

			// Capability required to curate the lexicon.
			'manage_capability'   => 'edit_pages',
		);
	}

	/**
	 * Full settings array, defaults merged in.
	 *
	 * @return array
	 */
	public function all() {
		if ( null === $this->cached ) {
			$stored       = get_option( self::OPTION, array() );
			$this->cached = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}
		return $this->cached;
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback when the key is unknown.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Write one setting.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value New value.
	 */
	public function set( $key, $value ) {
		$all         = $this->all();
		$all[ $key ] = $value;
		update_option( self::OPTION, $all );
		$this->cached = null;
	}

	/**
	 * The disclaimer shown beside every machine-generated translation.
	 *
	 * Falls back to a translated default rather than an empty string: output
	 * from this plugin must never appear without provenance.
	 *
	 * @return string
	 */
	public function disclaimer() {
		$text = trim( (string) $this->get( 'disclaimer_text' ) );
		if ( '' !== $text ) {
			return $text;
		}
		return __( 'Automatically generated sign language. Not reviewed by a Deaf signer — it may be incomplete or wrong.', 'ai-sign-language-tool' );
	}

	/**
	 * Sanitise a submitted settings form.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$defaults = self::defaults();
		$out      = $this->all();
		$input    = is_array( $input ) ? $input : array();
		$known    = array_keys( $this->languages->all() );

		$enabled = isset( $input['enabled_languages'] ) ? (array) $input['enabled_languages'] : array();
		$out['enabled_languages'] = array_values( array_intersect( array_map( 'sanitize_key', $enabled ), $known ) );

		$default = isset( $input['default_language'] ) ? sanitize_key( $input['default_language'] ) : '';
		$out['default_language'] = in_array( $default, $out['enabled_languages'], true ) ? $default : '';

		$engine        = isset( $input['engine'] ) ? sanitize_key( $input['engine'] ) : 'clips';
		$out['engine'] = in_array( $engine, array( 'clips', 'sigml' ), true ) ? $engine : 'clips';

		$out['sigml_base_url'] = isset( $input['sigml_base_url'] ) ? esc_url_raw( trim( $input['sigml_base_url'] ) ) : '';
		$out['sigml_avatar']   = isset( $input['sigml_avatar'] ) ? sanitize_key( $input['sigml_avatar'] ) : 'anna';

		foreach ( array( 'trigger_block_click', 'trigger_selection', 'trigger_page_button', 'show_gloss', 'show_source_text', 'allow_feedback', 'fingerspell_unknown', 'skip_unknown', 'require_consent' ) as $flag ) {
			$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}

		foreach ( array( 'content_root', 'block_selector', 'exclude_selector' ) as $selector ) {
			$value             = isset( $input[ $selector ] ) ? trim( wp_strip_all_tags( $input[ $selector ] ) ) : '';
			$out[ $selector ] = '' !== $value ? $value : $defaults[ $selector ];
		}

		$post_types        = isset( $input['post_types'] ) ? (array) $input['post_types'] : array();
		$out['post_types'] = array_values( array_intersect( array_map( 'sanitize_key', $post_types ), array_keys( self::translatable_post_types() ) ) );

		$position               = isset( $input['panel_position'] ) ? sanitize_key( $input['panel_position'] ) : 'bottom-right';
		$out['panel_position']  = in_array( $position, array( 'bottom-right', 'bottom-left', 'top-right', 'top-left' ), true ) ? $position : 'bottom-right';

		$size              = isset( $input['panel_size'] ) ? sanitize_key( $input['panel_size'] ) : 'medium';
		$out['panel_size'] = in_array( $size, array( 'small', 'medium', 'large' ), true ) ? $size : 'medium';

		$speed                = isset( $input['default_speed'] ) ? (float) $input['default_speed'] : 1.0;
		$out['default_speed'] = min( 2.0, max( 0.5, $speed ) );

		$out['max_chars']      = min( 5000, max( 100, absint( isset( $input['max_chars'] ) ? $input['max_chars'] : 1200 ) ) );
		$out['cache_ttl_days'] = min( 3650, max( 0, absint( isset( $input['cache_ttl_days'] ) ? $input['cache_ttl_days'] : 90 ) ) );

		$out['launcher_label']   = isset( $input['launcher_label'] ) ? sanitize_text_field( $input['launcher_label'] ) : '';
		$out['disclaimer_text']  = isset( $input['disclaimer_text'] ) ? sanitize_text_field( $input['disclaimer_text'] ) : '';
		$out['consent_category'] = isset( $input['consent_category'] ) ? sanitize_key( $input['consent_category'] ) : 'functional';

		$capability               = isset( $input['manage_capability'] ) ? sanitize_key( $input['manage_capability'] ) : 'edit_pages';
		$out['manage_capability'] = '' !== $capability ? $capability : 'edit_pages';

		return $out;
	}

	/**
	 * Public post types a translation can be offered on.
	 *
	 * @return array<string,string> Slug to label.
	 */
	public static function translatable_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		$out   = array();
		foreach ( $types as $slug => $type ) {
			if ( 'attachment' === $slug || 'slt_sign' === $slug ) {
				continue;
			}
			$out[ $slug ] = $type->labels->singular_name;
		}
		return $out;
	}
}
