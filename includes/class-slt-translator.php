<?php
/**
 * Translation façade.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * The one entry point everything else calls: text in, playable payload out.
 *
 * Keeping the cache lookup here rather than inside the glosser means the REST
 * layer, the shortcode and any future WP-CLI command all share the same
 * caching behaviour without repeating it.
 */
class SLT_Translator {

	/**
	 * Glosser.
	 *
	 * @var SLT_Glosser
	 */
	private $glosser;

	/**
	 * Engine.
	 *
	 * @var SLT_Engine
	 */
	private $engine;

	/**
	 * Cache.
	 *
	 * @var SLT_Cache
	 */
	private $cache;

	/**
	 * Settings.
	 *
	 * @var SLT_Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param SLT_Glosser  $glosser  Glosser.
	 * @param SLT_Engine   $engine   Engine.
	 * @param SLT_Cache    $cache    Cache.
	 * @param SLT_Settings $settings Settings.
	 */
	public function __construct( SLT_Glosser $glosser, SLT_Engine $engine, SLT_Cache $cache, SLT_Settings $settings ) {
		$this->glosser  = $glosser;
		$this->engine   = $engine;
		$this->cache    = $cache;
		$this->settings = $settings;
	}

	/**
	 * Translate a block of text into a playable payload.
	 *
	 * @param string $text     Source text, plain or HTML.
	 * @param string $sl       Sign language code.
	 * @param string $source   Spoken language the text is written in.
	 * @param int    $post_id  Originating post, for the missing report.
	 * @param bool   $use_cache Whether to read and write the cache.
	 * @return array|WP_Error
	 */
	public function translate( $text, $sl, $source, $post_id = 0, $use_cache = true ) {
		$text = (string) $text;
		$max  = (int) $this->settings->get( 'max_chars', 1200 );

		if ( '' === trim( $text ) ) {
			return new WP_Error( 'slt_empty_text', __( 'Nothing to translate.', 'ai-sign-language-tool' ), array( 'status' => 400 ) );
		}

		// Truncate on a word boundary rather than refusing outright, so a long
		// lesson still gets a usable translation of its opening.
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > $max ) {
			$text = mb_substr( $text, 0, $max, 'UTF-8' );
			$text = preg_replace( '/\s+\S*$/u', '', $text );
		}

		$engine = $this->settings->get( 'engine', 'clips' );
		$key    = SLT_Text::cache_key( $text, $sl, $engine );

		if ( $use_cache ) {
			$cached = $this->cache->get( $key );
			if ( null !== $cached ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		$glossed = $this->glosser->gloss( $text, $sl, $source, $post_id );
		$payload = $this->engine->build( $glossed, $sl );

		$payload['source_text'] = $glossed['plain'];
		$payload['disclaimer']  = $this->settings->disclaimer();
		$payload['cached']      = false;

		/**
		 * Filter a finished translation payload before it is cached and returned.
		 *
		 * @param array  $payload Payload.
		 * @param string $text    Source text.
		 * @param string $sl      Sign language code.
		 */
		$payload = apply_filters( 'slt_translation_payload', $payload, $text, $sl );

		if ( $use_cache ) {
			$this->cache->set( $key, $sl, $engine, $glossed['plain'], $payload['gloss'], $payload, $payload['coverage'] );
		}

		return $payload;
	}
}
