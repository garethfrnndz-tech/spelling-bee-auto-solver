<?php
/**
 * Scoring logic for Spelling Bee words.
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SBAS_Scoring
 */
class SBAS_Scoring {

	/**
	 * Score for a 4-letter word.
	 */
	const SCORE_FOUR_LETTER = 1;

	/**
	 * Bonus points for pangram.
	 */
	const PANGRAM_BONUS = 7;

	/**
	 * Minimum word length.
	 */
	const MIN_WORD_LENGTH = 4;

	/**
	 * Get score for a single word.
	 *
	 * @param string $word    Lowercase word.
	 * @param bool   $is_pangram Whether word is a pangram.
	 * @return int
	 */
	public function get_word_score( $word, $is_pangram = false ) {
		$len = strlen( $word );
		if ( $len < self::MIN_WORD_LENGTH ) {
			return 0;
		}
		$base = ( $len === 4 ) ? self::SCORE_FOUR_LETTER : $len;
		if ( $is_pangram ) {
			$base += self::PANGRAM_BONUS;
		}
		return $base;
	}

	/**
	 * Get ranking tier label from progress percentage.
	 *
	 * @param float $progress 0–100.
	 * @return string
	 */
	public function get_rank_label( $progress ) {
		$p = (float) $progress;
		if ( $p <= 0 ) {
			return 'Beginner';
		}
		if ( $p < 16 ) {
			return 'Good Start';
		}
		if ( $p < 41 ) {
			return 'Solid';
		}
		if ( $p < 71 ) {
			return 'Great';
		}
		if ( $p < 100 ) {
			return 'Amazing';
		}
		return 'Genius';
	}

	/**
	 * Calculate progress percentage.
	 *
	 * @param int|float $user_score User's score.
	 * @param int|float $max_score  Maximum possible score.
	 * @return float 0–100.
	 */
	public function get_progress_percent( $user_score, $max_score ) {
		$max_score = (float) $max_score;
		if ( $max_score <= 0 ) {
			return 0.0;
		}
		$user_score = max( 0, (float) $user_score );
		$p         = ( $user_score / $max_score ) * 100;
		return min( 100.0, round( $p, 2 ) );
	}

	/**
	 * Build scoring breakdown: words grouped by length with scores.
	 *
	 * @param array $valid_words List of lowercase words.
	 * @param array $pangrams    List of pangram words (lowercase).
	 * @return array{ total: int, max_score: int, by_length: array, word_scores: array }
	 */
	public function build_scoring_breakdown( $valid_words, $pangrams ) {
		$pangram_set = array_flip( array_map( 'strtolower', array_map( 'trim', $pangrams ) ) );
		$word_scores = array();
		$by_length   = array(
			4 => array( 'words' => array(), 'score' => 0 ),
			5 => array( 'words' => array(), 'score' => 0 ),
			6 => array( 'words' => array(), 'score' => 0 ),
			7 => array( 'words' => array(), 'score' => 0 ),
			8 => array( 'words' => array(), 'score' => 0 ),
		);
		$max_score = 0;

		foreach ( $valid_words as $word ) {
			$word   = is_string( $word ) ? strtolower( trim( $word ) ) : '';
			$len    = strlen( $word );
			$is_pg  = isset( $pangram_set[ $word ] );
			$score  = $this->get_word_score( $word, $is_pg );
			$bucket = ( $len >= 8 ) ? 8 : ( ( $len >= 7 ) ? 7 : $len );
			if ( ! isset( $by_length[ $bucket ] ) ) {
				$by_length[ $bucket ] = array( 'words' => array(), 'score' => 0 );
			}
			$by_length[ $bucket ]['words'][] = $word;
			$by_length[ $bucket ]['score']  += $score;
			$word_scores[ $word ]            = $score;
			$max_score                      += $score;
		}

		return array(
			'total'       => count( $valid_words ),
			'max_score'  => $max_score,
			'by_length'  => $by_length,
			'word_scores' => $word_scores,
		);
	}
}
