<?php
/**
 * Translation cache.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Persistent memoisation of translation results.
 *
 * Glossing is cheap but not free, and course pages are read far more often than
 * they are edited, so results are stored in a table keyed by the hash of the
 * normalised source text. Editing a paragraph changes the hash and produces a
 * fresh entry, which means no explicit invalidation is needed on post save.
 */
class SLT_Cache {

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'slt_prune_cache', array( $this, 'prune' ) );

		if ( ! wp_next_scheduled( 'slt_prune_cache' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'slt_prune_cache' );
		}
	}

	/**
	 * Read a cached payload.
	 *
	 * @param string $key Cache key.
	 * @return array|null
	 */
	public function get( $key ) {
		global $wpdb;

		$table = SLT_Install::cache_table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, gloss, payload, coverage FROM {$table} WHERE cache_key = %s", $key ),
			ARRAY_A
		);
		// phpcs:enable

		if ( ! $row ) {
			return null;
		}

		$payload = json_decode( $row['payload'], true );
		if ( ! is_array( $payload ) ) {
			return null;
		}

		$this->touch( (int) $row['id'] );

		return $payload;
	}

	/**
	 * Store a payload.
	 *
	 * @param string $key     Cache key.
	 * @param string $sl      Sign language code.
	 * @param string $engine  Engine key.
	 * @param string $text    Source text.
	 * @param string $gloss   Gloss line.
	 * @param array  $payload Payload to store.
	 * @param float  $coverage Lexical coverage ratio.
	 */
	public function set( $key, $sl, $engine, $text, $gloss, array $payload, $coverage = 0.0 ) {
		global $wpdb;

		$table = SLT_Install::cache_table();
		$now   = current_time( 'mysql' );
		$json  = wp_json_encode( $payload );

		if ( false === $json ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (cache_key, sl, engine, source_text, gloss, payload, coverage, hits, created_at, updated_at)
				 VALUES (%s, %s, %s, %s, %s, %s, %f, 1, %s, %s)
				 ON DUPLICATE KEY UPDATE payload = VALUES(payload), gloss = VALUES(gloss), coverage = VALUES(coverage), updated_at = VALUES(updated_at)",
				$key,
				$sl,
				$engine,
				$text,
				$gloss,
				$json,
				(float) $coverage,
				$now,
				$now
			)
		);
	}

	/**
	 * Bump the hit counter for usage reporting.
	 *
	 * @param int $id Row ID.
	 */
	private function touch( $id ) {
		global $wpdb;

		$table = SLT_Install::cache_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1 WHERE id = %d", $id ) );
	}

	/**
	 * Delete cached rows.
	 *
	 * @param string $sl Optional sign language to limit the purge to.
	 * @return int Rows removed.
	 */
	public function flush( $sl = '' ) {
		global $wpdb;

		$table = SLT_Install::cache_table();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $sl ) {
			return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE sl = %s", $sl ) );
		}
		return (int) $wpdb->query( "DELETE FROM {$table}" );
		// phpcs:enable
	}

	/**
	 * Drop entries older than the configured retention window.
	 */
	public function prune() {
		global $wpdb;

		$settings = get_option( SLT_Settings::OPTION, array() );
		$days     = isset( $settings['cache_ttl_days'] ) ? absint( $settings['cache_ttl_days'] ) : 90;

		if ( 0 === $days ) {
			return;
		}

		$table  = SLT_Install::cache_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE updated_at < %s", $cutoff ) );
	}

	/**
	 * Row count and total hits, for the dashboard.
	 *
	 * @return array{rows:int,hits:int}
	 */
	public function statistics() {
		global $wpdb;

		$table = SLT_Install::cache_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( "SELECT COUNT(*) AS rows_count, COALESCE(SUM(hits),0) AS hits FROM {$table}", ARRAY_A );

		return array(
			'rows' => isset( $row['rows_count'] ) ? (int) $row['rows_count'] : 0,
			'hits' => isset( $row['hits'] ) ? (int) $row['hits'] : 0,
		);
	}
}
