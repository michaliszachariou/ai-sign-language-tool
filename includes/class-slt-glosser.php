<?php
/**
 * Spoken text to sign gloss pipeline.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rule-based glosser.
 *
 * This is deliberately not a translator. It produces a gloss sequence — an
 * ordered list of lexicon entries — by dropping function words, lemmatising
 * what is left and applying a small set of reordering heuristics. Real sign
 * languages carry meaning in simultaneous non-manual channels this pipeline
 * cannot express, which is precisely why every output is labelled unverified
 * and routed through the review queue.
 *
 * The pipeline runs entirely in PHP so it works on shared hosting with no
 * external service.
 */
class SLT_Glosser {

	const KIND_LEXICAL     = 'lexical';
	const KIND_FINGERSPELL = 'fingerspell';
	const KIND_NUMBER      = 'number';
	const KIND_MISSING     = 'missing';

	/**
	 * Lexicon service.
	 *
	 * @var SLT_Lexicon
	 */
	private $lexicon;

	/**
	 * Settings service.
	 *
	 * @var SLT_Settings
	 */
	private $settings;

	/**
	 * Loaded rule sets, keyed by spoken language code.
	 *
	 * @var array<string,array>
	 */
	private $rules = array();

	/**
	 * Constructor.
	 *
	 * @param SLT_Lexicon  $lexicon  Lexicon.
	 * @param SLT_Settings $settings Settings.
	 */
	public function __construct( SLT_Lexicon $lexicon, SLT_Settings $settings ) {
		$this->lexicon  = $lexicon;
		$this->settings = $settings;
	}

	/**
	 * Load the rule set for a spoken language, falling back to English.
	 *
	 * @param string $language Two-letter spoken language code.
	 * @return array
	 */
	public function rules( $language ) {
		$language = preg_replace( '/[^a-z]/', '', strtolower( (string) $language ) );

		if ( isset( $this->rules[ $language ] ) ) {
			return $this->rules[ $language ];
		}

		$path = SLT_PATH . 'data/rules/' . $language . '.php';
		if ( ! is_readable( $path ) ) {
			$path     = SLT_PATH . 'data/rules/en.php';
			$language = 'en';
			if ( isset( $this->rules['en'] ) ) {
				return $this->rules['en'];
			}
		}

		$rules = include $path;
		$rules = wp_parse_args(
			is_array( $rules ) ? $rules : array(),
			array(
				'stopwords' => array(),
				'negation'  => array(),
				'time'      => array(),
				'question'  => array(),
				'irregular' => array(),
				'suffixes'  => array(),
			)
		);

		// Flip the word lists once so membership tests are O(1) per token.
		$rules['stopwords'] = array_flip( array_map( array( 'SLT_Text', 'normalize_lemma' ), $rules['stopwords'] ) );
		$rules['negation']  = array_flip( array_map( array( 'SLT_Text', 'normalize_lemma' ), $rules['negation'] ) );
		$rules['time']      = array_flip( array_map( array( 'SLT_Text', 'normalize_lemma' ), $rules['time'] ) );
		$rules['question']  = array_flip( array_map( array( 'SLT_Text', 'normalize_lemma' ), $rules['question'] ) );

		/**
		 * Filter a loaded rule set.
		 *
		 * @param array  $rules    Rule set.
		 * @param string $language Spoken language code.
		 */
		$rules = apply_filters( 'slt_glosser_rules', $rules, $language );

		$this->rules[ $language ] = $rules;
		return $rules;
	}

	/**
	 * Gloss a block of text.
	 *
	 * @param string $text     Plain or HTML source text.
	 * @param string $sl       Sign language code.
	 * @param string $source   Spoken language code the text is written in.
	 * @param int    $post_id  Post the text came from, for the missing report.
	 * @return array{sentences:array,coverage:float,missing:array,plain:string}
	 */
	public function gloss( $text, $sl, $source, $post_id = 0 ) {
		$plain = SLT_Text::to_plain( $text );
		$rules = $this->rules( $source );

		$sentences = array();
		$prepared  = array();

		foreach ( SLT_Text::sentences( $plain ) as $sentence ) {
			$tokens = $this->prepare_tokens( $sentence, $rules );
			if ( empty( $tokens ) ) {
				continue;
			}
			$prepared[] = array(
				'source' => $sentence,
				'tokens' => $tokens,
			);
		}

		if ( empty( $prepared ) ) {
			return array(
				'sentences' => array(),
				'coverage'  => 0.0,
				'missing'   => array(),
				'plain'     => $plain,
			);
		}

		// Resolve every candidate form for the whole block in a single query.
		$candidates = array();
		foreach ( $prepared as $block ) {
			foreach ( $block['tokens'] as $token ) {
				foreach ( $token['candidates'] as $candidate ) {
					$candidates[ $candidate ] = true;
				}
			}
		}
		$entries = $this->lexicon->lookup_many( array_keys( $candidates ), $sl );

		$alphabet = $this->settings->get( 'fingerspell_unknown' ) ? $this->load_alphabet( $sl ) : array();

		$resolved = 0;
		$total    = 0;
		$missing  = array();

		foreach ( $prepared as $block ) {
			$out = array();
			foreach ( $block['tokens'] as $token ) {
				$total++;
				$entry = null;
				foreach ( $token['candidates'] as $candidate ) {
					if ( isset( $entries[ $candidate ] ) ) {
						$entry = $entries[ $candidate ];
						break;
					}
				}

				if ( $entry ) {
					$resolved++;
					$out[] = array(
						'kind'    => 'number' === $token['type'] ? self::KIND_NUMBER : self::KIND_LEXICAL,
						'gloss'   => SLT_Text::upper( $entry['gloss'] ),
						'lemma'   => $token['lemma'],
						'surface' => $token['surface'],
						'entry'   => $entry,
						'role'    => $token['role'],
					);
					continue;
				}

				$missing[ $token['lemma'] ] = $token['surface'];

				$spelled = $this->fingerspell( $token['surface'], $alphabet );
				if ( ! empty( $spelled ) ) {
					$out[] = array(
						'kind'    => self::KIND_FINGERSPELL,
						'gloss'   => SLT_Text::upper( $token['surface'] ),
						'lemma'   => $token['lemma'],
						'surface' => $token['surface'],
						'letters' => $spelled,
						'role'    => $token['role'],
					);
					continue;
				}

				if ( $this->settings->get( 'skip_unknown' ) ) {
					continue;
				}

				$out[] = array(
					'kind'    => self::KIND_MISSING,
					'gloss'   => SLT_Text::upper( $token['surface'] ),
					'lemma'   => $token['lemma'],
					'surface' => $token['surface'],
					'role'    => $token['role'],
				);
			}

			$out = $this->reorder( $out );

			if ( ! empty( $out ) ) {
				$sentences[] = array(
					'source' => $block['source'],
					'tokens' => $out,
				);
			}
		}

		foreach ( $missing as $lemma => $surface ) {
			$this->lexicon->record_missing( $sl, $lemma, $surface, $post_id );
		}

		return array(
			'sentences' => $sentences,
			'coverage'  => $total > 0 ? round( $resolved / $total, 4 ) : 0.0,
			'missing'   => $missing,
			'plain'     => $plain,
		);
	}

	/**
	 * Turn one sentence into content tokens with lookup candidates attached.
	 *
	 * @param string $sentence Sentence text.
	 * @param array  $rules    Rule set.
	 * @return array<int,array>
	 */
	private function prepare_tokens( $sentence, array $rules ) {
		$tokens = array();

		foreach ( SLT_Text::tokenize( $sentence ) as $token ) {
			$lemma = SLT_Text::normalize_lemma( $token['surface'] );
			if ( '' === $lemma ) {
				continue;
			}

			$role = 'content';
			if ( isset( $rules['negation'][ $lemma ] ) ) {
				$role = 'negation';
			} elseif ( isset( $rules['question'][ $lemma ] ) ) {
				$role = 'question';
			} elseif ( isset( $rules['time'][ $lemma ] ) ) {
				$role = 'time';
			} elseif ( isset( $rules['stopwords'][ $lemma ] ) ) {
				// Function words carry no sign of their own and are dropped.
				continue;
			}

			$tokens[] = array(
				'surface'    => $token['surface'],
				'type'       => $token['type'],
				'lemma'      => $lemma,
				'role'       => $role,
				'candidates' => $this->candidates( $lemma, $rules ),
			);
		}

		return $tokens;
	}

	/**
	 * Ordered list of lookup keys to try for one lemma.
	 *
	 * @param string $lemma Normalised lemma.
	 * @param array  $rules Rule set.
	 * @return string[]
	 */
	private function candidates( $lemma, array $rules ) {
		$candidates = array( $lemma => true );
		$folded     = SLT_Text::fold( $lemma );

		// Rules are applied to the accented form and again to the folded one.
		// Greek moves its accent as a word inflects, and Polish alternates
		// ł/l and ó/o across cases, so a rule table written in either form has
		// to be reachable from both.
		$bases = array( $lemma );
		if ( $folded !== $lemma ) {
			$bases[] = $folded;
		}

		foreach ( $bases as $base ) {
			if ( isset( $rules['irregular'][ $base ] ) ) {
				$candidates[ SLT_Text::normalize_lemma( $rules['irregular'][ $base ] ) ] = true;
			}

			$length = function_exists( 'mb_strlen' ) ? mb_strlen( $base, 'UTF-8' ) : strlen( $base );

			foreach ( $rules['suffixes'] as $rule ) {
				$suffix = isset( $rule['suffix'] ) ? $rule['suffix'] : '';
				$min    = isset( $rule['min'] ) ? (int) $rule['min'] : 4;
				if ( '' === $suffix || $length < $min ) {
					continue;
				}
				if ( ! $this->ends_with( $base, $suffix ) ) {
					continue;
				}
				$suffix_length = function_exists( 'mb_strlen' ) ? mb_strlen( $suffix, 'UTF-8' ) : strlen( $suffix );
				$stem          = function_exists( 'mb_substr' )
					? mb_substr( $base, 0, $length - $suffix_length, 'UTF-8' )
					: substr( $base, 0, $length - $suffix_length );
				$replacement   = isset( $rule['replace'] ) ? $rule['replace'] : '';

				$candidates[ $stem . $replacement ] = true;
			}
		}

		// The bare folded form comes last: it is the loosest match and must not
		// win over an exact one.
		$candidates[ $folded ] = true;

		return array_values( array_filter( array_keys( $candidates ) ) );
	}

	/**
	 * Multibyte-safe suffix test.
	 *
	 * @param string $haystack Subject.
	 * @param string $needle   Suffix.
	 * @return bool
	 */
	private function ends_with( $haystack, $needle ) {
		$length = strlen( $needle );
		if ( 0 === $length ) {
			return true;
		}
		return substr( $haystack, -$length ) === $needle;
	}

	/**
	 * Apply reordering heuristics to a glossed sentence.
	 *
	 * Time expressions move to the front and negation and wh-words move to the
	 * end. These tendencies are shared by many sign languages but hold for none
	 * of them absolutely, so they are filterable per sign language.
	 *
	 * @param array $tokens Glossed tokens.
	 * @return array
	 */
	private function reorder( array $tokens ) {
		if ( count( $tokens ) < 2 ) {
			return $tokens;
		}

		$time     = array();
		$body     = array();
		$trailing = array();

		foreach ( $tokens as $token ) {
			$role = isset( $token['role'] ) ? $token['role'] : 'content';
			if ( 'time' === $role ) {
				$time[] = $token;
			} elseif ( 'negation' === $role || 'question' === $role ) {
				$trailing[] = $token;
			} else {
				$body[] = $token;
			}
		}

		$ordered = array_merge( $time, $body, $trailing );

		/**
		 * Filter the reordered gloss sequence for one sentence.
		 *
		 * @param array $ordered Reordered tokens.
		 * @param array $tokens  Original order.
		 */
		return apply_filters( 'slt_reorder_sentence', $ordered, $tokens );
	}

	/**
	 * The manual alphabet for one sign language, keyed by lower-case letter.
	 *
	 * Fingerspelling entries live in the lexicon like any other sign, with a
	 * lemma of `fs:a`, `fs:b` and so on. When no alphabet has been imported the
	 * array is empty and unknown words fall through to the missing report
	 * rather than being rendered as something invented.
	 *
	 * @param string $sl Sign language code.
	 * @return array<string,array>
	 */
	private function load_alphabet( $sl ) {
		$letters = array();
		foreach ( range( 'a', 'z' ) as $letter ) {
			$letters[] = 'fs:' . $letter;
		}

		// Greek and Polish letters that are not in the Latin a-z range.
		$extra = array(
			'gss' => array( 'α', 'β', 'γ', 'δ', 'ε', 'ζ', 'η', 'θ', 'ι', 'κ', 'λ', 'μ', 'ν', 'ξ', 'ο', 'π', 'ρ', 'σ', 'τ', 'υ', 'φ', 'χ', 'ψ', 'ω' ),
			'pso' => array( 'ą', 'ć', 'ę', 'ł', 'ń', 'ó', 'ś', 'ź', 'ż' ),
		);
		if ( isset( $extra[ $sl ] ) ) {
			foreach ( $extra[ $sl ] as $letter ) {
				$letters[] = 'fs:' . $letter;
			}
		}

		$entries  = $this->lexicon->lookup_many( $letters, $sl );
		$alphabet = array();
		foreach ( $entries as $key => $entry ) {
			$alphabet[ substr( $key, 3 ) ] = $entry;
		}

		return $alphabet;
	}

	/**
	 * Expand a word into letter entries.
	 *
	 * Returns an empty array unless every letter is present, because a partly
	 * spelled word is worse than no word: it reads as a different word.
	 *
	 * @param string $word     Surface form.
	 * @param array  $alphabet Letter entries.
	 * @return array<int,array>
	 */
	private function fingerspell( $word, array $alphabet ) {
		if ( empty( $alphabet ) ) {
			return array();
		}

		$word    = SLT_Text::lower( $word );
		$letters = preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY );
		$out     = array();

		foreach ( (array) $letters as $letter ) {
			if ( ! preg_match( '/\p{L}/u', $letter ) ) {
				continue;
			}
			$letter = 'ς' === $letter ? 'σ' : $letter;
			if ( ! isset( $alphabet[ $letter ] ) ) {
				return array();
			}
			$out[] = $alphabet[ $letter ];
		}

		return $out;
	}
}
