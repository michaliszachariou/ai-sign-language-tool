<?php
/**
 * Activation, deactivation and schema management.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owns the custom tables. Three tables, each with a distinct job:
 *
 * - cache    : memoised translations, keyed by (text hash, sign language, engine).
 * - missing  : lemmas the glosser could not resolve. Drives the coverage report,
 *              which is how the project decides which signs to commission next.
 * - feedback : end-user reports of a bad or wrong sign. Feeds the review queue.
 */
class SLT_Install {

	const DB_VERSION = '1.0.0';

	/**
	 * Table name for the translation cache.
	 *
	 * @return string
	 */
	public static function cache_table() {
		global $wpdb;
		return $wpdb->prefix . 'slt_cache';
	}

	/**
	 * Table name for unresolved lemmas.
	 *
	 * @return string
	 */
	public static function missing_table() {
		global $wpdb;
		return $wpdb->prefix . 'slt_missing';
	}

	/**
	 * Table name for user feedback.
	 *
	 * @return string
	 */
	public static function feedback_table() {
		global $wpdb;
		return $wpdb->prefix . 'slt_feedback';
	}

	/**
	 * Run on activation.
	 */
	public static function activate() {
		self::create_tables();
		self::seed_options();

		// The lexicon CPT is registered on init, which has not run during
		// activation, so register it here before flushing.
		if ( class_exists( 'SLT_Lexicon' ) && class_exists( 'SLT_Languages' ) ) {
			$lexicon = new SLT_Lexicon( new SLT_Languages() );
			$lexicon->register_post_type();
			$lexicon->register_taxonomy();
		}
		flush_rewrite_rules();

		update_option( 'slt_db_version', self::DB_VERSION );
	}

	/**
	 * Run on deactivation.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
		wp_clear_scheduled_hook( 'slt_prune_cache' );
	}

	/**
	 * Upgrade the schema when the stored version lags behind.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'slt_db_version' ) === self::DB_VERSION ) {
			return;
		}
		self::create_tables();
		self::seed_options();
		update_option( 'slt_db_version', self::DB_VERSION );
	}

	/**
	 * Create or migrate the custom tables via dbDelta.
	 */
	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$cache   = self::cache_table();
		$missing = self::missing_table();
		$feedback = self::feedback_table();

		// A single 64-char sha256 of the normalised source text plus the sign
		// language and engine keeps the unique key narrow enough for utf8mb4.
		$sql = array();

		$sql[] = "CREATE TABLE {$cache} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			cache_key char(64) NOT NULL,
			sl varchar(12) NOT NULL,
			engine varchar(20) NOT NULL,
			source_text longtext NOT NULL,
			gloss longtext NOT NULL,
			payload longtext NOT NULL,
			coverage float NOT NULL DEFAULT 0,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY cache_key (cache_key),
			KEY sl_engine (sl,engine),
			KEY updated_at (updated_at)
		) {$charset};";

		$sql[] = "CREATE TABLE {$missing} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sl varchar(12) NOT NULL,
			lemma varchar(191) NOT NULL,
			surface varchar(191) NOT NULL DEFAULT '',
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			last_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			last_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY sl_lemma (sl,lemma),
			KEY hits (hits)
		) {$charset};";

		$sql[] = "CREATE TABLE {$feedback} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sl varchar(12) NOT NULL,
			sign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_text text NOT NULL,
			gloss text NOT NULL,
			reason varchar(40) NOT NULL DEFAULT '',
			comment text NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'new',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY status (status),
			KEY sl (sl)
		) {$charset};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	/**
	 * Write default options without clobbering existing configuration.
	 */
	private static function seed_options() {
		if ( false === get_option( SLT_Settings::OPTION ) ) {
			add_option( SLT_Settings::OPTION, SLT_Settings::defaults() );
		}
	}
}
