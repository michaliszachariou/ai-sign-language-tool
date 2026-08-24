<?php
/**
 * GDPR exporter and eraser registration.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Personal data handling.
 *
 * The plugin deliberately stores very little: a sign language preference and a
 * playback speed per signed-in user, plus the user ID attached to any
 * translation problem they reported. Both are surfaced to WordPress's built-in
 * export and erase tools so the site's Article 15 and 17 workflow covers them
 * without manual work.
 */
class SLT_Privacy {

	/**
	 * Register hooks.
	 */
	public function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['ai-sign-language-tool'] = array(
			'exporter_friendly_name' => __( 'AI Sign Language Tool', 'ai-sign-language-tool' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['ai-sign-language-tool'] = array(
			'eraser_friendly_name' => __( 'AI Sign Language Tool', 'ai-sign-language-tool' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export a user's stored preferences and reports.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		global $wpdb;

		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$items = array();
		$data  = array();

		$language = get_user_meta( $user->ID, 'slt_preferred_language', true );
		if ( $language ) {
			$data[] = array(
				'name'  => __( 'Preferred sign language', 'ai-sign-language-tool' ),
				'value' => $language,
			);
		}

		$speed = get_user_meta( $user->ID, 'slt_preferred_speed', true );
		if ( '' !== $speed ) {
			$data[] = array(
				'name'  => __( 'Preferred playback speed', 'ai-sign-language-tool' ),
				'value' => $speed,
			);
		}

		if ( ! empty( $data ) ) {
			$items[] = array(
				'group_id'    => 'slt-preferences',
				'group_label' => __( 'Sign language preferences', 'ai-sign-language-tool' ),
				'item_id'     => 'slt-preferences-' . $user->ID,
				'data'        => $data,
			);
		}

		$table = SLT_Install::feedback_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$reports = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, sl, gloss, reason, comment, created_at FROM {$table} WHERE user_id = %d ORDER BY id ASC",
				$user->ID
			),
			ARRAY_A
		);
		// phpcs:enable

		foreach ( (array) $reports as $report ) {
			$items[] = array(
				'group_id'    => 'slt-feedback',
				'group_label' => __( 'Sign language translation reports', 'ai-sign-language-tool' ),
				'item_id'     => 'slt-feedback-' . $report['id'],
				'data'        => array(
					array(
						'name'  => __( 'Sign language', 'ai-sign-language-tool' ),
						'value' => $report['sl'],
					),
					array(
						'name'  => __( 'Gloss', 'ai-sign-language-tool' ),
						'value' => $report['gloss'],
					),
					array(
						'name'  => __( 'Reason', 'ai-sign-language-tool' ),
						'value' => $report['reason'],
					),
					array(
						'name'  => __( 'Comment', 'ai-sign-language-tool' ),
						'value' => $report['comment'],
					),
					array(
						'name'  => __( 'Submitted', 'ai-sign-language-tool' ),
						'value' => $report['created_at'],
					),
				),
			);
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erase a user's preferences and detach them from their reports.
	 *
	 * Reports are anonymised rather than deleted: the linguistic content is
	 * project research data, but it does not need to stay attached to a person.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number.
	 * @return array
	 */
	public function erase( $email, $page = 1 ) {
		global $wpdb;

		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$removed = false;

		if ( delete_user_meta( $user->ID, 'slt_preferred_language' ) ) {
			$removed = true;
		}
		if ( delete_user_meta( $user->ID, 'slt_preferred_speed' ) ) {
			$removed = true;
		}

		$table = SLT_Install::feedback_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET user_id = 0 WHERE user_id = %d", $user->ID ) );

		$messages = array();
		if ( $updated ) {
			$removed    = true;
			$messages[] = __( 'Sign language translation reports were kept but are no longer linked to this account.', 'ai-sign-language-tool' );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => (bool) $updated,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	/**
	 * Offer suggested privacy policy text.
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . __( 'This site offers a sign language player. When you use it, the text you ask to have signed is sent to this site\'s own server to be translated, and the result is stored so the same text does not need translating again. If you are signed in, your chosen sign language and playback speed are saved to your account. If you are not signed in, they are kept only in your own browser.', 'ai-sign-language-tool' ) . '</p>';
		$content .= '<p>' . __( 'If you report a problem with a translation, the reported text, the sign language and your account ID (if you are signed in) are stored so a reviewer can correct it.', 'ai-sign-language-tool' ) . '</p>';

		wp_add_privacy_policy_content( __( 'AI Sign Language Tool', 'ai-sign-language-tool' ), wp_kses_post( $content ) );
	}
}
