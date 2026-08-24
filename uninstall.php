<?php
/**
 * Uninstall routine.
 *
 * Runs only when the site owner deletes the plugin, not on deactivation.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$settings = get_option( 'slt_settings', array() );

// The lexicon can represent months of work by Deaf reviewers, so it is never
// removed silently. Deleting it is a separate, deliberate action.
delete_option( 'slt_settings' );
delete_option( 'slt_db_version' );
delete_option( 'slt_terms_synced' );

// Caches and telemetry are safe to drop: they rebuild themselves.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}slt_cache" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}slt_missing" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Feedback and the sign lexicon itself are left in place. If they really are
// unwanted, the signs are a normal post type and can be bulk-deleted from the
// admin, and the feedback table can be dropped by hand.

delete_metadata( 'user', 0, 'slt_preferred_language', '', true );
delete_metadata( 'user', 0, 'slt_preferred_speed', '', true );

wp_clear_scheduled_hook( 'slt_prune_cache' );
