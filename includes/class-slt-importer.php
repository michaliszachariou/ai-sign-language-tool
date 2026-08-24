<?php
/**
 * Lexicon CSV import and export.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bulk transfer for sign lexicons.
 *
 * Lexicons arrive from corpora and national dictionaries as spreadsheets, and
 * leave again when a partner needs to review them offline, so CSV is the pivot
 * format. Import is idempotent: re-importing a corrected file updates the
 * existing signs in place rather than duplicating them.
 */
class SLT_Importer {

	/**
	 * Recognised CSV columns, in the order used for export.
	 */
	const COLUMNS = array( 'gloss', 'sl', 'lemmas', 'sigml', 'video', 'poster', 'duration', 'type', 'status', 'source', 'notes', 'description' );

	/**
	 * Lexicon.
	 *
	 * @var SLT_Lexicon
	 */
	private $lexicon;

	/**
	 * Languages.
	 *
	 * @var SLT_Languages
	 */
	private $languages;

	/**
	 * Constructor.
	 *
	 * @param SLT_Lexicon   $lexicon   Lexicon.
	 * @param SLT_Languages $languages Languages.
	 */
	public function __construct( SLT_Lexicon $lexicon, SLT_Languages $languages ) {
		$this->lexicon   = $lexicon;
		$this->languages = $languages;
	}

	/**
	 * Import a CSV file.
	 *
	 * @param string $path        Absolute path to an uploaded file.
	 * @param string $default_sl  Sign language for rows that omit one.
	 * @param bool   $dry_run     Parse and report without writing.
	 * @return array{created:int,updated:int,skipped:int,errors:array,rows:int}
	 */
	public function import( $path, $default_sl = '', $dry_run = false ) {
		$result = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'errors'  => array(),
			'rows'    => 0,
		);

		if ( ! is_readable( $path ) ) {
			$result['errors'][] = __( 'The uploaded file could not be read.', 'ai-sign-language-tool' );
			return $result;
		}

		$handle = fopen( $path, 'r' );
		if ( ! $handle ) {
			$result['errors'][] = __( 'The uploaded file could not be opened.', 'ai-sign-language-tool' );
			return $result;
		}

		$header = fgetcsv( $handle );
		if ( ! $header ) {
			fclose( $handle );
			$result['errors'][] = __( 'The file is empty.', 'ai-sign-language-tool' );
			return $result;
		}

		// Strip a UTF-8 BOM, which Excel writes and which otherwise corrupts the
		// first column name.
		if ( isset( $header[0] ) ) {
			$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] );
		}

		$map = array();
		foreach ( $header as $index => $name ) {
			$name = strtolower( trim( (string) $name ) );
			if ( in_array( $name, self::COLUMNS, true ) ) {
				$map[ $name ] = $index;
			}
		}

		if ( ! isset( $map['gloss'] ) ) {
			fclose( $handle );
			$result['errors'][] = __( 'The file needs at least a "gloss" column.', 'ai-sign-language-tool' );
			return $result;
		}

		$line = 1;
		while ( false !== ( $row = fgetcsv( $handle ) ) ) {
			$line++;

			// fgetcsv yields array(null) for a blank line.
			if ( ! is_array( $row ) || ( 1 === count( $row ) && ( null === $row[0] || '' === trim( (string) $row[0] ) ) ) ) {
				continue;
			}

			$result['rows']++;

			$data = array();
			foreach ( $map as $name => $index ) {
				$data[ $name ] = isset( $row[ $index ] ) ? trim( (string) $row[ $index ] ) : '';
			}

			if ( empty( $data['sl'] ) ) {
				$data['sl'] = $default_sl;
			}

			if ( '' === $data['gloss'] ) {
				$result['skipped']++;
				continue;
			}

			if ( ! $this->languages->get( $data['sl'] ) ) {
				$result['skipped']++;
				/* translators: 1: CSV line number, 2: sign language code. */
				$result['errors'][] = sprintf( __( 'Line %1$d: unknown sign language "%2$s".', 'ai-sign-language-tool' ), $line, $data['sl'] );
				continue;
			}

			if ( ! empty( $data['sigml'] ) ) {
				$valid = SLT_Sigml::validate( $data['sigml'] );
				if ( is_wp_error( $valid ) ) {
					$result['skipped']++;
					/* translators: 1: CSV line number, 2: error message. */
					$result['errors'][] = sprintf( __( 'Line %1$d: %2$s', 'ai-sign-language-tool' ), $line, $valid->get_error_message() );
					continue;
				}
			}

			$existing = $this->lexicon->find_by_gloss( $data['gloss'], $data['sl'] );

			if ( $dry_run ) {
				if ( $existing ) {
					$result['updated']++;
				} else {
					$result['created']++;
				}
				continue;
			}

			$saved = $this->lexicon->upsert( $data );

			if ( is_wp_error( $saved ) ) {
				$result['skipped']++;
				/* translators: 1: CSV line number, 2: error message. */
				$result['errors'][] = sprintf( __( 'Line %1$d: %2$s', 'ai-sign-language-tool' ), $line, $saved->get_error_message() );
				continue;
			}

			if ( $existing ) {
				$result['updated']++;
			} else {
				$result['created']++;
			}
		}

		fclose( $handle );

		// Keep the error list readable when a whole file is malformed.
		if ( count( $result['errors'] ) > 25 ) {
			$extra             = count( $result['errors'] ) - 25;
			$result['errors']  = array_slice( $result['errors'], 0, 25 );
			/* translators: %d: number of additional errors. */
			$result['errors'][] = sprintf( __( '…and %d more problems.', 'ai-sign-language-tool' ), $extra );
		}

		return $result;
	}

	/**
	 * Stream the lexicon out as CSV.
	 *
	 * @param string $sl Optional sign language filter.
	 */
	public function export( $sl = '' ) {
		$args = array(
			'post_type'      => SLT_Lexicon::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'paged'          => 1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		if ( $sl ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => SLT_Lexicon::TAXONOMY,
					'field'    => 'slug',
					'terms'    => $sl,
				),
			);
		}

		$filename = 'sign-lexicon-' . ( $sl ? $sl . '-' : '' ) . gmdate( 'Ymd' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' );

		// BOM so Excel opens Greek and Polish correctly.
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, self::COLUMNS );

		do {
			$query = new WP_Query( $args );

			foreach ( $query->posts as $post ) {
				$entry = $this->lexicon->hydrate( $post->ID );
				if ( ! $entry ) {
					continue;
				}

				$terms    = wp_get_object_terms( $post->ID, SLT_Lexicon::TAXONOMY, array( 'fields' => 'slugs' ) );
				$language = ! is_wp_error( $terms ) && ! empty( $terms ) ? $terms[0] : '';

				fputcsv(
					$out,
					array(
						$entry['gloss'],
						$language,
						(string) get_post_meta( $post->ID, '_slt_lemmas', true ),
						$entry['sigml'],
						$entry['video'],
						$entry['poster'],
						$entry['duration'],
						$entry['type'],
						$entry['status'],
						$entry['source'],
						$entry['notes'],
						$post->post_content,
					)
				);
			}

			$args['paged']++;
		} while ( $args['paged'] <= $query->max_num_pages );

		fclose( $out );
		exit;
	}

	/**
	 * A ready-to-fill template file, including the fingerspelling convention.
	 */
	public function export_template() {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sign-lexicon-template.csv"' );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, self::COLUMNS );

		$examples = array(
			array( 'SCHOOL', 'gss', 'σχολειο, σχολεια, σχολικοσ', '', 'https://example.org/signs/gss/school.mp4', '', '1400', 'lexical', 'unverified', 'Partner dictionary v1', 'Replace with a real recording.', '' ),
			array( 'A', 'gss', 'fs:α', '', 'https://example.org/signs/gss/fs-alpha.mp4', '', '600', 'fingerspell', 'unverified', 'Manual alphabet', 'Fingerspelling entries use the lemma form fs:<letter>.', '' ),
		);

		foreach ( $examples as $row ) {
			fputcsv( $out, $row );
		}

		fclose( $out );
		exit;
	}
}
