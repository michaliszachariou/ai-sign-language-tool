<?php
/**
 * Administration screens.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything the curator sees.
 *
 * The dashboard is built around one question the project has to answer every
 * month: which signs are missing, and which are worth recording first. The
 * coverage table and the missing-sign worklist exist for that report.
 */
class SLT_Admin {

	const MENU_SLUG = 'slt-dashboard';

	/**
	 * Settings.
	 *
	 * @var SLT_Settings
	 */
	private $settings;

	/**
	 * Languages.
	 *
	 * @var SLT_Languages
	 */
	private $languages;

	/**
	 * Lexicon.
	 *
	 * @var SLT_Lexicon
	 */
	private $lexicon;

	/**
	 * Importer.
	 *
	 * @var SLT_Importer
	 */
	private $importer;

	/**
	 * Cache.
	 *
	 * @var SLT_Cache
	 */
	private $cache;

	/**
	 * Notices queued for the next screen render.
	 *
	 * @var array<int,array{type:string,message:string}>
	 */
	private $notices = array();

	/**
	 * Constructor.
	 *
	 * @param SLT_Settings  $settings  Settings.
	 * @param SLT_Languages $languages Languages.
	 * @param SLT_Lexicon   $lexicon   Lexicon.
	 * @param SLT_Importer  $importer  Importer.
	 * @param SLT_Cache     $cache     Cache.
	 */
	public function __construct( SLT_Settings $settings, SLT_Languages $languages, SLT_Lexicon $lexicon, SLT_Importer $importer, SLT_Cache $cache ) {
		$this->settings  = $settings;
		$this->languages = $languages;
		$this->lexicon   = $lexicon;
		$this->importer  = $importer;
		$this->cache     = $cache;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'add_meta_boxes_' . SLT_Lexicon::POST_TYPE, array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . SLT_Lexicon::POST_TYPE, array( $this, 'save_meta_box' ), 5, 1 );
		add_filter( 'manage_' . SLT_Lexicon::POST_TYPE . '_posts_columns', array( $this, 'sign_columns' ) );
		add_action( 'manage_' . SLT_Lexicon::POST_TYPE . '_posts_custom_column', array( $this, 'sign_column' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'print_notices' ) );
	}

	/**
	 * The capability required to reach these screens.
	 *
	 * @return string
	 */
	private function capability() {
		return (string) $this->settings->get( 'manage_capability', 'edit_pages' );
	}

	/**
	 * Build the admin menu.
	 */
	public function add_menu() {
		$capability = $this->capability();

		add_menu_page(
			__( 'Sign Language', 'ai-sign-language-tool' ),
			__( 'Sign Language', 'ai-sign-language-tool' ),
			$capability,
			self::MENU_SLUG,
			array( $this, 'render_dashboard' ),
			'dashicons-universal-access-alt',
			58
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Coverage', 'ai-sign-language-tool' ),
			__( 'Coverage', 'ai-sign-language-tool' ),
			$capability,
			self::MENU_SLUG,
			array( $this, 'render_dashboard' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Sign Lexicon', 'ai-sign-language-tool' ),
			__( 'Sign Lexicon', 'ai-sign-language-tool' ),
			$capability,
			'edit.php?post_type=' . SLT_Lexicon::POST_TYPE
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Import / Export', 'ai-sign-language-tool' ),
			__( 'Import / Export', 'ai-sign-language-tool' ),
			$capability,
			'slt-import',
			array( $this, 'render_import' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Review Queue', 'ai-sign-language-tool' ),
			__( 'Review Queue', 'ai-sign-language-tool' ),
			$capability,
			'slt-review',
			array( $this, 'render_review' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'ai-sign-language-tool' ),
			__( 'Settings', 'ai-sign-language-tool' ),
			$capability,
			'slt-settings',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Register the settings group.
	 */
	public function register_settings() {
		register_setting(
			'slt_settings_group',
			SLT_Settings::OPTION,
			array(
				'sanitize_callback' => array( $this->settings, 'sanitize' ),
				'default'           => SLT_Settings::defaults(),
			)
		);
	}

	/**
	 * Load admin CSS on the plugin's own screens.
	 *
	 * @param string $hook Current screen hook.
	 */
	public function enqueue( $hook ) {
		$screen = get_current_screen();
		$is_own = ( false !== strpos( (string) $hook, 'slt-' ) || false !== strpos( (string) $hook, self::MENU_SLUG ) )
			|| ( $screen && SLT_Lexicon::POST_TYPE === $screen->post_type );

		if ( ! $is_own ) {
			return;
		}

		wp_enqueue_style( 'slt-admin', SLT_URL . 'assets/css/slt-admin.css', array(), SLT_VERSION );
	}

	/**
	 * Queue an admin notice.
	 *
	 * @param string $message Message text.
	 * @param string $type    One of success, warning, error, info.
	 */
	private function notice( $message, $type = 'success' ) {
		$this->notices[] = array(
			'type'    => $type,
			'message' => $message,
		);
	}

	/**
	 * Print queued notices.
	 */
	public function print_notices() {
		foreach ( $this->notices as $notice ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] )
			);
		}
		$this->notices = array();
	}

	/**
	 * Handle form posts and row actions.
	 */
	public function handle_actions() {
		if ( ! isset( $_REQUEST['slt_action'] ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_REQUEST['slt_action'] ) );

		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the sign language tool.', 'ai-sign-language-tool' ) );
		}

		check_admin_referer( 'slt_' . $action );

		switch ( $action ) {
			case 'import':
				$this->do_import();
				break;
			case 'export':
				$sl = isset( $_GET['sl'] ) ? sanitize_key( wp_unslash( $_GET['sl'] ) ) : '';
				$this->importer->export( $sl );
				break;
			case 'template':
				$this->importer->export_template();
				break;
			case 'flush_cache':
				$removed = $this->cache->flush();
				/* translators: %d: number of cached translations removed. */
				$this->notice( sprintf( __( 'Cleared %d cached translations.', 'ai-sign-language-tool' ), $removed ) );
				break;
			case 'resolve_feedback':
				$this->update_feedback_status( 'resolved' );
				break;
			case 'dismiss_feedback':
				$this->update_feedback_status( 'dismissed' );
				break;
		}
	}

	/**
	 * Process an uploaded lexicon file.
	 */
	private function do_import() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- handled by wp_handle_upload below.
		if ( empty( $_FILES['slt_file']['tmp_name'] ) ) {
			$this->notice( __( 'Choose a CSV file to import.', 'ai-sign-language-tool' ), 'error' );
			return;
		}

		$default_sl = isset( $_POST['default_sl'] ) ? sanitize_key( wp_unslash( $_POST['default_sl'] ) ) : '';
		$dry_run    = ! empty( $_POST['dry_run'] );

		$file = array(
			'name'     => isset( $_FILES['slt_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['slt_file']['name'] ) ) : 'lexicon.csv',
			'type'     => 'text/csv',
			'tmp_name' => $_FILES['slt_file']['tmp_name'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'error'    => isset( $_FILES['slt_file']['error'] ) ? (int) $_FILES['slt_file']['error'] : 0,
			'size'     => isset( $_FILES['slt_file']['size'] ) ? (int) $_FILES['slt_file']['size'] : 0,
		);

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$uploaded = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => array(
					'csv' => 'text/csv',
					'txt' => 'text/plain',
				),
			)
		);

		if ( isset( $uploaded['error'] ) ) {
			$this->notice( $uploaded['error'], 'error' );
			return;
		}

		$result = $this->importer->import( $uploaded['file'], $default_sl, $dry_run );

		// The upload was only a transport for the parse; do not leave it in the
		// media library where it would be publicly reachable.
		if ( ! empty( $uploaded['file'] ) && file_exists( $uploaded['file'] ) ) {
			wp_delete_file( $uploaded['file'] );
		}

		$this->notice(
			sprintf(
				/* translators: 1: rows read, 2: signs added, 3: signs updated, 4: rows skipped. */
				$dry_run
					? __( 'Dry run: %1$d rows read — %2$d would be added, %3$d updated, %4$d skipped.', 'ai-sign-language-tool' )
					: __( 'Imported %1$d rows — %2$d added, %3$d updated, %4$d skipped.', 'ai-sign-language-tool' ),
				$result['rows'],
				$result['created'],
				$result['updated'],
				$result['skipped']
			),
			empty( $result['errors'] ) ? 'success' : 'warning'
		);

		foreach ( $result['errors'] as $error ) {
			$this->notice( $error, 'error' );
		}
	}

	/**
	 * Change the status of one feedback row.
	 *
	 * @param string $status New status.
	 */
	private function update_feedback_status( $status ) {
		global $wpdb;

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		if ( ! $id ) {
			return;
		}

		$wpdb->update(
			SLT_Install::feedback_table(),
			array( 'status' => $status ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		$this->notice( __( 'Report updated.', 'ai-sign-language-tool' ) );
	}

	/**
	 * Coverage dashboard.
	 */
	public function render_dashboard() {
		$stats    = $this->lexicon->statistics();
		$enabled  = $this->languages->enabled();
		$cache    = $this->cache->statistics();
		$selected = isset( $_GET['sl'] ) ? sanitize_key( wp_unslash( $_GET['sl'] ) ) : '';

		if ( ! $selected || ! isset( $stats[ $selected ] ) ) {
			$selected = $enabled ? (string) key( $enabled ) : '';
		}
		?>
		<div class="wrap slt-wrap">
			<h1><?php esc_html_e( 'Sign Language Coverage', 'ai-sign-language-tool' ); ?></h1>

			<?php if ( empty( $enabled ) ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php esc_html_e( 'No sign language is switched on yet, so the player will not appear on the site.', 'ai-sign-language-tool' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=slt-settings' ) ); ?>"><?php esc_html_e( 'Open settings', 'ai-sign-language-tool' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<div class="slt-callout slt-callout--warning">
				<h2><?php esc_html_e( 'Before this goes in front of Deaf users', 'ai-sign-language-tool' ); ?></h2>
				<p>
					<?php esc_html_e( 'Everything this tool produces is machine-generated word-by-word glossing, not translation. The World Federation of the Deaf and WASLI both caution against presenting avatar output as equivalent to a human signer. Have a Deaf signer review each sign and mark it as reviewed before relying on it.', 'ai-sign-language-tool' ); ?>
				</p>
			</div>

			<table class="widefat striped slt-coverage">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Sign language', 'ai-sign-language-tool' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'ai-sign-language-tool' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Signs', 'ai-sign-language-tool' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Reviewed', 'ai-sign-language-tool' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Words still missing', 'ai-sign-language-tool' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Review progress', 'ai-sign-language-tool' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $stats as $code => $row ) : ?>
					<?php
					$is_on   = isset( $enabled[ $code ] );
					$percent = $row['total'] > 0 ? round( ( $row['verified'] / $row['total'] ) * 100 ) : 0;
					?>
					<tr>
						<th scope="row">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&sl=' . $code ) ); ?>">
								<strong><?php echo esc_html( $row['abbr'] ); ?></strong>
							</a>
							<span class="slt-muted"><?php echo esc_html( $row['name'] ); ?></span>
						</th>
						<td>
							<?php if ( $is_on ) : ?>
								<span class="slt-pill slt-pill--on"><?php esc_html_e( 'Enabled', 'ai-sign-language-tool' ); ?></span>
							<?php else : ?>
								<span class="slt-pill slt-pill--off"><?php esc_html_e( 'Off', 'ai-sign-language-tool' ); ?></span>
							<?php endif; ?>
						</td>
						<td class="num"><?php echo esc_html( number_format_i18n( $row['total'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $row['verified'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $row['missing'] ) ); ?></td>
						<td>
							<div class="slt-bar" role="img"
								aria-label="<?php echo esc_attr( sprintf( /* translators: %d: percentage reviewed. */ __( '%d%% of signs reviewed', 'ai-sign-language-tool' ), $percent ) ); ?>">
								<span style="width:<?php echo esc_attr( $percent ); ?>%"></span>
							</div>
							<small><?php echo esc_html( $percent . '%' ); ?></small>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $selected ) : ?>
				<?php $missing = $this->lexicon->missing_report( $selected, 100 ); ?>
				<h2>
					<?php
					printf(
						/* translators: %s: sign language name. */
						esc_html__( 'Signs still needed — %s', 'ai-sign-language-tool' ),
						esc_html( isset( $stats[ $selected ] ) ? $stats[ $selected ]['name'] : $selected )
					);
					?>
				</h2>
				<p class="description">
					<?php esc_html_e( 'Words visitors asked for that have no sign yet, most requested first. Working down this list raises usable coverage fastest.', 'ai-sign-language-tool' ); ?>
				</p>

				<?php if ( empty( $missing ) ) : ?>
					<p><?php esc_html_e( 'Nothing recorded yet. The list fills up as visitors use the player.', 'ai-sign-language-tool' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Word', 'ai-sign-language-tool' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Seen as', 'ai-sign-language-tool' ); ?></th>
								<th scope="col" class="num"><?php esc_html_e( 'Requests', 'ai-sign-language-tool' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Last seen on', 'ai-sign-language-tool' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Action', 'ai-sign-language-tool' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $missing as $row ) : ?>
							<tr>
								<td><code><?php echo esc_html( $row['lemma'] ); ?></code></td>
								<td><?php echo esc_html( $row['surface'] ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( (int) $row['hits'] ) ); ?></td>
								<td>
									<?php if ( $row['last_post_id'] ) : ?>
										<a href="<?php echo esc_url( get_edit_post_link( (int) $row['last_post_id'] ) ); ?>">
											<?php echo esc_html( get_the_title( (int) $row['last_post_id'] ) ); ?>
										</a>
									<?php else : ?>
										<span class="slt-muted">—</span>
									<?php endif; ?>
								</td>
								<td>
									<a class="button button-small"
										href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . SLT_Lexicon::POST_TYPE . '&slt_lemma=' . rawurlencode( $row['lemma'] ) . '&slt_sl=' . rawurlencode( $selected ) ) ); ?>">
										<?php esc_html_e( 'Add this sign', 'ai-sign-language-tool' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Cache', 'ai-sign-language-tool' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: cached translations, 2: times served. */
					esc_html__( '%1$s cached translations, served %2$s times.', 'ai-sign-language-tool' ),
					esc_html( number_format_i18n( $cache['rows'] ) ),
					esc_html( number_format_i18n( $cache['hits'] ) )
				);
				?>
			</p>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&slt_action=flush_cache' ), 'slt_flush_cache' ) ); ?>">
					<?php esc_html_e( 'Clear cached translations', 'ai-sign-language-tool' ); ?>
				</a>
				<span class="description"><?php esc_html_e( 'Do this after importing a corrected lexicon.', 'ai-sign-language-tool' ); ?></span>
			</p>
		</div>
		<?php
	}

	/**
	 * Import and export screen.
	 */
	public function render_import() {
		?>
		<div class="wrap slt-wrap">
			<h1><?php esc_html_e( 'Import and Export Signs', 'ai-sign-language-tool' ); ?></h1>

			<h2><?php esc_html_e( 'Import a CSV lexicon', 'ai-sign-language-tool' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Columns: gloss, sl, lemmas, sigml, video, poster, duration, type, status, source, notes, description. Only "gloss" is required. Importing a file again updates the signs it names instead of duplicating them.', 'ai-sign-language-tool' ); ?>
			</p>

			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin.php?page=slt-import' ) ); ?>">
				<?php wp_nonce_field( 'slt_import' ); ?>
				<input type="hidden" name="slt_action" value="import">

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="slt_file"><?php esc_html_e( 'CSV file', 'ai-sign-language-tool' ); ?></label></th>
						<td><input type="file" name="slt_file" id="slt_file" accept=".csv,text/csv,text/plain" required></td>
					</tr>
					<tr>
						<th scope="row"><label for="default_sl"><?php esc_html_e( 'Sign language for rows with no "sl"', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<select name="default_sl" id="default_sl">
								<option value=""><?php esc_html_e( '— none —', 'ai-sign-language-tool' ); ?></option>
								<?php foreach ( $this->languages->all() as $code => $language ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>">
										<?php echo esc_html( $language['abbr'] . ' — ' . $language['name'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Dry run', 'ai-sign-language-tool' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="dry_run" value="1" checked>
								<?php esc_html_e( 'Check the file and report what would happen, without saving anything.', 'ai-sign-language-tool' ); ?>
							</label>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Import', 'ai-sign-language-tool' ) ); ?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Export', 'ai-sign-language-tool' ); ?></h2>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=slt-import&slt_action=template' ), 'slt_template' ) ); ?>">
					<?php esc_html_e( 'Download a blank template', 'ai-sign-language-tool' ); ?>
				</a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=slt-import&slt_action=export' ), 'slt_export' ) ); ?>">
					<?php esc_html_e( 'Export every sign', 'ai-sign-language-tool' ); ?>
				</a>
			</p>
			<ul class="slt-inline-list">
				<?php foreach ( $this->languages->all() as $code => $language ) : ?>
					<li>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=slt-import&slt_action=export&sl=' . $code ), 'slt_export' ) ); ?>">
							<?php
							/* translators: %s: sign language abbreviation. */
							printf( esc_html__( 'Export %s', 'ai-sign-language-tool' ), esc_html( $language['abbr'] ) );
							?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>

			<hr>

			<h2><?php esc_html_e( 'Where sign data comes from', 'ai-sign-language-tool' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'This plugin ships no sign content. Lexicons must be obtained from, and validated by, Deaf-led sources. Useful starting points: the EASIER project and Athena Research Center for Greek and Italian Sign Language, the Corpus-based Dictionary of Polish Sign Language at the University of Warsaw, and the national Deaf association in each partner country.', 'ai-sign-language-tool' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Review queue for reports sent from the player.
	 */
	public function render_review() {
		global $wpdb;

		$table  = SLT_Install::feedback_table();
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'new';
		$status = in_array( $status, array( 'new', 'resolved', 'dismissed' ), true ) ? $status : 'new';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT 200", $status ),
			ARRAY_A
		);
		// phpcs:enable

		$reasons = array(
			'wrong_sign'   => __( 'A sign is wrong', 'ai-sign-language-tool' ),
			'missing_sign' => __( 'A sign is missing', 'ai-sign-language-tool' ),
			'wrong_order'  => __( 'The order is wrong', 'ai-sign-language-tool' ),
			'unclear'      => __( 'It is unclear', 'ai-sign-language-tool' ),
			'other'        => __( 'Something else', 'ai-sign-language-tool' ),
		);
		?>
		<div class="wrap slt-wrap">
			<h1><?php esc_html_e( 'Translation Review Queue', 'ai-sign-language-tool' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Problems reported by people using the player. This is the channel through which Deaf users correct the machine output — read it regularly.', 'ai-sign-language-tool' ); ?>
			</p>

			<ul class="subsubsub">
				<?php foreach ( array( 'new', 'resolved', 'dismissed' ) as $filter ) : ?>
					<li>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=slt-review&status=' . $filter ) ); ?>"
							class="<?php echo $status === $filter ? 'current' : ''; ?>">
							<?php echo esc_html( ucfirst( $filter ) ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>

			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'When', 'ai-sign-language-tool' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Language', 'ai-sign-language-tool' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Problem', 'ai-sign-language-tool' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Text and gloss', 'ai-sign-language-tool' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Comment', 'ai-sign-language-tool' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'ai-sign-language-tool' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'Nothing here.', 'ai-sign-language-tool' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( (array) $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['created_at'] ); ?></td>
						<td><code><?php echo esc_html( $row['sl'] ); ?></code></td>
						<td><?php echo esc_html( isset( $reasons[ $row['reason'] ] ) ? $reasons[ $row['reason'] ] : $row['reason'] ); ?></td>
						<td>
							<div class="slt-quote"><?php echo esc_html( $row['source_text'] ); ?></div>
							<code class="slt-gloss-code"><?php echo esc_html( $row['gloss'] ); ?></code>
							<?php if ( $row['post_id'] ) : ?>
								<div><a href="<?php echo esc_url( get_permalink( (int) $row['post_id'] ) ); ?>"><?php echo esc_html( get_the_title( (int) $row['post_id'] ) ); ?></a></div>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $row['comment'] ); ?></td>
						<td>
							<?php if ( 'new' === $row['status'] ) : ?>
								<a class="button button-small button-primary"
									href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=slt-review&slt_action=resolve_feedback&id=' . (int) $row['id'] ), 'slt_resolve_feedback' ) ); ?>">
									<?php esc_html_e( 'Resolved', 'ai-sign-language-tool' ); ?>
								</a>
								<a class="button button-small"
									href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=slt-review&slt_action=dismiss_feedback&id=' . (int) $row['id'] ), 'slt_dismiss_feedback' ) ); ?>">
									<?php esc_html_e( 'Dismiss', 'ai-sign-language-tool' ); ?>
								</a>
							<?php else : ?>
								<span class="slt-muted"><?php echo esc_html( $row['status'] ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Settings screen.
	 */
	public function render_settings() {
		$settings = $this->settings->all();
		?>
		<div class="wrap slt-wrap">
			<h1><?php esc_html_e( 'Sign Language Settings', 'ai-sign-language-tool' ); ?></h1>

			<form method="post" action="options.php">
				<?php settings_fields( 'slt_settings_group' ); ?>
				<?php $name = SLT_Settings::OPTION; ?>

				<h2><?php esc_html_e( 'Languages', 'ai-sign-language-tool' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Offer these sign languages', 'ai-sign-language-tool' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( $this->languages->all() as $code => $language ) : ?>
									<label class="slt-check">
										<input type="checkbox"
											name="<?php echo esc_attr( $name ); ?>[enabled_languages][]"
											value="<?php echo esc_attr( $code ); ?>"
											<?php checked( in_array( $code, (array) $settings['enabled_languages'], true ) ); ?>>
										<strong><?php echo esc_html( $language['abbr'] ); ?></strong>
										<?php echo esc_html( $language['native'] ); ?>
										<span class="slt-muted">(<?php echo esc_html( $code ); ?>, <?php echo esc_html( $language['source'] ); ?>)</span>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'A language with no signs imported will show the player but sign nothing. Enable one only once its lexicon exists.', 'ai-sign-language-tool' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_default_language"><?php esc_html_e( 'Fallback sign language', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<select id="slt_default_language" name="<?php echo esc_attr( $name ); ?>[default_language]">
								<option value=""><?php esc_html_e( '— match the page language —', 'ai-sign-language-tool' ); ?></option>
								<?php foreach ( $this->languages->all() as $code => $language ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $settings['default_language'], $code ); ?>>
										<?php echo esc_html( $language['abbr'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Used when the page language has no sign language of its own. Polylang decides the page language when it is active.', 'ai-sign-language-tool' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Avatar', 'ai-sign-language-tool' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Rendering engine', 'ai-sign-language-tool' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( SLT_Engine::engines() as $key => $label ) : ?>
									<label class="slt-check">
										<input type="radio" name="<?php echo esc_attr( $name ); ?>[engine]"
											value="<?php echo esc_attr( $key ); ?>" <?php checked( $settings['engine'], $key ); ?>>
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_sigml_base"><?php esc_html_e( 'JASigning/CWASA loader URL', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="url" class="regular-text" id="slt_sigml_base"
								name="<?php echo esc_attr( $name ); ?>[sigml_base_url]"
								value="<?php echo esc_attr( $settings['sigml_base_url'] ); ?>"
								placeholder="https://…/cwasa/">
							<p class="description">
								<?php esc_html_e( 'Only needed for the SiGML engine. This loads code from a third party, so declare it in your cookie and privacy policy, and check the licence terms before self-hosting the files.', 'ai-sign-language-tool' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_avatar"><?php esc_html_e( 'Avatar name', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="slt_avatar"
								name="<?php echo esc_attr( $name ); ?>[sigml_avatar]"
								value="<?php echo esc_attr( $settings['sigml_avatar'] ); ?>">
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'How visitors ask for signing', 'ai-sign-language-tool' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Triggers', 'ai-sign-language-tool' ); ?></th>
						<td>
							<fieldset>
								<label class="slt-check">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[trigger_page_button]" value="1" <?php checked( $settings['trigger_page_button'] ); ?>>
									<?php esc_html_e( 'Floating button that opens the player', 'ai-sign-language-tool' ); ?>
								</label>
								<label class="slt-check">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[trigger_block_click]" value="1" <?php checked( $settings['trigger_block_click'] ); ?>>
									<?php esc_html_e( 'Click any paragraph or heading to sign it', 'ai-sign-language-tool' ); ?>
								</label>
								<label class="slt-check">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[trigger_selection]" value="1" <?php checked( $settings['trigger_selection'] ); ?>>
									<?php esc_html_e( 'Select text to sign just the selection', 'ai-sign-language-tool' ); ?>
								</label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Active on', 'ai-sign-language-tool' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( SLT_Settings::translatable_post_types() as $slug => $label ) : ?>
									<label class="slt-check">
										<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]"
											value="<?php echo esc_attr( $slug ); ?>"
											<?php checked( in_array( $slug, (array) $settings['post_types'], true ) ); ?>>
										<?php echo esc_html( $label ); ?> <span class="slt-muted"><?php echo esc_html( $slug ); ?></span>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'LearnDash courses, lessons, topics and quizzes are included automatically when LearnDash is active.', 'ai-sign-language-tool' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_root"><?php esc_html_e( 'Content container', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="text" class="large-text code" id="slt_root"
								name="<?php echo esc_attr( $name ); ?>[content_root]"
								value="<?php echo esc_attr( $settings['content_root'] ); ?>">
							<p class="description"><?php esc_html_e( 'CSS selectors for the part of the page that holds real content. With Hello Elementor the defaults usually work.', 'ai-sign-language-tool' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_blocks"><?php esc_html_e( 'Signable elements', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="text" class="large-text code" id="slt_blocks"
								name="<?php echo esc_attr( $name ); ?>[block_selector]"
								value="<?php echo esc_attr( $settings['block_selector'] ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_exclude"><?php esc_html_e( 'Never sign', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="text" class="large-text code" id="slt_exclude"
								name="<?php echo esc_attr( $name ); ?>[exclude_selector]"
								value="<?php echo esc_attr( $settings['exclude_selector'] ); ?>">
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Player', 'ai-sign-language-tool' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="slt_position"><?php esc_html_e( 'Position', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<select id="slt_position" name="<?php echo esc_attr( $name ); ?>[panel_position]">
								<?php
								$positions = array(
									'bottom-right' => __( 'Bottom right', 'ai-sign-language-tool' ),
									'bottom-left'  => __( 'Bottom left', 'ai-sign-language-tool' ),
									'top-right'    => __( 'Top right', 'ai-sign-language-tool' ),
									'top-left'     => __( 'Top left', 'ai-sign-language-tool' ),
								);
								foreach ( $positions as $key => $label ) :
									?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['panel_position'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Keep it clear of your accessibility toolbar so the two buttons do not overlap.', 'ai-sign-language-tool' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_size"><?php esc_html_e( 'Size', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<select id="slt_size" name="<?php echo esc_attr( $name ); ?>[panel_size]">
								<?php
								$sizes = array(
									'small'  => __( 'Small', 'ai-sign-language-tool' ),
									'medium' => __( 'Medium', 'ai-sign-language-tool' ),
									'large'  => __( 'Large', 'ai-sign-language-tool' ),
								);
								foreach ( $sizes as $key => $label ) :
									?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $settings['panel_size'], $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_label"><?php esc_html_e( 'Button label', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="slt_label"
								name="<?php echo esc_attr( $name ); ?>[launcher_label]"
								value="<?php echo esc_attr( $settings['launcher_label'] ); ?>"
								placeholder="<?php esc_attr_e( 'Sign language', 'ai-sign-language-tool' ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show alongside the avatar', 'ai-sign-language-tool' ); ?></th>
						<td>
							<fieldset>
								<label class="slt-check">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_gloss]" value="1" <?php checked( $settings['show_gloss'] ); ?>>
									<?php esc_html_e( 'The gloss sequence', 'ai-sign-language-tool' ); ?>
								</label>
								<label class="slt-check">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_source_text]" value="1" <?php checked( $settings['show_source_text'] ); ?>>
									<?php esc_html_e( 'The text being signed', 'ai-sign-language-tool' ); ?>
								</label>
								<label class="slt-check">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_feedback]" value="1" <?php checked( $settings['allow_feedback'] ); ?>>
									<?php esc_html_e( 'A button to report a bad translation', 'ai-sign-language-tool' ); ?>
								</label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_disclaimer"><?php esc_html_e( 'Provenance notice', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="text" class="large-text" id="slt_disclaimer"
								name="<?php echo esc_attr( $name ); ?>[disclaimer_text]"
								value="<?php echo esc_attr( $settings['disclaimer_text'] ); ?>"
								placeholder="<?php echo esc_attr( $this->settings->disclaimer() ); ?>">
							<p class="description"><?php esc_html_e( 'Shown under every translation. The wording can be changed; the notice itself cannot be removed.', 'ai-sign-language-tool' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Behaviour', 'ai-sign-language-tool' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Unknown words', 'ai-sign-language-tool' ); ?></th>
						<td>
							<fieldset>
								<label class="slt-check">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[fingerspell_unknown]" value="1" <?php checked( $settings['fingerspell_unknown'] ); ?>>
									<?php esc_html_e( 'Fingerspell them, when a manual alphabet has been imported', 'ai-sign-language-tool' ); ?>
								</label>
								<label class="slt-check">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[skip_unknown]" value="1" <?php checked( $settings['skip_unknown'] ); ?>>
									<?php esc_html_e( 'Otherwise leave them out entirely instead of marking a gap', 'ai-sign-language-tool' ); ?>
								</label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_max"><?php esc_html_e( 'Longest text per request', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="number" id="slt_max" min="100" max="5000" step="100" class="small-text"
								name="<?php echo esc_attr( $name ); ?>[max_chars]"
								value="<?php echo esc_attr( $settings['max_chars'] ); ?>">
							<?php esc_html_e( 'characters', 'ai-sign-language-tool' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_ttl"><?php esc_html_e( 'Keep cached translations for', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="number" id="slt_ttl" min="0" max="3650" class="small-text"
								name="<?php echo esc_attr( $name ); ?>[cache_ttl_days]"
								value="<?php echo esc_attr( $settings['cache_ttl_days'] ); ?>">
							<?php esc_html_e( 'days (0 = forever)', 'ai-sign-language-tool' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Cookie consent', 'ai-sign-language-tool' ); ?></th>
						<td>
							<label class="slt-check">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[require_consent]" value="1" <?php checked( $settings['require_consent'] ); ?>>
								<?php esc_html_e( 'Wait for Complianz consent before the player stores any preference', 'ai-sign-language-tool' ); ?>
							</label>
							<p>
								<label for="slt_consent_cat"><?php esc_html_e( 'Category', 'ai-sign-language-tool' ); ?></label>
								<input type="text" id="slt_consent_cat" class="regular-text"
									name="<?php echo esc_attr( $name ); ?>[consent_category]"
									value="<?php echo esc_attr( $settings['consent_category'] ); ?>">
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="slt_cap"><?php esc_html_e( 'Capability to manage signs', 'ai-sign-language-tool' ); ?></label></th>
						<td>
							<input type="text" id="slt_cap" class="regular-text"
								name="<?php echo esc_attr( $name ); ?>[manage_capability]"
								value="<?php echo esc_attr( $settings['manage_capability'] ); ?>">
							<p class="description"><?php esc_html_e( 'Give your Deaf reviewers a role holding this capability so they can mark signs as reviewed.', 'ai-sign-language-tool' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Add the sign detail meta box.
	 */
	public function add_meta_box() {
		add_meta_box(
			'slt-sign-details',
			__( 'Sign details', 'ai-sign-language-tool' ),
			array( $this, 'render_meta_box' ),
			SLT_Lexicon::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the sign detail meta box.
	 *
	 * @param WP_Post $post Sign post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'slt_save_sign', 'slt_sign_nonce' );

		$lemmas = (string) get_post_meta( $post->ID, '_slt_lemmas', true );

		// Pre-fill from the "Add this sign" link on the coverage dashboard.
		if ( '' === $lemmas && isset( $_GET['slt_lemma'] ) ) {
			$lemmas = sanitize_text_field( wp_unslash( $_GET['slt_lemma'] ) );
		}

		$fields = array(
			'sigml'    => (string) get_post_meta( $post->ID, '_slt_sigml', true ),
			'video'    => (string) get_post_meta( $post->ID, '_slt_video_url', true ),
			'poster'   => (string) get_post_meta( $post->ID, '_slt_poster_url', true ),
			'duration' => (int) get_post_meta( $post->ID, '_slt_duration', true ),
			'type'     => (string) get_post_meta( $post->ID, '_slt_type', true ) ?: SLT_Lexicon::TYPE_LEXICAL,
			'status'   => (string) get_post_meta( $post->ID, '_slt_review_status', true ) ?: SLT_Lexicon::STATUS_UNVERIFIED,
			'source'   => (string) get_post_meta( $post->ID, '_slt_source_ref', true ),
			'notes'    => (string) get_post_meta( $post->ID, '_slt_notes', true ),
		);
		?>
		<table class="form-table slt-meta" role="presentation">
			<tr>
				<th scope="row"><label for="slt_lemmas"><?php esc_html_e( 'Words that map to this sign', 'ai-sign-language-tool' ); ?></label></th>
				<td>
					<textarea id="slt_lemmas" name="slt_lemmas" rows="3" class="large-text code"><?php echo esc_textarea( $lemmas ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'Comma-separated, in the spoken language. Include the inflected forms that matter — "school, schools, schooling". For a fingerspelling letter use the form fs:a.', 'ai-sign-language-tool' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="slt_video"><?php esc_html_e( 'Avatar clip URL', 'ai-sign-language-tool' ); ?></label></th>
				<td>
					<input type="url" id="slt_video" name="slt_video" class="large-text code" value="<?php echo esc_attr( $fields['video'] ); ?>">
					<p class="description"><?php esc_html_e( 'Used by the clip engine. An MP4 of this one sign, trimmed to start and end in a neutral rest position.', 'ai-sign-language-tool' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="slt_poster"><?php esc_html_e( 'Still image URL', 'ai-sign-language-tool' ); ?></label></th>
				<td><input type="url" id="slt_poster" name="slt_poster" class="large-text code" value="<?php echo esc_attr( $fields['poster'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="slt_sigml"><?php esc_html_e( 'HamNoSys / SiGML', 'ai-sign-language-tool' ); ?></label></th>
				<td>
					<textarea id="slt_sigml" name="slt_sigml" rows="5" class="large-text code"><?php echo esc_textarea( $fields['sigml'] ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'Used by the SiGML engine. Either a complete <hns_sign> element or a bare sequence of HamNoSys tags. Scripting and event attributes are rejected on save.', 'ai-sign-language-tool' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="slt_duration"><?php esc_html_e( 'Duration', 'ai-sign-language-tool' ); ?></label></th>
				<td>
					<input type="number" id="slt_duration" name="slt_duration" min="0" step="50" class="small-text" value="<?php echo esc_attr( (string) $fields['duration'] ); ?>">
					<?php esc_html_e( 'milliseconds (0 = use the clip length)', 'ai-sign-language-tool' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="slt_type"><?php esc_html_e( 'Kind of sign', 'ai-sign-language-tool' ); ?></label></th>
				<td>
					<select id="slt_type" name="slt_type">
						<?php
						$types = array(
							SLT_Lexicon::TYPE_LEXICAL     => __( 'Lexical sign', 'ai-sign-language-tool' ),
							SLT_Lexicon::TYPE_FINGERSPELL => __( 'Fingerspelling letter', 'ai-sign-language-tool' ),
							SLT_Lexicon::TYPE_NUMBER      => __( 'Number', 'ai-sign-language-tool' ),
							SLT_Lexicon::TYPE_PUNCTUATION => __( 'Punctuation or pause', 'ai-sign-language-tool' ),
						);
						foreach ( $types as $key => $label ) :
							?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $fields['type'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="slt_status"><?php esc_html_e( 'Review status', 'ai-sign-language-tool' ); ?></label></th>
				<td>
					<select id="slt_status" name="slt_status">
						<?php
						$statuses = array(
							SLT_Lexicon::STATUS_UNVERIFIED => __( 'Not yet reviewed', 'ai-sign-language-tool' ),
							SLT_Lexicon::STATUS_VERIFIED   => __( 'Reviewed and approved by a Deaf signer', 'ai-sign-language-tool' ),
							SLT_Lexicon::STATUS_REJECTED   => __( 'Rejected — do not use', 'ai-sign-language-tool' ),
						);
						foreach ( $statuses as $key => $label ) :
							?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $fields['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Only a Deaf signer fluent in this language should set "reviewed and approved".', 'ai-sign-language-tool' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="slt_source"><?php esc_html_e( 'Where it came from', 'ai-sign-language-tool' ); ?></label></th>
				<td>
					<input type="text" id="slt_source" name="slt_source" class="large-text" value="<?php echo esc_attr( $fields['source'] ); ?>">
					<p class="description"><?php esc_html_e( 'Corpus, dictionary, or the name of the signer who recorded it. Needed for attribution and for the project audit trail.', 'ai-sign-language-tool' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="slt_notes"><?php esc_html_e( 'Reviewer notes', 'ai-sign-language-tool' ); ?></label></th>
				<td><textarea id="slt_notes" name="slt_notes" rows="3" class="large-text"><?php echo esc_textarea( $fields['notes'] ); ?></textarea></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Persist the meta box.
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['slt_sign_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['slt_sign_nonce'] ) ), 'slt_save_sign' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$sigml = isset( $_POST['slt_sigml'] ) ? trim( wp_unslash( $_POST['slt_sigml'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below.
		$valid = SLT_Sigml::validate( $sigml );

		if ( is_wp_error( $valid ) ) {
			$sigml = '';
			set_transient( 'slt_sigml_error_' . $post_id, $valid->get_error_message(), 60 );
		}

		update_post_meta( $post_id, '_slt_lemmas', isset( $_POST['slt_lemmas'] ) ? sanitize_textarea_field( wp_unslash( $_POST['slt_lemmas'] ) ) : '' );
		update_post_meta( $post_id, '_slt_sigml', $sigml );
		update_post_meta( $post_id, '_slt_video_url', isset( $_POST['slt_video'] ) ? esc_url_raw( wp_unslash( $_POST['slt_video'] ) ) : '' );
		update_post_meta( $post_id, '_slt_poster_url', isset( $_POST['slt_poster'] ) ? esc_url_raw( wp_unslash( $_POST['slt_poster'] ) ) : '' );
		update_post_meta( $post_id, '_slt_duration', isset( $_POST['slt_duration'] ) ? absint( $_POST['slt_duration'] ) : 0 );
		update_post_meta( $post_id, '_slt_type', isset( $_POST['slt_type'] ) ? sanitize_key( wp_unslash( $_POST['slt_type'] ) ) : SLT_Lexicon::TYPE_LEXICAL );
		update_post_meta( $post_id, '_slt_review_status', isset( $_POST['slt_status'] ) ? sanitize_key( wp_unslash( $_POST['slt_status'] ) ) : SLT_Lexicon::STATUS_UNVERIFIED );
		update_post_meta( $post_id, '_slt_source_ref', isset( $_POST['slt_source'] ) ? sanitize_text_field( wp_unslash( $_POST['slt_source'] ) ) : '' );
		update_post_meta( $post_id, '_slt_notes', isset( $_POST['slt_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['slt_notes'] ) ) : '' );
	}

	/**
	 * Add columns to the sign list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function sign_columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['slt_status'] = __( 'Review', 'ai-sign-language-tool' );
				$out['slt_assets'] = __( 'Renderable as', 'ai-sign-language-tool' );
				$out['slt_lemmas'] = __( 'Words', 'ai-sign-language-tool' );
			}
		}
		return $out;
	}

	/**
	 * Render a custom column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public function sign_column( $column, $post_id ) {
		switch ( $column ) {
			case 'slt_status':
				$status = (string) get_post_meta( $post_id, '_slt_review_status', true );
				$labels = array(
					SLT_Lexicon::STATUS_VERIFIED   => array( __( 'Reviewed', 'ai-sign-language-tool' ), 'ok' ),
					SLT_Lexicon::STATUS_REJECTED   => array( __( 'Rejected', 'ai-sign-language-tool' ), 'bad' ),
					SLT_Lexicon::STATUS_UNVERIFIED => array( __( 'Not reviewed', 'ai-sign-language-tool' ), 'warn' ),
				);
				$entry  = isset( $labels[ $status ] ) ? $labels[ $status ] : $labels[ SLT_Lexicon::STATUS_UNVERIFIED ];
				printf( '<span class="slt-pill slt-pill--%1$s">%2$s</span>', esc_attr( $entry[1] ), esc_html( $entry[0] ) );
				break;

			case 'slt_assets':
				$parts = array();
				if ( get_post_meta( $post_id, '_slt_video_url', true ) ) {
					$parts[] = __( 'clip', 'ai-sign-language-tool' );
				}
				if ( get_post_meta( $post_id, '_slt_sigml', true ) ) {
					$parts[] = __( 'SiGML', 'ai-sign-language-tool' );
				}
				echo $parts
					? esc_html( implode( ', ', $parts ) )
					: '<span class="slt-pill slt-pill--bad">' . esc_html__( 'nothing to play', 'ai-sign-language-tool' ) . '</span>';
				break;

			case 'slt_lemmas':
				$lemmas = (string) get_post_meta( $post_id, '_slt_lemmas', true );
				echo esc_html( wp_trim_words( $lemmas, 12 ) );
				break;
		}
	}
}
