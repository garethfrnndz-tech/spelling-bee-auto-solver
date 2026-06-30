<?php
/**
 * Shortcode for Spelling Bee summary (stats only).
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SBAS_Shortcode
 */
class SBAS_Shortcode {

	/**
	 * Genius rank threshold as fraction of max score (e.g. 0.70 = 70%).
	 */
	const GENIUS_THRESHOLD = 0.70;

	/**
	 * Skip per-word live dictionary HTTP calls while definitions AJAX loader runs.
	 *
	 * @var bool
	 */
	private static $defer_live_dictionary = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode( 'spelling_bee_summary', array( $this, 'render' ) );
		add_shortcode( 'spelling_bee_hexagon', array( $this, 'render_hexagon' ) );
		add_shortcode( 'spelling_bee_pangrams', array( $this, 'render_pangrams' ) );
		add_shortcode( 'spelling_bee_pangram_hints', array( $this, 'render_pangram_hints' ) );
		add_shortcode( 'spelling_bee_short_hints', array( $this, 'render_short_hints' ) );
		add_shortcode( 'spelling_bee_answers', array( $this, 'render_answers' ) );
		add_shortcode( 'spelling_bee_hints', array( $this, 'render_hints' ) );
		add_shortcode( 'spelling_bee_histogram', array( $this, 'render_histogram' ) );
		add_shortcode( 'spelling_bee_histogram_words', array( $this, 'render_histogram_words' ) );
		add_shortcode( 'spelling_bee_histogram_points', array( $this, 'render_histogram_points' ) );
		add_shortcode( 'spelling_bee_histogram_global', array( $this, 'render_histogram_global' ) );
		add_shortcode( 'spelling_bee_definitions', array( $this, 'render_definitions' ) );
		add_shortcode( 'spelling_bee_letters_history', array( $this, 'render_letters_history' ) );
		add_shortcode( 'spelling_bee_letters_history_center', array( $this, 'render_letters_history_center' ) );
		add_shortcode( 'spelling_bee_letters_history_valid', array( $this, 'render_letters_history_valid' ) );
		add_shortcode( 'spelling_bee_other_answers', array( $this, 'render_other_answers' ) );
		add_shortcode( 'spelling_bee_common_words', array( $this, 'render_common_words' ) );
		add_shortcode( 'spelling_bee_hive_lookup', array( $this, 'render_hive_lookup' ) );
		add_shortcode( 'spelling_bee_intro', array( $this, 'render_intro' ) );
		add_shortcode( 'spelling_bee_today_yesterday', array( $this, 'render_today_yesterday' ) );
		add_shortcode( 'spelling_bee_date_picker', array( $this, 'render_date_picker' ) );
		add_shortcode( 'spelling_bee_puzzle_bundle', array( $this, 'render_puzzle_bundle' ) );
	}

	/**
	 * Resolve a puzzle date from shortcode input (today, yesterday, or YYYY-MM-DD).
	 *
	 * @param string $date Raw date attribute.
	 * @return string Normalized YYYY-MM-DD or empty string if invalid.
	 */
	private function resolve_puzzle_date( $date ) {
		return SBAS_Puzzle_Storage::resolve_date( $date );
	}

	/**
	 * Normalize a shortcode date attribute (today, yesterday, YYYY-MM-DD).
	 *
	 * @param string $date Raw date input.
	 * @return string
	 */
	private function normalize_date_attribute( $date ) {
		$date = sanitize_text_field( (string) $date );
		$date = strtolower( trim( $date ) );
		$date = trim( $date, " \t\n\r\0\x0B\"'“”‘’" );
		return $date;
	}

	/**
	 * Puzzle dates from plugin storage plus published WordPress posts, newest first.
	 *
	 * @return string[]
	 */
	private function get_merged_puzzle_dates() {
		static $cached = null;
		if ( $cached !== null ) {
			return $cached;
		}

		$dates = SBAS_Puzzle_Storage::get_ranked_dates();
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => 'center_letter',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		foreach ( $posts as $post_id ) {
			$puzzle_date = get_post_meta( $post_id, 'sbas_date', true );
			if ( ! is_string( $puzzle_date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $puzzle_date ) ) {
				$puzzle_date = get_the_date( 'Y-m-d', $post_id );
			}
			if ( is_string( $puzzle_date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $puzzle_date ) && ! in_array( $puzzle_date, $dates, true ) ) {
				$dates[] = $puzzle_date;
			}
		}

		rsort( $dates, SORT_STRING );
		$cached = array_values( array_unique( $dates ) );
		return $cached;
	}

	/**
	 * Resolve today/yesterday slot to a YYYY-MM-DD key using all available puzzle dates.
	 *
	 * @param string $slot today or yesterday.
	 * @return string
	 */
	private function resolve_slot_date_key( $slot ) {
		$slot  = strtolower( trim( (string) $slot ) );
		$dates = $this->get_merged_puzzle_dates();

		$calendar_today     = SBAS_Puzzle_Storage::get_today();
		$calendar_yesterday = SBAS_Puzzle_Storage::get_yesterday();

		if ( empty( $dates ) ) {
			return $slot === 'yesterday' ? $calendar_yesterday : $calendar_today;
		}

		if ( $slot === 'today' ) {
			if ( in_array( $calendar_today, $dates, true ) ) {
				return $calendar_today;
			}
			return $dates[0];
		}

		if ( $slot !== 'yesterday' ) {
			return '';
		}

		$today_date = in_array( $calendar_today, $dates, true ) ? $calendar_today : $dates[0];

		if ( in_array( $calendar_yesterday, $dates, true ) && $calendar_yesterday !== $today_date ) {
			return $calendar_yesterday;
		}

		foreach ( $dates as $date ) {
			if ( $date !== $today_date ) {
				return $date;
			}
		}

		return $calendar_yesterday;
	}

	/**
	 * Resolve any date input to a YYYY-MM-DD lookup key.
	 *
	 * @param string $date today, yesterday, or YYYY-MM-DD.
	 * @return string
	 */
	private function resolve_puzzle_date_key( $date ) {
		$raw = $this->normalize_date_attribute( $date );
		if ( $raw === '' || $raw === 'today' ) {
			return $this->resolve_slot_date_key( 'today' );
		}
		if ( $raw === 'yesterday' ) {
			return $this->resolve_slot_date_key( 'yesterday' );
		}
		return SBAS_Puzzle_Storage::resolve_date( $raw );
	}

	/**
	 * Find a published WordPress post for a puzzle date.
	 *
	 * @param string $date YYYY-MM-DD.
	 * @return \WP_Post|null
	 */
	private function find_wp_post_by_puzzle_date( $date ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return null;
		}

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'     => 'sbas_date',
						'value'   => $date,
						'compare' => '=',
					),
					array(
						'key'     => 'center_letter',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		if ( ! empty( $posts[0] ) ) {
			return $posts[0];
		}

		$parts = explode( '-', $date );
		if ( count( $parts ) !== 3 ) {
			return null;
		}

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'date_query'     => array(
					array(
						'year'  => (int) $parts[0],
						'month' => (int) $parts[1],
						'day'   => (int) $parts[2],
					),
				),
				'meta_query'     => array(
					array(
						'key'     => 'center_letter',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		return ! empty( $posts[0] ) ? $posts[0] : null;
	}

	/**
	 * Message shown when no puzzle exists for the requested date.
	 *
	 * @return string
	 */
	private function puzzle_not_found_message() {
		return '<p class="sbas-no-puzzle">' . esc_html__( 'No puzzle found for this date.', 'spelling-bee-auto-solver' ) . '</p>';
	}

	/**
	 * Find a published puzzle post by puzzle date (sbas_date meta).
	 *
	 * @param string $date today, yesterday, or YYYY-MM-DD.
	 * @return \WP_Post|null
	 */
	private function get_post_by_puzzle_date( $date ) {
		SBAS_Puzzle_Runtime::clear();

		$stored = SBAS_Puzzle_Storage::get( $date );
		if ( $stored && ! empty( $stored['center_letter'] ) ) {
			SBAS_Puzzle_Runtime::bootstrap( $stored );
			return SBAS_Puzzle_Runtime::fake_post();
		}

		$date_key = $this->resolve_puzzle_date_key( $date );
		if ( $date_key === '' ) {
			return null;
		}

		if ( ! $stored ) {
			$stored = SBAS_Puzzle_Storage::get_by_key( $date_key );
			if ( $stored && ! empty( $stored['center_letter'] ) ) {
				SBAS_Puzzle_Runtime::bootstrap( $stored );
				return SBAS_Puzzle_Runtime::fake_post();
			}
		}

		return $this->find_wp_post_by_puzzle_date( $date_key );
	}

	/**
	 * Format letter set meta as a single uppercase string.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function get_letters_string_for_post( $post_id ) {
		$letters_meta = get_post_meta( $post_id, 'letter_set', true );
		if ( ! is_array( $letters_meta ) ) {
			return '';
		}
		$letters_flat = array();
		foreach ( $letters_meta as $ch ) {
			$ch = is_string( $ch ) ? trim( strtolower( $ch ) ) : '';
			if ( $ch !== '' ) {
				$letters_flat[] = $ch;
			}
		}
		return strtoupper( implode( '', $letters_flat ) );
	}

	/**
	 * Get the Spelling Bee post to use (by id, date, current post, or today).
	 *
	 * @param array $atts Shortcode attributes: id, date (today, yesterday, or YYYY-MM-DD).
	 * @return \WP_Post|null
	 */
	private function get_puzzle_post( $atts ) {
		if ( ! empty( $atts['id'] ) ) {
			SBAS_Puzzle_Runtime::clear();
			$post_id = absint( $atts['id'] );
			if ( $post_id > 0 ) {
				$post = get_post( $post_id );
				if ( $post && get_post_meta( $post_id, 'center_letter', true ) !== '' ) {
					return $post;
				}
			}
		}

		$date = ! empty( $atts['date'] ) ? $this->normalize_date_attribute( $atts['date'] ) : '';
		if ( $date === '' && ! empty( $_GET['date'] ) ) {
			$date = $this->normalize_date_attribute( wp_unslash( $_GET['date'] ) );
		}
		if ( $date === '' ) {
			$date = 'today';
		}

		return $this->get_post_by_puzzle_date( $date );
	}

	/**
	 * Read puzzle meta from plugin storage or a real post.
	 *
	 * @param \WP_Post $post  Puzzle post (or runtime fake post).
	 * @param string   $key   Meta key.
	 * @param bool     $single Single value.
	 * @return mixed
	 */
	private function puzzle_meta( $post, $key, $single = true ) {
		if ( (int) $post->ID === SBAS_Puzzle_Runtime::FAKE_POST_ID ) {
			if ( ! array_key_exists( $key, SBAS_Puzzle_Runtime::all() ) ) {
				return $single ? '' : array();
			}
			return SBAS_Puzzle_Runtime::get( $key );
		}
		return get_post_meta( $post->ID, $key, $single );
	}

	/**
	 * Render shortcode output.
	 *
	 * @param array $atts Shortcode attributes: id (post ID), date (YYYY-MM-DD). Empty = latest puzzle.
	 * @return string
	 */
	public function render( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_summary' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$this->enqueue_frontend_assets();

		$pangram_count = (int) $this->puzzle_meta( $post, 'pangram_count' );
		$max_score     = (int) $this->puzzle_meta( $post, 'max_score' );
		$total_words   = (int) $this->puzzle_meta( $post, 'total_words' );
		$genius_points = (int) ceil( $max_score * self::GENIUS_THRESHOLD );

		$output  = '<div class="sbas-theme-inherit sbas-wn-page sbas-wn-summary">';
		$output .= '<div class="sbas-wn-card sbas-wn-card--compact">';
		$output .= '<div class="sbas-wn-section-label">' . esc_html__( 'Puzzle stats', 'spelling-bee-auto-solver' ) . '</div>';
		$output .= '<div class="sbas-wn-stat-row"><span class="sbas-wn-stat-lbl">' . esc_html__( 'Pangrams', 'spelling-bee-auto-solver' ) . '</span><span class="sbas-wn-stat-val">' . absint( $pangram_count ) . '</span></div>';
		$output .= '<div class="sbas-wn-stat-row"><span class="sbas-wn-stat-lbl">' . esc_html__( 'Max score', 'spelling-bee-auto-solver' ) . '</span><span class="sbas-wn-stat-val">' . absint( $max_score ) . '</span></div>';
		$output .= '<div class="sbas-wn-stat-row"><span class="sbas-wn-stat-lbl">' . esc_html__( 'Answers', 'spelling-bee-auto-solver' ) . '</span><span class="sbas-wn-stat-val">' . absint( $total_words ) . '</span></div>';
		$output .= '<div class="sbas-wn-stat-row"><span class="sbas-wn-stat-lbl">' . esc_html__( 'Genius', 'spelling-bee-auto-solver' ) . '</span><span class="sbas-wn-stat-val">' . absint( $genius_points ) . '</span></div>';
		$output .= '</div></div>';
		return $output;
	}

	/**
	 * Render hexagon-only shortcode (honeycomb of 7 letters).
	 *
	 * @param array $atts Shortcode attributes: id (post ID), date (YYYY-MM-DD). Empty = latest puzzle.
	 * @return string
	 */
	public function render_hexagon( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_hexagon' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$this->enqueue_frontend_assets();

		$letter_set = $this->puzzle_meta( $post, 'letter_set' );
		$center     = $this->puzzle_meta( $post, 'center_letter' );
		if ( ! is_array( $letter_set ) || count( $letter_set ) !== 7 || ! is_string( $center ) || strlen( $center ) !== 1 ) {
			return '';
		}

		$center = strtolower( $center );
		$outer  = array_values( array_filter( $letter_set, function ( $l ) use ( $center ) {
			return $l !== $center;
		} ) );

		$output  = '<div class="sbas-theme-inherit sbas-wn-page sbas-wn-hexagon">';
		$output .= '<div class="sbas-wn-card">';
		$output .= '<div class="sbas-wn-hive-wrap">';
		$output .= $this->render_circle_hive_svg( $center, $outer );
		$output .= '</div></div></div>';
		return $output;
	}

	/**
	 * Render shortcode: Today's Pangrams (date-wise or latest).
	 *
	 * Attributes: id (post ID), date (YYYY-MM-DD). Omit both for latest puzzle.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_pangrams( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_pangrams' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$this->enqueue_frontend_assets();

		$pangrams = $this->puzzle_meta( $post, 'pangrams' );
		if ( ! is_array( $pangrams ) || empty( $pangrams ) ) {
			return '';
		}

		$this->ensure_puzzle_dictionary_data( $post );

		$output = '<div class="sbas-theme-inherit sbas-wn-page sbas-wn-pangrams">';
		foreach ( $pangrams as $pg ) {
			$pg = is_string( $pg ) ? trim( $pg ) : '';
			if ( $pg === '' ) {
				continue;
			}
			$pg_spaced = implode( ' ', preg_split( '//u', mb_strtoupper( $pg ), -1, PREG_SPLIT_NO_EMPTY ) );
			$pg_def    = $this->get_word_definition( $pg, $post->ID );
			$output   .= '<div class="sbas-wn-pangram-word">' . esc_html( $pg_spaced ) . '</div>';
			if ( $pg_def !== '' ) {
				$output .= '<div class="sbas-wn-def-box"><strong>' . esc_html( $pg ) . '</strong>' . esc_html( ' — ' . $pg_def ) . '</div>';
			}
		}
		$output .= '</div>';
		return $output;
	}

	/**
	 * Render shortcode: Limited hints – same design as [spelling_bee_hints] First One/Two/Three section
	 * (checkboxes, letter rows with two-letter prefixes, separators), without the section title or blockquote.
	 *
	 * Attributes:
	 * - id    : Post ID (optional).
	 * - date  : Puzzle date YYYY-MM-DD (optional). Omit for latest.
	 * - limit : Max number of letter rows to show (default 4, max 4).
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_pangram_hints( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => '',
				'date'  => '',
				'limit' => 4,
			),
			$atts,
			'spelling_bee_pangram_hints'
		);

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$valid_words   = $this->puzzle_meta( $post, 'valid_words' );
		if ( ! is_array( $valid_words ) || empty( $valid_words ) ) {
			return '';
		}

		$hints         = $this->build_hints_data( $valid_words );
		$by_first_1    = isset( $hints['by_first_1'] ) ? $hints['by_first_1'] : array();
		$by_first_2    = isset( $hints['by_first_2'] ) ? $hints['by_first_2'] : array();
		$two_to_three  = isset( $hints['two_to_three'] ) ? $hints['two_to_three'] : array();
		$limit         = max( 1, min( 4, (int) $atts['limit'] ) );
		$letter_rows   = array_slice( array_keys( $by_first_1 ), 0, $limit );
		$wrap_id       = 'sbas-pangram-hints-' . absint( $post->ID );
		$id_prefix     = 'sbas-ph-' . absint( $post->ID ) . '-';
		$lengths       = array( 4, 5, 6, 7, 8 );

		$this->enqueue_frontend_assets();

		return $this->render_wn_hints_card( $wrap_id, $hints, $lengths, $id_prefix, $letter_rows );
	}

	/**
	 * Shortcode: compact hints demo for the site homepage only.
	 *
	 * Attributes:
	 * - id           : Post ID (optional).
	 * - date         : Puzzle date YYYY-MM-DD (optional). Omit for latest / today.
	 * - letter_limit : Max letter rows (default 2, max 2).
	 * - prefix_limit : Max two-letter prefixes per row (default 3, max 5).
	 * - hints_page   : URL for "View all hints" link (default: puzzle post permalink).
	 * - link_text    : Link label (default: View all hints).
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_short_hints( $atts ) {
		if ( ! is_front_page() ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'id'           => '',
				'date'         => '',
				'letter_limit' => 2,
				'prefix_limit' => 3,
				'hints_page'   => '',
				'link_text'    => '',
			),
			$atts,
			'spelling_bee_short_hints'
		);

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$this->enqueue_frontend_assets();

		return $this->render_short_hints_display(
			$post,
			array(
				'letter_limit' => $atts['letter_limit'],
				'prefix_limit' => $atts['prefix_limit'],
				'hints_url'    => $atts['hints_page'],
				'link_text'    => $atts['link_text'],
			)
		);
	}

	/**
	 * Render shortcode: Today's Answers with Length and Points (date-wise or latest).
	 *
	 * Attributes: id (post ID), date (YYYY-MM-DD). Omit both for latest puzzle.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_answers( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_answers' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$this->enqueue_frontend_assets();

		$valid_words = $this->puzzle_meta( $post, 'valid_words' );
		$pangrams    = $this->puzzle_meta( $post, 'pangrams' );

		if ( ! is_array( $valid_words ) || empty( $valid_words ) ) {
			return '';
		}

		$pangram_set = is_array( $pangrams ) ? array_flip( $pangrams ) : array();
		$scoring     = new SBAS_Scoring();
		$breakdown   = $scoring->build_scoring_breakdown( $valid_words, is_array( $pangrams ) ? $pangrams : array() );
		$word_scores = isset( $breakdown['word_scores'] ) ? $breakdown['word_scores'] : array();
		$by_length   = isset( $breakdown['by_length'] ) ? $breakdown['by_length'] : array();

		$length_labels = array(
			4 => __( '4 letters', 'spelling-bee-auto-solver' ),
			5 => __( '5 letters', 'spelling-bee-auto-solver' ),
			6 => __( '6 letters', 'spelling-bee-auto-solver' ),
			7 => __( '7 letters', 'spelling-bee-auto-solver' ),
			8 => __( '8+ letters', 'spelling-bee-auto-solver' ),
		);

		$wrap_id    = 'sbas-answers-' . absint( $post->ID );
		$preview_id = $wrap_id . '-list';

		$output  = '<div id="' . esc_attr( $wrap_id ) . '" class="sbas-theme-inherit sbas-wn-page sbas-wn-answers">';
		$output .= '<div class="sbas-wn-card sbas-wn-card--compact">';
		$output .= '<div class="sbas-wn-section-label">' . esc_html__( 'Answers', 'spelling-bee-auto-solver' ) . ' <span class="sbas-wn-pangram-legend">★=' . esc_html__( 'pangram', 'spelling-bee-auto-solver' ) . '</span></div>';
		$output .= '<div id="' . esc_attr( $preview_id ) . '" class="sbas-wn-answers-hidden">';
		$output .= '<div class="sbas-wn-answers-grouped">';

		foreach ( array( 4, 5, 6, 7, 8 ) as $len ) {
			if ( ! isset( $by_length[ $len ]['words'] ) || empty( $by_length[ $len ]['words'] ) ) {
				continue;
			}
			$words      = $by_length[ $len ]['words'];
			$word_count = count( $words );
			$output    .= '<div class="sbas-wn-len-group">';
			$output    .= '<div class="sbas-wn-len-title">' . esc_html( isset( $length_labels[ $len ] ) ? $length_labels[ $len ] : $len . '+ letters' );
			$output    .= ' <span class="sbas-wn-len-count">(' . absint( $word_count ) . ' ' . esc_html( _n( 'word', 'words', $word_count, 'spelling-bee-auto-solver' ) ) . ')</span></div>';
			$output    .= '<div class="sbas-wn-word-pills">';
			foreach ( $words as $word ) {
				$score    = isset( $word_scores[ $word ] ) ? (int) $word_scores[ $word ] : 0;
				$is_pg    = isset( $pangram_set[ $word ] );
				$pill_cls = 'sbas-wn-wpill' . ( $is_pg ? ' pg' : '' );
				$pts_cls  = 'sbas-wn-pts' . ( $is_pg ? ' pg' : '' );
				$output  .= '<span class="' . esc_attr( $pill_cls ) . '">';
				$output  .= esc_html( $word );
				if ( $is_pg ) {
					$output .= ' ★';
				}
				$output .= '<span class="' . esc_attr( $pts_cls ) . '">' . absint( $score ) . '</span>';
				$output .= '</span>';
			}
			$output .= '</div></div>';
		}

		$output .= '</div></div>';
		$output .= '<div class="sbas-wn-answers-actions">';
		$output .= '<button type="button" class="sbas-wn-show-btn sbas-wn-show-btn--outline sbas-wn-answers-show" data-target="' . esc_attr( $preview_id ) . '">' . esc_html__( 'Show answers', 'spelling-bee-auto-solver' ) . '</button>';
		$output .= '<button type="button" class="sbas-wn-show-btn sbas-wn-show-btn--outline sbas-wn-answers-hide hidden" data-target="' . esc_attr( $preview_id ) . '">' . esc_html__( 'Hide answers', 'spelling-bee-auto-solver' ) . '</button>';
		$output .= '</div>';
		$output .= '</div></div>';
		$output .= '<script>(function(){var wrap=document.getElementById("' . esc_js( $wrap_id ) . '");if(!wrap)return;var showBtn=wrap.querySelector(".sbas-wn-answers-show");var hideBtn=wrap.querySelector(".sbas-wn-answers-hide");var list=document.getElementById("' . esc_js( $preview_id ) . '");if(!showBtn||!hideBtn||!list)return;showBtn.addEventListener("click",function(){list.classList.remove("sbas-wn-answers-hidden");showBtn.classList.add("hidden");hideBtn.classList.remove("hidden");});hideBtn.addEventListener("click",function(){list.classList.add("sbas-wn-answers-hidden");hideBtn.classList.add("hidden");showBtn.classList.remove("hidden");});})();</script>';
		return $output;
	}

	/**
	 * Build date-aware intro sentence (Today / Yesterday / specific date).
	 *
	 * @param string $sbas_date             Puzzle date YYYY-MM-DD.
	 * @param int    $pangram_count          Number of pangrams.
	 * @param int    $perfect_pangram_count  Number of perfect pangrams.
	 * @param int    $total_words            Total answers.
	 * @param int    $max_score              Max score (Queen Bee).
	 * @param bool   $is_bingo               Whether puzzle is a Bingo.
	 * @return string Escaped HTML sentence.
	 */
	private function get_puzzle_intro_text( $sbas_date, $pangram_count, $perfect_pangram_count, $total_words, $max_score, $is_bingo ) {
		$today     = wp_date( 'Y-m-d' );
		$yesterday = wp_date( 'Y-m-d', strtotime( '-1 day' ) );
		$bingo_str = $is_bingo ? esc_html__( 'a Bingo', 'spelling-bee-auto-solver' ) : esc_html__( 'not a Bingo', 'spelling-bee-auto-solver' );

		if ( $sbas_date === $today ) {
			return sprintf(
				/* translators: 1: pangram count, 2: perfect pangram count, 3: total answers, 4: max score, 5: "a Bingo" or "not a Bingo" */
				esc_html__( "Today's puzzle has %1\$d pangrams, %2\$d perfect pangrams and total %3\$d answers. %4\$d is the highest score to achieve the Queen Bee status. Today's puzzle is %5\$s.", 'spelling-bee-auto-solver' ),
				$pangram_count,
				$perfect_pangram_count,
				$total_words,
				$max_score,
				$bingo_str
			);
		}

		if ( $sbas_date === $yesterday ) {
			return sprintf(
				/* translators: 1: pangram count, 2: perfect pangram count, 3: total answers, 4: max score, 5: "a Bingo" or "not a Bingo" */
				esc_html__( "Yesterday's Spelling Bee featured %1\$d pangram(s) (%2\$d perfect pangram(s)) and a total of %3\$d answers. The highest possible score, required to win the Queen Bee crown, was %4\$d points. Yesterday's Puzzle was %5\$s.", 'spelling-bee-auto-solver' ),
				$pangram_count,
				$perfect_pangram_count,
				$total_words,
				$max_score,
				$bingo_str
			);
		}

		$date_label = $sbas_date && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $sbas_date )
			? wp_date( 'l, F j, Y', strtotime( $sbas_date . ' 12:00:00' ) )
			: $sbas_date;

		return sprintf(
			/* translators: 1: date label (e.g. Thursday, March 12, 2026), 2: pangram count, 3: perfect pangram count, 4: total answers, 5: max score, 6: "a Bingo" or "not a Bingo" */
			esc_html__( "%1\$s's Spelling Bee featured %2\$d pangram(s) (%3\$d perfect pangram(s)) and a total of %4\$d answers. The highest possible score, required to win the Queen Bee crown, was %5\$d points. %1\$s's Puzzle was %6\$s.", 'spelling-bee-auto-solver' ),
			$date_label,
			$pangram_count,
			$perfect_pangram_count,
			$total_words,
			$max_score,
			$bingo_str
		);
	}

	/**
	 * Render shortcode: intro paragraph only (pangrams, answers, score, Bingo).
	 * Same text as the first paragraph in [spelling_bee_hints], for use on its own or with links.
	 *
	 * @param array $atts Shortcode attributes: id, date.
	 * @return string
	 */
	public function render_intro( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_intro' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$pangrams           = $this->puzzle_meta( $post, 'pangrams' );
		$pangrams           = is_array( $pangrams ) ? $pangrams : array();
		$pangram_count      = (int) $this->puzzle_meta( $post, 'pangram_count' );
		if ( $pangram_count <= 0 ) {
			$pangram_count = count( $pangrams );
		}
		$perfect_pangram_count = 0;
		foreach ( $pangrams as $pg ) {
			if ( is_string( $pg ) && mb_strlen( trim( $pg ) ) === 7 ) {
				$perfect_pangram_count++;
			}
		}
		$letter_set   = $this->puzzle_meta( $post, 'letter_set' );
		$letter_set   = is_array( $letter_set ) ? array_map( 'strtolower', array_map( 'trim', $letter_set ) ) : array();
		$valid_words  = $this->puzzle_meta( $post, 'valid_words' );
		$hints        = is_array( $valid_words ) && ! empty( $valid_words ) ? $this->build_hints_data( $valid_words ) : array( 'by_first_1' => array() );
		$first_letters = array_keys( isset( $hints['by_first_1'] ) ? $hints['by_first_1'] : array() );
		$is_bingo     = ( count( $letter_set ) === 7 );
		foreach ( $letter_set as $l ) {
			if ( ! in_array( $l, $first_letters, true ) ) {
				$is_bingo = false;
				break;
			}
		}
		$total_words = (int) $this->puzzle_meta( $post, 'total_words' );
		$max_score   = (int) $this->puzzle_meta( $post, 'max_score' );
		$sbas_date   = $this->puzzle_meta( $post, 'sbas_date' );
		if ( ! $sbas_date || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $sbas_date ) ) {
			$sbas_date = wp_date( 'Y-m-d', get_the_date( 'U', $post ) );
		}

		$text = $this->get_puzzle_intro_text( $sbas_date, $pangram_count, $perfect_pangram_count, $total_words, $max_score, $is_bingo );

		return '<p class="sbas-theme-inherit sbas-intro">' . $text . '</p>';
	}

	/**
	 * Render hints shortcode (First One/Two/Three Letters + Letter Distribution).
	 *
	 * @param array $atts Shortcode attributes: id, date.
	 * @return string
	 */
	public function render_hints( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_hints' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$this->enqueue_frontend_assets();

		$valid_words = $this->puzzle_meta( $post, 'valid_words' );
		if ( ! is_array( $valid_words ) || empty( $valid_words ) ) {
			return '';
		}

		$hints       = $this->build_hints_data( $valid_words );
		$sbas_date   = $this->puzzle_meta( $post, 'sbas_date' );
		$date_label  = $sbas_date ? wp_date( 'l, F j, Y', strtotime( $sbas_date . ' 12:00:00' ) ) : get_the_date( '', $post );
		$pangrams      = $this->puzzle_meta( $post, 'pangrams' );
		$pangrams      = is_array( $pangrams ) ? $pangrams : array();
		$pangram_count = (int) $this->puzzle_meta( $post, 'pangram_count' );
		if ( $pangram_count <= 0 ) {
			$pangram_count = count( $pangrams );
		}
		$perfect_pangram_count = 0;
		foreach ( $pangrams as $pg ) {
			if ( is_string( $pg ) && mb_strlen( trim( $pg ) ) === 7 ) {
				$perfect_pangram_count++;
			}
		}
		$letter_set   = $this->puzzle_meta( $post, 'letter_set' );
		$letter_set   = is_array( $letter_set ) ? array_map( 'strtolower', array_map( 'trim', $letter_set ) ) : array();
		$first_letters = array_keys( isset( $hints['by_first_1'] ) ? $hints['by_first_1'] : array() );
		$is_bingo = ( count( $letter_set ) === 7 );
		foreach ( $letter_set as $l ) {
			if ( ! in_array( $l, $first_letters, true ) ) {
				$is_bingo = false;
				break;
			}
		}
		$total_words = (int) $this->puzzle_meta( $post, 'total_words' );
		$max_score   = (int) $this->puzzle_meta( $post, 'max_score' );
		$lengths     = array( 4, 5, 6, 7, 8 );
		$id_prefix   = 'sbas-hints-' . absint( $post->ID ) . '-';

		ob_start();
		?>
		<div class="sbas-theme-inherit sbas-hints-tw w-full my-8 px-6 py-8 bg-white rounded-2xl shadow-sm border border-gray-100 text-gray-800 antialiased" data-post-id="<?php echo absint( $post->ID ); ?>">
			<p class="text-gray-700 text-base mb-6">
				<?php echo $this->get_puzzle_intro_text( $sbas_date, $pangram_count, $perfect_pangram_count, $total_words, $max_score, $is_bingo ); ?>
			</p>

			<hr class="border-gray-200 my-8">

			<div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
				<section class="sbas-hints-first-letters">
					<h2 class="text-xl font-bold text-gray-900 mt-6 mb-3"><?php esc_html_e( 'First One/Two/Three Letters', 'spelling-bee-auto-solver' ); ?></h2>
					<blockquote class="border-l-4 sbas-accent-border sbas-hints-blockquote pl-4 py-2 my-3 text-gray-700 text-sm italic mb-4">
						<?php esc_html_e( 'Click on any two letter prefix to reveal all first three letters combinations of the words.', 'spelling-bee-auto-solver' ); ?>
					</blockquote>
					<div class="flex flex-wrap gap-x-6 gap-y-2 mb-4">
						<label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
							<input type="checkbox" class="sbas-reveal-1 rounded border-gray-400 text-gray-600" aria-label="<?php esc_attr_e( 'Reveal all first letters', 'spelling-bee-auto-solver' ); ?>">
							<?php esc_html_e( 'Reveal All First Letters', 'spelling-bee-auto-solver' ); ?>
						</label>
						<label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
							<input type="checkbox" class="sbas-reveal-2 rounded border-gray-400 text-gray-600" aria-label="<?php esc_attr_e( 'Reveal all first two letters', 'spelling-bee-auto-solver' ); ?>">
							<?php esc_html_e( 'Reveal All First Two Letters', 'spelling-bee-auto-solver' ); ?>
						</label>
					</div>
					<div class="space-y-4">
						<?php
						foreach ( $hints['by_first_1'] as $letter => $count ) {
							$letter_upper = mb_strtoupper( $letter );
							?>
							<div class="sbas-letter-row" data-letter="<?php echo esc_attr( $letter ); ?>">
								<p class="font-bold text-gray-900 mb-1.5"><?php echo esc_html( $letter_upper ); ?> × <?php echo absint( $count ); ?>:</p>
								<div class="sbas-p2-wrap flex flex-wrap gap-2 mb-3">
									<?php
									foreach ( $hints['by_first_2'] as $p2 => $c2 ) {
										if ( mb_substr( $p2, 0, 1 ) !== $letter ) {
											continue;
										}
										$p2_upper = mb_strtoupper( $p2 );
										$p3_data = isset( $hints['two_to_three'][ $p2 ] ) ? $hints['two_to_three'][ $p2 ] : array();
										?>
										<div class="flex flex-col gap-1">
											<button type="button" class="sbas-p2-btn text-left px-3 py-1.5 text-sm font-medium text-gray-800 bg-white border border-gray-300 rounded focus:outline-none focus:ring-1" data-prefix="<?php echo esc_attr( $p2 ); ?>"><?php echo esc_html( $p2_upper ); ?> × <?php echo absint( $c2 ); ?></button>
											<div class="sbas-p3-wrap text-sm text-gray-600 hidden pl-1" data-prefix="<?php echo esc_attr( $p2 ); ?>">
												<?php
												if ( ! empty( $p3_data ) ) {
													foreach ( $p3_data as $p3 => $c3 ) {
														echo '<span class="inline-block mr-2">' . esc_html( mb_strtoupper( $p3 ) ) . ' × ' . absint( $c3 ) . '</span>';
													}
												}
												?>
											</div>
										</div>
									<?php } ?>
								</div>
							</div>
							<?php
						}
						?>
					</div>
				</section>

				<section>
					<h2 class="text-xl font-bold text-gray-900 mb-3"><?php esc_html_e( 'Letter Distribution', 'spelling-bee-auto-solver' ); ?></h2>
					<p class="text-gray-700 text-sm mb-4"><?php esc_html_e( 'The number of answers that start with a specific letter and of a specific length.', 'spelling-bee-auto-solver' ); ?></p>
					<p class="text-sm text-gray-700 mb-3">
						<span class="font-medium"><?php esc_html_e( 'Group by first', 'spelling-bee-auto-solver' ); ?></span>
						<label class="inline-flex items-center ml-2 cursor-pointer"><input type="radio" name="<?php echo esc_attr( $id_prefix ); ?>grp" value="1" class="mr-1" checked> 1</label>
						<label class="inline-flex items-center ml-2 cursor-pointer"><input type="radio" name="<?php echo esc_attr( $id_prefix ); ?>grp" value="2" class="mr-1"> 2</label>
						<label class="inline-flex items-center ml-2 cursor-pointer"><input type="radio" name="<?php echo esc_attr( $id_prefix ); ?>grp" value="3" class="mr-1"> 3</label>
						<?php esc_html_e( 'Letters', 'spelling-bee-auto-solver' ); ?>
					</p>
					<div class="overflow-x-auto">
						<table class="sbas-tbl-1 w-full min-w-[280px] text-sm border border-gray-300 border-collapse">
							<thead>
								<tr>
									<th class="text-left font-bold text-gray-900 px-3 py-2 border border-gray-300 bg-gray-50"><?php esc_html_e( 'Starting With', 'spelling-bee-auto-solver' ); ?></th>
									<?php foreach ( $lengths as $l ) { echo '<th class="font-bold text-gray-900 px-3 py-2 border border-gray-300 bg-gray-50">' . absint( $l ) . '</th>'; } ?>
									<th class="font-bold text-gray-900 px-3 py-2 border border-gray-300 bg-gray-50"><?php esc_html_e( 'Sum', 'spelling-bee-auto-solver' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php
								$sum_by_len = array_fill_keys( $lengths, 0 );
								foreach ( $hints['dist_1'] as $row => $cells ) {
									$row_sum = 0;
									echo '<tr><th class="text-left font-semibold text-gray-800 px-3 py-2 border border-gray-300">' . esc_html( mb_strtoupper( $row ) ) . '</th>';
									foreach ( $lengths as $l ) {
										$val = isset( $cells[ $l ] ) ? $cells[ $l ] : 0;
										$row_sum += $val;
										$sum_by_len[ $l ] += $val;
										echo '<td class="px-3 py-2 border border-gray-300 text-center">' . ( $val ? absint( $val ) : '—' ) . '</td>';
									}
									echo '<td class="px-3 py-2 border border-gray-300 font-semibold text-center">' . absint( $row_sum ) . '</td></tr>';
								}
								?>
								<tr class="bg-gray-50 font-bold">
									<th class="text-left text-gray-900 px-3 py-2 border border-gray-300"><?php esc_html_e( 'Sum', 'spelling-bee-auto-solver' ); ?></th>
									<?php
									$total = 0;
									foreach ( $lengths as $l ) {
										$total += $sum_by_len[ $l ];
										echo '<td class="px-3 py-2 border border-gray-300 text-center">' . absint( $sum_by_len[ $l ] ) . '</td>';
									}
									echo '<td class="px-3 py-2 border border-gray-300 text-center">' . absint( array_sum( $sum_by_len ) ) . '</td></tr>';
									?>
							</tbody>
						</table>
						<table class="sbas-tbl-2 w-full min-w-[280px] text-sm border border-gray-300 border-collapse hidden">
							<thead>
								<tr>
									<th class="text-left font-bold text-gray-900 px-3 py-2 border border-gray-300 bg-gray-50"><?php esc_html_e( 'Starting With', 'spelling-bee-auto-solver' ); ?></th>
									<?php foreach ( $lengths as $l ) { echo '<th class="font-bold text-gray-900 px-3 py-2 border border-gray-300 bg-gray-50">' . absint( $l ) . '</th>'; } ?>
									<th class="font-bold text-gray-900 px-3 py-2 border border-gray-300 bg-gray-50"><?php esc_html_e( 'Sum', 'spelling-bee-auto-solver' ); ?></th>
								</tr>
							</thead>
							<tbody><?php $this->render_dist_table_body_tw( $hints['dist_2'], $lengths ); ?></tbody>
						</table>
						<table class="sbas-tbl-3 w-full min-w-[280px] text-sm border border-gray-300 border-collapse hidden">
							<thead>
								<tr>
									<th class="text-left font-bold text-gray-900 px-3 py-2 border border-gray-300 bg-gray-50"><?php esc_html_e( 'Starting With', 'spelling-bee-auto-solver' ); ?></th>
									<?php foreach ( $lengths as $l ) { echo '<th class="font-bold text-gray-900 px-3 py-2 border border-gray-300 bg-gray-50">' . absint( $l ) . '</th>'; } ?>
									<th class="font-bold text-gray-900 px-3 py-2 border border-gray-300 bg-gray-50"><?php esc_html_e( 'Sum', 'spelling-bee-auto-solver' ); ?></th>
								</tr>
							</thead>
							<tbody><?php $this->render_dist_table_body_tw( $hints['dist_3'], $lengths ); ?></tbody>
						</table>
					</div>
				</section>
			</div>
		</div>
		<script>
		(function(){
			var wrap = document.querySelector('.sbas-hints-tw');
			if (!wrap) return;
			var rev1 = wrap.querySelector('.sbas-reveal-1');
			var rev2 = wrap.querySelector('.sbas-reveal-2');
			var rows = wrap.querySelectorAll('.sbas-letter-row');
			function up(){
				rows.forEach(function(r){
					r.classList.toggle('hidden', !(rev1 && rev1.checked));
					var w = r.querySelector('.sbas-p2-wrap');
					if (w) w.classList.toggle('hidden', !(rev2 && rev2.checked));
				});
			}
			if (rev1) rev1.addEventListener('change', up);
			if (rev2) rev2.addEventListener('change', up);
			up();
			wrap.querySelectorAll('.sbas-p2-btn').forEach(function(btn){
				btn.addEventListener('click', function(){
					var prefix = this.getAttribute('data-prefix');
					var p3 = wrap.querySelector('.sbas-p3-wrap[data-prefix="' + prefix + '"]');
					if (p3) {
						p3.classList.toggle('hidden');
						this.classList.toggle('sbas-p2-active', !p3.classList.contains('hidden'));
					}
				});
			});
			var grp = wrap.querySelectorAll('input[name="<?php echo esc_js( $id_prefix ); ?>grp"]');
			var t1 = wrap.querySelector('.sbas-tbl-1');
			var t2 = wrap.querySelector('.sbas-tbl-2');
			var t3 = wrap.querySelector('.sbas-tbl-3');
			grp.forEach(function(r){
				r.addEventListener('change', function(){
					var v = this.value;
					if (t1) t1.classList.toggle('hidden', v !== '1');
					if (t2) t2.classList.toggle('hidden', v !== '2');
					if (t3) t3.classList.toggle('hidden', v !== '3');
				});
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render shortcode: Definitions & Synonyms (Pangrams and Answers tables).
	 * Reference: https://beesolver.com/hints
	 * Attributes: id, date.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_definitions( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => 0,
			'date' => '',
		), $atts, 'spelling_bee_definitions' );
		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}
		$this->ensure_puzzle_dictionary_data( $post );
		$pangrams    = $this->puzzle_meta( $post, 'pangrams' );
		$valid_words = $this->puzzle_meta( $post, 'valid_words' );
		$pangrams    = is_array( $pangrams ) ? $pangrams : array();
		$valid_words = is_array( $valid_words ) ? $valid_words : array();
		if ( empty( $pangrams ) && empty( $valid_words ) ) {
			return '';
		}
		$sbas_date  = $this->puzzle_meta( $post, 'sbas_date' );
		$date_label = $sbas_date ? wp_date( 'l, F j, Y', strtotime( $sbas_date . ' 12:00:00' ) ) : get_the_date( '', $post );
		$wrap_id    = 'sbas-definitions-' . absint( $post->ID );
		$all_words  = array();
		foreach ( array_merge( $pangrams, $valid_words ) as $word ) {
			$word = is_string( $word ) ? trim( mb_strtolower( $word ) ) : '';
			if ( $word !== '' ) {
				$all_words[] = $word;
			}
		}
		$all_words = array_values( array_unique( $all_words ) );

		$needs_dictionary_loader = ! $this->puzzle_has_dictionary_data( $post, $all_words );
		if ( $needs_dictionary_loader ) {
			self::$defer_live_dictionary = true;
			$resolved_date = $sbas_date ? $sbas_date : SBAS_Puzzle_Storage::resolve_date( 'today' );
			if ( ! wp_next_scheduled( 'sbas_fetch_puzzle_dictionary', array( $resolved_date ) ) ) {
				wp_schedule_single_event( time() + 5, 'sbas_fetch_puzzle_dictionary', array( $resolved_date ) );
			}
			wp_enqueue_script(
				'sbas-definitions-loader',
				SBAS_PLUGIN_URL . 'assets/js/definitions-loader.js',
				array(),
				SBAS_VERSION,
				true
			);
			wp_localize_script(
				'sbas-definitions-loader',
				'sbasDefinitionsLoader',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'sbas_definitions_loader' ),
					'date'    => $resolved_date,
					'words'   => $all_words,
					'batch'   => 10,
				)
			);
		}

		ob_start();
		?>
		<div id="<?php echo esc_attr( $wrap_id ); ?>" class="sbas-theme-inherit sbas-wn-page sbas-definitions" data-sbas-definitions-wrap="1" data-sbas-date="<?php echo esc_attr( $sbas_date ? $sbas_date : '' ); ?>">
			<div class="sbas-wn-card">
			<div class="sbas-wn-sec-title"><span class="sbas-wn-icon" aria-hidden="true">📖</span> <?php esc_html_e( 'Definitions &amp; Synonyms', 'spelling-bee-auto-solver' ); ?></div>
			<div class="sbas-wn-def-note">
				<?php esc_html_e( 'Click "Reveal" on any word to see its definition and synonyms.', 'spelling-bee-auto-solver' ); ?>
			</div>

			<?php if ( ! empty( $pangrams ) ) : ?>
			<section class="sbas-def-pangrams mb-10">
				<div class="sbas-wn-def-section-title">
					<span><?php esc_html_e( 'Pangrams', 'spelling-bee-auto-solver' ); ?></span>
					<div class="sbas-wn-def-actions">
						<button type="button" class="sbas-wn-reveal-all-btn sbas-def-reveal-words-btn" data-target="pangrams"><?php esc_html_e( 'Reveal words', 'spelling-bee-auto-solver' ); ?></button>
						<button type="button" class="sbas-wn-reveal-all-btn sbas-def-reveal-def-btn" data-target="pangrams"><?php esc_html_e( 'Reveal all', 'spelling-bee-auto-solver' ); ?></button>
					</div>
				</div>
				<div class="overflow-x-auto">
					<table class="sbas-wn-def-table sbas-def-table w-full">
						<thead>
							<tr>
								<th class="sbas-wn-col-narrow"><?php esc_html_e( 'Word', 'spelling-bee-auto-solver' ); ?></th>
								<th><?php esc_html_e( 'Definition', 'spelling-bee-auto-solver' ); ?></th>
								<th class="sbas-wn-col-narrow"><?php esc_html_e( 'Synonyms', 'spelling-bee-auto-solver' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $pangrams as $word ) : $word = is_string( $word ) ? trim( mb_strtolower( $word ) ) : ''; if ( $word === '' ) continue; ?>
							<tr class="sbas-def-row sbas-wn-pg-row" data-word="<?php echo esc_attr( $word ); ?>">
								<td class="word-cell">
									<span class="sbas-def-word-masked" data-word="<?php echo esc_attr( $word ); ?>"><?php echo esc_html( mb_substr( $word, 0, 2 ) . ' ' . str_repeat( '•', max( 0, mb_strlen( $word ) - 2 ) ) ); ?></span>
									<span class="sbas-def-word-full hidden" data-word="<?php echo esc_attr( $word ); ?>"><?php echo esc_html( $word ); ?> <span class="sbas-wn-pg-badge-sm">★ <?php esc_html_e( 'pangram', 'spelling-bee-auto-solver' ); ?></span></span>
								</td>
								<td>
									<?php $def = $this->get_word_definition( $word, $post->ID ); ?>
									<span class="sbas-def-cell sbas-def-def blurred"><?php echo esc_html( $def !== '' ? $def : '—' ); ?></span>
									<button type="button" class="sbas-wn-rev-cell-btn sbas-def-reveal-cell-btn" data-cell="def"><?php esc_html_e( 'Reveal', 'spelling-bee-auto-solver' ); ?></button>
								</td>
								<td>
									<?php $syn = $this->get_word_synonyms( $word, $post->ID ); ?>
									<span class="sbas-def-cell sbas-def-syn blurred"><?php echo esc_html( $syn !== '' ? $syn : '—' ); ?></span>
									<button type="button" class="sbas-wn-rev-cell-btn sbas-def-reveal-cell-btn" data-cell="syn"><?php esc_html_e( 'Reveal', 'spelling-bee-auto-solver' ); ?></button>
								</td>
							</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
			<?php endif; ?>

			<section class="sbas-def-answers">
				<div class="sbas-wn-def-section-title">
					<span><?php esc_html_e( 'Answers', 'spelling-bee-auto-solver' ); ?></span>
					<div class="sbas-wn-def-actions">
						<button type="button" class="sbas-wn-reveal-all-btn sbas-def-reveal-words-btn" data-target="answers"><?php esc_html_e( 'Reveal words', 'spelling-bee-auto-solver' ); ?></button>
						<button type="button" class="sbas-wn-reveal-all-btn sbas-def-reveal-def-btn" data-target="answers"><?php esc_html_e( 'Reveal all', 'spelling-bee-auto-solver' ); ?></button>
					</div>
				</div>
				<div class="overflow-x-auto">
					<table class="sbas-wn-def-table sbas-def-table w-full">
						<thead>
							<tr>
								<th class="sbas-wn-col-narrow"><?php esc_html_e( 'Word', 'spelling-bee-auto-solver' ); ?></th>
								<th><?php esc_html_e( 'Definition', 'spelling-bee-auto-solver' ); ?></th>
								<th class="sbas-wn-col-narrow"><?php esc_html_e( 'Synonyms', 'spelling-bee-auto-solver' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $valid_words as $word ) : $word = is_string( $word ) ? trim( mb_strtolower( $word ) ) : ''; if ( $word === '' ) continue; ?>
							<tr class="sbas-def-row" data-word="<?php echo esc_attr( $word ); ?>">
								<td class="word-cell">
									<span class="sbas-def-word-masked" data-word="<?php echo esc_attr( $word ); ?>"><?php echo esc_html( mb_substr( $word, 0, 2 ) . ' ' . str_repeat( '•', max( 0, mb_strlen( $word ) - 2 ) ) ); ?></span>
									<span class="sbas-def-word-full hidden" data-word="<?php echo esc_attr( $word ); ?>"><?php echo esc_html( $word ); ?></span>
								</td>
								<td>
									<?php $def = $this->get_word_definition( $word, $post->ID ); ?>
									<span class="sbas-def-cell sbas-def-def blurred"><?php echo esc_html( $def !== '' ? $def : '—' ); ?></span>
									<button type="button" class="sbas-wn-rev-cell-btn sbas-def-reveal-cell-btn" data-cell="def"><?php esc_html_e( 'Reveal', 'spelling-bee-auto-solver' ); ?></button>
								</td>
								<td>
									<?php $syn = $this->get_word_synonyms( $word, $post->ID ); ?>
									<span class="sbas-def-cell sbas-def-syn blurred"><?php echo esc_html( $syn !== '' ? $syn : '—' ); ?></span>
									<button type="button" class="sbas-wn-rev-cell-btn sbas-def-reveal-cell-btn" data-cell="syn"><?php esc_html_e( 'Reveal', 'spelling-bee-auto-solver' ); ?></button>
								</td>
							</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
			</div>
		</div>
		<style type="text/css">
			.sbas-definitions .sbas-def-cell.blurred { filter: blur(4px); user-select: none; }
			.sbas-definitions .sbas-def-cell.revealed { filter: none; }
			.sbas-definitions .sbas-def-word-masked.hidden { display: none !important; }
			.sbas-definitions .sbas-def-word-full.hidden { display: none !important; }
			.sbas-definitions .sbas-def-word-full:not(.hidden) { display: inline !important; }
			.sbas-definitions .sbas-def-word-masked:not(.hidden) { display: inline !important; }
		</style>
		<script>
		(function(){
			var wrap = document.getElementById('<?php echo esc_js( $wrap_id ); ?>');
			if (!wrap) return;
			function toggleWords(container) {
				if (!container) return;
				var isRevealed = container.getAttribute('data-words-revealed') === '1';
				if (isRevealed) {
					container.querySelectorAll('.sbas-def-word-full').forEach(function(el){ el.classList.add('hidden'); });
					container.querySelectorAll('.sbas-def-word-masked').forEach(function(el){ el.classList.remove('hidden'); });
					container.setAttribute('data-words-revealed', '0');
				} else {
					container.querySelectorAll('.sbas-def-word-masked').forEach(function(el){ el.classList.add('hidden'); });
					container.querySelectorAll('.sbas-def-word-full').forEach(function(el){ el.classList.remove('hidden'); });
					container.setAttribute('data-words-revealed', '1');
				}
			}
			function toggleAllDef(container) {
				if (!container) return;
				var isRevealed = container.getAttribute('data-def-revealed') === '1';
				if (isRevealed) {
					container.querySelectorAll('.sbas-def-def').forEach(function(el){ el.classList.add('blurred'); el.classList.remove('revealed'); });
					container.querySelectorAll('.sbas-def-reveal-cell-btn[data-cell="def"]').forEach(function(b){ b.classList.remove('hidden'); });
					container.setAttribute('data-def-revealed', '0');
				} else {
					container.querySelectorAll('.sbas-def-def').forEach(function(el){ el.classList.remove('blurred'); el.classList.add('revealed'); });
					container.querySelectorAll('.sbas-def-reveal-cell-btn[data-cell="def"]').forEach(function(b){ b.classList.add('hidden'); });
					container.setAttribute('data-def-revealed', '1');
				}
			}
			function toggleAllSyn(container) {
				if (!container) return;
				var isRevealed = container.getAttribute('data-syn-revealed') === '1';
				if (isRevealed) {
					container.querySelectorAll('.sbas-def-syn').forEach(function(el){ el.classList.add('blurred'); el.classList.remove('revealed'); });
					container.querySelectorAll('.sbas-def-reveal-cell-btn[data-cell="syn"]').forEach(function(b){ b.classList.remove('hidden'); });
					container.setAttribute('data-syn-revealed', '0');
				} else {
					container.querySelectorAll('.sbas-def-syn').forEach(function(el){ el.classList.remove('blurred'); el.classList.add('revealed'); });
					container.querySelectorAll('.sbas-def-reveal-cell-btn[data-cell="syn"]').forEach(function(b){ b.classList.add('hidden'); });
					container.setAttribute('data-syn-revealed', '1');
				}
			}
			wrap.querySelectorAll('.sbas-def-reveal-words-btn').forEach(function(btn){
				btn.addEventListener('click', function(){
					var t = this.getAttribute('data-target');
					var section = t === 'pangrams' ? wrap.querySelector('.sbas-def-pangrams') : wrap.querySelector('.sbas-def-answers');
					toggleWords(section);
				});
			});
			wrap.querySelectorAll('.sbas-def-reveal-def-btn').forEach(function(btn){
				btn.addEventListener('click', function(){
					var t = this.getAttribute('data-target');
					var section = t === 'pangrams' ? wrap.querySelector('.sbas-def-pangrams') : wrap.querySelector('.sbas-def-answers');
					toggleAllDef(section);
				});
			});
			wrap.querySelectorAll('.sbas-def-reveal-syn-btn').forEach(function(btn){
				btn.addEventListener('click', function(){
					var t = this.getAttribute('data-target');
					var section = t === 'pangrams' ? wrap.querySelector('.sbas-def-pangrams') : wrap.querySelector('.sbas-def-answers');
					toggleAllSyn(section);
				});
			});
			wrap.querySelectorAll('.sbas-def-reveal-cell-btn').forEach(function(btn){
				btn.addEventListener('click', function(){
					var row = this.closest('.sbas-def-row');
					if (!row) return;
					var cell = this.getAttribute('data-cell');
					var span = row.querySelector('.sbas-def-' + cell);
					if (span) { span.classList.remove('blurred'); span.classList.add('revealed'); }
					this.classList.add('hidden');
				});
			});
		})();
		</script>
		<?php
		self::$defer_live_dictionary = false;
		return ob_get_clean();
	}

	/**
	 * Selected puzzle date from shortcode atts, URL, or today slot.
	 *
	 * @param array  $atts    Shortcode attributes.
	 * @param string $default Default when nothing else is set.
	 * @return string YYYY-MM-DD or slot keyword.
	 */
	private function resolve_selected_date( $atts, $default = 'today' ) {
		if ( ! empty( $atts['date'] ) ) {
			return $this->normalize_date_attribute( $atts['date'] );
		}
		if ( ! empty( $_GET['date'] ) ) {
			return $this->normalize_date_attribute( wp_unslash( $_GET['date'] ) );
		}
		return $default;
	}

	/**
	 * Enqueue front-end date picker script.
	 *
	 * @param array $config Script config.
	 */
	private function enqueue_date_picker_assets( array $config ) {
		wp_enqueue_script(
			'sbas-date-picker',
			SBAS_PLUGIN_URL . 'assets/js/date-picker.js',
			array(),
			SBAS_VERSION,
			true
		);
		wp_localize_script( 'sbas-date-picker', 'sbasDatePicker', $config );
	}

	/**
	 * Render shortcode: date dropdown — visitors pick a saved date and puzzle data loads.
	 *
	 * Attributes:
	 *   target = CSS selector for AJAX content container (default #sbas-puzzle-bundle)
	 *   mode   = ajax or reload (default ajax)
	 *   date   = initial selected date (today, yesterday, or YYYY-MM-DD)
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_date_picker( $atts ) {
		$atts = shortcode_atts(
			array(
				'target' => '#sbas-puzzle-bundle',
				'mode'   => 'ajax',
				'date'   => '',
			),
			$atts,
			'spelling_bee_date_picker'
		);

		$saved_dates = SBAS_Puzzle_Storage::get_ranked_dates();
		if ( empty( $saved_dates ) ) {
			return '<p class="sbas-date-picker-empty">' . esc_html__( 'No puzzles saved yet.', 'spelling-bee-auto-solver' ) . '</p>';
		}

		$requested = $this->resolve_selected_date( $atts, '' );
		$selected  = '';

		if ( $requested !== '' ) {
			$resolved = SBAS_Puzzle_Storage::resolve_date( $requested );
			$puzzle   = SBAS_Puzzle_Storage::get( $requested );
			if ( $puzzle && ! empty( $puzzle['sbas_date'] ) ) {
				$selected = $puzzle['sbas_date'];
			} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $resolved ) && in_array( $resolved, $saved_dates, true ) ) {
				$selected = $resolved;
			}
		}

		if ( $selected === '' ) {
			$today_slot = SBAS_Puzzle_Storage::get_slot( 'today' );
			$selected   = ( $today_slot && ! empty( $today_slot['sbas_date'] ) ) ? $today_slot['sbas_date'] : $saved_dates[0];
		}

		$this->enqueue_date_picker_assets(
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'sbas_date_picker' ),
				'target'    => sanitize_text_field( $atts['target'] ),
				'mode'      => ( $atts['mode'] === 'reload' ) ? 'reload' : 'ajax',
				'errorText' => __( 'Could not load puzzle data.', 'spelling-bee-auto-solver' ),
			)
		);

		sbas_enqueue_brand_styles();

		$selected_label = $selected;
		$ts             = strtotime( $selected . ' 12:00:00' );
		if ( $ts ) {
			$selected_label = wp_date( 'l, F j, Y', $ts );
		}

		$output  = '<div class="sbas-date-picker-wrap sbas-theme-inherit my-6">';
		$output .= '<label class="block text-sm font-semibold text-gray-800 mb-2" for="sbas-date-picker-select">';
		$output .= esc_html__( 'Choose puzzle date', 'spelling-bee-auto-solver' );
		$output .= '</label>';
		$output .= '<select id="sbas-date-picker-select" data-sbas-date-picker class="sbas-date-picker-select border border-gray-300 rounded px-3 py-2 text-sm">';
		foreach ( $saved_dates as $date ) {
			$label = $date;
			$date_ts = strtotime( $date . ' 12:00:00' );
			if ( $date_ts ) {
				$label = wp_date( 'l, F j, Y', $date_ts );
			}
			$output .= '<option value="' . esc_attr( $date ) . '" ' . selected( $selected, $date, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$output .= '</select>';
		$output .= '<p class="text-sm text-gray-600 mt-2"><span data-sbas-date-label>' . esc_html( $selected_label ) . '</span></p>';
		$output .= '</div>';

		return $output;
	}

	/**
	 * Render all main puzzle sections for one date (for AJAX date picker target).
	 *
	 * @param array $atts Shortcode attributes: date.
	 * @return string
	 */
	public function render_puzzle_bundle( $atts ) {
		$atts = shortcode_atts(
			array(
				'date' => '',
			),
			$atts,
			'spelling_bee_puzzle_bundle'
		);

		$date = $this->resolve_selected_date( $atts, 'today' );
		$post = $this->get_post_by_puzzle_date( $date );
		if ( ! $post ) {
			return '<div id="sbas-puzzle-bundle" class="sbas-puzzle-bundle"><p class="sbas-no-puzzle">' . esc_html__( 'No puzzle found for this date.', 'spelling-bee-auto-solver' ) . '</p></div>';
		}

		$resolved = $this->puzzle_meta( $post, 'sbas_date' );
		$bundle_atts = array( 'date' => $resolved ? $resolved : $date );

		$html  = '<div id="sbas-puzzle-bundle" class="sbas-puzzle-bundle">';
		$html .= $this->render( $bundle_atts );
		$html .= $this->render_hexagon( $bundle_atts );
		$html .= $this->render_answers( $bundle_atts );
		$html .= $this->render_pangram_hints( $bundle_atts );
		$html .= $this->render_pangrams( $bundle_atts );
		$html .= $this->render_hints( $bundle_atts );
		$html .= $this->render_definitions( $bundle_atts );
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render shortcode: Today and yesterday puzzle list only.
	 *
	 * @param array $atts Shortcode attributes (none required).
	 * @return string
	 */
	public function render_today_yesterday( $atts ) {
		sbas_enqueue_frontend_assets();

		$rows = array(
			array(
				'label' => __( 'Today', 'spelling-bee-auto-solver' ),
				'slot'  => 'today',
			),
			array(
				'label' => __( 'Yesterday', 'spelling-bee-auto-solver' ),
				'slot'  => 'yesterday',
			),
		);

		$output  = '<div class="sbas-theme-inherit sbas-today-yesterday w-full my-8 px-6 py-8 bg-white rounded-2xl shadow-sm border border-gray-100 text-gray-800 antialiased">';
		$output .= '<h2 class="text-2xl font-bold text-gray-900 mb-4">' . esc_html__( 'Spelling Bee Puzzles', 'spelling-bee-auto-solver' ) . '</h2>';
		$output .= '<div class="overflow-x-auto">';
		$output .= '<table class="min-w-full text-sm border border-gray-300 border-collapse">';
		$output .= '<thead><tr class="bg-gray-50">';
		$output .= '<th class="text-left font-bold text-gray-900 px-3 py-2 border border-gray-300">' . esc_html__( 'Day', 'spelling-bee-auto-solver' ) . '</th>';
		$output .= '<th class="text-left font-bold text-gray-900 px-3 py-2 border border-gray-300">' . esc_html__( 'Date', 'spelling-bee-auto-solver' ) . '</th>';
		$output .= '<th class="text-left font-bold text-gray-900 px-3 py-2 border border-gray-300">' . esc_html__( 'Letters', 'spelling-bee-auto-solver' ) . '</th>';
		$output .= '<th class="text-left font-bold text-gray-900 px-3 py-2 border border-gray-300">' . esc_html__( 'Puzzle', 'spelling-bee-auto-solver' ) . '</th>';
		$output .= '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$stored     = SBAS_Puzzle_Storage::get_slot( $row['slot'] );
			$post       = $this->get_post_by_puzzle_date( $row['slot'] );
			$puzzle_date = ( $stored && ! empty( $stored['sbas_date'] ) ) ? $stored['sbas_date'] : '';
			$timestamp  = $puzzle_date !== '' ? strtotime( $puzzle_date . ' 12:00:00' ) : false;
			$date_label = $timestamp ? wp_date( 'l, F j, Y', $timestamp ) : '—';
			$letters    = '';
			if ( $stored && is_array( $stored['letter_set'] ) ) {
				$letters = strtoupper( implode( '', $stored['letter_set'] ) );
			} elseif ( $post ) {
				$letters = $this->get_letters_string_for_post( $post->ID );
			}

			$output .= '<tr>';
			$output .= '<td class="px-3 py-2 border border-gray-300 font-semibold">' . esc_html( $row['label'] ) . '</td>';
			$output .= '<td class="px-3 py-2 border border-gray-300 whitespace-nowrap">' . esc_html( $date_label ) . '</td>';
			$output .= '<td class="px-3 py-2 border border-gray-300 font-mono">' . esc_html( $letters !== '' ? $letters : '—' ) . '</td>';
			if ( $stored || $post ) {
				$output .= '<td class="px-3 py-2 border border-gray-300 text-green-700">' . esc_html__( 'Saved', 'spelling-bee-auto-solver' ) . '</td>';
			} else {
				$output .= '<td class="px-3 py-2 border border-gray-300 text-gray-500">' . esc_html__( 'No puzzle added yet', 'spelling-bee-auto-solver' ) . '</td>';
			}
			$output .= '</tr>';
		}

		$output .= '</tbody></table></div></div>';
		return $output;
	}

	/**
	 * Render shortcode: Valid dictionary words not in today's official answers.
	 *
	 * @param array $atts Shortcode attributes: id, date.
	 * @return string
	 */
	public function render_other_answers( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_other_answers' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$html = sbas_get_other_answers_html( $post->ID );
		if ( $html === '' ) {
			return '';
		}

		sbas_enqueue_brand_styles();
		return $html;
	}

	/**
	 * Find a puzzle post by center letter and 6 outer letters (7 unique letters).
	 *
	 * @param string   $center Center letter (lowercase).
	 * @param string[] $outer  Six outer letters (lowercase).
	 * @return \WP_Post|null
	 */
	/**
	 * Get hint and answers page URLs for a puzzle post.
	 *
	 * @param \WP_Post $post Puzzle post.
	 * @return array{ hints_url: string, answers_url: string }
	 */
	private function get_puzzle_page_urls( $post ) {
		$url = get_permalink( $post );
		return array(
			'hints_url'   => $url,
			'answers_url' => $url,
		);
	}

	/**
	 * Find a published puzzle post by center letter and six outer letters.
	 *
	 * @param string   $center Center letter (lowercase).
	 * @param string[] $outer  Six outer letters (lowercase).
	 * @return \WP_Post|null
	 */
	private function find_puzzle_by_letters( $center, $outer ) {
		if ( strlen( $center ) !== 1 || count( $outer ) !== 6 ) {
			return null;
		}
		$letter_set = array_merge( array( $center ), $outer );
		$letter_set = array_map( 'mb_strtolower', array_map( 'trim', $letter_set ) );
		$letter_set = array_unique( $letter_set );
		if ( count( $letter_set ) !== 7 ) {
			return null;
		}
		$posts = get_posts( array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array( 'key' => 'center_letter', 'value' => $center, 'compare' => '=' ),
			),
		) );
		$needle = array_flip( $letter_set );
		foreach ( $posts as $post ) {
			$meta_set = get_post_meta( $post->ID, 'letter_set', true );
			if ( ! is_array( $meta_set ) || count( $meta_set ) !== 7 ) {
				continue;
			}
			$meta_set = array_map( 'mb_strtolower', array_map( 'trim', $meta_set ) );
			$meta_flip = array_flip( $meta_set );
			if ( count( $meta_flip ) === 7 && count( array_intersect_key( $needle, $meta_flip ) ) === 7 ) {
				return $post;
			}
		}
		return null;
	}

	/**
	 * Get valid words for a letter set from the dictionary (4+ letters, use only letters, include center).
	 *
	 * @param string   $center     Center letter.
	 * @param string[] $letter_set All 7 letters.
	 * @return string[]
	 */
	private function get_valid_words_for_letter_set( $center, $letter_set ) {
		$dict = sbas_get_dictionary_content();
		if ( $dict === '' ) {
			return array();
		}
		$generator = new SBAS_Generator();
		return $generator->parse_and_validate_words( $dict, $letter_set, $center );
	}

	/**
	 * Render shortcode: Hive input + Get Hints / Get All Answers buttons; on submit show hints or answers.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_hive_lookup( $atts ) {
		sbas_enqueue_frontend_assets();

		$center = isset( $_GET['sbas_center'] ) ? mb_strtolower( trim( sanitize_text_field( wp_unslash( $_GET['sbas_center'] ) ) ) ) : '';
		$outer  = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$key = 'sbas_outer_' . $i;
			$outer[ $i ] = isset( $_GET[ $key ] ) ? mb_strtolower( trim( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) ) ) : '';
		}
		$action = isset( $_GET['sbas_lookup'] ) ? sanitize_text_field( wp_unslash( $_GET['sbas_lookup'] ) ) : '';

		// If 7 letters submitted and puzzle exists in database, redirect to its hint or answers page.
		if ( $action && in_array( $action, array( 'hints', 'answers' ), true ) && $center !== '' && strlen( $center ) === 1 ) {
			$outer_flat = array_values( array_filter( $outer, function ( $l ) {
				return $l !== '' && strlen( $l ) === 1 && ctype_alpha( $l );
			} ) );
			$letter_set = array_merge( array( $center ), $outer_flat );
			$letter_set = array_values( array_unique( array_map( 'mb_strtolower', array_map( 'trim', $letter_set ) ) ) );
			if ( count( $letter_set ) === 7 ) {
				$post = $this->find_puzzle_by_letters( $center, $outer_flat );
				if ( $post ) {
					$urls         = $this->get_puzzle_page_urls( $post );
					$redirect_url = ( $action === 'hints' ) ? $urls['hints_url'] : $urls['answers_url'];
					wp_safe_redirect( $redirect_url, 302 );
					exit;
				}
			}
		}

		$wrap_id = 'sbas-solver-' . wp_unique_id();

		$out  = '<div id="' . esc_attr( $wrap_id ) . '" class="sbas-theme-inherit sbas-hive-lookup sbas-wn-page sbas-wn-solver">';
		$out .= '<form method="get" action="" id="' . esc_attr( $wrap_id ) . '-form" class="sbas-wn-solver-form-hidden" hidden></form>';
		$out .= '<div class="sbas-wn-solver-compact">';
		$out .= $this->render_solver_hive_form( $center, $outer, $wrap_id . '-form' );
		$out .= '<div class="sbas-wn-solver-actions">';
		$out .= '<button type="submit" form="' . esc_attr( $wrap_id ) . '-form" name="sbas_lookup" value="hints" class="sbas-wn-show-btn sbas-wn-show-btn--outline sbas-wn-solver-btn">' . esc_html__( 'Get Hints', 'spelling-bee-auto-solver' ) . '</button>';
		$out .= '<button type="submit" form="' . esc_attr( $wrap_id ) . '-form" name="sbas_lookup" value="answers" class="sbas-wn-show-btn sbas-wn-solver-btn">' . esc_html__( 'Get All Answers', 'spelling-bee-auto-solver' ) . '</button>';
		$out .= '</div>';
		$out .= '</div>';

		if ( $action && in_array( $action, array( 'hints', 'answers' ), true ) && $center !== '' && strlen( $center ) === 1 ) {
			$outer_flat = array_values( array_filter( $outer, function ( $l ) {
				return $l !== '' && strlen( $l ) === 1 && ctype_alpha( $l );
			} ) );
			$letter_set = array_merge( array( $center ), $outer_flat );
			$letter_set = array_values( array_unique( array_map( 'mb_strtolower', array_map( 'trim', $letter_set ) ) ) );
			if ( count( $letter_set ) === 7 ) {
				$post = $this->find_puzzle_by_letters( $center, $outer_flat );
				if ( $post ) {
					$valid_words = get_post_meta( $post->ID, 'valid_words', true );
					$pangrams    = get_post_meta( $post->ID, 'pangrams', true );
					$valid_words = is_array( $valid_words ) ? $valid_words : array();
					$pangrams    = is_array( $pangrams ) ? $pangrams : array();
				} else {
					$valid_words = $this->get_valid_words_for_letter_set( $center, $letter_set );
					$pangrams    = array();
				}
				if ( ! empty( $valid_words ) ) {
					if ( $action === 'hints' ) {
						$out .= $this->render_hive_lookup_hints( $valid_words, $letter_set );
					} else {
						$out .= $this->render_hive_lookup_answers( $valid_words, $letter_set, $pangrams );
					}
				} else {
					$out .= '<div class="sbas-wn-card sbas-wn-solver-result-card"><p class="sbas-hive-lookup-message">' . esc_html__( 'No puzzle or dictionary words found for these letters.', 'spelling-bee-auto-solver' ) . '</p></div>';
				}
			}
		}

		$out .= '<script>(function(){var root=document.getElementById("' . esc_js( $wrap_id ) . '");if(!root)return;var stage=root.querySelector(".sbas-wn-solver-hive-stage");var order=Array.prototype.slice.call(root.querySelectorAll(".sbas-wn-solver-input"));if(order.length!==7)return;order.forEach(function(inp,i){inp.addEventListener("input",function(){var v=this.value.replace(/[^a-zA-Z]/g,"");if(v.length>0){this.value=v.charAt(0).toUpperCase();if(i<6)order[i+1].focus();}else{this.value="";}});inp.addEventListener("keydown",function(e){if(e.key==="Backspace"&&this.value===""&&i>0){order[i-1].focus();order[i-1].value="";e.preventDefault();}});});if(stage){stage.addEventListener("click",function(e){if(e.target&&e.target.classList&&e.target.classList.contains("sbas-wn-solver-input"))return;var rect=stage.getBoundingClientRect();var x=e.clientX-rect.left;var y=e.clientY-rect.top;var best=null;var bestD=1e9;order.forEach(function(inp){var slot=inp.parentElement;if(!slot)return;var r=slot.getBoundingClientRect();var cx=r.left-rect.left+r.width/2;var cy=r.top-rect.top+r.height/2;var d=(cx-x)*(cx-x)+(cy-y)*(cy-y);if(d<bestD){bestD=d;best=inp;}});if(best){best.focus();}});}})();</script>';
		$out .= '</div>';
		return $out;
	}

	/**
	 * Output hints block for hive lookup (first letters + distribution).
	 *
	 * @param string[] $valid_words Words.
	 * @param string[] $letter_set  Seven letters.
	 * @return string
	 */
	private function render_hive_lookup_hints( $valid_words, $letter_set ) {
		$hints     = $this->build_hints_data( $valid_words );
		$lengths   = array( 4, 5, 6, 7, 8 );
		$wrap_id   = 'sbas-solver-hints-' . wp_unique_id();
		$id_prefix = $wrap_id . '-grp-';

		return $this->render_wn_hints_card( $wrap_id, $hints, $lengths, $id_prefix );
	}

	/**
	 * Output answers block for hive lookup (words by length).
	 *
	 * @param string[] $valid_words Words.
	 * @param string[] $letter_set  Seven letters.
	 * @param string[] $pangrams    Pangrams (optional).
	 * @return string
	 */
	private function render_hive_lookup_answers( $valid_words, $letter_set, $pangrams = array() ) {
		$scoring     = new SBAS_Scoring();
		$breakdown   = $scoring->build_scoring_breakdown( $valid_words, $pangrams );
		$word_scores = isset( $breakdown['word_scores'] ) ? $breakdown['word_scores'] : array();
		$by_length   = isset( $breakdown['by_length'] ) ? $breakdown['by_length'] : array();
		$pangram_set = array_flip( $pangrams );
		$length_labels = array(
			4 => __( '4 letters', 'spelling-bee-auto-solver' ),
			5 => __( '5 letters', 'spelling-bee-auto-solver' ),
			6 => __( '6 letters', 'spelling-bee-auto-solver' ),
			7 => __( '7 letters', 'spelling-bee-auto-solver' ),
			8 => __( '8+ letters', 'spelling-bee-auto-solver' ),
		);
		$wrap_id = 'sbas-solver-answers-' . wp_unique_id();

		$output  = '<div id="' . esc_attr( $wrap_id ) . '" class="sbas-theme-inherit sbas-wn-page sbas-wn-answers sbas-wn-solver-result">';
		$output .= '<div class="sbas-wn-card sbas-wn-card--compact">';
		$output .= '<div class="sbas-wn-section-label">' . esc_html__( 'Answers', 'spelling-bee-auto-solver' ) . ' <span class="sbas-wn-pangram-legend">★=' . esc_html__( 'pangram', 'spelling-bee-auto-solver' ) . '</span></div>';
		$output .= '<p class="sbas-wn-muted-hint">' . esc_html( sprintf( _n( '%d word found', '%d words found', count( $valid_words ), 'spelling-bee-auto-solver' ), count( $valid_words ) ) ) . '</p>';
		$output .= '<div class="sbas-wn-answers-grouped">';

		foreach ( array( 4, 5, 6, 7, 8 ) as $len ) {
			if ( ! isset( $by_length[ $len ]['words'] ) || empty( $by_length[ $len ]['words'] ) ) {
				continue;
			}
			$words      = $by_length[ $len ]['words'];
			$word_count = count( $words );
			$output    .= '<div class="sbas-wn-len-group">';
			$output    .= '<div class="sbas-wn-len-title">' . esc_html( isset( $length_labels[ $len ] ) ? $length_labels[ $len ] : $len . '+ letters' );
			$output    .= ' <span class="sbas-wn-len-count">(' . absint( $word_count ) . ' ' . esc_html( _n( 'word', 'words', $word_count, 'spelling-bee-auto-solver' ) ) . ')</span></div>';
			$output    .= '<div class="sbas-wn-word-pills">';
			foreach ( $words as $word ) {
				$score    = isset( $word_scores[ $word ] ) ? (int) $word_scores[ $word ] : 0;
				$is_pg    = isset( $pangram_set[ $word ] );
				$pill_cls = 'sbas-wn-wpill' . ( $is_pg ? ' pg' : '' );
				$pts_cls  = 'sbas-wn-pts' . ( $is_pg ? ' pg' : '' );
				$output  .= '<span class="' . esc_attr( $pill_cls ) . '">';
				$output  .= esc_html( $word );
				if ( $is_pg ) {
					$output .= ' ★';
				}
				$output .= '<span class="' . esc_attr( $pts_cls ) . '">' . absint( $score ) . '</span>';
				$output .= '</span>';
			}
			$output .= '</div></div>';
		}

		$output .= '</div></div></div>';
		return $output;
	}

	/**
	 * Get most common words across all Bee puzzles (from answers). Each word is counted by how many puzzles it appears in.
	 * Optionally restrict to words that are also in the dictionary (words "not seen" in official bee = in dictionary but not in a given puzzle's answers).
	 * For "most common in the Bee" we use answers only; filter by dictionary if atts['dictionary_only'].
	 *
	 * @param bool $dictionary_only If true, only include words that exist in the plugin dictionary file.
	 * @return array List of [ 'word' => string, 'count' => int ], sorted by count desc then word asc.
	 */
	private function get_common_words_in_bee_data( $dictionary_only = false ) {
		$posts = get_posts( array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'ASC',
			'meta_query'     => array(
				array( 'key' => 'center_letter', 'compare' => 'EXISTS' ),
			),
		) );
		$counts = array();
		foreach ( $posts as $post ) {
			$valid_words = get_post_meta( $post->ID, 'valid_words', true );
			if ( ! is_array( $valid_words ) ) {
				continue;
			}
			$seen_in_post = array();
			foreach ( $valid_words as $word ) {
				$w = mb_strtolower( trim( $word ) );
				if ( $w === '' || strlen( $w ) < 4 ) {
					continue;
				}
				if ( ! isset( $seen_in_post[ $w ] ) ) {
					$seen_in_post[ $w ] = true;
					$counts[ $w ] = isset( $counts[ $w ] ) ? $counts[ $w ] + 1 : 1;
				}
			}
		}
		if ( $dictionary_only && ! empty( $counts ) ) {
			$dict_content = sbas_get_dictionary_content();
			if ( $dict_content !== '' ) {
				$lines = preg_split( '/\r\n|\r|\n/', $dict_content );
				$dict_words = array();
				foreach ( $lines as $w ) {
					$w = mb_strtolower( trim( $w ) );
					if ( $w !== '' && strlen( $w ) >= 4 ) {
						$dict_words[ $w ] = true;
					}
				}
				$counts = array_intersect_key( $counts, $dict_words );
			}
		}
		if ( empty( $counts ) ) {
			return array();
		}
		arsort( $counts, SORT_NUMERIC );
		$list = array();
		foreach ( $counts as $word => $count ) {
			$list[] = array( 'word' => $word, 'count' => (int) $count );
		}
		return $list;
	}

	/**
	 * Render shortcode: Most common words in the Bee (word + count), two columns. "Haven't I seen these words before?"
	 *
	 * @param array $atts Shortcode attributes: dictionary_only (optional, '1' or 'yes' to restrict to dictionary words).
	 * @return string
	 */
	public function render_common_words( $atts ) {
		$atts = shortcode_atts( array(
			'dictionary_only' => '0',
		), $atts, 'spelling_bee_common_words' );
		$dictionary_only = in_array( strtolower( $atts['dictionary_only'] ), array( '1', 'yes', 'true' ), true );

		$list = $this->get_common_words_in_bee_data( $dictionary_only );
		if ( empty( $list ) ) {
			return '';
		}

		$max_display = 50;
		$list        = array_slice( $list, 0, $max_display );

		sbas_enqueue_brand_styles();

		$half = (int) ceil( count( $list ) / 2 );
		$col1 = array_slice( $list, 0, $half );
		$col2 = array_slice( $list, $half );

		$out  = '<div class="sbas-theme-inherit sbas-common-words sbas-common-words-cards">';
		$out .= '<table class="sbas-common-words-table sbas-common-words-table-2col"><tbody>';

		$max_rows = max( count( $col1 ), count( $col2 ) );
		for ( $i = 0; $i < $max_rows; $i++ ) {
			$item1 = isset( $col1[ $i ] ) ? $col1[ $i ] : array();
			$item2 = isset( $col2[ $i ] ) ? $col2[ $i ] : array();

			$word1  = isset( $item1['word'] ) ? (string) $item1['word'] : '';
			$count1 = isset( $item1['count'] ) ? (int) $item1['count'] : 0;
			$word2  = isset( $item2['word'] ) ? (string) $item2['word'] : '';
			$count2 = isset( $item2['count'] ) ? (int) $item2['count'] : 0;

			$out .= '<tr class="sbas-common-words-row">';
			$out .= '<td class="sbas-common-words-cell sbas-common-words-side">';
			if ( $word1 !== '' ) {
				$out .= '<span class="sbas-common-words-word-text">' . esc_html( mb_strtoupper( $word1 ) ) . '</span>';
				$out .= '<span class="sbas-common-words-count-badge sbas-common-words-count-badge-inline">' . absint( $count1 ) . '</span>';
			}
			$out .= '</td>';

			$out .= '<td class="sbas-common-words-cell sbas-common-words-side">';
			if ( $word2 !== '' ) {
				$out .= '<span class="sbas-common-words-word-text">' . esc_html( mb_strtoupper( $word2 ) ) . '</span>';
				$out .= '<span class="sbas-common-words-count-badge sbas-common-words-count-badge-inline">' . absint( $count2 ) . '</span>';
			}
			$out .= '</td>';
			$out .= '</tr>';
		}

		$out .= '</tbody></table>';
		$out .= '</div>';

		return $out;
	}

	/**
	 * Build letter history data (center/valid counts, first/last dates, today's letters) for a puzzle post.
	 *
	 * @param \WP_Post $post Puzzle post.
	 * @return array|null Associative array or null if no post.
	 */
	private function get_letters_history_data( $post ) {
		if ( ! $post || ! isset( $post->ID ) ) {
			return null;
		}
		$all_puzzles = get_posts( array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => 'center_letter',
					'compare' => 'EXISTS',
				),
			),
		) );
		$center_counts = array();
		$valid_counts  = array();
		$center_first  = array();
		$center_last   = array();
		$valid_first   = array();
		$valid_last    = array();
		$letters = range( 'a', 'z' );
		foreach ( $letters as $l ) {
			$center_counts[ $l ] = 0;
			$valid_counts[ $l ]  = 0;
		}
		foreach ( $all_puzzles as $p ) {
			$center = get_post_meta( $p->ID, 'center_letter', true );
			$letter_set = get_post_meta( $p->ID, 'letter_set', true );
			$date_str = get_post_meta( $p->ID, 'sbas_date', true );
			if ( ! is_string( $date_str ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_str ) ) {
				$date_str = get_the_date( 'Y-m-d', $p );
			}
			if ( $center !== '' && strlen( $center ) === 1 ) {
				$c = strtolower( $center );
				if ( isset( $center_counts[ $c ] ) ) {
					$center_counts[ $c ]++;
					if ( ! isset( $center_first[ $c ] ) ) {
						$center_first[ $c ] = $date_str;
					}
					$center_last[ $c ] = $date_str;
				}
			}
			if ( is_array( $letter_set ) ) {
				foreach ( $letter_set as $l ) {
					$l = is_string( $l ) ? strtolower( trim( $l ) ) : '';
					if ( $l !== '' && strlen( $l ) === 1 && isset( $valid_counts[ $l ] ) ) {
						$valid_counts[ $l ]++;
						if ( ! isset( $valid_first[ $l ] ) ) {
							$valid_first[ $l ] = $date_str;
						}
						$valid_last[ $l ] = $date_str;
					}
				}
			}
		}
		$current_center = strtolower( trim( get_post_meta( $post->ID, 'center_letter', true ) ) );
		$current_set = get_post_meta( $post->ID, 'letter_set', true );
		$today_letters = array();
		if ( $current_center !== '' ) {
			$today_letters[ $current_center ] = true;
		}
		if ( is_array( $current_set ) ) {
			foreach ( $current_set as $l ) {
				$l = is_string( $l ) ? strtolower( trim( $l ) ) : '';
				if ( $l !== '' ) {
					$today_letters[ $l ] = true;
				}
			}
		}
		$sbas_date = get_post_meta( $post->ID, 'sbas_date', true );
		$date_label = $sbas_date ? wp_date( 'l, F j, Y', strtotime( $sbas_date . ' 12:00:00' ) ) : get_the_date( '', $post );
		return array(
			'center_counts' => $center_counts,
			'valid_counts'  => $valid_counts,
			'center_first'  => $center_first,
			'center_last'   => $center_last,
			'valid_first'   => $valid_first,
			'valid_last'    => $valid_last,
			'today_letters' => $today_letters,
			'max_center'    => max( 1, max( $center_counts ) ),
			'max_valid'     => max( 1, max( $valid_counts ) ),
			'letters'      => $letters,
			'date_label'    => $date_label,
			'post'          => $post,
		);
	}

	/**
	 * Render shortcode: Letter history ("Haven't I seen these letters before?") – center and valid letter frequency.
	 * Attributes: id, date.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_letters_history( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => 0,
			'date' => '',
		), $atts, 'spelling_bee_letters_history' );
		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}
		$data = $this->get_letters_history_data( $post );
		if ( ! $data ) {
			return '';
		}
		$bar_max_h  = 160;
		$wrap_id    = 'sbas-letters-history-' . absint( $post->ID );
		$tooltip_id = 'sbas-letters-history-tt-' . absint( $post->ID );
		sbas_enqueue_brand_styles();
		extract( $data, EXTR_SKIP );
		ob_start();
		?>
		<style type="text/css">
			.sbas-letters-history .sbas-lh-chart { display: flex; flex-direction: column; gap: 0.25rem; margin-bottom: 2rem; }
			.sbas-letters-history .sbas-lh-bars { display: flex; align-items: flex-end; justify-content: space-between; gap: 2px; min-height: 180px; padding: 0.5rem 0; background: linear-gradient(to top, var(--sbas-primary) 1px, transparent 1px); background-size: 100% 10%; border-left: 1px solid var(--sbas-primary); border-bottom: 1px solid var(--sbas-primary); flex-wrap: wrap; }
			.sbas-letters-history .sbas-lh-bar-cell { display: flex; flex-direction: column; align-items: center; flex: 1; min-width: 24px; max-width: 32px; cursor: default; position: relative; }
			.sbas-letters-history .sbas-lh-bar-value { font-size: 0.75rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 2px; }
			.sbas-letters-history .sbas-lh-bar-track { width: 100%; max-width: 28px; height: 160px; display: flex; align-items: flex-end; justify-content: center; margin: 0 auto; }
			.sbas-letters-history .sbas-lh-bar-fill { display: block; width: 100%; min-height: 4px; border-radius: 3px 3px 0 0; background-color: var(--sbas-primary); }
			.sbas-letters-history .sbas-lh-bar-fill.sbas-lh-today { background-color: var(--sbas-accent, var(--sbas-primary)) !important; }
			.sbas-letters-history .sbas-lh-bar-x { font-size: 0.7rem; font-weight: 600; color: var(--sbas-dark); margin-top: 2px; text-transform: uppercase; }
			.sbas-letters-history-tooltip { position: fixed; z-index: 99999; max-width: 240px; padding: 0.4rem 0.6rem; background: var(--sbas-dark); color: var(--sbas-primary); font-size: 0.75rem; line-height: 1.35; border-radius: 0.375rem; box-shadow: 0 4px 12px rgba(0,0,0,0.15); pointer-events: none; }
			.sbas-letters-history-tooltip.hidden { display: none !important; }
		</style>
		<div id="<?php echo esc_attr( $wrap_id ); ?>" class="sbas-theme-inherit sbas-letters-history w-full my-8 px-6 py-8 bg-white rounded-2xl shadow-sm border border-gray-100 text-gray-800 antialiased">
			<h2 class="text-2xl font-bold text-gray-900 mb-6"><?php esc_html_e( "Haven't I seen these letters before?", 'spelling-bee-auto-solver' ); ?></h2>
			<section class="sbas-lh-chart">
				<h3 class="text-lg font-bold text-gray-900 mb-3"><?php esc_html_e( 'Spelling Bee Centre Letter Analysis', 'spelling-bee-auto-solver' ); ?></h3>
				<div class="sbas-lh-bars" role="img" aria-label="<?php esc_attr_e( 'How often each letter has been the center letter', 'spelling-bee-auto-solver' ); ?>">
					<?php foreach ( $letters as $l ) :
						$count = isset( $center_counts[ $l ] ) ? $center_counts[ $l ] : 0;
						$is_today = isset( $today_letters[ $l ] );
						$h_px = $max_center > 0 && $count > 0 ? max( 4, (int) round( ( $count / $max_center ) * $bar_max_h ) ) : 0;
						$first = isset( $center_first[ $l ] ) ? $center_first[ $l ] : '';
						$last  = isset( $center_last[ $l ] ) ? $center_last[ $l ] : '';
						$tip = '';
						if ( $first !== '' ) {
							$tip .= esc_attr__( 'First:', 'spelling-bee-auto-solver' ) . ' ' . esc_attr( wp_date( 'M j, Y', strtotime( $first . ' 12:00:00' ) ) );
						}
						if ( $last !== '' && $last !== $first ) {
							$tip .= ( $tip ? ' · ' : '' ) . esc_attr__( 'Last:', 'spelling-bee-auto-solver' ) . ' ' . esc_attr( wp_date( 'M j, Y', strtotime( $last . ' 12:00:00' ) ) );
						}
					?>
					<div class="sbas-lh-bar-cell" data-first="<?php echo esc_attr( $first ); ?>" data-last="<?php echo esc_attr( $last ); ?>" data-tip="<?php echo esc_attr( $tip ); ?>">
						<span class="sbas-lh-bar-value"><?php echo absint( $count ); ?></span>
						<div class="sbas-lh-bar-track"><div class="sbas-lh-bar-fill <?php echo $is_today ? 'sbas-lh-today' : ''; ?>" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
						<span class="sbas-lh-bar-x"><?php echo esc_html( strtoupper( $l ) ); ?></span>
					</div>
					<?php endforeach; ?>
				</div>
			</section>
			<section class="sbas-lh-chart">
				<h3 class="text-lg font-bold text-gray-900 mb-3"><?php esc_html_e( 'Spelling Bee Letter Frequency Analysis', 'spelling-bee-auto-solver' ); ?></h3>
				<div class="sbas-lh-bars" role="img" aria-label="<?php esc_attr_e( 'How often each letter has appeared in the puzzle', 'spelling-bee-auto-solver' ); ?>">
					<?php foreach ( $letters as $l ) :
						$count = isset( $valid_counts[ $l ] ) ? $valid_counts[ $l ] : 0;
						$is_today = isset( $today_letters[ $l ] );
						$h_px = $max_valid > 0 && $count > 0 ? max( 4, (int) round( ( $count / $max_valid ) * $bar_max_h ) ) : 0;
						$first = isset( $valid_first[ $l ] ) ? $valid_first[ $l ] : '';
						$last  = isset( $valid_last[ $l ] ) ? $valid_last[ $l ] : '';
						$tip = '';
						if ( $first !== '' ) {
							$tip .= esc_attr__( 'First:', 'spelling-bee-auto-solver' ) . ' ' . esc_attr( wp_date( 'M j, Y', strtotime( $first . ' 12:00:00' ) ) );
						}
						if ( $last !== '' && $last !== $first ) {
							$tip .= ( $tip ? ' · ' : '' ) . esc_attr__( 'Last:', 'spelling-bee-auto-solver' ) . ' ' . esc_attr( wp_date( 'M j, Y', strtotime( $last . ' 12:00:00' ) ) );
						}
					?>
					<div class="sbas-lh-bar-cell" data-first="<?php echo esc_attr( $first ); ?>" data-last="<?php echo esc_attr( $last ); ?>" data-tip="<?php echo esc_attr( $tip ); ?>">
						<span class="sbas-lh-bar-value"><?php echo absint( $count ); ?></span>
						<div class="sbas-lh-bar-track"><div class="sbas-lh-bar-fill <?php echo $is_today ? 'sbas-lh-today' : ''; ?>" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
						<span class="sbas-lh-bar-x"><?php echo esc_html( strtoupper( $l ) ); ?></span>
					</div>
					<?php endforeach; ?>
				</div>
			</section>
			<div id="<?php echo esc_attr( $tooltip_id ); ?>" class="sbas-letters-history-tooltip hidden" aria-hidden="true"></div>
		</div>
		<script>
		(function(){
			var wrap = document.getElementById('<?php echo esc_js( $wrap_id ); ?>');
			var tooltip = document.getElementById('<?php echo esc_js( $tooltip_id ); ?>');
			if (!wrap || !tooltip) return;
			function showTip(el) {
				var t = el.getAttribute('data-tip');
				tooltip.textContent = t || '';
				tooltip.classList.remove('hidden');
				tooltip.setAttribute('aria-hidden', 'false');
				var rect = el.getBoundingClientRect();
				tooltip.style.left = (rect.left + rect.width / 2) + 'px';
				tooltip.style.top = (rect.top - 6) + 'px';
				tooltip.style.transform = 'translate(-50%, -100%)';
			}
			function hideTip() {
				tooltip.classList.add('hidden');
				tooltip.setAttribute('aria-hidden', 'true');
			}
			wrap.querySelectorAll('.sbas-lh-bar-cell').forEach(function(cell){
				cell.addEventListener('mouseenter', function(){ showTip(this); });
				cell.addEventListener('mouseleave', hideTip);
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render shortcode: Center letter frequency only.
	 * Attributes: id, date.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_letters_history_center( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => 0,
			'date' => '',
		), $atts, 'spelling_bee_letters_history_center' );
		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}
		$data = $this->get_letters_history_data( $post );
		if ( ! $data ) {
			return '';
		}
		$bar_max_h  = 160;
		$wrap_id    = 'sbas-lh-center-' . absint( $post->ID );
		$tooltip_id = 'sbas-lh-center-tt-' . absint( $post->ID );
		sbas_enqueue_brand_styles();
		extract( $data, EXTR_SKIP );
		ob_start();
		?>
		<style type="text/css">
			.sbas-letters-history .sbas-lh-chart { display: flex; flex-direction: column; gap: 0.25rem; margin-bottom: 0; }
			.sbas-letters-history .sbas-lh-bars { display: flex; align-items: flex-end; justify-content: space-between; gap: 2px; min-height: 180px; padding: 0.5rem 0; background: linear-gradient(to top, var(--sbas-primary) 1px, transparent 1px); background-size: 100% 10%; border-left: 1px solid var(--sbas-primary); border-bottom: 1px solid var(--sbas-primary); flex-wrap: wrap; }
			.sbas-letters-history .sbas-lh-bar-cell { display: flex; flex-direction: column; align-items: center; flex: 1; min-width: 24px; max-width: 32px; cursor: default; position: relative; }
			.sbas-letters-history .sbas-lh-bar-value { font-size: 0.75rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 2px; }
			.sbas-letters-history .sbas-lh-bar-track { width: 100%; max-width: 28px; height: 160px; display: flex; align-items: flex-end; justify-content: center; margin: 0 auto; }
			.sbas-letters-history .sbas-lh-bar-fill { display: block; width: 100%; min-height: 4px; border-radius: 3px 3px 0 0; background-color: var(--sbas-primary); }
			.sbas-letters-history .sbas-lh-bar-fill.sbas-lh-today { background-color: var(--sbas-accent, var(--sbas-primary)) !important; }
			.sbas-letters-history .sbas-lh-bar-x { font-size: 0.7rem; font-weight: 600; color: var(--sbas-dark); margin-top: 2px; text-transform: uppercase; }
			.sbas-letters-history-tooltip { position: fixed; z-index: 99999; max-width: 240px; padding: 0.4rem 0.6rem; background: var(--sbas-dark); color: var(--sbas-primary); font-size: 0.75rem; line-height: 1.35; border-radius: 0.375rem; box-shadow: 0 4px 12px rgba(0,0,0,0.15); pointer-events: none; }
			.sbas-letters-history-tooltip.hidden { display: none !important; }
		</style>
		<div id="<?php echo esc_attr( $wrap_id ); ?>" class="sbas-theme-inherit sbas-letters-history w-full my-8 px-6 py-8 bg-white rounded-2xl shadow-sm border border-gray-100 text-gray-800 antialiased">
			<h3 class="text-2xl font-bold text-gray-900 mb-6"><?php esc_html_e( 'Spelling Bee Centre Letter Analysis', 'spelling-bee-auto-solver' ); ?></h3>
			<section class="sbas-lh-chart">
				<div class="sbas-lh-bars" role="img" aria-label="<?php esc_attr_e( 'How often each letter has been the center letter', 'spelling-bee-auto-solver' ); ?>">
					<?php foreach ( $letters as $l ) :
						$count = isset( $center_counts[ $l ] ) ? $center_counts[ $l ] : 0;
						$is_today = isset( $today_letters[ $l ] );
						$h_px = $max_center > 0 && $count > 0 ? max( 4, (int) round( ( $count / $max_center ) * $bar_max_h ) ) : 0;
						$first = isset( $center_first[ $l ] ) ? $center_first[ $l ] : '';
						$last  = isset( $center_last[ $l ] ) ? $center_last[ $l ] : '';
						$tip = '';
						if ( $first !== '' ) {
							$tip .= esc_attr__( 'First:', 'spelling-bee-auto-solver' ) . ' ' . esc_attr( wp_date( 'M j, Y', strtotime( $first . ' 12:00:00' ) ) );
						}
						if ( $last !== '' && $last !== $first ) {
							$tip .= ( $tip ? ' · ' : '' ) . esc_attr__( 'Last:', 'spelling-bee-auto-solver' ) . ' ' . esc_attr( wp_date( 'M j, Y', strtotime( $last . ' 12:00:00' ) ) );
						}
					?>
					<div class="sbas-lh-bar-cell" data-first="<?php echo esc_attr( $first ); ?>" data-last="<?php echo esc_attr( $last ); ?>" data-tip="<?php echo esc_attr( $tip ); ?>">
						<span class="sbas-lh-bar-value"><?php echo absint( $count ); ?></span>
						<div class="sbas-lh-bar-track"><div class="sbas-lh-bar-fill <?php echo $is_today ? 'sbas-lh-today' : ''; ?>" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
						<span class="sbas-lh-bar-x"><?php echo esc_html( strtoupper( $l ) ); ?></span>
					</div>
					<?php endforeach; ?>
				</div>
			</section>
			<div id="<?php echo esc_attr( $tooltip_id ); ?>" class="sbas-letters-history-tooltip hidden" aria-hidden="true"></div>
		</div>
		<script>
		(function(){
			var wrap = document.getElementById('<?php echo esc_js( $wrap_id ); ?>');
			var tooltip = document.getElementById('<?php echo esc_js( $tooltip_id ); ?>');
			if (!wrap || !tooltip) return;
			function showTip(el) { var t = el.getAttribute('data-tip'); tooltip.textContent = t || ''; tooltip.classList.remove('hidden'); tooltip.setAttribute('aria-hidden', 'false'); var rect = el.getBoundingClientRect(); tooltip.style.left = (rect.left + rect.width / 2) + 'px'; tooltip.style.top = (rect.top - 6) + 'px'; tooltip.style.transform = 'translate(-50%, -100%)'; }
			function hideTip() { tooltip.classList.add('hidden'); tooltip.setAttribute('aria-hidden', 'true'); }
			wrap.querySelectorAll('.sbas-lh-bar-cell').forEach(function(cell){ cell.addEventListener('mouseenter', function(){ showTip(this); }); cell.addEventListener('mouseleave', hideTip); });
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render shortcode: Valid letter frequency only.
	 * Attributes: id, date.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_letters_history_valid( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => 0,
			'date' => '',
		), $atts, 'spelling_bee_letters_history_valid' );
		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}
		$data = $this->get_letters_history_data( $post );
		if ( ! $data ) {
			return '';
		}
		$bar_max_h  = 160;
		$wrap_id    = 'sbas-lh-valid-' . absint( $post->ID );
		$tooltip_id = 'sbas-lh-valid-tt-' . absint( $post->ID );
		sbas_enqueue_brand_styles();
		extract( $data, EXTR_SKIP );
		ob_start();
		?>
		<style type="text/css">
			.sbas-letters-history .sbas-lh-chart { display: flex; flex-direction: column; gap: 0.25rem; margin-bottom: 0; }
			.sbas-letters-history .sbas-lh-bars { display: flex; align-items: flex-end; justify-content: space-between; gap: 2px; min-height: 180px; padding: 0.5rem 0; background: linear-gradient(to top, var(--sbas-primary) 1px, transparent 1px); background-size: 100% 10%; border-left: 1px solid var(--sbas-primary); border-bottom: 1px solid var(--sbas-primary); flex-wrap: wrap; }
			.sbas-letters-history .sbas-lh-bar-cell { display: flex; flex-direction: column; align-items: center; flex: 1; min-width: 24px; max-width: 32px; cursor: default; position: relative; }
			.sbas-letters-history .sbas-lh-bar-value { font-size: 0.75rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 2px; }
			.sbas-letters-history .sbas-lh-bar-track { width: 100%; max-width: 28px; height: 160px; display: flex; align-items: flex-end; justify-content: center; margin: 0 auto; }
			.sbas-letters-history .sbas-lh-bar-fill { display: block; width: 100%; min-height: 4px; border-radius: 3px 3px 0 0; background-color: var(--sbas-primary); }
			.sbas-letters-history .sbas-lh-bar-fill.sbas-lh-today { background-color: var(--sbas-accent, var(--sbas-primary)) !important; }
			.sbas-letters-history .sbas-lh-bar-x { font-size: 0.7rem; font-weight: 600; color: var(--sbas-dark); margin-top: 2px; text-transform: uppercase; }
			.sbas-letters-history-tooltip { position: fixed; z-index: 99999; max-width: 240px; padding: 0.4rem 0.6rem; background: var(--sbas-dark); color: var(--sbas-primary); font-size: 0.75rem; line-height: 1.35; border-radius: 0.375rem; box-shadow: 0 4px 12px rgba(0,0,0,0.15); pointer-events: none; }
			.sbas-letters-history-tooltip.hidden { display: none !important; }
		</style>
		<div id="<?php echo esc_attr( $wrap_id ); ?>" class="sbas-theme-inherit sbas-letters-history w-full my-8 px-6 py-8 bg-white rounded-2xl shadow-sm border border-gray-100 text-gray-800 antialiased">
			<h3 class="text-2xl font-bold text-gray-900 mb-6"><?php esc_html_e( 'Spelling Bee Letter Frequency Analysis', 'spelling-bee-auto-solver' ); ?></h3>
			<section class="sbas-lh-chart">
				<div class="sbas-lh-bars" role="img" aria-label="<?php esc_attr_e( 'How often each letter has appeared in the puzzle', 'spelling-bee-auto-solver' ); ?>">
					<?php foreach ( $letters as $l ) :
						$count = isset( $valid_counts[ $l ] ) ? $valid_counts[ $l ] : 0;
						$is_today = isset( $today_letters[ $l ] );
						$h_px = $max_valid > 0 && $count > 0 ? max( 4, (int) round( ( $count / $max_valid ) * $bar_max_h ) ) : 0;
						$first = isset( $valid_first[ $l ] ) ? $valid_first[ $l ] : '';
						$last  = isset( $valid_last[ $l ] ) ? $valid_last[ $l ] : '';
						$tip = '';
						if ( $first !== '' ) {
							$tip .= esc_attr__( 'First:', 'spelling-bee-auto-solver' ) . ' ' . esc_attr( wp_date( 'M j, Y', strtotime( $first . ' 12:00:00' ) ) );
						}
						if ( $last !== '' && $last !== $first ) {
							$tip .= ( $tip ? ' · ' : '' ) . esc_attr__( 'Last:', 'spelling-bee-auto-solver' ) . ' ' . esc_attr( wp_date( 'M j, Y', strtotime( $last . ' 12:00:00' ) ) );
						}
					?>
					<div class="sbas-lh-bar-cell" data-first="<?php echo esc_attr( $first ); ?>" data-last="<?php echo esc_attr( $last ); ?>" data-tip="<?php echo esc_attr( $tip ); ?>">
						<span class="sbas-lh-bar-value"><?php echo absint( $count ); ?></span>
						<div class="sbas-lh-bar-track"><div class="sbas-lh-bar-fill <?php echo $is_today ? 'sbas-lh-today' : ''; ?>" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
						<span class="sbas-lh-bar-x"><?php echo esc_html( strtoupper( $l ) ); ?></span>
					</div>
					<?php endforeach; ?>
				</div>
			</section>
			<div id="<?php echo esc_attr( $tooltip_id ); ?>" class="sbas-letters-history-tooltip hidden" aria-hidden="true"></div>
		</div>
		<script>
		(function(){
			var wrap = document.getElementById('<?php echo esc_js( $wrap_id ); ?>');
			var tooltip = document.getElementById('<?php echo esc_js( $tooltip_id ); ?>');
			if (!wrap || !tooltip) return;
			function showTip(el) { var t = el.getAttribute('data-tip'); tooltip.textContent = t || ''; tooltip.classList.remove('hidden'); tooltip.setAttribute('aria-hidden', 'false'); var rect = el.getBoundingClientRect(); tooltip.style.left = (rect.left + rect.width / 2) + 'px'; tooltip.style.top = (rect.top - 6) + 'px'; tooltip.style.transform = 'translate(-50%, -100%)'; }
			function hideTip() { tooltip.classList.add('hidden'); tooltip.setAttribute('aria-hidden', 'true'); }
			wrap.querySelectorAll('.sbas-lh-bar-cell').forEach(function(cell){ cell.addEventListener('mouseenter', function(){ showTip(this); }); cell.addEventListener('mouseleave', hideTip); });
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Ensure definitions/synonyms exist for all puzzle words (fetch + store if missing).
	 *
	 * @param \WP_Post $post Puzzle post.
	 */
	private function puzzle_has_dictionary_data( $post, array $words ) {
		if ( empty( $words ) ) {
			return true;
		}

		$definitions = $this->get_puzzle_stored_meta( (int) $post->ID, 'sbas_definitions' );
		if ( ! is_array( $definitions ) ) {
			return false;
		}

		$filled = 0;
		foreach ( $words as $word ) {
			if ( ! empty( $definitions[ $word ] ) ) {
				$filled++;
			}
		}

		return $filled >= max( 1, (int) floor( count( $words ) * 0.8 ) );
	}

	private function ensure_puzzle_dictionary_data( $post ) {
		static $ensured = array();

		$post_id = (int) $post->ID;
		if ( isset( $ensured[ $post_id ] ) ) {
			return;
		}

		$pangrams    = $this->puzzle_meta( $post, 'pangrams' );
		$valid_words = $this->puzzle_meta( $post, 'valid_words' );
		$pangrams    = is_array( $pangrams ) ? $pangrams : array();
		$valid_words = is_array( $valid_words ) ? $valid_words : array();

		$words = array();
		foreach ( array_merge( $pangrams, $valid_words ) as $word ) {
			$word = is_string( $word ) ? trim( mb_strtolower( $word ) ) : '';
			if ( $word !== '' ) {
				$words[] = $word;
			}
		}
		$words = array_values( array_unique( $words ) );
		if ( empty( $words ) ) {
			return;
		}

		$definitions = $this->get_puzzle_stored_meta( $post_id, 'sbas_definitions' );
		$synonyms    = $this->get_puzzle_stored_meta( $post_id, 'sbas_synonyms' );
		$definitions = is_array( $definitions ) ? $definitions : array();
		$synonyms    = is_array( $synonyms ) ? $synonyms : array();

		$missing = array();
		foreach ( $words as $word ) {
			if ( empty( $definitions[ $word ] ) ) {
				$missing[] = $word;
			}
		}
		if ( empty( $missing ) ) {
			$ensured[ $post_id ] = true;
			return;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 );
		}

		$generator = new SBAS_Generator();
		$fetched   = $generator->attach_dictionary_data(
			array(
				'pangrams'          => $pangrams,
				'valid_words'       => $valid_words,
				'sbas_definitions'  => $definitions,
				'sbas_synonyms'     => $synonyms,
			)
		);

		$new_definitions = isset( $fetched['sbas_definitions'] ) && is_array( $fetched['sbas_definitions'] ) ? $fetched['sbas_definitions'] : $definitions;
		$new_synonyms    = isset( $fetched['sbas_synonyms'] ) && is_array( $fetched['sbas_synonyms'] ) ? $fetched['sbas_synonyms'] : $synonyms;

		$this->persist_puzzle_dictionary_meta( $post, $new_definitions, $new_synonyms );
		$ensured[ $post_id ] = true;

		if ( $this->puzzle_has_dictionary_data( $post, $words ) ) {
			SBAS_Puzzle_Storage::bump_version();
			if ( function_exists( 'sbas_purge_frontend_caches' ) ) {
				sbas_purge_frontend_caches();
			}
		}
	}

	/**
	 * Save definition/synonym arrays on the puzzle record.
	 *
	 * @param \WP_Post $post        Puzzle post.
	 * @param array    $definitions Word => definition.
	 * @param array    $synonyms    Word => synonyms.
	 */
	private function persist_puzzle_dictionary_meta( $post, array $definitions, array $synonyms ) {
		if ( (int) $post->ID === SBAS_Puzzle_Runtime::FAKE_POST_ID ) {
			$date = SBAS_Puzzle_Runtime::get( 'sbas_date' );
			if ( ! $date ) {
				return;
			}
			SBAS_Puzzle_Storage::update_fields(
				$date,
				array(
					'sbas_definitions' => $definitions,
					'sbas_synonyms'    => $synonyms,
				)
			);
			$puzzle = SBAS_Puzzle_Storage::get_by_key( $date );
			if ( $puzzle ) {
				SBAS_Puzzle_Runtime::bootstrap( $puzzle );
			}
			return;
		}

		update_post_meta( $post->ID, 'sbas_definitions', $definitions );
		update_post_meta( $post->ID, 'sbas_synonyms', $synonyms );
	}

	/**
	 * Get definition for a word. Reads from post meta (sbas_definitions) if set by generator API fetch; else filter.
	 *
	 * @param string $word    Lowercase word.
	 * @param int    $post_id Puzzle post ID.
	 * @return string
	 */
	private function get_word_definition( $word, $post_id ) {
		$word   = is_string( $word ) ? trim( mb_strtolower( $word ) ) : '';
		$stored = $this->get_puzzle_stored_meta( $post_id, 'sbas_definitions' );
		if ( is_array( $stored ) && isset( $stored[ $word ] ) && is_string( $stored[ $word ] ) && $stored[ $word ] !== '' ) {
			return $stored[ $word ];
		}

		if ( ! self::$defer_live_dictionary ) {
			$live = $this->fetch_live_word_dictionary( $word, $post_id );
			if ( $live['definition'] !== '' ) {
				return $live['definition'];
			}
		}

		$def = apply_filters( 'sbas_word_definition', '', $word, $post_id );
		return is_string( $def ) ? $def : '';
	}

	/**
	 * Get synonyms for a word. Reads from post meta (sbas_synonyms) if set by generator API fetch; else filter.
	 *
	 * @param string $word    Lowercase word.
	 * @param int    $post_id Puzzle post ID.
	 * @return string
	 */
	private function get_word_synonyms( $word, $post_id ) {
		$word   = is_string( $word ) ? trim( mb_strtolower( $word ) ) : '';
		$stored = $this->get_puzzle_stored_meta( $post_id, 'sbas_synonyms' );
		if ( is_array( $stored ) && isset( $stored[ $word ] ) && is_string( $stored[ $word ] ) && $stored[ $word ] !== '' ) {
			return $stored[ $word ];
		}

		if ( ! self::$defer_live_dictionary ) {
			$live = $this->fetch_live_word_dictionary( $word, $post_id );
			if ( $live['synonyms'] !== '' ) {
				return $live['synonyms'];
			}
		}

		$syn = apply_filters( 'sbas_word_synonyms', '', $word, $post_id );
		return is_string( $syn ) ? $syn : '';
	}

	/**
	 * Fetch one word from the dictionary API and merge into puzzle storage.
	 *
	 * @param string $word    Lowercase word.
	 * @param int    $post_id Puzzle post ID.
	 * @return array{ definition: string, synonyms: string }
	 */
	private function fetch_live_word_dictionary( $word, $post_id ) {
		static $request_cache = array();

		if ( $word === '' ) {
			return array(
				'definition' => '',
				'synonyms'   => '',
			);
		}

		$cache_key = $post_id . ':' . $word;
		if ( isset( $request_cache[ $cache_key ] ) ) {
			return $request_cache[ $cache_key ];
		}

		$api  = new SBAS_Dictionary_API();
		$data = $api->fetch_word_data( $word );
		$request_cache[ $cache_key ] = $data;

		if ( $data['definition'] === '' && $data['synonyms'] === '' ) {
			return $data;
		}

		$definitions = $this->get_puzzle_stored_meta( $post_id, 'sbas_definitions' );
		$synonyms    = $this->get_puzzle_stored_meta( $post_id, 'sbas_synonyms' );
		$definitions = is_array( $definitions ) ? $definitions : array();
		$synonyms    = is_array( $synonyms ) ? $synonyms : array();

		$definitions[ $word ] = $data['definition'];
		$synonyms[ $word ]    = $data['synonyms'];

		if ( (int) $post_id === SBAS_Puzzle_Runtime::FAKE_POST_ID ) {
			$post = SBAS_Puzzle_Runtime::fake_post();
		} else {
			$post = get_post( $post_id );
		}
		if ( $post ) {
			$this->persist_puzzle_dictionary_meta( $post, $definitions, $synonyms );
		}

		return $data;
	}

	/**
	 * Read meta from plugin storage or a real post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @return mixed
	 */
	private function get_puzzle_stored_meta( $post_id, $key ) {
		if ( (int) $post_id === SBAS_Puzzle_Runtime::FAKE_POST_ID ) {
			$value = SBAS_Puzzle_Runtime::get( $key );
			return $value !== null ? $value : '';
		}
		return get_post_meta( $post_id, $key, true );
	}

	/**
	 * Get histogram data for a puzzle post.
	 *
	 * @param \WP_Post $post Puzzle post.
	 * @return array|null Array with histogram, lengths, max_count, max_points, date_label, total_words, post_id; or null.
	 */
	private function get_histogram_data( $post ) {
		$valid_words = get_post_meta( $post->ID, 'valid_words', true );
		if ( ! is_array( $valid_words ) || empty( $valid_words ) ) {
			return null;
		}

		$breakdown = get_post_meta( $post->ID, 'scoring_breakdown', true );
		if ( ! is_array( $breakdown ) || ! isset( $breakdown['word_scores'] ) ) {
			$pangrams = get_post_meta( $post->ID, 'pangrams', true );
			$pangrams = is_array( $pangrams ) ? $pangrams : array();
			$scoring  = new SBAS_Scoring();
			$breakdown = $scoring->build_scoring_breakdown( $valid_words, $pangrams );
		}
		$word_scores = isset( $breakdown['word_scores'] ) ? $breakdown['word_scores'] : array();
		$total_words = count( $valid_words );

		$lengths = array( 4, 5, 6, 7, 8 );
		$histogram = array();
		foreach ( $lengths as $len ) {
			$histogram[ $len ] = array( 'count' => 0, 'score' => 0, 'words' => array() );
		}

		foreach ( $valid_words as $word ) {
			$word = is_string( $word ) ? trim( $word ) : '';
			if ( $word === '' ) {
				continue;
			}
			$len = mb_strlen( $word );
			$bucket = ( $len >= 8 ) ? 8 : ( ( $len >= 4 && $len <= 7 ) ? $len : null );
			if ( $bucket === null ) {
				continue;
			}
			if ( ! isset( $histogram[ $bucket ] ) ) {
				$histogram[ $bucket ] = array( 'count' => 0, 'score' => 0, 'words' => array() );
			}
			$histogram[ $bucket ]['count']++;
			$score = isset( $word_scores[ $word ] ) ? (int) $word_scores[ $word ] : 0;
			$histogram[ $bucket ]['score'] += $score;
			$histogram[ $bucket ]['words'][] = $word;
		}

		$max_count = 0;
		$max_points = 0;
		foreach ( $histogram as $data ) {
			if ( $data['count'] > $max_count ) {
				$max_count = $data['count'];
			}
			if ( $data['score'] > $max_points ) {
				$max_points = $data['score'];
			}
		}

		$sbas_date = get_post_meta( $post->ID, 'sbas_date', true );
		$date_label = $sbas_date ? wp_date( 'l, F j, Y', strtotime( $sbas_date . ' 12:00:00' ) ) : get_the_date( '', $post );

		return array(
			'histogram'   => $histogram,
			'lengths'     => $lengths,
			'max_count'   => $max_count,
			'max_points'  => $max_points,
			'date_label'  => $date_label,
			'total_words' => $total_words,
			'post_id'     => $post->ID,
		);
	}

	/**
	 * Get global word length distribution from all Spelling Bee puzzles (all answers + unique).
	 *
	 * @return array|null Array with total_answers, unique_count, dist_all (length => percent), dist_unique (length => percent), lengths; or null if no data.
	 */
	private function get_global_word_length_data() {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'     => 'center_letter',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$all_answers = array();
		$unique_set  = array();
		foreach ( $posts as $post ) {
			$valid_words = get_post_meta( $post->ID, 'valid_words', true );
			if ( ! is_array( $valid_words ) ) {
				continue;
			}
			foreach ( $valid_words as $word ) {
				$word = is_string( $word ) ? trim( strtolower( $word ) ) : '';
				if ( $word === '' ) {
					continue;
				}
				$all_answers[] = $word;
				$unique_set[ $word ] = true;
			}
		}
		$total_answers = count( $all_answers );
		$unique_count  = count( $unique_set );
		if ( $total_answers === 0 ) {
			return null;
		}
		$lengths     = range( 4, 14 );
		$count_all   = array_fill_keys( $lengths, 0 );
		$count_unique = array_fill_keys( $lengths, 0 );
		foreach ( $all_answers as $word ) {
			$len = mb_strlen( $word );
			if ( $len >= 4 && $len <= 14 ) {
				$count_all[ $len ]++;
			} elseif ( $len > 14 ) {
				$count_all[14]++;
			}
		}
		foreach ( array_keys( $unique_set ) as $word ) {
			$len = mb_strlen( $word );
			if ( $len >= 4 && $len <= 14 ) {
				$count_unique[ $len ]++;
			} elseif ( $len > 14 ) {
				$count_unique[14]++;
			}
		}
		$dist_all   = array();
		$dist_unique = array();
		foreach ( $lengths as $len ) {
			$dist_all[ $len ]   = $total_answers > 0 ? $count_all[ $len ] / $total_answers : 0;
			$dist_unique[ $len ] = $unique_count > 0 ? $count_unique[ $len ] / $unique_count : 0;
		}
		return array(
			'total_answers' => $total_answers,
			'unique_count'  => $unique_count,
			'dist_all'      => $dist_all,
			'dist_unique'   => $dist_unique,
			'lengths'       => $lengths,
		);
	}

	/**
	 * Render shortcode: Histogram (word length + points by length). Hover bar to see words.
	 *
	 * @param array $atts Shortcode attributes: id, date.
	 * @return string
	 */
	public function render_histogram( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_histogram' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$data = $this->get_histogram_data( $post );
		if ( ! $data ) {
			return '';
		}

		sbas_enqueue_frontend_assets();

		$histogram   = $data['histogram'];
		$lengths     = $data['lengths'];
		$max_count   = $data['max_count'];
		$max_points  = $data['max_points'];
		$date_label  = $data['date_label'];

		ob_start();
		?>
		<style type="text/css">
		.sbas-histogram .sbas-chart-grid { display: grid; grid-template-columns: 1fr; gap: 2rem; }
		@media (min-width: 1024px) { .sbas-histogram .sbas-chart-grid { grid-template-columns: 1fr 1fr; } }
		.sbas-histogram .sbas-chart-wrap { display: flex; flex-direction: column; gap: 0.25rem; }
		.sbas-histogram .sbas-chart-y-label { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 0.25rem; }
		.sbas-histogram .sbas-chart-bars { display: flex !important; align-items: flex-end; justify-content: space-between; gap: 0.5rem; min-height: 200px; padding: 0.5rem 0; background: linear-gradient(to top, var(--sbas-primary) 1px, transparent 1px); background-size: 100% 10%; border-left: 1px solid var(--sbas-primary); border-bottom: 1px solid var(--sbas-primary); box-sizing: border-box; }
		.sbas-histogram .sbas-bar-cell { display: flex !important; flex-direction: column; align-items: center; flex: 1; min-width: 0; position: relative; }
		.sbas-histogram .sbas-bar-value { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 0.25rem; }
		.sbas-histogram .sbas-bar-track { width: 44px; min-width: 44px; height: 160px; display: flex !important; align-items: flex-end; justify-content: center; margin: 0 auto; }
		.sbas-histogram .sbas-bar-fill, .sbas-histogram .sbas-bar-fill-count, .sbas-histogram .sbas-bar-fill-score { display: block !important; width: 100% !important; min-height: 6px; background-color: var(--sbas-accent, var(--sbas-primary)) !important; border-radius: 4px 4px 0 0; flex-shrink: 0; box-sizing: border-box; }
		.sbas-histogram .sbas-bar-x { font-size: 0.875rem; font-weight: 500; color: var(--sbas-dark); margin-top: 0.35rem; }
		.sbas-histogram .sbas-chart-x-label { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-top: 0.5rem; }
		.sbas-histogram-tooltip { position: fixed; z-index: 99999; max-width: 320px; padding: 0.5rem 0.75rem; background: var(--sbas-dark); color: var(--sbas-primary); font-size: 0.8125rem; line-height: 1.4; border-radius: 0.375rem; box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1); pointer-events: none; }
		.sbas-histogram-tooltip.hidden { display: none !important; }
		</style>
		<div class="sbas-theme-inherit sbas-histogram w-full my-8 px-6 py-8 bg-white rounded-2xl shadow-sm border border-gray-100 text-gray-800 antialiased" data-post-id="<?php echo absint( $post->ID ); ?>">
			<h3 class="text-2xl font-bold text-gray-900 mb-6"><?php esc_html_e( "Word Length and Points in Spelling Bee", 'spelling-bee-auto-solver' ); ?></h3>
			<div class="sbas-chart-grid">
				<section class="sbas-histogram-chart">
					<h3 class="text-lg font-bold text-gray-900 mb-4"><?php esc_html_e( 'Length of Words in this Puzzle', 'spelling-bee-auto-solver' ); ?></h3>
					<div class="sbas-chart-wrap" role="img" aria-label="<?php esc_attr_e( 'Bar chart of word count by length', 'spelling-bee-auto-solver' ); ?>">
						<div class="sbas-chart-y-label"><?php esc_html_e( 'Percent', 'spelling-bee-auto-solver' ); ?></div>
						<div class="sbas-chart-bars">
							<?php
							$bar_max_h = 160;
							foreach ( $lengths as $len ) {
								$data = isset( $histogram[ $len ] ) ? $histogram[ $len ] : array( 'count' => 0, 'score' => 0, 'words' => array() );
								$words_json = esc_attr( wp_json_encode( $data['words'] ) );
								$h_pct = $max_count > 0 ? ( $data['count'] / $max_count ) : 0;
								$h_px = $data['count'] > 0 ? max( 6, round( $h_pct * $bar_max_h ) ) : 0;
								?>
								<div class="sbas-bar-cell" data-words="<?php echo $words_json; ?>">
									<span class="sbas-bar-value"><?php echo absint( $data['count'] ); ?></span>
									<div class="sbas-bar-track"><div class="sbas-bar-fill sbas-bar-fill-count" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
									<span class="sbas-bar-x"><?php echo absint( $len ); ?></span>
								</div>
							<?php } ?>
						</div>
						<div class="sbas-chart-x-label"><?php esc_html_e( 'Word Length', 'spelling-bee-auto-solver' ); ?></div>
					</div>
				</section>
				<section class="sbas-histogram-chart">
					<h3 class="text-lg font-bold text-gray-900 mb-4"><?php esc_html_e( 'Points Available by Length in this Puzzle', 'spelling-bee-auto-solver' ); ?></h3>
					<div class="sbas-chart-wrap" role="img" aria-label="<?php esc_attr_e( 'Bar chart of points by length', 'spelling-bee-auto-solver' ); ?>">
						<div class="sbas-chart-y-label"><?php esc_html_e( 'Percent', 'spelling-bee-auto-solver' ); ?></div>
						<div class="sbas-chart-bars">
							<?php
							$bar_max_h = 160;
							foreach ( $lengths as $len ) {
								$data = isset( $histogram[ $len ] ) ? $histogram[ $len ] : array( 'count' => 0, 'score' => 0, 'words' => array() );
								$words_json = esc_attr( wp_json_encode( $data['words'] ) );
								$h_pct = $max_points > 0 ? ( $data['score'] / $max_points ) : 0;
								$h_px = $data['score'] > 0 ? max( 6, round( $h_pct * $bar_max_h ) ) : 0;
								?>
								<div class="sbas-bar-cell" data-words="<?php echo $words_json; ?>">
									<span class="sbas-bar-value"><?php echo absint( $data['score'] ); ?></span>
									<div class="sbas-bar-track"><div class="sbas-bar-fill sbas-bar-fill-score" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
									<span class="sbas-bar-x"><?php echo absint( $len ); ?></span>
								</div>
							<?php } ?>
						</div>
						<div class="sbas-chart-x-label"><?php esc_html_e( 'Word Length', 'spelling-bee-auto-solver' ); ?></div>
					</div>
				</section>
			</div>
			<div id="sbas-histogram-tooltip" class="sbas-histogram-tooltip hidden" aria-hidden="true"></div>
		</div>
		<script>
		(function(){
			var wrap = document.querySelector('.sbas-histogram');
			if (!wrap) return;
			var tooltip = document.getElementById('sbas-histogram-tooltip');
			function showTooltip(bar, words) {
				if (!tooltip) return;
				try {
					var list = typeof words === 'string' ? JSON.parse(words) : words;
					tooltip.innerHTML = list.length ? list.map(function(w){ return '<span class="sbas-tooltip-word">' + (w || '').replace(/</g,'&lt;') + '</span>'; }).join(', ') : '';
				} catch(e) { tooltip.innerHTML = ''; }
				tooltip.classList.remove('hidden');
				tooltip.setAttribute('aria-hidden', 'false');
				var rect = bar.getBoundingClientRect();
				tooltip.style.left = (rect.left + rect.width / 2) + 'px';
				tooltip.style.top = (rect.top - 8) + 'px';
				tooltip.style.transform = 'translate(-50%, -100%)';
			}
			function hideTooltip() {
				if (tooltip) { tooltip.classList.add('hidden'); tooltip.setAttribute('aria-hidden', 'true'); }
			}
			wrap.querySelectorAll('.sbas-bar-cell').forEach(function(cell){
				cell.addEventListener('mouseenter', function(){
					var words = this.getAttribute('data-words');
					if (words) showTooltip(this, words);
				});
				cell.addEventListener('mouseleave', hideTooltip);
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render shortcode: Global word length distribution (all answers + unique answers). Two histograms side by side.
	 *
	 * @param array $atts Shortcode attributes (none used).
	 * @return string
	 */
	public function render_histogram_global( $atts ) {
		$data = $this->get_global_word_length_data();
		if ( ! $data ) {
			return '';
		}
		sbas_enqueue_brand_styles();
		$total_answers = $data['total_answers'];
		$unique_count  = $data['unique_count'];
		$dist_all      = $data['dist_all'];
		$dist_unique   = $data['dist_unique'];
		$lengths       = $data['lengths'];
		$bar_max_h     = 160;
		$y_max_all     = max( 0.4, max( $dist_all ) * 1.05 );
		$y_max_unique  = max( 0.2, max( $dist_unique ) * 1.05 );
		$y_ticks_all   = array( 0, round( $y_max_all * 0.25, 2 ), round( $y_max_all * 0.5, 2 ), round( $y_max_all * 0.75, 2 ), round( $y_max_all, 2 ) );
		$y_ticks_unique = array( 0, round( $y_max_unique * 0.25, 2 ), round( $y_max_unique * 0.5, 2 ), round( $y_max_unique * 0.75, 2 ), round( $y_max_unique, 2 ) );
		ob_start();
		?>
		<style type="text/css">
		.sbas-histogram-global { font-family: inherit; color: inherit; }
		.sbas-histogram-global .sbas-global-intro { margin-bottom: 1.5rem; }
		.sbas-histogram-global .sbas-chart-grid { display: grid; grid-template-columns: 1fr; gap: 2rem; }
		@media (min-width: 768px) { .sbas-histogram-global .sbas-chart-grid { grid-template-columns: 1fr 1fr; } }
		.sbas-histogram-global .sbas-chart-wrap { display: flex; flex-direction: row; align-items: stretch; min-width: 0; gap: 0 0.75rem; }
		.sbas-histogram-global .sbas-chart-y-axis { display: flex; flex-direction: column; flex-shrink: 0; width: 3.5rem; min-width: 3.5rem; }
		.sbas-histogram-global .sbas-chart-y-label { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); writing-mode: vertical-rl; transform: rotate(-180deg); text-align: center; white-space: nowrap; margin-bottom: 0.5rem; line-height: 1.2; }
		.sbas-histogram-global .sbas-chart-y-ticks { height: <?php echo (int) $bar_max_h; ?>px; display: flex; flex-direction: column; justify-content: space-between; padding: 0 0.25rem 0 0; font-size: 0.75rem; font-weight: 500; color: var(--sbas-dark); text-align: right; box-sizing: border-box; }
		.sbas-histogram-global .sbas-chart-body { display: flex; flex-direction: column; flex: 1; min-width: 0; }
		.sbas-histogram-global .sbas-chart-bars { display: flex; flex-direction: row; align-items: flex-end; justify-content: space-between; gap: 2px; min-height: <?php echo (int) $bar_max_h; ?>px; padding: 0; background: linear-gradient(to top, var(--sbas-primary) 1px, transparent 1px); background-size: 100% 10%; background-position: 0 0; border-left: 1px solid var(--sbas-primary); border-bottom: 1px solid var(--sbas-primary); box-sizing: border-box; }
		.sbas-histogram-global .sbas-bar-cell { display: flex; flex-direction: column; align-items: center; flex: 1; min-width: 0; justify-content: flex-end; }
		.sbas-histogram-global .sbas-bar-track { width: 100%; max-width: 32px; height: <?php echo (int) $bar_max_h; ?>px; display: flex; align-items: flex-end; justify-content: flex-start; margin: 0 auto; flex-shrink: 0; }
		.sbas-histogram-global .sbas-bar-fill-global { display: block; width: 40%; min-height: 4px; background-color: var(--sbas-accent, var(--sbas-primary)); border-radius: 2px 2px 0 0; flex-shrink: 0; box-sizing: border-box; }
		.sbas-histogram-global .sbas-bar-x { font-size: 0.75rem; font-weight: 500; color: var(--sbas-dark); margin-top: 0.35rem; }
		.sbas-histogram-global .sbas-chart-x-wrap { display: flex; flex-direction: column; align-items: center; margin-top: 0.5rem; }
		.sbas-histogram-global .sbas-chart-x-label { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-top: 0.25rem; }
		.sbas-histogram-global .sbas-chart-title { font-size: 1rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 0.75rem; }
		</style>
		<div class="sbas-theme-inherit sbas-histogram-global sbas-histogram w-full my-8 px-6 py-8 bg-white rounded-lg border border-gray-200 text-gray-800">
			<div class="sbas-chart-grid">
				<section class="sbas-histogram-chart" aria-labelledby="sbas-global-title-all">
					<h3 id="sbas-global-title-all" class="sbas-chart-title"><?php esc_html_e( 'Length of All Answers', 'spelling-bee-auto-solver' ); ?></h3>
					<div class="sbas-chart-wrap" role="img" aria-label="<?php esc_attr_e( 'Bar chart: word length distribution for all answers', 'spelling-bee-auto-solver' ); ?>">
						<div class="sbas-chart-y-axis">
							<div class="sbas-chart-y-label"><?php esc_html_e( 'Percent', 'spelling-bee-auto-solver' ); ?></div>
							<div class="sbas-chart-y-ticks">
								<?php foreach ( array_reverse( $y_ticks_all ) as $tick ) : ?>
									<span><?php echo esc_html( number_format( $tick, 2 ) ); ?></span>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="sbas-chart-body">
							<div class="sbas-chart-bars">
								<?php foreach ( $lengths as $len ) :
									$pct  = isset( $dist_all[ $len ] ) ? $dist_all[ $len ] : 0;
									$h_px = $y_max_all > 0 ? max( 0, round( ( $pct / $y_max_all ) * $bar_max_h ) ) : 0;
									?>
									<div class="sbas-bar-cell">
										<div class="sbas-bar-track"><div class="sbas-bar-fill-global" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
										<span class="sbas-bar-x"><?php echo absint( $len ); ?></span>
									</div>
								<?php endforeach; ?>
							</div>
							<div class="sbas-chart-x-wrap">
								<div class="sbas-chart-x-label"><?php esc_html_e( 'Word Length', 'spelling-bee-auto-solver' ); ?></div>
							</div>
						</div>
					</div>
				</section>
				<section class="sbas-histogram-chart" aria-labelledby="sbas-global-title-unique">
					<h3 id="sbas-global-title-unique" class="sbas-chart-title"><?php esc_html_e( 'Length of Unique Answers', 'spelling-bee-auto-solver' ); ?></h3>
					<div class="sbas-chart-wrap" role="img" aria-label="<?php esc_attr_e( 'Bar chart: word length distribution for unique answers', 'spelling-bee-auto-solver' ); ?>">
						<div class="sbas-chart-y-axis">
							<div class="sbas-chart-y-label"><?php esc_html_e( 'Percent', 'spelling-bee-auto-solver' ); ?></div>
							<div class="sbas-chart-y-ticks">
								<?php foreach ( array_reverse( $y_ticks_unique ) as $tick ) : ?>
									<span><?php echo esc_html( number_format( $tick, 2 ) ); ?></span>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="sbas-chart-body">
							<div class="sbas-chart-bars">
								<?php foreach ( $lengths as $len ) :
									$pct  = isset( $dist_unique[ $len ] ) ? $dist_unique[ $len ] : 0;
									$h_px = $y_max_unique > 0 ? max( 0, round( ( $pct / $y_max_unique ) * $bar_max_h ) ) : 0;
									?>
									<div class="sbas-bar-cell">
										<div class="sbas-bar-track"><div class="sbas-bar-fill-global" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
										<span class="sbas-bar-x"><?php echo absint( $len ); ?></span>
									</div>
								<?php endforeach; ?>
							</div>
							<div class="sbas-chart-x-wrap">
								<div class="sbas-chart-x-label"><?php esc_html_e( 'Word Length', 'spelling-bee-auto-solver' ); ?></div>
							</div>
						</div>
					</div>
				</section>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render shortcode: Histogram – Length of Words only. Hover bar to see words.
	 *
	 * @param array $atts Shortcode attributes: id, date.
	 * @return string
	 */
	public function render_histogram_words( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_histogram_words' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$data = $this->get_histogram_data( $post );
		if ( ! $data ) {
			return '';
		}

		sbas_enqueue_frontend_assets();

		$histogram  = $data['histogram'];
		$lengths    = $data['lengths'];
		$max_count  = $data['max_count'];
		$date_label = $data['date_label'];
		$post_id    = $data['post_id'];
		$bar_max_h  = 160;
		$tooltip_id = 'sbas-histogram-tooltip-words-' . $post_id;
		$wrap_id    = 'sbas-histogram-words-' . $post_id;

		ob_start();
		?>
		<style type="text/css">
		.sbas-histogram .sbas-chart-wrap { display: flex; flex-direction: column; gap: 0.25rem; }
		.sbas-histogram .sbas-chart-y-label { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 0.25rem; }
		.sbas-histogram .sbas-chart-bars { display: flex !important; align-items: flex-end; justify-content: space-between; gap: 0.5rem; min-height: 200px; padding: 0.5rem 0; background: linear-gradient(to top, var(--sbas-primary) 1px, transparent 1px); background-size: 100% 10%; border-left: 1px solid var(--sbas-primary); border-bottom: 1px solid var(--sbas-primary); box-sizing: border-box; }
		.sbas-histogram .sbas-bar-cell { display: flex !important; flex-direction: column; align-items: center; flex: 1; min-width: 0; position: relative; }
		.sbas-histogram .sbas-bar-value { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 0.25rem; }
		.sbas-histogram .sbas-bar-track { width: 44px; min-width: 44px; height: 160px; display: flex !important; align-items: flex-end; justify-content: center; margin: 0 auto; }
		.sbas-histogram .sbas-bar-fill, .sbas-histogram .sbas-bar-fill-count, .sbas-histogram .sbas-bar-fill-score { display: block !important; width: 100% !important; min-height: 6px; background-color: var(--sbas-accent, var(--sbas-primary)) !important; border-radius: 4px 4px 0 0; flex-shrink: 0; box-sizing: border-box; }
		.sbas-histogram .sbas-bar-x { font-size: 0.875rem; font-weight: 500; color: var(--sbas-dark); margin-top: 0.35rem; }
		.sbas-histogram .sbas-chart-x-label { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-top: 0.5rem; }
		.sbas-histogram-tooltip { position: fixed; z-index: 99999; max-width: 320px; padding: 0.5rem 0.75rem; background: var(--sbas-dark); color: var(--sbas-primary); font-size: 0.8125rem; line-height: 1.4; border-radius: 0.375rem; box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1); pointer-events: none; }
		.sbas-histogram-tooltip.hidden { display: none !important; }
		</style>
		<div id="<?php echo esc_attr( $wrap_id ); ?>" class="sbas-theme-inherit sbas-histogram sbas-histogram-single w-full my-8 px-6 py-8 bg-white rounded-2xl shadow-sm border border-gray-100 text-gray-800 antialiased" data-post-id="<?php echo absint( $post_id ); ?>">
			<h3 class="text-2xl font-bold text-gray-900 mb-6"><?php esc_html_e( "Word Length and Points in Spelling Bee", 'spelling-bee-auto-solver' ); ?></h3>
			<section class="sbas-histogram-chart">
				<h3 class="text-lg font-bold text-gray-900 mb-4"><?php esc_html_e( 'Length of Words in this Puzzle', 'spelling-bee-auto-solver' ); ?></h3>
				<div class="sbas-chart-wrap" role="img" aria-label="<?php esc_attr_e( 'Bar chart of word count by length', 'spelling-bee-auto-solver' ); ?>">
					<div class="sbas-chart-y-label"><?php esc_html_e( 'Percent', 'spelling-bee-auto-solver' ); ?></div>
					<div class="sbas-chart-bars">
						<?php foreach ( $lengths as $len ) :
							$data_row = isset( $histogram[ $len ] ) ? $histogram[ $len ] : array( 'count' => 0, 'score' => 0, 'words' => array() );
							$words_json = esc_attr( wp_json_encode( $data_row['words'] ) );
							$h_pct = $max_count > 0 ? ( $data_row['count'] / $max_count ) : 0;
							$h_px = $data_row['count'] > 0 ? max( 6, round( $h_pct * $bar_max_h ) ) : 0;
							?>
							<div class="sbas-bar-cell" data-words="<?php echo $words_json; ?>">
								<span class="sbas-bar-value"><?php echo absint( $data_row['count'] ); ?></span>
								<div class="sbas-bar-track"><div class="sbas-bar-fill sbas-bar-fill-count" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
								<span class="sbas-bar-x"><?php echo absint( $len ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
					<div class="sbas-chart-x-label"><?php esc_html_e( 'Word Length', 'spelling-bee-auto-solver' ); ?></div>
				</div>
			</section>
			<div id="<?php echo esc_attr( $tooltip_id ); ?>" class="sbas-histogram-tooltip hidden" aria-hidden="true"></div>
		</div>
		<script>
		(function(){
			var wrap = document.getElementById('<?php echo esc_js( $wrap_id ); ?>');
			if (!wrap) return;
			var tooltip = document.getElementById('<?php echo esc_js( $tooltip_id ); ?>');
			function showTooltip(bar, words) {
				if (!tooltip) return;
				try {
					var list = typeof words === 'string' ? JSON.parse(words) : words;
					tooltip.innerHTML = list.length ? list.map(function(w){ return '<span class="sbas-tooltip-word">' + (w || '').replace(/</g,'&lt;') + '</span>'; }).join(', ') : '';
				} catch(e) { tooltip.innerHTML = ''; }
				tooltip.classList.remove('hidden'); tooltip.setAttribute('aria-hidden', 'false');
				var rect = bar.getBoundingClientRect();
				tooltip.style.left = (rect.left + rect.width / 2) + 'px'; tooltip.style.top = (rect.top - 8) + 'px'; tooltip.style.transform = 'translate(-50%, -100%)';
			}
			function hideTooltip() {
				if (tooltip) { tooltip.classList.add('hidden'); tooltip.setAttribute('aria-hidden', 'true'); }
			}
			wrap.querySelectorAll('.sbas-bar-cell').forEach(function(cell){
				cell.addEventListener('mouseenter', function(){ var w = this.getAttribute('data-words'); if (w) showTooltip(this, w); });
				cell.addEventListener('mouseleave', hideTooltip);
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render shortcode: Histogram – Points by Length only. Hover bar to see words.
	 *
	 * @param array $atts Shortcode attributes: id, date.
	 * @return string
	 */
	public function render_histogram_points( $atts ) {
		$atts = shortcode_atts( array(
			'id'   => '',
			'date' => '',
		), $atts, 'spelling_bee_histogram_points' );

		$post = $this->get_puzzle_post( $atts );
		if ( ! $post ) {
			return $this->puzzle_not_found_message();
		}

		$data = $this->get_histogram_data( $post );
		if ( ! $data ) {
			return '';
		}

		sbas_enqueue_frontend_assets();

		$histogram   = $data['histogram'];
		$lengths     = $data['lengths'];
		$max_points  = $data['max_points'];
		$date_label  = $data['date_label'];
		$post_id     = $data['post_id'];
		$bar_max_h   = 160;
		$tooltip_id  = 'sbas-histogram-tooltip-points-' . $post_id;
		$wrap_id     = 'sbas-histogram-points-' . $post_id;

		ob_start();
		?>
		<style type="text/css">
		.sbas-histogram .sbas-chart-wrap { display: flex; flex-direction: column; gap: 0.25rem; }
		.sbas-histogram .sbas-chart-y-label { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 0.25rem; }
		.sbas-histogram .sbas-chart-bars { display: flex !important; align-items: flex-end; justify-content: space-between; gap: 0.5rem; min-height: 200px; padding: 0.5rem 0; background: linear-gradient(to top, var(--sbas-primary) 1px, transparent 1px); background-size: 100% 10%; border-left: 1px solid var(--sbas-primary); border-bottom: 1px solid var(--sbas-primary); box-sizing: border-box; }
		.sbas-histogram .sbas-bar-cell { display: flex !important; flex-direction: column; align-items: center; flex: 1; min-width: 0; position: relative; }
		.sbas-histogram .sbas-bar-value { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-bottom: 0.25rem; }
		.sbas-histogram .sbas-bar-track { width: 44px; min-width: 44px; height: 160px; display: flex !important; align-items: flex-end; justify-content: center; margin: 0 auto; }
		.sbas-histogram .sbas-bar-fill, .sbas-histogram .sbas-bar-fill-count, .sbas-histogram .sbas-bar-fill-score { display: block !important; width: 100% !important; min-height: 6px; background-color: var(--sbas-accent, var(--sbas-primary)) !important; border-radius: 4px 4px 0 0; flex-shrink: 0; box-sizing: border-box; }
		.sbas-histogram .sbas-bar-x { font-size: 0.875rem; font-weight: 500; color: var(--sbas-dark); margin-top: 0.35rem; }
		.sbas-histogram .sbas-chart-x-label { font-size: 0.875rem; font-weight: 600; color: var(--sbas-dark); margin-top: 0.5rem; }
		.sbas-histogram-tooltip { position: fixed; z-index: 99999; max-width: 320px; padding: 0.5rem 0.75rem; background: var(--sbas-dark); color: var(--sbas-primary); font-size: 0.8125rem; line-height: 1.4; border-radius: 0.375rem; box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1); pointer-events: none; }
		.sbas-histogram-tooltip.hidden { display: none !important; }
		</style>
		<div id="<?php echo esc_attr( $wrap_id ); ?>" class="sbas-theme-inherit sbas-histogram sbas-histogram-single w-full my-8 px-6 py-8 bg-white rounded-2xl shadow-sm border border-gray-100 text-gray-800 antialiased" data-post-id="<?php echo absint( $post_id ); ?>">
			<h3 class="text-2xl font-bold text-gray-900 mb-6"><?php esc_html_e( "Word Length and Points in Spelling Bee", 'spelling-bee-auto-solver' ); ?></h3>
			<section class="sbas-histogram-chart">
				<h3 class="text-lg font-bold text-gray-900 mb-4"><?php esc_html_e( 'Points Available by Length in this Puzzle', 'spelling-bee-auto-solver' ); ?></h3>
				<div class="sbas-chart-wrap" role="img" aria-label="<?php esc_attr_e( 'Bar chart of points by length', 'spelling-bee-auto-solver' ); ?>">
					<div class="sbas-chart-y-label"><?php esc_html_e( 'Percent', 'spelling-bee-auto-solver' ); ?></div>
					<div class="sbas-chart-bars">
						<?php foreach ( $lengths as $len ) :
							$data_row = isset( $histogram[ $len ] ) ? $histogram[ $len ] : array( 'count' => 0, 'score' => 0, 'words' => array() );
							$words_json = esc_attr( wp_json_encode( $data_row['words'] ) );
							$h_pct = $max_points > 0 ? ( $data_row['score'] / $max_points ) : 0;
							$h_px = $data_row['score'] > 0 ? max( 6, round( $h_pct * $bar_max_h ) ) : 0;
							?>
							<div class="sbas-bar-cell" data-words="<?php echo $words_json; ?>">
								<span class="sbas-bar-value"><?php echo absint( $data_row['score'] ); ?></span>
								<div class="sbas-bar-track"><div class="sbas-bar-fill sbas-bar-fill-score" data-sbas-bar-h="<?php echo absint( $h_px ); ?>"></div></div>
								<span class="sbas-bar-x"><?php echo absint( $len ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
					<div class="sbas-chart-x-label"><?php esc_html_e( 'Word Length', 'spelling-bee-auto-solver' ); ?></div>
				</div>
			</section>
			<div id="<?php echo esc_attr( $tooltip_id ); ?>" class="sbas-histogram-tooltip hidden" aria-hidden="true"></div>
		</div>
		<script>
		(function(){
			var wrap = document.getElementById('<?php echo esc_js( $wrap_id ); ?>');
			if (!wrap) return;
			var tooltip = document.getElementById('<?php echo esc_js( $tooltip_id ); ?>');
			function showTooltip(bar, words) {
				if (!tooltip) return;
				try {
					var list = typeof words === 'string' ? JSON.parse(words) : words;
					tooltip.innerHTML = list.length ? list.map(function(w){ return '<span class="sbas-tooltip-word">' + (w || '').replace(/</g,'&lt;') + '</span>'; }).join(', ') : '';
				} catch(e) { tooltip.innerHTML = ''; }
				tooltip.classList.remove('hidden'); tooltip.setAttribute('aria-hidden', 'false');
				var rect = bar.getBoundingClientRect();
				tooltip.style.left = (rect.left + rect.width / 2) + 'px'; tooltip.style.top = (rect.top - 8) + 'px'; tooltip.style.transform = 'translate(-50%, -100%)';
			}
			function hideTooltip() {
				if (tooltip) { tooltip.classList.add('hidden'); tooltip.setAttribute('aria-hidden', 'true'); }
			}
			wrap.querySelectorAll('.sbas-bar-cell').forEach(function(cell){
				cell.addEventListener('mouseenter', function(){ var w = this.getAttribute('data-words'); if (w) showTooltip(this, w); });
				cell.addEventListener('mouseleave', hideTooltip);
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Build hint data from valid words for First Letters and Letter Distribution.
	 *
	 * @param array $valid_words List of lowercase words.
	 * @return array{ by_first_1: array, by_first_2: array, by_first_3: array, two_to_three: array, dist_1: array, dist_2: array, dist_3: array }
	 */
	private function build_hints_data( $valid_words ) {
		$by_first_1 = array();
		$by_first_2 = array();
		$by_first_3 = array();
		$two_to_three = array();
		$dist_1 = array();
		$dist_2 = array();
		$dist_3 = array();

		foreach ( $valid_words as $word ) {
			$word = is_string( $word ) ? mb_strtolower( trim( $word ) ) : '';
			if ( $word === '' ) {
				continue;
			}
			$len = mb_strlen( $word );
			$len_bucket = $len > 8 ? 8 : $len;
			$c1 = mb_substr( $word, 0, 1 );
			$c2 = mb_strlen( $word ) >= 2 ? mb_substr( $word, 0, 2 ) : $c1;
			$c3 = mb_strlen( $word ) >= 3 ? mb_substr( $word, 0, 3 ) : $c2;

			$by_first_1[ $c1 ] = isset( $by_first_1[ $c1 ] ) ? $by_first_1[ $c1 ] + 1 : 1;
			$by_first_2[ $c2 ] = isset( $by_first_2[ $c2 ] ) ? $by_first_2[ $c2 ] + 1 : 1;
			$by_first_3[ $c3 ] = isset( $by_first_3[ $c3 ] ) ? $by_first_3[ $c3 ] + 1 : 1;

			if ( ! isset( $two_to_three[ $c2 ] ) ) {
				$two_to_three[ $c2 ] = array();
			}
			$two_to_three[ $c2 ][ $c3 ] = isset( $two_to_three[ $c2 ][ $c3 ] ) ? $two_to_three[ $c2 ][ $c3 ] + 1 : 1;

			if ( ! isset( $dist_1[ $c1 ] ) ) {
				$dist_1[ $c1 ] = array();
			}
			$dist_1[ $c1 ][ $len_bucket ] = isset( $dist_1[ $c1 ][ $len_bucket ] ) ? $dist_1[ $c1 ][ $len_bucket ] + 1 : 1;

			if ( ! isset( $dist_2[ $c2 ] ) ) {
				$dist_2[ $c2 ] = array();
			}
			$dist_2[ $c2 ][ $len_bucket ] = isset( $dist_2[ $c2 ][ $len_bucket ] ) ? $dist_2[ $c2 ][ $len_bucket ] + 1 : 1;

			if ( ! isset( $dist_3[ $c3 ] ) ) {
				$dist_3[ $c3 ] = array();
			}
			$dist_3[ $c3 ][ $len_bucket ] = isset( $dist_3[ $c3 ][ $len_bucket ] ) ? $dist_3[ $c3 ][ $len_bucket ] + 1 : 1;
		}

		ksort( $by_first_1 );
		ksort( $by_first_2 );
		ksort( $by_first_3 );
		ksort( $dist_1 );
		ksort( $dist_2 );
		ksort( $dist_3 );
		foreach ( array_keys( $two_to_three ) as $p2 ) {
			ksort( $two_to_three[ $p2 ] );
		}

		return array(
			'by_first_1'   => $by_first_1,
			'by_first_2'   => $by_first_2,
			'by_first_3'   => $by_first_3,
			'two_to_three' => $two_to_three,
			'dist_1'       => $dist_1,
			'dist_2'       => $dist_2,
			'dist_3'       => $dist_3,
		);
	}

	/**
	 * Output table body for distribution table (Tailwind markup).
	 *
	 * @param array $dist    Dist array keyed by prefix.
	 * @param int[] $lengths Column lengths.
	 */
	private function render_dist_table_body_tw( $dist, $lengths ) {
		$sum_by_len = array_fill_keys( $lengths, 0 );
		foreach ( $dist as $row => $cells ) {
			$row_sum = 0;
			echo '<tr><th class="text-left font-semibold text-gray-800 px-3 py-2 border border-gray-300">' . esc_html( mb_strtoupper( $row ) ) . '</th>';
			foreach ( $lengths as $l ) {
				$val = isset( $cells[ $l ] ) ? $cells[ $l ] : 0;
				$row_sum += $val;
				$sum_by_len[ $l ] += $val;
				echo '<td class="px-3 py-2 border border-gray-300 text-center">' . ( $val ? absint( $val ) : '—' ) . '</td>';
			}
			echo '<td class="px-3 py-2 border border-gray-300 font-semibold text-center">' . absint( $row_sum ) . '</td></tr>';
		}
		$total = 0;
		echo '<tr class="bg-gray-50 font-bold"><th class="text-left text-gray-900 px-3 py-2 border border-gray-300">' . esc_html__( 'Sum', 'spelling-bee-auto-solver' ) . '</th>';
		foreach ( $lengths as $l ) {
			$total += $sum_by_len[ $l ];
			echo '<td class="px-3 py-2 border border-gray-300 text-center">' . absint( $sum_by_len[ $l ] ) . '</td>';
		}
		echo '<td class="px-3 py-2 border border-gray-300 text-center">' . absint( $total ) . '</td></tr>';
	}

	/**
	 * Render WordlyNest-style hints card (used by spelling_bee_pangram_hints).
	 *
	 * @param string   $wrap_id       Wrapper element ID.
	 * @param array    $hints         Hints data from build_hints_data().
	 * @param int[]    $lengths       Word length columns.
	 * @param string   $id_prefix     Unique prefix for radio group names.
	 * @param string[] $letter_filter Optional list of first letters to show; null = all.
	 * @return string
	 */
	private function render_wn_hints_card( $wrap_id, $hints, $lengths, $id_prefix, $letter_filter = null ) {
		$letters = isset( $hints['by_first_1'] ) ? $hints['by_first_1'] : array();
		if ( is_array( $letter_filter ) ) {
			$letters = array_intersect_key( $letters, array_flip( $letter_filter ) );
		}

		ob_start();
		?>
		<div id="<?php echo esc_attr( $wrap_id ); ?>" class="sbas-theme-inherit sbas-wn-page sbas-wn-pangram-hints">
			<div class="sbas-wn-card">
				<div class="sbas-wn-sec-title"><span class="sbas-wn-icon" aria-hidden="true">💡</span> <?php esc_html_e( 'Hints', 'spelling-bee-auto-solver' ); ?></div>

				<div class="sbas-wn-tab-bar" role="tablist">
					<button type="button" class="sbas-wn-tab active" data-tab="first" role="tab" aria-selected="true"><?php esc_html_e( 'First letters', 'spelling-bee-auto-solver' ); ?></button>
					<button type="button" class="sbas-wn-tab" data-tab="dist" role="tab" aria-selected="false"><?php esc_html_e( 'Distribution', 'spelling-bee-auto-solver' ); ?></button>
				</div>

				<div class="sbas-wn-tab-content active" id="<?php echo esc_attr( $wrap_id ); ?>-tab-first" role="tabpanel">
					<div class="sbas-wn-reveal-bar">
						<button type="button" class="sbas-wn-rev-btn sbas-reveal-1-btn"><?php esc_html_e( 'Show first letters', 'spelling-bee-auto-solver' ); ?></button>
						<button type="button" class="sbas-wn-rev-btn sbas-reveal-2-btn"><?php esc_html_e( 'Show two letters', 'spelling-bee-auto-solver' ); ?></button>
					</div>
					<div class="sbas-hints-first-letters">
						<?php
						foreach ( $letters as $letter => $count ) {
							$letter_upper = mb_strtoupper( $letter );
							?>
							<div class="sbas-wn-letter-section sbas-letter-row hidden" data-letter="<?php echo esc_attr( $letter ); ?>">
								<div class="sbas-wn-letter-head"><?php echo esc_html( $letter_upper ); ?> <span class="sbas-wn-letter-count">× <?php echo absint( $count ); ?></span></div>
								<div class="sbas-wn-prefix-pills sbas-p2-wrap hidden">
									<?php
									foreach ( $hints['by_first_2'] as $p2 => $c2 ) {
										if ( mb_substr( $p2, 0, 1 ) !== $letter ) {
											continue;
										}
										$p2_upper = mb_strtoupper( $p2 );
										$p3_data  = isset( $hints['two_to_three'][ $p2 ] ) ? $hints['two_to_three'][ $p2 ] : array();
										?>
										<div class="sbas-wn-prefix-group">
											<button type="button" class="sbas-wn-pfx sbas-p2-btn" data-prefix="<?php echo esc_attr( $p2 ); ?>"><?php echo esc_html( $p2_upper ); ?> × <?php echo absint( $c2 ); ?></button>
											<div class="sbas-wn-p3-row sbas-p3-wrap" data-prefix="<?php echo esc_attr( $p2 ); ?>">
												<?php
												if ( ! empty( $p3_data ) ) {
													foreach ( $p3_data as $p3 => $c3 ) {
														echo '<span class="sbas-wn-p3-chip">' . esc_html( mb_strtoupper( $p3 ) ) . ' × ' . absint( $c3 ) . '</span>';
													}
												}
												?>
											</div>
										</div>
									<?php } ?>
								</div>
							</div>
							<?php
						}
						?>
					</div>
				</div>

				<div class="sbas-wn-tab-content" id="<?php echo esc_attr( $wrap_id ); ?>-tab-dist" role="tabpanel">
					<div class="sbas-wn-section-label"><?php esc_html_e( 'Words by starting letter × length', 'spelling-bee-auto-solver' ); ?></div>
					<p class="sbas-wn-muted-hint">
						<span><?php esc_html_e( 'Group by first', 'spelling-bee-auto-solver' ); ?></span>
						<label class="inline-flex items-center ml-2 cursor-pointer"><input type="radio" name="<?php echo esc_attr( $id_prefix ); ?>grp" value="1" class="mr-1" checked> 1</label>
						<label class="inline-flex items-center ml-2 cursor-pointer"><input type="radio" name="<?php echo esc_attr( $id_prefix ); ?>grp" value="2" class="mr-1"> 2</label>
						<label class="inline-flex items-center ml-2 cursor-pointer"><input type="radio" name="<?php echo esc_attr( $id_prefix ); ?>grp" value="3" class="mr-1"> 3</label>
						<?php esc_html_e( 'Letters', 'spelling-bee-auto-solver' ); ?>
					</p>
					<div class="overflow-x-auto">
						<table class="sbas-wn-dist-table sbas-tbl-1 w-full">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Starting', 'spelling-bee-auto-solver' ); ?></th>
									<?php foreach ( $lengths as $l ) { echo '<th>' . absint( $l ) . '</th>'; } ?>
									<th><?php esc_html_e( 'Sum', 'spelling-bee-auto-solver' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php
								$sum_by_len = array_fill_keys( $lengths, 0 );
								foreach ( $hints['dist_1'] as $row => $cells ) {
									if ( is_array( $letter_filter ) && ! in_array( $row, $letter_filter, true ) ) {
										continue;
									}
									$row_sum = 0;
									echo '<tr><td>' . esc_html( mb_strtoupper( $row ) ) . '</td>';
									foreach ( $lengths as $l ) {
										$val = isset( $cells[ $l ] ) ? $cells[ $l ] : 0;
										$row_sum += $val;
										$sum_by_len[ $l ] += $val;
										echo '<td>' . ( $val ? absint( $val ) : '—' ) . '</td>';
									}
									echo '<td>' . absint( $row_sum ) . '</td></tr>';
								}
								?>
								<tr>
									<td><?php esc_html_e( 'Sum', 'spelling-bee-auto-solver' ); ?></td>
									<?php
									foreach ( $lengths as $l ) {
										echo '<td>' . absint( $sum_by_len[ $l ] ) . '</td>';
									}
									echo '<td>' . absint( array_sum( $sum_by_len ) ) . '</td></tr>';
									?>
							</tbody>
						</table>
						<table class="sbas-wn-dist-table sbas-tbl-2 w-full hidden">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Starting', 'spelling-bee-auto-solver' ); ?></th>
									<?php foreach ( $lengths as $l ) { echo '<th>' . absint( $l ) . '</th>'; } ?>
									<th><?php esc_html_e( 'Sum', 'spelling-bee-auto-solver' ); ?></th>
								</tr>
							</thead>
							<tbody><?php $this->render_dist_table_body_wn( $hints['dist_2'], $lengths ); ?></tbody>
						</table>
						<table class="sbas-wn-dist-table sbas-tbl-3 w-full hidden">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Starting', 'spelling-bee-auto-solver' ); ?></th>
									<?php foreach ( $lengths as $l ) { echo '<th>' . absint( $l ) . '</th>'; } ?>
									<th><?php esc_html_e( 'Sum', 'spelling-bee-auto-solver' ); ?></th>
								</tr>
							</thead>
							<tbody><?php $this->render_dist_table_body_wn( $hints['dist_3'], $lengths ); ?></tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
		<script>
		(function(){
			var wrap = document.getElementById('<?php echo esc_js( $wrap_id ); ?>');
			if (!wrap) return;
			wrap.querySelectorAll('.sbas-wn-tab').forEach(function(tab){
				tab.addEventListener('click', function(){
					var name = this.getAttribute('data-tab');
					wrap.querySelectorAll('.sbas-wn-tab').forEach(function(t){ t.classList.remove('active'); t.setAttribute('aria-selected','false'); });
					wrap.querySelectorAll('.sbas-wn-tab-content').forEach(function(c){ c.classList.remove('active'); });
					this.classList.add('active');
					this.setAttribute('aria-selected','true');
					var panel = wrap.querySelector('#<?php echo esc_js( $wrap_id ); ?>-tab-' + name);
					if (panel) panel.classList.add('active');
				});
			});
			var rev1btn = wrap.querySelector('.sbas-reveal-1-btn');
			var rev2btn = wrap.querySelector('.sbas-reveal-2-btn');
			var rows = wrap.querySelectorAll('.sbas-letter-row');
			if (rev1btn) rev1btn.addEventListener('click', function(){
				var show = this.classList.toggle('active');
				rows.forEach(function(r){ r.classList.toggle('hidden', !show); });
			});
			if (rev2btn) rev2btn.addEventListener('click', function(){
				var show = this.classList.toggle('active');
				rows.forEach(function(r){
					var w = r.querySelector('.sbas-p2-wrap');
					if (w) w.classList.toggle('hidden', !show);
				});
			});
			wrap.querySelectorAll('.sbas-p2-btn').forEach(function(btn){
				btn.addEventListener('click', function(){
					var prefix = this.getAttribute('data-prefix');
					var p3 = wrap.querySelector('.sbas-p3-wrap[data-prefix="' + prefix + '"]');
					if (p3) {
						p3.classList.toggle('open');
						this.classList.toggle('open');
					}
				});
			});
			var grp = wrap.querySelectorAll('input[name="<?php echo esc_js( $id_prefix ); ?>grp"]');
			var t1 = wrap.querySelector('.sbas-tbl-1');
			var t2 = wrap.querySelector('.sbas-tbl-2');
			var t3 = wrap.querySelector('.sbas-tbl-3');
			grp.forEach(function(r){
				r.addEventListener('change', function(){
					var v = this.value;
					if (t1) t1.classList.toggle('hidden', v !== '1');
					if (t2) t2.classList.toggle('hidden', v !== '2');
					if (t3) t3.classList.toggle('hidden', v !== '3');
				});
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render compact hints preview (homepage demo).
	 *
	 * @param \WP_Post $post Puzzle post.
	 * @param array    $args Display options: letter_limit, prefix_limit, hints_url, link_text.
	 * @return string
	 */
	private function render_short_hints_display( $post, $args = array() ) {
		$defaults = array(
			'letter_limit' => 2,
			'prefix_limit' => 3,
			'hints_url'    => '',
			'link_text'    => __( 'View all hints', 'spelling-bee-auto-solver' ),
		);
		$args = wp_parse_args( $args, $defaults );

		$valid_words = $this->puzzle_meta( $post, 'valid_words' );
		if ( ! is_array( $valid_words ) || empty( $valid_words ) ) {
			return '';
		}

		$hints        = $this->build_hints_data( $valid_words );
		$by_first_1   = isset( $hints['by_first_1'] ) ? $hints['by_first_1'] : array();
		$letter_limit = max( 1, min( 2, (int) $args['letter_limit'] ) );
		$prefix_limit = max( 1, min( 5, (int) $args['prefix_limit'] ) );
		$letter_rows  = array_slice( array_keys( $by_first_1 ), 0, $letter_limit );
		if ( empty( $letter_rows ) ) {
			return '';
		}

		$wrap_id   = 'sbas-short-hints-' . absint( $post->ID );
		$hints_url = $args['hints_url'] ? esc_url( $args['hints_url'] ) : get_permalink( $post );
		$link_text = $args['link_text'] ? $args['link_text'] : __( 'View all hints', 'spelling-bee-auto-solver' );

		ob_start();
		?>
		<div id="<?php echo esc_attr( $wrap_id ); ?>" class="sbas-theme-inherit sbas-wn-page sbas-wn-short-hints">
			<div class="sbas-wn-card">
				<div class="sbas-wn-sec-title"><span class="sbas-wn-icon" aria-hidden="true">💡</span> <?php esc_html_e( 'Hints preview', 'spelling-bee-auto-solver' ); ?></div>
				<p class="sbas-wn-muted-hint"><?php esc_html_e( 'A sample of today\'s first-letter hints. Open the full puzzle page for every hint.', 'spelling-bee-auto-solver' ); ?></p>

				<div class="sbas-wn-reveal-bar">
					<button type="button" class="sbas-wn-rev-btn sbas-reveal-1-btn"><?php esc_html_e( 'Show first letters', 'spelling-bee-auto-solver' ); ?></button>
					<button type="button" class="sbas-wn-rev-btn sbas-reveal-2-btn"><?php esc_html_e( 'Show two letters', 'spelling-bee-auto-solver' ); ?></button>
				</div>

				<div class="sbas-hints-first-letters">
					<?php
					foreach ( $letter_rows as $letter ) {
						if ( ! isset( $by_first_1[ $letter ] ) ) {
							continue;
						}
						$count        = $by_first_1[ $letter ];
						$letter_upper = mb_strtoupper( $letter );
						?>
						<div class="sbas-wn-letter-section sbas-letter-row hidden" data-letter="<?php echo esc_attr( $letter ); ?>">
							<div class="sbas-wn-letter-head"><?php echo esc_html( $letter_upper ); ?> <span class="sbas-wn-letter-count">× <?php echo absint( $count ); ?></span></div>
							<div class="sbas-wn-prefix-pills sbas-p2-wrap hidden">
								<?php
								$prefix_shown = 0;
								foreach ( $hints['by_first_2'] as $p2 => $c2 ) {
									if ( mb_substr( $p2, 0, 1 ) !== $letter ) {
										continue;
									}
									if ( $prefix_shown >= $prefix_limit ) {
										break;
									}
									$prefix_shown++;
									$p2_upper = mb_strtoupper( $p2 );
									$p3_data  = isset( $hints['two_to_three'][ $p2 ] ) ? $hints['two_to_three'][ $p2 ] : array();
									?>
									<div class="sbas-wn-short-hints-prefix">
										<button type="button" class="sbas-wn-pfx sbas-p2-btn" data-prefix="<?php echo esc_attr( $p2 ); ?>"><?php echo esc_html( $p2_upper ); ?> × <?php echo absint( $c2 ); ?></button>
										<div class="sbas-wn-p3-row sbas-p3-wrap" data-prefix="<?php echo esc_attr( $p2 ); ?>">
											<?php
											if ( ! empty( $p3_data ) ) {
												$chip_shown = 0;
												foreach ( $p3_data as $p3 => $c3 ) {
													if ( $chip_shown >= $prefix_limit ) {
														break;
													}
													$chip_shown++;
													echo '<span class="sbas-wn-p3-chip">' . esc_html( mb_strtoupper( $p3 ) ) . ' × ' . absint( $c3 ) . '</span>';
												}
											}
											?>
										</div>
									</div>
									<?php
								}
								?>
							</div>
						</div>
						<?php
					}
					?>
				</div>

				<?php if ( $hints_url ) { ?>
					<p class="sbas-wn-short-hints-more">
						<a href="<?php echo esc_url( $hints_url ); ?>" class="sbas-wn-show-btn sbas-wn-show-btn--outline"><?php echo esc_html( $link_text ); ?></a>
					</p>
				<?php } ?>
			</div>
		</div>
		<script>
		(function(){
			var wrap = document.getElementById('<?php echo esc_js( $wrap_id ); ?>');
			if (!wrap) return;
			var rev1btn = wrap.querySelector('.sbas-reveal-1-btn');
			var rev2btn = wrap.querySelector('.sbas-reveal-2-btn');
			var rows = wrap.querySelectorAll('.sbas-letter-row');
			if (rev1btn) rev1btn.addEventListener('click', function(){
				var show = this.classList.toggle('active');
				rows.forEach(function(r){ r.classList.toggle('hidden', !show); });
			});
			if (rev2btn) rev2btn.addEventListener('click', function(){
				var show = this.classList.toggle('active');
				rows.forEach(function(r){
					var w = r.querySelector('.sbas-p2-wrap');
					if (w) w.classList.toggle('hidden', !show);
				});
			});
			wrap.querySelectorAll('.sbas-p2-btn').forEach(function(btn){
				btn.addEventListener('click', function(){
					var prefix = this.getAttribute('data-prefix');
					var p3 = wrap.querySelector('.sbas-p3-wrap[data-prefix="' + prefix + '"]');
					if (p3) {
						p3.classList.toggle('open');
						this.classList.toggle('open');
					}
				});
			});
		})();
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Enqueue shared frontend assets.
	 */
	private function enqueue_frontend_assets() {
		sbas_enqueue_frontend_assets();
	}

	/**
	 * Render interactive circular hive letter inputs (WordlyNest solver).
	 *
	 * @param string   $center Center letter.
	 * @param string[] $outer  Six outer letters.
	 * @return string
	 */
	private function render_solver_hive_form( $center, $outer, $form_id = '' ) {
		$scale     = 1.5;
		$positions = array(
			array( 100, 25 ),
			array( 165, 62 ),
			array( 165, 138 ),
			array( 100, 175 ),
			array( 35, 138 ),
			array( 35, 62 ),
		);

		$out  = '<div class="sbas-wn-hive-wrap">';
		$out .= '<div class="sbas-wn-solver-hive-stage" style="position:relative;width:300px;height:300px;margin:0 auto;">';

		$svg = $this->render_circle_hive_svg( '', array( '', '', '', '', '', '' ), true );
		$svg = str_replace(
			'<svg ',
			'<svg style="display:block;position:absolute;left:0;top:0;width:300px;height:300px;pointer-events:none;" ',
			$svg
		);
		$out .= $svg;

		$out .= '<div class="sbas-wn-solver-input-layer" style="position:absolute;left:0;top:0;width:300px;height:300px;z-index:20;pointer-events:none;margin:0;padding:0;border:0;">';

		$out .= $this->render_solver_hive_input_html(
			100 * $scale,
			100 * $scale,
			52 * $scale,
			'sbas_center',
			$center !== '' ? strtoupper( $center ) : '',
			$form_id,
			array(
				'class'      => 'sbas-hive-input sbas-wn-solver-input sbas-wn-solver-input--center',
				'aria-label' => __( 'Center letter', 'spelling-bee-auto-solver' ),
				'tabindex'   => '1',
				'data-cell'  => '0',
			)
		);

		for ( $i = 0; $i < 6; $i++ ) {
			$val = isset( $outer[ $i ] ) ? $outer[ $i ] : '';
			if ( ! isset( $positions[ $i ] ) ) {
				continue;
			}
			$out .= $this->render_solver_hive_input_html(
				$positions[ $i ][0] * $scale,
				$positions[ $i ][1] * $scale,
				40 * $scale,
				'sbas_outer_' . $i,
				$val !== '' ? strtoupper( $val ) : '',
				$form_id,
				array(
					'class'      => 'sbas-hive-input sbas-wn-solver-input',
					'aria-label' => __( 'Outer letter', 'spelling-bee-auto-solver' ),
					'tabindex'   => (string) ( $i + 2 ),
					'data-cell'  => (string) ( $i + 1 ),
				)
			);
		}

		$out .= '</div></div></div>';
		return $out;
	}

	/**
	 * Render one hive letter input inside a positioned slot over the circular hive SVG.
	 *
	 * @param float  $left_px Center X in pixels (300px hive).
	 * @param float  $top_px  Center Y in pixels (300px hive).
	 * @param float  $size_px Slot size in pixels.
	 * @param string $name    Input name attribute.
	 * @param string $value   Input value.
	 * @param string $form_id Associated form id (inputs live outside the form element).
	 * @param array  $attrs   Extra attributes: class, aria-label, tabindex, data-cell.
	 * @return string
	 */
	private function render_solver_hive_input_html( $left_px, $top_px, $size_px, $name, $value, $form_id, array $attrs ) {
		$class = isset( $attrs['class'] ) ? $attrs['class'] : 'sbas-hive-input sbas-wn-solver-input';
		$slot_style = sprintf(
			'position:absolute;left:%spx;top:%spx;width:%spx;height:%spx;transform:translate(-50%%,-50%%);margin:0;padding:0;border:0;background:transparent;z-index:1;pointer-events:auto;display:block;box-sizing:border-box;',
			$left_px,
			$top_px,
			$size_px,
			$size_px
		);
		$input_style = 'display:block;width:100%;height:100%;margin:0;padding:0;border:0;background:transparent;box-sizing:border-box;text-align:center;text-transform:uppercase;font-size:17px;font-weight:600;color:#1a1800;outline:none;box-shadow:none;';

		$html  = '<div class="sbas-wn-solver-slot" style="' . esc_attr( $slot_style ) . '">';
		$html .= '<input type="text" inputmode="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" maxlength="1" class="' . esc_attr( $class ) . '" style="' . esc_attr( $input_style ) . '"';
		if ( $form_id !== '' ) {
			$html .= ' form="' . esc_attr( $form_id ) . '"';
		}
		if ( ! empty( $attrs['aria-label'] ) ) {
			$html .= ' aria-label="' . esc_attr( $attrs['aria-label'] ) . '"';
		}
		if ( ! empty( $attrs['tabindex'] ) ) {
			$html .= ' tabindex="' . esc_attr( $attrs['tabindex'] ) . '"';
		}
		if ( isset( $attrs['data-cell'] ) ) {
			$html .= ' data-sbas-cell="' . esc_attr( $attrs['data-cell'] ) . '"';
		}
		$html .= ' autocomplete="off" spellcheck="false" />';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render circular hive SVG (WordlyNest style).
	 *
	 * @param string   $center Center letter.
	 * @param string[] $outer  Outer letters.
	 * @return string
	 */
	private function render_circle_hive_svg( $center, $outer, $interactive = false ) {
		$secondary  = esc_attr( sbas_get_hex_border_color() );
		$dark       = esc_attr( sbas_get_text_color() );
		$background = esc_attr( sbas_get_background_color() );
		$positions  = array(
			array( 100, 25 ),
			array( 165, 62 ),
			array( 165, 138 ),
			array( 100, 175 ),
			array( 35, 138 ),
			array( 35, 62 ),
		);
		$svg_label  = $interactive
			? esc_attr__( 'Spelling Bee letter hive', 'spelling-bee-auto-solver' )
			: '';
		$svg_hidden = $interactive ? '' : ' aria-hidden="true"';
		$svg        = '<svg class="sbas-wn-hive-svg" viewBox="0 0 200 200" width="300" height="300"' . $svg_hidden;
		if ( $interactive ) {
			$svg .= ' role="img" aria-label="' . $svg_label . '"';
		}
		$svg .= '>';
		$svg .= '<circle cx="100" cy="100" r="75" fill="none" stroke="' . $secondary . '" stroke-width="5"/>';
		for ( $i = 0; $i < 6; $i++ ) {
			if ( ! isset( $positions[ $i ] ) ) {
				continue;
			}
			if ( ! $interactive && ( ! isset( $outer[ $i ] ) || $outer[ $i ] === '' ) ) {
				continue;
			}
			$cx = $positions[ $i ][0];
			$cy = $positions[ $i ][1];
			$svg .= '<circle class="sbas-wn-hive-outer-circle" cx="' . esc_attr( (string) $cx ) . '" cy="' . esc_attr( (string) $cy ) . '" r="20" fill="' . $background . '" stroke="' . $secondary . '" stroke-width="0.8"/>';
			if ( ! $interactive ) {
				$letter = strtoupper( $outer[ $i ] );
				$svg .= '<text class="sbas-wn-hive-outer-letter" x="' . esc_attr( (string) $cx ) . '" y="' . esc_attr( (string) ( $cy + 7 ) ) . '" text-anchor="middle" fill="' . $dark . '">' . esc_html( $letter ) . '</text>';
			}
		}
		$svg .= '<circle cx="100" cy="100" r="26" fill="' . $secondary . '" stroke="' . $secondary . '" stroke-width="1.5"/>';
		if ( ! $interactive && $center !== '' ) {
			$svg .= '<text class="sbas-wn-hive-center-letter" x="100" y="108" text-anchor="middle" fill="' . $dark . '">' . esc_html( strtoupper( $center ) ) . '</text>';
		}
		$svg .= '</svg>';
		return $svg;
	}

	/**
	 * Output distribution table body (WordlyNest markup).
	 *
	 * @param array $dist    Dist array keyed by prefix.
	 * @param int[] $lengths Column lengths.
	 */
	private function render_dist_table_body_wn( $dist, $lengths ) {
		$sum_by_len = array_fill_keys( $lengths, 0 );
		foreach ( $dist as $row => $cells ) {
			$row_sum = 0;
			echo '<tr><td>' . esc_html( mb_strtoupper( $row ) ) . '</td>';
			foreach ( $lengths as $l ) {
				$val = isset( $cells[ $l ] ) ? $cells[ $l ] : 0;
				$row_sum += $val;
				$sum_by_len[ $l ] += $val;
				echo '<td>' . ( $val ? absint( $val ) : '—' ) . '</td>';
			}
			echo '<td>' . absint( $row_sum ) . '</td></tr>';
		}
		echo '<tr><td>' . esc_html__( 'Sum', 'spelling-bee-auto-solver' ) . '</td>';
		foreach ( $lengths as $l ) {
			echo '<td>' . absint( $sum_by_len[ $l ] ) . '</td>';
		}
		echo '<td>' . absint( array_sum( $sum_by_len ) ) . '</td></tr>';
	}

	/**
	 * Wrap puzzle letters in word with highlight span for display.
	 *
	 * @param string $word       Lowercase word.
	 * @param array  $letter_set Puzzle letters (lowercase).
	 * @return string HTML (unescaped for inner spans; caller must not double-escape).
	 */
	private function format_word_with_letter_highlight( $word, $letter_set ) {
		if ( empty( $word ) ) {
			return esc_html( $word );
		}
		$set = array_flip( $letter_set );
		$chars = preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY );
		$out   = '';
		foreach ( $chars as $c ) {
			if ( isset( $set[ $c ] ) ) {
				$out .= '<span class="sbas-puzzle-letter">' . esc_html( $c ) . '</span>';
			} else {
				$out .= esc_html( $c );
			}
		}
		return $out;
	}
}