<?php
/**
 * Rendering engines: gloss sequence to playable payload.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Converts a glossed sequence into something the browser player can perform.
 *
 * Two engines ship:
 *
 * - `clips` concatenates one pre-rendered avatar clip per sign. Nothing is
 *   fetched from a third party, it works on any hosting, and the same lexicon
 *   later accepts human signer recordings without a code change.
 * - `sigml` emits a SiGML document for a JASigning/CWASA avatar, which
 *   synthesises the signing live from HamNoSys transcriptions.
 *
 * Both read the same lexicon, so a site can switch engines once it has the
 * assets for the other one.
 */
class SLT_Engine {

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
	 * Available engines.
	 *
	 * @return array<string,string>
	 */
	public static function engines() {
		return array(
			'clips' => __( 'Avatar clips (self-hosted, no third-party requests)', 'ai-sign-language-tool' ),
			'sigml' => __( 'SiGML avatar (live synthesis via JASigning/CWASA)', 'ai-sign-language-tool' ),
		);
	}

	/**
	 * Build a playable payload from a glosser result.
	 *
	 * @param array  $glossed Result of SLT_Glosser::gloss().
	 * @param string $sl      Sign language code.
	 * @return array
	 */
	public function build( array $glossed, $sl ) {
		$engine = $this->settings->get( 'engine', 'clips' );
		$engine = in_array( $engine, array_keys( self::engines() ), true ) ? $engine : 'clips';

		$sentences    = array();
		$gloss_lines  = array();
		$renderable   = 0;
		$unrenderable = 0;

		foreach ( $glossed['sentences'] as $sentence ) {
			$items  = array();
			$labels = array();

			foreach ( $sentence['tokens'] as $token ) {
				$labels[] = $token['gloss'];

				// A fingerspelled word expands into one item per letter so the
				// player can pace them individually.
				if ( SLT_Glosser::KIND_FINGERSPELL === $token['kind'] && ! empty( $token['letters'] ) ) {
					foreach ( $token['letters'] as $index => $letter ) {
						$item = $this->item( $letter, $engine );
						if ( $item ) {
							$item['gloss']    = SLT_Text::upper( $token['surface'] );
							$item['kind']     = SLT_Glosser::KIND_FINGERSPELL;
							$item['spelling'] = true;
							$item['position'] = $index;
							$items[]          = $item;
							$renderable++;
						} else {
							$unrenderable++;
						}
					}
					continue;
				}

				if ( SLT_Glosser::KIND_MISSING === $token['kind'] || empty( $token['entry'] ) ) {
					// Kept in the sequence so the gloss caption stays faithful,
					// but flagged as having nothing to play.
					$items[] = array(
						'gloss'  => $token['gloss'],
						'kind'   => SLT_Glosser::KIND_MISSING,
						'status' => 'unavailable',
					);
					$unrenderable++;
					continue;
				}

				$item = $this->item( $token['entry'], $engine );
				if ( $item ) {
					$item['kind'] = $token['kind'];
					$items[]      = $item;
					$renderable++;
				} else {
					$items[] = array(
						'gloss'  => $token['gloss'],
						'kind'   => SLT_Glosser::KIND_MISSING,
						'status' => 'unavailable',
					);
					$unrenderable++;
				}
			}

			$line          = implode( ' ', $labels );
			$gloss_lines[] = $line;

			$block = array(
				'source' => $sentence['source'],
				'gloss'  => $line,
				'items'  => $items,
			);

			// The SiGML engine performs a whole sentence in one call, so the
			// document is assembled here rather than per item.
			if ( 'sigml' === $engine ) {
				$entries = array();
				foreach ( $sentence['tokens'] as $token ) {
					if ( SLT_Glosser::KIND_FINGERSPELL === $token['kind'] && ! empty( $token['letters'] ) ) {
						foreach ( $token['letters'] as $letter ) {
							$entries[] = $letter;
						}
					} elseif ( ! empty( $token['entry'] ) ) {
						$entries[] = $token['entry'];
					}
				}
				$block['sigml'] = SLT_Sigml::document( $entries );
			}

			$sentences[] = $block;
		}

		$total = $renderable + $unrenderable;

		return array(
			'type'         => $engine,
			'sl'           => $sl,
			'sentences'    => $sentences,
			'gloss'        => implode( ' · ', $gloss_lines ),
			'coverage'     => isset( $glossed['coverage'] ) ? (float) $glossed['coverage'] : 0.0,
			'renderable'   => $renderable,
			'unrenderable' => $unrenderable,
			'playable'     => $total > 0 ? round( $renderable / $total, 4 ) : 0.0,
			'avatar'       => $this->settings->get( 'sigml_avatar', 'anna' ),
		);
	}

	/**
	 * Build one playable item from a lexicon entry.
	 *
	 * @param array  $entry  Lexicon entry.
	 * @param string $engine Engine key.
	 * @return array|null Null when the entry has no asset for this engine.
	 */
	private function item( array $entry, $engine ) {
		if ( 'sigml' === $engine ) {
			if ( '' === trim( (string) $entry['sigml'] ) ) {
				return null;
			}
			return array(
				'id'       => $entry['id'],
				'gloss'    => SLT_Text::upper( $entry['gloss'] ),
				'sigml'    => SLT_Sigml::sign_element( $entry ),
				'status'   => $entry['status'],
				'duration' => $entry['duration'],
			);
		}

		if ( '' === trim( (string) $entry['video'] ) ) {
			return null;
		}

		return array(
			'id'       => $entry['id'],
			'gloss'    => SLT_Text::upper( $entry['gloss'] ),
			'video'    => $entry['video'],
			'poster'   => $entry['poster'],
			'duration' => $entry['duration'],
			'status'   => $entry['status'],
		);
	}
}
