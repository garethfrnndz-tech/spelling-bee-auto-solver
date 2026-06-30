<?php
/**
 * REST and AJAX endpoints for puzzle data by date.
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SBAS_Puzzle_API
 */
class SBAS_Puzzle_API {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'wp_ajax_sbas_fetch_puzzle_form', array( $this, 'ajax_fetch_puzzle_form' ) );
		add_action( 'wp_ajax_sbas_render_puzzle_bundle', array( $this, 'ajax_render_puzzle_bundle' ) );
		add_action( 'wp_ajax_nopriv_sbas_render_puzzle_bundle', array( $this, 'ajax_render_puzzle_bundle' ) );
		add_action( 'wp_ajax_sbas_load_definitions_batch', array( $this, 'ajax_load_definitions_batch' ) );
		add_action( 'wp_ajax_nopriv_sbas_load_definitions_batch', array( $this, 'ajax_load_definitions_batch' ) );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		register_rest_route(
			'sbas/v1',
			'/dates',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_list_dates' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'sbas/v1',
			'/puzzle/(?P<date>[0-9]{4}-[0-9]{2}-[0-9]{2}|today|yesterday)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_get_puzzle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * List saved puzzle dates (newest first).
	 *
	 * @return WP_REST_Response
	 */
	public function rest_list_dates() {
		$dates   = SBAS_Puzzle_Storage::get_ranked_dates();
		$payload = array();

		foreach ( $dates as $date ) {
			$puzzle = SBAS_Puzzle_Storage::get_by_key( $date );
			if ( ! $puzzle ) {
				continue;
			}
			$payload[] = SBAS_Puzzle_Storage::summarize_row( $puzzle, $date );
		}

		return rest_ensure_response(
			array(
				'dates' => $payload,
				'today' => SBAS_Puzzle_Storage::get_today(),
			)
		);
	}

	/**
	 * Get one puzzle as JSON.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_get_puzzle( $request ) {
		$date   = $request->get_param( 'date' );
		$puzzle = SBAS_Puzzle_Storage::get( $date );

		if ( ! $puzzle ) {
			return new WP_Error(
				'sbas_not_found',
				__( 'No puzzle found for that date.', 'spelling-bee-auto-solver' ),
				array( 'status' => 404 )
			);
		}

		return rest_ensure_response( self::export_puzzle( $puzzle ) );
	}

	/**
	 * Admin: load form fields for a selected date.
	 */
	public function ajax_fetch_puzzle_form() {
		check_ajax_referer( 'sbas_admin_puzzle', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'spelling-bee-auto-solver' ) ), 403 );
		}

		$date = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		if ( ! SBAS_Puzzle_Storage::is_allowed_save_date( $date ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid puzzle date.', 'spelling-bee-auto-solver' ) ), 400 );
		}

		$form   = SBAS_Puzzle_Storage::get_form_values( $date );
		$stored = SBAS_Puzzle_Storage::get_by_key( $date );

		wp_send_json_success(
			array(
				'form'   => $form,
				'saved'  => (bool) $stored,
				'summary' => $stored ? SBAS_Puzzle_Storage::summarize_row( $stored, $form['date'] ) : null,
			)
		);
	}

	/**
	 * Front end: fetch definitions/synonyms for a batch of words.
	 */
	public function ajax_load_definitions_batch() {
		check_ajax_referer( 'sbas_definitions_loader', 'nonce' );

		$date  = isset( $_REQUEST['date'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['date'] ) ) : '';
		$words = isset( $_REQUEST['words'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['words'] ) ) : '';

		if ( $date === '' || $words === '' ) {
			wp_send_json_error( array( 'message' => __( 'Missing date or words.', 'spelling-bee-auto-solver' ) ), 400 );
		}

		$word_list = array_values(
			array_unique(
				array_filter(
					array_map(
						'strtolower',
						array_map( 'trim', explode( ',', $words ) )
					)
				)
			)
		);
		$word_list = array_slice( $word_list, 0, 12 );

		if ( empty( $word_list ) ) {
			wp_send_json_error( array( 'message' => __( 'No words to look up.', 'spelling-bee-auto-solver' ) ), 400 );
		}

		$puzzle = SBAS_Puzzle_Storage::get( $date );
		if ( ! $puzzle ) {
			wp_send_json_error( array( 'message' => __( 'No puzzle found for that date.', 'spelling-bee-auto-solver' ) ), 404 );
		}

		$resolved     = isset( $puzzle['sbas_date'] ) ? $puzzle['sbas_date'] : SBAS_Puzzle_Storage::resolve_date( $date );
		$definitions  = isset( $puzzle['sbas_definitions'] ) && is_array( $puzzle['sbas_definitions'] ) ? $puzzle['sbas_definitions'] : array();
		$synonyms     = isset( $puzzle['sbas_synonyms'] ) && is_array( $puzzle['sbas_synonyms'] ) ? $puzzle['sbas_synonyms'] : array();
		$api          = new SBAS_Dictionary_API();
		$rows         = array();

		foreach ( $word_list as $word ) {
			if ( ! empty( $definitions[ $word ] ) || ! empty( $synonyms[ $word ] ) ) {
				$rows[ $word ] = array(
					'definition' => isset( $definitions[ $word ] ) ? (string) $definitions[ $word ] : '',
					'synonyms'   => isset( $synonyms[ $word ] ) ? (string) $synonyms[ $word ] : '',
				);
				continue;
			}

			$data = $api->fetch_word_data( $word );
			$definitions[ $word ] = $data['definition'];
			$synonyms[ $word ]    = $data['synonyms'];
			$rows[ $word ]        = $data;
		}

		SBAS_Puzzle_Storage::update_fields(
			$resolved,
			array(
				'sbas_definitions' => $definitions,
				'sbas_synonyms'    => $synonyms,
			)
		);

		wp_send_json_success(
			array(
				'date' => $resolved,
				'rows' => $rows,
			)
		);
	}

	/**
	 * Front end: render main puzzle shortcodes for a date.
	 */
	public function ajax_render_puzzle_bundle() {
		check_ajax_referer( 'sbas_date_picker', 'nonce' );

		$date = isset( $_REQUEST['date'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['date'] ) ) : '';
		if ( $date === '' ) {
			wp_send_json_error( array( 'message' => __( 'Missing date.', 'spelling-bee-auto-solver' ) ), 400 );
		}

		$puzzle = SBAS_Puzzle_Storage::get( $date );
		if ( ! $puzzle ) {
			wp_send_json_error( array( 'message' => __( 'No puzzle found for that date.', 'spelling-bee-auto-solver' ) ), 404 );
		}

		$resolved = $puzzle['sbas_date'];
		$shortcode = new SBAS_Shortcode();
		$atts      = array( 'date' => $resolved );

		$parts = array(
			'summary'       => $shortcode->render( $atts ),
			'hexagon'       => $shortcode->render_hexagon( $atts ),
			'answers'       => $shortcode->render_answers( $atts ),
			'pangram_hints' => $shortcode->render_pangram_hints( $atts ),
			'pangrams'      => $shortcode->render_pangrams( $atts ),
			'hints'         => $shortcode->render_hints( $atts ),
			'definitions'   => $shortcode->render_definitions( $atts ),
		);

		$html = '';
		foreach ( $parts as $part ) {
			if ( is_string( $part ) && $part !== '' ) {
				$html .= $part;
			}
		}

		wp_send_json_success(
			array(
				'date'    => $resolved,
				'html'    => $html,
				'parts'   => $parts,
				'summary' => SBAS_Puzzle_Storage::summarize_row( $puzzle, $resolved ),
			)
		);
	}

	/**
	 * Full puzzle export for REST.
	 *
	 * @param array $puzzle Puzzle data.
	 * @return array
	 */
	public static function export_puzzle( array $puzzle ) {
		$date = isset( $puzzle['sbas_date'] ) ? $puzzle['sbas_date'] : '';

		return array(
			'date'              => $date,
			'label'             => $date && strtotime( $date . ' 12:00:00' ) ? wp_date( 'l, F j, Y', strtotime( $date . ' 12:00:00' ) ) : $date,
			'letter_set'        => isset( $puzzle['letter_set'] ) && is_array( $puzzle['letter_set'] ) ? $puzzle['letter_set'] : array(),
			'center_letter'     => isset( $puzzle['center_letter'] ) ? (string) $puzzle['center_letter'] : '',
			'pangrams'          => isset( $puzzle['pangrams'] ) && is_array( $puzzle['pangrams'] ) ? $puzzle['pangrams'] : array(),
			'valid_words'       => isset( $puzzle['valid_words'] ) && is_array( $puzzle['valid_words'] ) ? $puzzle['valid_words'] : array(),
			'max_score'         => isset( $puzzle['max_score'] ) ? (int) $puzzle['max_score'] : 0,
			'total_words'       => isset( $puzzle['total_words'] ) ? (int) $puzzle['total_words'] : 0,
			'pangram_count'     => isset( $puzzle['pangram_count'] ) ? (int) $puzzle['pangram_count'] : 0,
			'scoring_breakdown' => isset( $puzzle['scoring_breakdown'] ) && is_array( $puzzle['scoring_breakdown'] ) ? $puzzle['scoring_breakdown'] : array(),
			'updated_at'        => isset( $puzzle['updated_at'] ) ? (int) $puzzle['updated_at'] : 0,
		);
	}
}
