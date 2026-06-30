<?php
/**
 * Puzzle data parsing and validation for Spelling Bee solver.
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SBAS_Generator
 */
class SBAS_Generator {

	/**
	 * @var SBAS_Scoring
	 */
	private $scoring;

	/**
	 * @var SBAS_Dictionary_API
	 */
	private $dictionary_api;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->scoring        = new SBAS_Scoring();
		$this->dictionary_api = new SBAS_Dictionary_API();
	}

	/**
	 * Parse and validate 7 letters from comma-separated input.
	 *
	 * @param string $input Raw input.
	 * @param string $center Center letter.
	 * @return array{ success: bool, letters: string[], error: string }
	 */
	public function parse_letters( $input, $center ) {
		$center = strtolower( trim( $center ) );
		$raw    = array_map( 'trim', explode( ',', $input ) );
		$letters = array();
		foreach ( $raw as $part ) {
			$part = preg_replace( '/[^a-z]/i', '', $part );
			if ( $part !== '' ) {
				$letters[] = strtolower( $part );
			}
		}
		$letters = array_unique( $letters );
		if ( count( $letters ) !== 7 ) {
			return array(
				'success' => false,
				'letters' => array(),
				'error'   => __( 'Exactly 7 unique letters are required.', 'spelling-bee-auto-solver' ),
			);
		}
		foreach ( $letters as $l ) {
			if ( strlen( $l ) !== 1 ) {
				return array(
					'success' => false,
					'letters' => array(),
					'error'   => __( 'Each letter must be a single character.', 'spelling-bee-auto-solver' ),
				);
			}
		}
		$letter_set = array_flip( $letters );
		if ( $center === '' || ! isset( $letter_set[ $center ] ) ) {
			return array(
				'success' => false,
				'letters' => array(),
				'error'   => __( 'Center letter must be one of the 7 letters.', 'spelling-bee-auto-solver' ),
			);
		}
		return array(
			'success' => true,
			'letters' => array_values( $letters ),
			'error'   => '',
		);
	}

	/**
	 * Parse pangrams from textarea (one per line).
	 *
	 * @param string $input Raw textarea.
	 * @return string[]
	 */
	public function parse_pangrams( $input ) {
		$lines = preg_split( '/\r\n|\r|\n/', $input );
		$out   = array();
		foreach ( $lines as $line ) {
			$line = strtolower( trim( $line ) );
			if ( $line !== '' ) {
				$out[] = $line;
			}
		}
		return array_unique( $out );
	}

	/**
	 * Parse and validate word list; return only valid words.
	 *
	 * @param string   $input      One word per line.
	 * @param string[] $letter_set All 7 letters.
	 * @param string   $center     Center letter.
	 * @return string[] Valid lowercase words, no duplicates.
	 */
	public function parse_and_validate_words( $input, $letter_set, $center ) {
		$allowed = array_flip( $letter_set );
		$lines   = preg_split( '/\r\n|\r|\n/', $input );
		$seen    = array();
		$valid   = array();
		$min_len = SBAS_Scoring::MIN_WORD_LENGTH;

		foreach ( $lines as $line ) {
			$word = strtolower( trim( $line ) );
			if ( $word === '' || isset( $seen[ $word ] ) ) {
				continue;
			}
			if ( strlen( $word ) < $min_len ) {
				continue;
			}
			if ( ! isset( $allowed[ $center ] ) ) {
				continue;
			}
			$has_center = false;
			$only_allowed = true;
			for ( $i = 0; $i < strlen( $word ); $i++ ) {
				$ch = $word[ $i ];
				if ( $ch === $center ) {
					$has_center = true;
				}
				if ( ! isset( $allowed[ $ch ] ) ) {
					$only_allowed = false;
					break;
				}
			}
			if ( $has_center && $only_allowed ) {
				$seen[ $word ] = true;
				$valid[]       = $word;
			}
		}
		return array_values( $valid );
	}

	/**
	 * Parse input and build puzzle field array.
	 *
	 * @param array $args Keys: letters, center_letter, pangrams_raw, words_raw, date (Y-m-d, optional).
	 * @return array{ success: bool, error: string, date: string, data: array }
	 */
	public function build_puzzle_data( $args ) {
		$letters_result = $this->parse_letters(
			isset( $args['letters'] ) ? $args['letters'] : '',
			isset( $args['center_letter'] ) ? $args['center_letter'] : ''
		);
		if ( ! $letters_result['success'] ) {
			return array(
				'success' => false,
				'error'   => $letters_result['error'],
				'date'    => '',
				'data'    => array(),
			);
		}

		$letter_set  = $letters_result['letters'];
		$center      = strtolower( trim( $args['center_letter'] ) );
		$pangrams    = $this->parse_pangrams( isset( $args['pangrams_raw'] ) ? $args['pangrams_raw'] : '' );
		$valid_words = $this->parse_and_validate_words(
			isset( $args['words_raw'] ) ? $args['words_raw'] : '',
			$letter_set,
			$center
		);

		$breakdown   = $this->scoring->build_scoring_breakdown( $valid_words, $pangrams );
		$date        = isset( $args['date'] ) ? sanitize_text_field( $args['date'] ) : '';
		$date        = SBAS_Puzzle_Storage::resolve_date( $date !== '' ? $date : 'today' );

		$data = array(
			'letter_set'        => $letter_set,
			'center_letter'     => $center,
			'pangrams'          => $pangrams,
			'valid_words'       => $valid_words,
			'max_score'         => $breakdown['max_score'],
			'total_words'       => $breakdown['total'],
			'pangram_count'     => count( $pangrams ),
			'scoring_breakdown' => $breakdown,
			'sbas_date'         => $date,
		);

		return array(
			'success' => true,
			'error'   => '',
			'date'    => $date,
			'data'    => $data,
		);
	}

	/**
	 * Fetch and attach definition/synonym arrays for all puzzle words.
	 *
	 * @param array $data Puzzle field array.
	 * @return array
	 */
	public function attach_dictionary_data( array $data ) {
		$words = array();
		if ( ! empty( $data['pangrams'] ) && is_array( $data['pangrams'] ) ) {
			$words = array_merge( $words, $data['pangrams'] );
		}
		if ( ! empty( $data['valid_words'] ) && is_array( $data['valid_words'] ) ) {
			$words = array_merge( $words, $data['valid_words'] );
		}

		$words = array_values( array_unique( array_filter( array_map( 'strtolower', $words ) ) ) );
		if ( empty( $words ) ) {
			return $data;
		}

		$existing_defs = ( isset( $data['sbas_definitions'] ) && is_array( $data['sbas_definitions'] ) ) ? $data['sbas_definitions'] : array();
		$existing_syns = ( isset( $data['sbas_synonyms'] ) && is_array( $data['sbas_synonyms'] ) ) ? $data['sbas_synonyms'] : array();
		$to_fetch      = array();

		foreach ( $words as $word ) {
			if ( empty( $existing_defs[ $word ] ) ) {
				$to_fetch[] = $word;
			}
		}

		if ( empty( $to_fetch ) ) {
			$data['sbas_definitions'] = $existing_defs;
			$data['sbas_synonyms']    = $existing_syns;
			return $data;
		}

		$fetched = $this->dictionary_api->fetch_words_bulk( $to_fetch );
		$data['sbas_definitions'] = array_merge( $existing_defs, $fetched['definitions'] );
		$data['sbas_synonyms']    = array_merge( $existing_syns, $fetched['synonyms'] );

		return $data;
	}

	/**
	 * Save puzzle to plugin storage (no WordPress post).
	 *
	 * @param array $args Keys: letters, center_letter, pangrams_raw, words_raw, date.
	 * @return array{ success: bool, error: string, date: string }
	 */
	public function save_puzzle( $args ) {
		$built = $this->build_puzzle_data( $args );
		if ( ! $built['success'] ) {
			return array(
				'success' => false,
				'error'   => $built['error'],
				'date'    => '',
			);
		}

		if ( ! SBAS_Puzzle_Storage::is_allowed_save_date( $built['date'] ) ) {
			return array(
				'success' => false,
				'error'   => __( 'That puzzle date cannot be saved. Choose today, yesterday, or an allowed date from the list.', 'spelling-bee-auto-solver' ),
				'date'    => $built['date'],
			);
		}

		$saved = SBAS_Puzzle_Storage::save( $built['date'], $built['data'] );
		if ( ! $saved ) {
			return array(
				'success' => false,
				'error'   => __( 'Could not save puzzle data. Please try again.', 'spelling-bee-auto-solver' ),
				'date'    => $built['date'],
			);
		}

		if ( apply_filters( 'sbas_schedule_dictionary_fetch_on_save', true ) ) {
			wp_schedule_single_event( time() + 5, 'sbas_fetch_puzzle_dictionary', array( $built['date'] ) );
		}

		if ( apply_filters( 'sbas_fetch_dictionary_on_save', false ) ) {
			sbas_fetch_puzzle_dictionary( $built['date'] );
		}

		return array(
			'success' => true,
			'error'   => '',
			'date'    => $built['date'],
		);
	}

	/**
	 * Save puzzle letters, pangrams, and answers on an existing post.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args    Keys: letters, center_letter, pangrams_raw, words_raw, date (Y-m-d, optional).
	 * @return array{ success: bool, error: string }
	 */
	public function update_solver_meta( $post_id, $args ) {
		$built = $this->build_puzzle_data( $args );
		if ( ! $built['success'] ) {
			return array( 'success' => false, 'error' => $built['error'] );
		}

		foreach ( $built['data'] as $key => $value ) {
			update_post_meta( $post_id, $key, $value );
		}

		if ( apply_filters( 'sbas_schedule_dictionary_fetch_on_save', true ) && ! empty( $built['date'] ) ) {
			wp_schedule_single_event( time() + 5, 'sbas_fetch_puzzle_dictionary', array( $built['date'] ) );
		}

		return array( 'success' => true, 'error' => '' );
	}
}
