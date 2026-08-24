<?php
/**
 * REST API surface.
 *
 * @package AI_Sign_Language_Tool
 */

defined( 'ABSPATH' ) || exit;

/**
 * Public endpoints under `slt/v1`.
 *
 * Translation has to be reachable by logged-out visitors, so the endpoint is
 * public but rate limited per client and hard-capped on input length. It never
 * echoes arbitrary input back into HTML — the browser receives JSON and builds
 * the DOM itself.
 */
class SLT_Rest {

	const NAMESPACE_V1 = 'slt/v1';

	/**
	 * Requests one client may make per window.
	 */
	const RATE_LIMIT = 60;

	/**
	 * Rate limit window in seconds.
	 */
	const RATE_WINDOW = 60;

	/**
	 * Translator.
	 *
	 * @var SLT_Translator
	 */
	private $translator;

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
	 * Constructor.
	 *
	 * @param SLT_Translator $translator Translator.
	 * @param SLT_Settings   $settings   Settings.
	 * @param SLT_Languages  $languages  Languages.
	 */
	public function __construct( SLT_Translator $translator, SLT_Settings $settings, SLT_Languages $languages ) {
		$this->translator = $translator;
		$this->settings   = $settings;
		$this->languages  = $languages;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Declare routes.
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/translate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'translate' ),
				'permission_callback' => array( $this, 'public_permission' ),
				'args'                => array(
					'text'    => array(
						'required'          => true,
						'type'              => 'string',
						'validate_callback' => static function ( $value ) {
							return is_string( $value ) && '' !== trim( $value );
						},
					),
					'sl'      => array(
						'required' => false,
						'type'     => 'string',
					),
					'post_id' => array(
						'required'          => false,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/feedback',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'feedback' ),
				'permission_callback' => array( $this, 'public_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/preference',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_preference' ),
				'permission_callback' => static function () {
					return is_user_logged_in();
				},
			)
		);
	}

	/**
	 * Gate public endpoints behind the rate limiter.
	 *
	 * @return true|WP_Error
	 */
	public function public_permission() {
		if ( current_user_can( 'read' ) ) {
			// Authenticated users are trusted with a higher ceiling; the shared
			// limiter below still applies to anonymous traffic.
			return true;
		}
		return $this->check_rate_limit();
	}

	/**
	 * Simple fixed-window limiter keyed on a hashed client address.
	 *
	 * The address is hashed with the site salt and never stored in the clear,
	 * so this adds no personal data to the site.
	 *
	 * @return true|WP_Error
	 */
	private function check_rate_limit() {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' === $address ) {
			return true;
		}

		$key   = 'slt_rl_' . substr( wp_hash( $address ), 0, 24 );
		$count = (int) get_transient( $key );

		if ( $count >= self::RATE_LIMIT ) {
			return new WP_Error(
				'slt_rate_limited',
				__( 'Too many translation requests. Please wait a moment.', 'ai-sign-language-tool' ),
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );
		return true;
	}

	/**
	 * Resolve the sign language for a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string|WP_Error
	 */
	private function resolve_language( WP_REST_Request $request ) {
		$requested = sanitize_key( (string) $request->get_param( 'sl' ) );

		if ( $requested && $this->languages->is_enabled( $requested ) ) {
			return $requested;
		}

		$locale = (string) $request->get_param( 'locale' );
		if ( ! $locale ) {
			$locale = determine_locale();
		}

		$resolved = $this->languages->for_locale( $locale );
		if ( ! $resolved ) {
			return new WP_Error(
				'slt_no_language',
				__( 'No sign language is enabled on this site.', 'ai-sign-language-tool' ),
				array( 'status' => 503 )
			);
		}

		return $resolved;
	}

	/**
	 * POST /translate
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function translate( WP_REST_Request $request ) {
		$sl = $this->resolve_language( $request );
		if ( is_wp_error( $sl ) ) {
			return $sl;
		}

		$post_id = absint( $request->get_param( 'post_id' ) );

		// Only translate text the visitor can actually see. Without this check a
		// public endpoint would happily gloss a private draft.
		if ( $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post_id ) ) ) {
				$post_id = 0;
			}
		}

		$text   = (string) $request->get_param( 'text' );
		$source = $this->languages->source_language( $sl );

		$payload = $this->translator->translate( $text, $sl, $source, $post_id );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		return rest_ensure_response( $payload );
	}

	/**
	 * POST /feedback
	 *
	 * Lets a signer flag a wrong or unclear translation. This is the co-creation
	 * channel: without it, errors in machine output are invisible to the team.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function feedback( WP_REST_Request $request ) {
		global $wpdb;

		if ( ! $this->settings->get( 'allow_feedback' ) ) {
			return new WP_Error( 'slt_feedback_disabled', __( 'Feedback is disabled.', 'ai-sign-language-tool' ), array( 'status' => 403 ) );
		}

		$sl = sanitize_key( (string) $request->get_param( 'sl' ) );
		if ( ! $this->languages->is_enabled( $sl ) ) {
			return new WP_Error( 'slt_unknown_language', __( 'Unknown sign language.', 'ai-sign-language-tool' ), array( 'status' => 400 ) );
		}

		$reasons = array( 'wrong_sign', 'missing_sign', 'wrong_order', 'unclear', 'other' );
		$reason  = sanitize_key( (string) $request->get_param( 'reason' ) );
		$reason  = in_array( $reason, $reasons, true ) ? $reason : 'other';

		$table = SLT_Install::feedback_table();

		$inserted = $wpdb->insert(
			$table,
			array(
				'sl'          => $sl,
				'sign_id'     => absint( $request->get_param( 'sign_id' ) ),
				'post_id'     => absint( $request->get_param( 'post_id' ) ),
				'user_id'     => get_current_user_id(),
				'source_text' => mb_substr( sanitize_textarea_field( (string) $request->get_param( 'source_text' ) ), 0, 2000 ),
				'gloss'       => mb_substr( sanitize_text_field( (string) $request->get_param( 'gloss' ) ), 0, 2000 ),
				'reason'      => $reason,
				'comment'     => mb_substr( sanitize_textarea_field( (string) $request->get_param( 'comment' ) ), 0, 2000 ),
				'status'      => 'new',
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return new WP_Error( 'slt_feedback_failed', __( 'Could not record the report.', 'ai-sign-language-tool' ), array( 'status' => 500 ) );
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => __( 'Thank you — a reviewer will look at this translation.', 'ai-sign-language-tool' ),
			)
		);
	}

	/**
	 * POST /preference
	 *
	 * Persists a signed-in learner's sign language choice so it survives across
	 * devices. Anonymous visitors keep theirs in localStorage instead.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_preference( WP_REST_Request $request ) {
		$sl = sanitize_key( (string) $request->get_param( 'sl' ) );

		if ( '' !== $sl && ! $this->languages->is_enabled( $sl ) ) {
			return new WP_Error( 'slt_unknown_language', __( 'Unknown sign language.', 'ai-sign-language-tool' ), array( 'status' => 400 ) );
		}

		update_user_meta( get_current_user_id(), 'slt_preferred_language', $sl );

		$speed = $request->get_param( 'speed' );
		if ( null !== $speed ) {
			update_user_meta( get_current_user_id(), 'slt_preferred_speed', min( 2.0, max( 0.5, (float) $speed ) ) );
		}

		return rest_ensure_response( array( 'ok' => true ) );
	}
}
