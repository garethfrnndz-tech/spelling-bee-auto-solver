<?php
/**
 * Frontend display for Spelling Bee solver posts.
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SBAS_Frontend
 */
class SBAS_Frontend {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'the_content', array( $this, 'append_solver_content' ), 15 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Check if current post is a Spelling Bee solver post.
	 *
	 * @param int|null $post_id Post ID.
	 * @return bool
	 */
	private function is_solver_post( $post_id = null ) {
		if ( $post_id === null ) {
			$post_id = get_the_ID();
		}
		if ( ! $post_id ) {
			return false;
		}
		$center = get_post_meta( $post_id, 'center_letter', true );
		return $center !== '' && strlen( $center ) === 1;
	}

	/**
	 * Enqueue frontend CSS on single post when solver data present.
	 */
	public function enqueue_assets() {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		if ( ! $this->is_solver_post() ) {
			return;
		}
		sbas_enqueue_frontend_assets();
	}

	/**
	 * Append solver layout to post content.
	 * Disabled: single post shows only post content/shortcodes; no auto-appended solver block.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function append_solver_content( $content ) {
		return $content;
	}
}
