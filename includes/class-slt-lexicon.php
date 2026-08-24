<?php
/**
 * Sign lexicon: storage, lookup and coverage reporting.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * The lexicon is the heart of the plugin.
 *
 * Each entry is one sign in one sign language, carrying whatever renderable
 * form is available (a HamNoSys/SiGML transcription, an avatar clip, or both)
 * plus the set of source-language lemmas that should resolve to it.
 *
 * Lemmas are stored as repeated `_slt_lemma` meta rows rather than a serialised
 * blob, so a page translation can resolve every lemma it needs in one indexed
 * query instead of one query per word.
 */
class SLT_Lexicon {

	const POST_TYPE = 'slt_sign';
	const TAXONOMY  = 'slt_sign_language';

	const STATUS_UNVERIFIED = 'unverified';
	const STATUS_VERIFIED   = 'verified';
	const STATUS_REJECTED   = 'rejected';

	const TYPE_LEXICAL     = 'lexical';
	const TYPE_FINGERSPELL = 'fingerspell';
	const TYPE_NUMBER      = 'number';
	const TYPE_PUNCTUATION = 'punctuation';

	/**
	 * Registry.
	 *
	 * @var SLT_Languages
	 */
	private $languages;

	/**
	 * Per-request memo of resolved entries, keyed `sl:lemma`.
	 *
	 * @var array<string,array|null>
	 */
	private $memo = array();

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
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_taxonomy' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'sync_lemma_index' ), 10, 2 );
	}

	/**
	 * Register the sign post type.
	 */
	public function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Signs', 'ai-sign-language-tool' ),
					'singular_name'      => __( 'Sign', 'ai-sign-language-tool' ),
					'add_new_item'       => __( 'Add Sign', 'ai-sign-language-tool' ),
					'edit_item'          => __( 'Edit Sign', 'ai-sign-language-tool' ),
					'search_items'       => __( 'Search Signs', 'ai-sign-language-tool' ),
					'not_found'          => __( 'No signs found.', 'ai-sign-language-tool' ),
					'menu_name'          => __( 'Sign Lexicon', 'ai-sign-language-tool' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => false,
				'show_in_rest'    => false,
				'hierarchical'    => false,
				'supports'        => array( 'title', 'editor', 'revisions' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Register the sign language taxonomy.
	 *
	 * A taxonomy rather than a meta field, because it gives us free admin
	 * filtering and an indexed join for the batch lookup.
	 */
	public function register_taxonomy() {
		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Sign Languages', 'ai-sign-language-tool' ),
					'singular_name' => __( 'Sign Language', 'ai-sign-language-tool' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'hierarchical'      => false,
				'show_in_rest'      => false,
			)
		);

		$this->ensure_terms();
	}

	/**
	 * Keep a term per registered sign language so the admin filter is usable
	 * before any sign has been imported.
	 *
	 * Guarded by a fingerprint of the registry: this runs on `init`, so an
	 * unguarded version would issue a term lookup per language on every
	 * front-end request and write to the database from a read path.
	 */
	private function ensure_terms() {
		$codes       = array_keys( $this->languages->all() );
		$fingerprint = md5( implode( ',', $codes ) );

		if ( get_option( 'slt_terms_synced' ) === $fingerprint ) {
			return;
		}

		foreach ( $codes as $code ) {
			if ( ! term_exists( $code, self::TAXONOMY ) ) {
				$definition = $this->languages->get( $code );
				wp_insert_term( $definition['abbr'], self::TAXONOMY, array( 'slug' => $code ) );
			}
		}

		update_option( 'slt_terms_synced', $fingerprint, false );
	}

	/**
	 * Resolve many lemmas at once for one sign language.
	 *
	 * Runs a single indexed query regardless of how many lemmas are requested,
	 * which is what keeps a full-page translation to a couple of queries.
	 *
	 * @param string[] $lemmas Normalised lower-case lemmas.
	 * @param string   $sl     ISO 639-3 sign language code.
	 * @return array<string,array> Lemma to entry.
	 */
	public function lookup_many( array $lemmas, $sl ) {
		global $wpdb;

		$lemmas = array_values( array_unique( array_filter( array_map( 'strval', $lemmas ) ) ) );
		if ( empty( $lemmas ) ) {
			return array();
		}

		$found   = array();
		$pending = array();

		foreach ( $lemmas as $lemma ) {
			$key = $sl . ':' . $lemma;
			if ( array_key_exists( $key, $this->memo ) ) {
				if ( null !== $this->memo[ $key ] ) {
					$found[ $lemma ] = $this->memo[ $key ];
				}
			} else {
				$pending[] = $lemma;
			}
		}

		if ( empty( $pending ) ) {
			return $found;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $pending ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders are generated, values are bound.
		// Both the exact and the accent-folded index are searched in one pass.
		// Ordering by meta_key puts `_slt_lemma` ahead of `_slt_lemma_folded`,
		// so an exact match always beats a folded one for the same key.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value AS lemma, p.ID AS post_id, pm.meta_key AS source_key
				 FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				 WHERE pm.meta_key IN ( '_slt_lemma', '_slt_lemma_folded' )
				   AND pm.meta_value IN ( {$placeholders} )
				   AND p.post_type = %s
				   AND p.post_status = 'publish'
				   AND tt.taxonomy = %s
				   AND t.slug = %s
				 ORDER BY pm.meta_key ASC, p.ID ASC",
				array_merge( $pending, array( self::POST_TYPE, self::TAXONOMY, $sl ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		$by_lemma = array();
		$post_ids = array();
		foreach ( (array) $rows as $row ) {
			// First match wins; import order therefore defines precedence.
			if ( ! isset( $by_lemma[ $row['lemma'] ] ) ) {
				$by_lemma[ $row['lemma'] ] = (int) $row['post_id'];
				$post_ids[]                = (int) $row['post_id'];
			}
		}

		if ( ! empty( $post_ids ) ) {
			// Warm the meta cache so hydrate() does not fire a query per entry.
			update_meta_cache( 'post', array_unique( $post_ids ) );
		}

		foreach ( $pending as $lemma ) {
			if ( isset( $by_lemma[ $lemma ] ) ) {
				$entry                        = $this->hydrate( $by_lemma[ $lemma ] );
				$this->memo[ $sl . ':' . $lemma ] = $entry;
				if ( $entry ) {
					$found[ $lemma ] = $entry;
				}
			} else {
				$this->memo[ $sl . ':' . $lemma ] = null;
			}
		}

		return $found;
	}

	/**
	 * Resolve a single lemma.
	 *
	 * @param string $lemma Normalised lemma.
	 * @param string $sl    Sign language code.
	 * @return array|null
	 */
	public function lookup( $lemma, $sl ) {
		$found = $this->lookup_many( array( $lemma ), $sl );
		return isset( $found[ $lemma ] ) ? $found[ $lemma ] : null;
	}

	/**
	 * Build the renderable representation of one sign post.
	 *
	 * @param int $post_id Sign post ID.
	 * @return array|null
	 */
	public function hydrate( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$video = get_post_meta( $post_id, '_slt_video_url', true );
		if ( ! $video ) {
			$attachment = (int) get_post_meta( $post_id, '_slt_video_id', true );
			if ( $attachment ) {
				$video = wp_get_attachment_url( $attachment );
			}
		}

		$poster = get_post_meta( $post_id, '_slt_poster_url', true );
		if ( ! $poster ) {
			$attachment = (int) get_post_meta( $post_id, '_slt_poster_id', true );
			if ( $attachment ) {
				$poster = wp_get_attachment_url( $attachment );
			}
		}

		$status = get_post_meta( $post_id, '_slt_review_status', true );

		return array(
			'id'       => $post_id,
			'gloss'    => $post->post_title,
			'type'     => get_post_meta( $post_id, '_slt_type', true ) ?: self::TYPE_LEXICAL,
			'sigml'    => (string) get_post_meta( $post_id, '_slt_sigml', true ),
			'video'    => $video ? esc_url_raw( $video ) : '',
			'poster'   => $poster ? esc_url_raw( $poster ) : '',
			'duration' => (int) get_post_meta( $post_id, '_slt_duration', true ),
			'status'   => $status ?: self::STATUS_UNVERIFIED,
			'source'   => (string) get_post_meta( $post_id, '_slt_source_ref', true ),
			'notes'    => (string) get_post_meta( $post_id, '_slt_notes', true ),
		);
	}

	/**
	 * Rebuild the flat `_slt_lemma` rows from the editable comma-separated field.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function sync_lemma_index( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$raw = (string) get_post_meta( $post_id, '_slt_lemmas', true );

		// A sign with no explicit lemma list still answers to its own gloss.
		if ( '' === trim( $raw ) ) {
			$raw = $post->post_title;
		}

		$lemmas = self::parse_lemma_list( $raw );

		delete_post_meta( $post_id, '_slt_lemma' );
		delete_post_meta( $post_id, '_slt_lemma_folded' );

		$folded = array();
		foreach ( $lemmas as $lemma ) {
			add_post_meta( $post_id, '_slt_lemma', $lemma );

			// A parallel accent-folded index, so an inflected form whose
			// diacritics have shifted still reaches this sign.
			$stripped = SLT_Text::fold( $lemma );
			if ( $stripped !== $lemma ) {
				$folded[ $stripped ] = true;
			}
		}

		foreach ( array_keys( $folded ) as $lemma ) {
			add_post_meta( $post_id, '_slt_lemma_folded', $lemma );
		}

		$this->memo = array();
	}

	/**
	 * Normalise a comma or pipe separated lemma list.
	 *
	 * @param string $raw Raw field value.
	 * @return string[]
	 */
	public static function parse_lemma_list( $raw ) {
		$parts  = preg_split( '/[,|;\r\n]+/u', (string) $raw );
		$lemmas = array();
		foreach ( (array) $parts as $part ) {
			$lemma = SLT_Text::normalize_lemma( $part );
			if ( '' !== $lemma ) {
				$lemmas[ $lemma ] = true;
			}
		}
		return array_keys( $lemmas );
	}

	/**
	 * Insert or update a sign entry.
	 *
	 * @param array $data Entry fields.
	 * @return int|WP_Error Post ID.
	 */
	public function upsert( array $data ) {
		$gloss = isset( $data['gloss'] ) ? trim( wp_strip_all_tags( $data['gloss'] ) ) : '';
		$sl    = isset( $data['sl'] ) ? sanitize_key( $data['sl'] ) : '';

		if ( '' === $gloss ) {
			return new WP_Error( 'slt_missing_gloss', __( 'A sign needs a gloss.', 'ai-sign-language-tool' ) );
		}
		if ( ! $this->languages->get( $sl ) ) {
			return new WP_Error( 'slt_unknown_language', __( 'Unknown sign language code.', 'ai-sign-language-tool' ) );
		}

		$existing = $this->find_by_gloss( $gloss, $sl );

		$postarr = array(
			'post_type'    => self::POST_TYPE,
			'post_title'   => $gloss,
			'post_status'  => 'publish',
			'post_content' => isset( $data['description'] ) ? wp_kses_post( $data['description'] ) : '',
		);

		if ( $existing ) {
			$postarr['ID'] = $existing;
			$post_id       = wp_update_post( $postarr, true );
		} else {
			$post_id = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		wp_set_object_terms( $post_id, $sl, self::TAXONOMY, false );

		$map = array(
			'_slt_lemmas'        => isset( $data['lemmas'] ) ? $data['lemmas'] : '',
			'_slt_sigml'         => isset( $data['sigml'] ) ? $data['sigml'] : '',
			'_slt_video_url'     => isset( $data['video'] ) ? esc_url_raw( $data['video'] ) : '',
			'_slt_poster_url'    => isset( $data['poster'] ) ? esc_url_raw( $data['poster'] ) : '',
			'_slt_duration'      => isset( $data['duration'] ) ? absint( $data['duration'] ) : 0,
			'_slt_type'          => isset( $data['type'] ) ? sanitize_key( $data['type'] ) : self::TYPE_LEXICAL,
			'_slt_review_status' => isset( $data['status'] ) ? sanitize_key( $data['status'] ) : self::STATUS_UNVERIFIED,
			'_slt_source_ref'    => isset( $data['source'] ) ? sanitize_text_field( $data['source'] ) : '',
			'_slt_notes'         => isset( $data['notes'] ) ? sanitize_textarea_field( $data['notes'] ) : '',
		);

		foreach ( $map as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
		}

		$this->sync_lemma_index( $post_id, get_post( $post_id ) );
		$this->clear_missing( $sl, self::parse_lemma_list( $map['_slt_lemmas'] ?: $gloss ) );

		return $post_id;
	}

	/**
	 * Find an existing sign by gloss within one sign language.
	 *
	 * @param string $gloss Gloss label.
	 * @param string $sl    Sign language code.
	 * @return int|null
	 */
	public function find_by_gloss( $gloss, $sl ) {
		$query = new WP_Query(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'any',
				'title'                  => $gloss,
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'tax_query'              => array(
					array(
						'taxonomy' => self::TAXONOMY,
						'field'    => 'slug',
						'terms'    => $sl,
					),
				),
			)
		);
		return $query->have_posts() ? (int) $query->posts[0] : null;
	}

	/**
	 * Record a lemma the glosser could not resolve.
	 *
	 * @param string $sl      Sign language code.
	 * @param string $lemma   Unresolved lemma.
	 * @param string $surface Original surface form.
	 * @param int    $post_id Post the text came from.
	 */
	public function record_missing( $sl, $lemma, $surface = '', $post_id = 0 ) {
		global $wpdb;

		$table = SLT_Install::missing_table();
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (sl, lemma, surface, hits, last_post_id, last_seen)
				 VALUES (%s, %s, %s, 1, %d, %s)
				 ON DUPLICATE KEY UPDATE hits = hits + 1, last_post_id = VALUES(last_post_id), last_seen = VALUES(last_seen)",
				$sl,
				$lemma,
				mb_substr( (string) $surface, 0, 190 ),
				absint( $post_id ),
				$now
			)
		);
	}

	/**
	 * Drop lemmas from the missing list once they have been supplied.
	 *
	 * @param string   $sl     Sign language code.
	 * @param string[] $lemmas Lemmas now covered.
	 */
	public function clear_missing( $sl, array $lemmas ) {
		global $wpdb;

		if ( empty( $lemmas ) ) {
			return;
		}

		$table        = SLT_Install::missing_table();
		$placeholders = implode( ', ', array_fill( 0, count( $lemmas ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE sl = %s AND lemma IN ( {$placeholders} )",
				array_merge( array( $sl ), $lemmas )
			)
		);
		// phpcs:enable
	}

	/**
	 * Counts per sign language, for the coverage dashboard.
	 *
	 * @return array<string,array>
	 */
	public function statistics() {
		global $wpdb;

		$stats = array();
		foreach ( $this->languages->all() as $code => $language ) {
			$stats[ $code ] = array(
				'code'       => $code,
				'abbr'       => $language['abbr'],
				'name'       => $language['name'],
				'total'      => 0,
				'verified'   => 0,
				'renderable' => 0,
				'missing'    => 0,
			);
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.slug AS sl,
				        COUNT(DISTINCT p.ID) AS total,
				        COUNT(DISTINCT CASE WHEN v.meta_value = %s THEN p.ID END) AS verified
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				 LEFT JOIN {$wpdb->postmeta} v ON v.post_id = p.ID AND v.meta_key = '_slt_review_status'
				 WHERE p.post_type = %s AND p.post_status = 'publish' AND tt.taxonomy = %s
				 GROUP BY t.slug",
				self::STATUS_VERIFIED,
				self::POST_TYPE,
				self::TAXONOMY
			),
			ARRAY_A
		);

		foreach ( (array) $rows as $row ) {
			if ( isset( $stats[ $row['sl'] ] ) ) {
				$stats[ $row['sl'] ]['total']    = (int) $row['total'];
				$stats[ $row['sl'] ]['verified'] = (int) $row['verified'];
			}
		}

		$missing_table = SLT_Install::missing_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$missing = $wpdb->get_results( "SELECT sl, COUNT(*) AS c FROM {$missing_table} GROUP BY sl", ARRAY_A );
		foreach ( (array) $missing as $row ) {
			if ( isset( $stats[ $row['sl'] ] ) ) {
				$stats[ $row['sl'] ]['missing'] = (int) $row['c'];
			}
		}

		return $stats;
	}

	/**
	 * The most frequently requested unresolved lemmas.
	 *
	 * This is the commissioning worklist: sign these first and coverage rises
	 * fastest.
	 *
	 * @param string $sl    Sign language code.
	 * @param int    $limit Row limit.
	 * @return array<int,array>
	 */
	public function missing_report( $sl, $limit = 100 ) {
		global $wpdb;

		$table = SLT_Install::missing_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT lemma, surface, hits, last_post_id, last_seen FROM {$table}
				 WHERE sl = %s ORDER BY hits DESC, lemma ASC LIMIT %d",
				$sl,
				absint( $limit )
			),
			ARRAY_A
		);
		// phpcs:enable
	}
}
