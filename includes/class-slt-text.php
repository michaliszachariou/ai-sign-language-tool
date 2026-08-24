<?php
/**
 * Unicode-aware text utilities shared by the glosser and the lexicon.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static text helpers.
 *
 * Every method here has to survive Greek and Polish, so nothing uses the
 * byte-oriented `str*` family on user text.
 */
class SLT_Text {

	/**
	 * Strip markup and shortcodes down to plain readable text.
	 *
	 * @param string $html Raw content.
	 * @return string
	 */
	public static function to_plain( $html ) {
		$text = (string) $html;
		$text = strip_shortcodes( $text );
		// Turn block boundaries into sentence boundaries so headings do not run
		// into the paragraph beneath them.
		$text = preg_replace( '#</(p|div|li|h[1-6]|td|th|blockquote|tr)>#i', ". ", $text );
		$text = preg_replace( '#<br\s*/?>#i', '. ', $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		// Block boundaries insert a full stop, which doubles up when the block
		// already ended with one.
		$text = preg_replace( '/([.!?;:])(\s*[.!?;:])+/u', '$1', (string) $text );
		return trim( (string) $text );
	}

	/**
	 * Split plain text into sentences.
	 *
	 * Deliberately simple: sign language output is chunked per sentence so the
	 * player can show progress, and an over-clever splitter would break on the
	 * abbreviation-heavy course material this runs against.
	 *
	 * @param string $text Plain text.
	 * @return string[]
	 */
	public static function sentences( $text ) {
		$parts = preg_split( '/(?<=[.!?;·。])\s+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( $part );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}
		return $out ? $out : array_filter( array( trim( (string) $text ) ) );
	}

	/**
	 * Tokenise a sentence into words, numbers and terminal punctuation.
	 *
	 * @param string $sentence Sentence text.
	 * @return array<int,array{surface:string,type:string}>
	 */
	public static function tokenize( $sentence ) {
		$tokens = array();
		$raw    = preg_split( '/\s+/u', trim( (string) $sentence ), -1, PREG_SPLIT_NO_EMPTY );

		foreach ( (array) $raw as $chunk ) {
			// Peel leading and trailing punctuation off the word itself.
			$core = preg_replace( '/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $chunk );
			if ( '' === $core ) {
				continue;
			}

			if ( preg_match( '/^\p{N}[\p{N}.,:\/-]*$/u', $core ) ) {
				$tokens[] = array(
					'surface' => $core,
					'type'    => 'number',
				);
				continue;
			}

			$tokens[] = array(
				'surface' => $core,
				'type'    => 'word',
			);
		}

		return $tokens;
	}

	/**
	 * Lower-case and trim a token into its lexicon lookup key.
	 *
	 * Diacritics are preserved: they are phonemic in Greek and Polish, and
	 * folding them here would collide distinct lemmas.
	 *
	 * @param string $token Raw token.
	 * @return string
	 */
	public static function normalize_lemma( $token ) {
		$token = trim( (string) $token );
		if ( '' === $token ) {
			return '';
		}

		$token = preg_replace( '/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $token );
		if ( '' === $token ) {
			return '';
		}

		$token = self::lower( $token );

		// Greek final sigma is positional, not lexical: fold it so `φωσ` and
		// `φως` resolve to the same entry.
		$token = str_replace( 'ς', 'σ', $token );

		return $token;
	}

	/**
	 * Multibyte-safe lower-casing.
	 *
	 * @param string $text Input.
	 * @return string
	 */
	public static function lower( $text ) {
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( (string) $text, 'UTF-8' );
		}
		return strtolower( (string) $text );
	}

	/**
	 * Multibyte-safe upper-casing, used for gloss display.
	 *
	 * @param string $text Input.
	 * @return string
	 */
	public static function upper( $text ) {
		if ( function_exists( 'mb_strtoupper' ) ) {
			return mb_strtoupper( (string) $text, 'UTF-8' );
		}
		return strtoupper( (string) $text );
	}

	/**
	 * Strip diacritics for a secondary, looser lookup pass.
	 *
	 * Only used after an exact match has failed.
	 *
	 * @param string $text Input.
	 * @return string
	 */
	public static function fold( $text ) {
		$text = self::lower( (string) $text );

		// Unicode decomposition strips combining accents — Greek tonos, and the
		// Romance acute, grave and circumflex.
		if ( class_exists( 'Transliterator' ) ) {
			$transliterator = Transliterator::create( 'NFD; [:Nonspacing Mark:] Remove; NFC' );
			if ( $transliterator ) {
				$decomposed = $transliterator->transliterate( $text );
				if ( false !== $decomposed ) {
					$text = $decomposed;
				}
			}
		}

		// Decomposition does not touch letters whose diacritic is a stroke or
		// bar rather than a combining mark, so Polish ł survives it. The map
		// below runs either way: it finishes the job after decomposition, and
		// stands in for it entirely when intl is unavailable.
		$map = array(
			'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω',
			'ϊ' => 'ι', 'ϋ' => 'υ', 'ΐ' => 'ι', 'ΰ' => 'υ',
			'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'ą' => 'a',
			'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e',
			'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
			'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
			'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
			'ç' => 'c', 'ć' => 'c', 'ñ' => 'n', 'ń' => 'n',
			'ł' => 'l', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
		);

		return strtr( $text, $map );
	}

	/**
	 * Stable cache key for a piece of source text.
	 *
	 * @param string $text   Source text.
	 * @param string $sl     Sign language code.
	 * @param string $engine Rendering engine.
	 * @return string 64-char hash.
	 */
	public static function cache_key( $text, $sl, $engine ) {
		$normalized = self::lower( preg_replace( '/\s+/u', ' ', trim( (string) $text ) ) );
		return hash( 'sha256', $sl . '|' . $engine . '|' . SLT_VERSION . '|' . $normalized );
	}
}
