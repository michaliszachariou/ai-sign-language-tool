<?php
/**
 * Sign language registry and spoken-locale mapping.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Central registry of the sign languages the site offers.
 *
 * Codes are ISO 639-3, which is the only stable identifier scheme that covers
 * signed languages. Do not substitute the spoken-language code: Greek Sign
 * Language (gss) is not a variety of Greek (el), and conflating them is the
 * single most common modelling error in this domain.
 */
class SLT_Languages {

	/**
	 * Built-in sign language definitions.
	 *
	 * `source` is the spoken language whose text the glosser reads;
	 * `locales` are the Polylang/WordPress locales that map to this sign language.
	 *
	 * @return array<string,array>
	 */
	public function all() {
		$languages = array(
			'gss' => array(
				'code'      => 'gss',
				'name'      => __( 'Greek Sign Language', 'ai-sign-language-tool' ),
				'native'    => 'Ελληνική Νοηματική Γλώσσα',
				'abbr'      => 'GSL',
				'source'    => 'el',
				'locales'   => array( 'el', 'el_GR' ),
				'direction' => 'ltr',
			),
			'ise' => array(
				'code'      => 'ise',
				'name'      => __( 'Italian Sign Language', 'ai-sign-language-tool' ),
				'native'    => 'Lingua dei Segni Italiana',
				'abbr'      => 'LIS',
				'source'    => 'it',
				'locales'   => array( 'it', 'it_IT' ),
				'direction' => 'ltr',
			),
			'psr' => array(
				'code'      => 'psr',
				'name'      => __( 'Portuguese Sign Language', 'ai-sign-language-tool' ),
				'native'    => 'Língua Gestual Portuguesa',
				'abbr'      => 'LGP',
				'source'    => 'pt',
				'locales'   => array( 'pt', 'pt_PT', 'pt_BR' ),
				'direction' => 'ltr',
			),
			'pso' => array(
				'code'      => 'pso',
				'name'      => __( 'Polish Sign Language', 'ai-sign-language-tool' ),
				'native'    => 'Polski Język Migowy',
				'abbr'      => 'PJM',
				'source'    => 'pl',
				'locales'   => array( 'pl', 'pl_PL' ),
				'direction' => 'ltr',
			),
			'bfi' => array(
				'code'      => 'bfi',
				'name'      => __( 'British Sign Language', 'ai-sign-language-tool' ),
				'native'    => 'British Sign Language',
				'abbr'      => 'BSL',
				'source'    => 'en',
				'locales'   => array( 'en', 'en_GB' ),
				'direction' => 'ltr',
			),
			'ase' => array(
				'code'      => 'ase',
				'name'      => __( 'American Sign Language', 'ai-sign-language-tool' ),
				'native'    => 'American Sign Language',
				'abbr'      => 'ASL',
				'source'    => 'en',
				'locales'   => array( 'en_US', 'en_CA' ),
				'direction' => 'ltr',
			),
			'ils' => array(
				'code'      => 'ils',
				'name'      => __( 'International Sign', 'ai-sign-language-tool' ),
				'native'    => 'International Sign',
				'abbr'      => 'IS',
				'source'    => 'en',
				'locales'   => array(),
				'direction' => 'ltr',
			),
		);

		/**
		 * Filter the sign language registry.
		 *
		 * Add a national sign language by appending an entry keyed on its
		 * ISO 639-3 code.
		 *
		 * @param array $languages Sign language definitions.
		 */
		return apply_filters( 'slt_sign_languages', $languages );
	}

	/**
	 * Sign languages the administrator has switched on.
	 *
	 * @return array<string,array>
	 */
	public function enabled() {
		$settings = get_option( SLT_Settings::OPTION, array() );
		$enabled  = isset( $settings['enabled_languages'] ) && is_array( $settings['enabled_languages'] )
			? $settings['enabled_languages']
			: array();

		if ( empty( $enabled ) ) {
			return array();
		}

		return array_intersect_key( $this->all(), array_flip( $enabled ) );
	}

	/**
	 * Look up one sign language definition.
	 *
	 * @param string $code ISO 639-3 code.
	 * @return array|null
	 */
	public function get( $code ) {
		$all = $this->all();
		return isset( $all[ $code ] ) ? $all[ $code ] : null;
	}

	/**
	 * True when the code is a known and enabled sign language.
	 *
	 * @param string $code ISO 639-3 code.
	 * @return bool
	 */
	public function is_enabled( $code ) {
		$enabled = $this->enabled();
		return isset( $enabled[ $code ] );
	}

	/**
	 * Best sign language for a spoken locale.
	 *
	 * Falls back to the enabled language whose `source` matches the locale's
	 * base language, then to the configured site default.
	 *
	 * @param string $locale WordPress or Polylang locale, e.g. `el_GR` or `el`.
	 * @return string|null ISO 639-3 code.
	 */
	public function for_locale( $locale ) {
		$enabled = $this->enabled();
		if ( empty( $enabled ) ) {
			return null;
		}

		$locale = str_replace( '-', '_', (string) $locale );
		$base   = strtok( $locale, '_' );

		// Exact locale match wins.
		foreach ( $enabled as $code => $language ) {
			if ( in_array( $locale, $language['locales'], true ) ) {
				return $code;
			}
		}

		// Then a match on the base language, e.g. `pt` for `pt_PT`.
		foreach ( $enabled as $code => $language ) {
			foreach ( $language['locales'] as $candidate ) {
				if ( strtok( $candidate, '_' ) === $base ) {
					return $code;
				}
			}
		}

		// Then any enabled sign language reading that spoken language.
		foreach ( $enabled as $code => $language ) {
			if ( $language['source'] === $base ) {
				return $code;
			}
		}

		$settings = get_option( SLT_Settings::OPTION, array() );
		$default  = isset( $settings['default_language'] ) ? $settings['default_language'] : '';

		if ( $default && isset( $enabled[ $default ] ) ) {
			return $default;
		}

		return key( $enabled );
	}

	/**
	 * Spoken language code a sign language reads from.
	 *
	 * @param string $code ISO 639-3 code.
	 * @return string Two-letter spoken language code.
	 */
	public function source_language( $code ) {
		$language = $this->get( $code );
		return $language ? $language['source'] : 'en';
	}

	/**
	 * Compact list suitable for JSON output to the browser.
	 *
	 * @return array<int,array>
	 */
	public function to_array() {
		$out = array();
		foreach ( $this->enabled() as $code => $language ) {
			$out[] = array(
				'code'   => $code,
				'abbr'   => $language['abbr'],
				'name'   => $language['name'],
				'native' => $language['native'],
				'source' => $language['source'],
			);
		}
		return $out;
	}
}
