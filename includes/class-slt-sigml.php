<?php
/**
 * SiGML document assembly.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds SiGML documents from lexicon transcriptions.
 *
 * SiGML is the XML serialisation of HamNoSys and is the input format understood
 * by the JASigning/CWASA family of browser avatars. It is sign-language neutral,
 * which is why one renderer can serve all five languages: only the per-sign
 * transcriptions differ.
 *
 * @link https://vh.cmp.uea.ac.uk/index.php/SiGML_Tools
 */
class SLT_Sigml {

	/**
	 * Wrap a sequence of lexicon entries into one SiGML document.
	 *
	 * @param array<int,array> $entries Lexicon entries carrying `sigml`.
	 * @return string SiGML XML, or an empty string when nothing is renderable.
	 */
	public static function document( array $entries ) {
		$signs = array();

		foreach ( $entries as $entry ) {
			$sign = self::sign_element( $entry );
			if ( '' !== $sign ) {
				$signs[] = $sign;
			}
		}

		if ( empty( $signs ) ) {
			return '';
		}

		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<sigml>' . "\n" . implode( "\n", $signs ) . "\n" . '</sigml>';
	}

	/**
	 * Render one entry as an `hns_sign` element.
	 *
	 * Entries may store either a complete `<hns_sign>` element (as exported by
	 * eSIGN or the HamNoSys editor) or a bare sequence of HamNoSys element tags.
	 * Both forms are accepted so imported corpora do not need reshaping.
	 *
	 * @param array $entry Lexicon entry.
	 * @return string
	 */
	public static function sign_element( array $entry ) {
		$sigml = isset( $entry['sigml'] ) ? trim( (string) $entry['sigml'] ) : '';
		if ( '' === $sigml ) {
			return '';
		}

		// Already a complete sign element: pass through, but drop any wrapping
		// <sigml> root so several entries can be concatenated.
		if ( false !== stripos( $sigml, '<hns_sign' ) || false !== stripos( $sigml, '<hamgestural_sign' ) ) {
			$sigml = preg_replace( '#<\?xml[^>]*\?>#i', '', $sigml );
			$sigml = preg_replace( '#</?sigml[^>]*>#i', '', $sigml );
			return trim( (string) $sigml );
		}

		$gloss = isset( $entry['gloss'] ) ? $entry['gloss'] : '';

		// Bare HamNoSys tags: wrap them in the manual channel.
		if ( false === stripos( $sigml, '<hamnosys_manual' ) ) {
			$sigml = '<hamnosys_manual>' . $sigml . '</hamnosys_manual>';
		}

		return sprintf(
			'<hns_sign gloss="%s">%s</hns_sign>',
			esc_attr( $gloss ),
			$sigml
		);
	}

	/**
	 * Reject transcriptions containing anything but HamNoSys markup.
	 *
	 * SiGML is injected into a third-party renderer, so the stored value is
	 * validated on save rather than trusted at render time.
	 *
	 * @param string $sigml Candidate transcription.
	 * @return true|WP_Error
	 */
	public static function validate( $sigml ) {
		$sigml = trim( (string) $sigml );
		if ( '' === $sigml ) {
			return true;
		}

		if ( preg_match( '#<\s*(script|iframe|object|embed|style|link|meta)\b#i', $sigml ) ) {
			return new WP_Error( 'slt_sigml_unsafe', __( 'SiGML may not contain scripting or embedding elements.', 'ai-sign-language-tool' ) );
		}

		if ( preg_match( '#\son[a-z]+\s*=#i', $sigml ) ) {
			return new WP_Error( 'slt_sigml_unsafe', __( 'SiGML may not contain event handler attributes.', 'ai-sign-language-tool' ) );
		}

		// Parse it so a malformed fragment is caught before it reaches a visitor.
		$previous = libxml_use_internal_errors( true );
		$document = simplexml_load_string( '<sigml>' . $sigml . '</sigml>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( false === $document ) {
			return new WP_Error( 'slt_sigml_malformed', __( 'SiGML is not well-formed XML.', 'ai-sign-language-tool' ) );
		}

		return true;
	}
}
