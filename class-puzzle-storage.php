<?php
/**
 * Store puzzle data by date (today / yesterday) without WordPress posts.
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SBAS_Puzzle_Storage
 */
class SBAS_Puzzle_Storage {

	const OPTION_KEY         = 'sbas_puzzles';
	const VERSION_OPTION_KEY = 'sbas_puzzles_version';
	const SYNC_DATE_KEY      = 'sbas_puzzles_sync_date';
	const DEFAULT_RETENTION_DAYS = 30;

	/**
	 * Site timezone "today" as YYYY-MM-DD.
	 *
	 * @return string
	 */
	public static function get_today() {
		return wp_date( 'Y-m-d', current_time( 'timestamp' ) );
	}

	/**
	 * Site timezone "yesterday" as YYYY-MM-DD.
	 *
	 * @return string
	 */
	public static function get_yesterday() {
		return wp_date( 'Y-m-d', strtotime( '-1 day', current_time( 'timestamp' ) ) );
	}

	/**
	 * Site timezone two days ago as YYYY-MM-DD.
	 *
	 * @return string
	 */
	public static function get_day_before_yesterday() {
		return wp_date( 'Y-m-d', strtotime( '-2 days', current_time( 'timestamp' ) ) );
	}

	/**
	 * Dates the admin may load or save (today, yesterday, day before, plus any already stored).
	 *
	 * @return string[]
	 */
	/**
	 * How many days of puzzle history to keep in storage.
	 *
	 * @return int
	 */
	public static function get_retention_days() {
		$days = (int) apply_filters( 'sbas_puzzle_retention_days', self::DEFAULT_RETENTION_DAYS );
		return max( 2, $days );
	}

	/**
	 * How many past calendar days may be chosen when saving in admin.
	 *
	 * @return int
	 */
	public static function get_save_window_days() {
		$days = (int) apply_filters( 'sbas_puzzle_save_window_days', self::DEFAULT_RETENTION_DAYS );
		return max( 2, $days );
	}

	public static function get_allowed_save_dates() {
		$allowed = array();
		$window  = self::get_save_window_days();

		for ( $i = 0; $i < $window; $i++ ) {
			$allowed[] = wp_date( 'Y-m-d', strtotime( '-' . $i . ' days', current_time( 'timestamp' ) ) );
		}

		foreach ( self::get_ranked_dates() as $stored_date ) {
			if ( ! in_array( $stored_date, $allowed, true ) ) {
				$allowed[] = $stored_date;
			}
		}

		rsort( $allowed, SORT_STRING );
		return array_values( array_unique( $allowed ) );
	}

	/**
	 * Whether a puzzle date may be saved from the admin form.
	 *
	 * @param string $date Raw or YYYY-MM-DD date.
	 * @return bool
	 */
	public static function is_allowed_save_date( $date ) {
		$resolved = self::resolve_date( $date );
		if ( $resolved === '' ) {
			return false;
		}
		return in_array( $resolved, self::get_allowed_save_dates(), true );
	}

	/**
	 * Clear cached puzzle option data so the next read is fresh.
	 */
	public static function flush_cache() {
		wp_cache_delete( self::OPTION_KEY, 'options' );
		SBAS_Puzzle_Runtime::clear();
	}

	/**
	 * Bump cache version used to bust front-end asset caches after saves.
	 *
	 * @return int
	 */
	public static function bump_version() {
		$version = (int) get_option( self::VERSION_OPTION_KEY, 0 );
		$version++;
		update_option( self::VERSION_OPTION_KEY, $version, false );
		return $version;
	}

	/**
	 * Resolve today, yesterday, or YYYY-MM-DD to a normalized date string.
	 *
	 * @param string $date Raw date input.
	 * @return string YYYY-MM-DD or empty if invalid.
	 */
	public static function resolve_date( $date ) {
		$date = strtolower( trim( (string) $date ) );
		if ( $date === '' || $date === 'today' ) {
			return self::get_today();
		}
		if ( $date === 'yesterday' ) {
			return self::get_yesterday();
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return $date;
		}
		return '';
	}

	/**
	 * Puzzle dates in storage, newest first.
	 *
	 * @return string[]
	 */
	public static function get_ranked_dates() {
		$puzzles = self::get_all();
		if ( empty( $puzzles ) ) {
			return array();
		}
		$dates = array_keys( $puzzles );
		rsort( $dates, SORT_STRING );
		return $dates;
	}

	/**
	 * Attach sbas_date to a puzzle row.
	 *
	 * @param array  $puzzle Puzzle data.
	 * @param string $date   Date key.
	 * @return array|null
	 */
	private static function with_date( array $puzzle, $date ) {
		if ( ! is_array( $puzzle ) || empty( $puzzle['center_letter'] ) ) {
			return null;
		}
		$puzzle['sbas_date'] = $date;
		return $puzzle;
	}

	/**
	 * Drop puzzles older than the retention window (keeps date-keyed storage tidy).
	 *
	 * @param array<string, array> $puzzles All puzzles.
	 * @return array<string, array>
	 */
	private static function prune_retention( array $puzzles ) {
		$days   = self::get_retention_days();
		$cutoff = wp_date( 'Y-m-d', strtotime( '-' . $days . ' days', current_time( 'timestamp' ) ) );
		$pruned = array();

		foreach ( $puzzles as $date => $data ) {
			if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				continue;
			}
			if ( $date >= $cutoff && is_array( $data ) ) {
				$pruned[ $date ] = $data;
			}
		}

		return $pruned;
	}

	/**
	 * When the site calendar day changes, re-prune old puzzle dates.
	 */
	public static function maybe_sync_calendar() {
		$today = self::get_today();
		$last  = get_option( self::SYNC_DATE_KEY, '' );
		if ( $last === $today ) {
			return;
		}

		self::flush_cache();
		$puzzles = get_option( self::OPTION_KEY, array() );
		$puzzles = is_array( $puzzles ) ? $puzzles : array();
		$pruned  = self::prune_retention( $puzzles );

		update_option( self::OPTION_KEY, $pruned, false );
		update_option( self::SYNC_DATE_KEY, $today, false );
		self::bump_version();
		self::flush_cache();

		if ( function_exists( 'sbas_purge_frontend_caches' ) ) {
			sbas_purge_frontend_caches();
		}
	}

	/**
	 * Resolve "today" or "yesterday" to the puzzle that should display in that slot.
	 *
	 * If today's calendar date has no puzzle yet, the newest saved puzzle fills the today slot
	 * and the second-newest fills yesterday (e.g. on 06/12 with no new entry: 06/11 = today, 06/10 = yesterday).
	 *
	 * @param string $slot today or yesterday.
	 * @return array|null
	 */
	public static function get_slot( $slot ) {
		self::maybe_sync_calendar();

		$slot = strtolower( trim( (string) $slot ) );
		if ( $slot !== 'today' && $slot !== 'yesterday' ) {
			return null;
		}

		$puzzles            = self::get_all();
		$dates              = self::get_ranked_dates();
		$calendar_today     = self::get_today();
		$calendar_yesterday = self::get_yesterday();

		if ( empty( $dates ) ) {
			return null;
		}

		if ( $slot === 'today' ) {
			if ( isset( $puzzles[ $calendar_today ] ) ) {
				return self::with_date( $puzzles[ $calendar_today ], $calendar_today );
			}
			return self::with_date( $puzzles[ $dates[0] ], $dates[0] );
		}

		$today_puzzle = self::get_slot( 'today' );
		$today_date   = ( $today_puzzle && ! empty( $today_puzzle['sbas_date'] ) ) ? $today_puzzle['sbas_date'] : '';

		if ( isset( $puzzles[ $calendar_yesterday ] ) && $calendar_yesterday !== $today_date ) {
			return self::with_date( $puzzles[ $calendar_yesterday ], $calendar_yesterday );
		}

		foreach ( $dates as $date ) {
			if ( $date === $today_date ) {
				continue;
			}
			return self::with_date( $puzzles[ $date ], $date );
		}

		return null;
	}

	/**
	 * Most recent puzzle for the today display slot.
	 *
	 * @return array|null
	 */
	public static function get_latest() {
		return self::get_slot( 'today' );
	}

	/**
	 * Get all stored puzzles keyed by date (YYYY-MM-DD).
	 *
	 * @return array<string, array>
	 */
	public static function get_all() {
		wp_cache_delete( self::OPTION_KEY, 'options' );
		$puzzles = get_option( self::OPTION_KEY, array() );
		return is_array( $puzzles ) ? $puzzles : array();
	}

	/**
	 * Get puzzle stored under an exact date key (no today/yesterday slot fallback).
	 *
	 * @param string $date YYYY-MM-DD.
	 * @return array|null
	 */
	public static function get_by_key( $date ) {
		self::maybe_sync_calendar();

		$resolved = self::resolve_date( $date );
		if ( $resolved === '' || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $resolved ) ) {
			return null;
		}

		$puzzles = self::get_all();
		if ( ! isset( $puzzles[ $resolved ] ) || ! is_array( $puzzles[ $resolved ] ) ) {
			return null;
		}

		return self::with_date( $puzzles[ $resolved ], $resolved );
	}

	/**
	 * Get puzzle data for a date from plugin storage.
	 *
	 * @param string $date today, yesterday, or YYYY-MM-DD.
	 * @return array|null
	 */
	public static function get( $date ) {
		$raw = strtolower( trim( (string) $date ) );
		if ( $raw === '' || $raw === 'today' ) {
			return self::get_slot( 'today' );
		}
		if ( $raw === 'yesterday' ) {
			return self::get_slot( 'yesterday' );
		}

		self::maybe_sync_calendar();

		$resolved = self::resolve_date( $date );
		if ( $resolved === '' ) {
			return null;
		}
		$puzzles = self::get_all();
		if ( ! isset( $puzzles[ $resolved ] ) || ! is_array( $puzzles[ $resolved ] ) ) {
			return null;
		}
		return self::with_date( $puzzles[ $resolved ], $resolved );
	}

	/**
	 * Save puzzle data for a date key (YYYY-MM-DD).
	 *
	 * @param string $date   YYYY-MM-DD.
	 * @param array  $puzzle Puzzle field array.
	 * @return bool
	 */
	public static function save( $date, array $puzzle ) {
		$resolved = self::resolve_date( $date );
		if ( $resolved === '' ) {
			return false;
		}

		self::flush_cache();

		$puzzles = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $puzzles ) ) {
			$puzzles = array();
		}

		$puzzle['sbas_date']  = $resolved;
		$puzzle['updated_at'] = time();
		$puzzles[ $resolved ] = $puzzle;

		$pruned = self::prune_retention( $puzzles );

		update_option( self::OPTION_KEY, $pruned, false );
		update_option( self::SYNC_DATE_KEY, self::get_today(), false );
		self::bump_version();
		self::flush_cache();
		if ( function_exists( 'sbas_purge_frontend_caches' ) ) {
			sbas_purge_frontend_caches();
		}
		return true;
	}

	/**
	 * Compact puzzle row for date-wise lists.
	 *
	 * @param array  $puzzle Puzzle data.
	 * @param string $date   Date key.
	 * @return array<string, mixed>
	 */
	public static function summarize_row( array $puzzle, $date ) {
		$letters = '';
		if ( ! empty( $puzzle['letter_set'] ) && is_array( $puzzle['letter_set'] ) ) {
			$letters = strtoupper( implode( '', $puzzle['letter_set'] ) );
		}

		$ts = strtotime( $date . ' 12:00:00' );

		return array(
			'date'          => $date,
			'label'         => $ts ? wp_date( 'l, F j, Y', $ts ) : $date,
			'letters'       => $letters,
			'center'        => isset( $puzzle['center_letter'] ) ? (string) $puzzle['center_letter'] : '',
			'total_words'   => isset( $puzzle['total_words'] ) ? (int) $puzzle['total_words'] : 0,
			'pangram_count' => isset( $puzzle['pangram_count'] ) ? (int) $puzzle['pangram_count'] : 0,
			'max_score'     => isset( $puzzle['max_score'] ) ? (int) $puzzle['max_score'] : 0,
		);
	}

	/**
	 * Saved puzzle summaries for admin lists (newest first).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_saved_summaries() {
		$rows = array();
		foreach ( self::get_ranked_dates() as $date ) {
			$puzzle = self::get_by_key( $date );
			if ( ! $puzzle ) {
				continue;
			}
			$rows[] = self::summarize_row( $puzzle, $date );
		}
		return $rows;
	}

	/**
	 * Merge extra fields into one stored puzzle without replacing the whole record.
	 *
	 * @param string $date   YYYY-MM-DD.
	 * @param array  $fields Fields to merge.
	 * @return bool
	 */
	public static function update_fields( $date, array $fields ) {
		$resolved = self::resolve_date( $date );
		if ( $resolved === '' || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $resolved ) ) {
			return false;
		}

		self::flush_cache();
		$puzzles = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $puzzles ) || ! isset( $puzzles[ $resolved ] ) || ! is_array( $puzzles[ $resolved ] ) ) {
			return false;
		}

		foreach ( $fields as $key => $value ) {
			$puzzles[ $resolved ][ $key ] = $value;
		}
		$puzzles[ $resolved ]['updated_at'] = time();

		update_option( self::OPTION_KEY, $puzzles, false );
		self::flush_cache();
		return true;
	}

	/**
	 * Form field values for the admin editor.
	 *
	 * @param string $date Puzzle date.
	 * @return array{ letters: string, center: string, pangrams: string, words: string, date: string }
	 */
	public static function get_form_values( $date ) {
		$resolved = self::resolve_date( $date );
		if ( $resolved === '' ) {
			$resolved = self::get_today();
		}

		$data = self::get_by_key( $resolved );
		if ( ! $data ) {
			return array(
				'letters'  => '',
				'center'   => '',
				'pangrams' => '',
				'words'    => '',
				'date'     => $resolved,
			);
		}

		return array(
			'letters'  => is_array( $data['letter_set'] ) ? implode( ', ', $data['letter_set'] ) : '',
			'center'   => is_string( $data['center_letter'] ) ? $data['center_letter'] : '',
			'pangrams' => is_array( $data['pangrams'] ) ? implode( "\n", $data['pangrams'] ) : '',
			'words'    => is_array( $data['valid_words'] ) ? implode( "\n", $data['valid_words'] ) : '',
			'date'     => $resolved,
		);
	}
}

/**
 * Runtime bridge so shortcodes can read option-stored puzzle data via get_post_meta().
 */
class SBAS_Puzzle_Runtime {

	const FAKE_POST_ID = 2147483000;

	/**
	 * @var array<string, mixed>
	 */
	private static $meta = array();

	/**
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Register metadata filter for the fake post ID.
	 */
	public static function init() {
		if ( self::$active ) {
			return;
		}
		add_filter( 'get_post_metadata', array( __CLASS__, 'filter_post_meta' ), 10, 4 );
		self::$active = true;
	}

	/**
	 * Load puzzle fields for shortcode rendering.
	 *
	 * @param array $puzzle Puzzle data array.
	 */
	public static function bootstrap( array $puzzle ) {
		self::init();
		self::$meta = $puzzle;

		$cache = array();
		foreach ( $puzzle as $key => $value ) {
			$cache[ $key ] = array( $value );
		}
		wp_cache_set( self::FAKE_POST_ID, $cache, 'post_meta' );
	}

	/**
	 * All runtime puzzle fields.
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		return self::$meta;
	}

	/**
	 * Get one puzzle field from runtime storage.
	 *
	 * @param string $key Meta key.
	 * @return mixed|null
	 */
	public static function get( $key ) {
		return array_key_exists( $key, self::$meta ) ? self::$meta[ $key ] : null;
	}

	/**
	 * Clear runtime puzzle context.
	 */
	public static function clear() {
		self::$meta = array();
		wp_cache_delete( self::FAKE_POST_ID, 'post_meta' );
	}

	/**
	 * Minimal WP_Post used while rendering option-stored puzzles.
	 *
	 * @return \WP_Post
	 */
	public static function fake_post() {
		$date = isset( self::$meta['sbas_date'] ) ? self::$meta['sbas_date'] : wp_date( 'Y-m-d' );
		$ts   = strtotime( $date . ' 12:00:00' );
		if ( ! $ts ) {
			$ts = current_time( 'timestamp' );
		}
		$post_date = wp_date( 'Y-m-d H:i:s', $ts );
		return new WP_Post( (object) array(
			'ID'             => self::FAKE_POST_ID,
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'post_title'     => '',
			'post_name'      => '',
			'post_date'      => $post_date,
			'post_date_gmt'  => get_gmt_from_date( $post_date ),
		) );
	}

	/**
	 * Serve puzzle meta for the fake post ID.
	 *
	 * @param mixed  $value     Existing value.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Single value flag.
	 * @return mixed
	 */
	public static function filter_post_meta( $value, $object_id, $meta_key, $single ) {
		if ( (int) $object_id !== self::FAKE_POST_ID ) {
			return $value;
		}
		if ( $meta_key === '' ) {
			$all = array();
			foreach ( self::$meta as $key => $meta_value ) {
				$all[ $key ] = array( $meta_value );
			}
			return $all;
		}
		if ( ! array_key_exists( $meta_key, self::$meta ) ) {
			return null;
		}
		$meta_value = self::$meta[ $meta_key ];
		return $single ? $meta_value : array( $meta_value );
	}
}
