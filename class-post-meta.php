<?php
/**
 * Post edit meta box for Spelling Bee solver data.
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SBAS_Post_Meta
 */
class SBAS_Post_Meta {

	const NONCE_ACTION = 'sbas_post_meta';
	const NONCE_NAME   = 'sbas_post_meta_nonce';

	/**
	 * @var SBAS_Generator
	 */
	private $generator;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->generator = new SBAS_Generator();
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_notices', array( $this, 'show_meta_error_notice' ) );
	}

	/**
	 * Show validation error notice after failed meta save.
	 */
	public function show_meta_error_notice() {
		$screen = get_current_screen();
		if ( ! $screen || $screen->id !== 'post' ) {
			return;
		}
		if ( ! isset( $_GET['sbas_meta_error'] ) ) {
			return;
		}
		$message = sanitize_text_field( wp_unslash( $_GET['sbas_meta_error'] ) );
		if ( $message === '' ) {
			return;
		}
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Register meta box for posts.
	 */
	public function add_meta_box() {
		add_meta_box(
			'sbas_solver_data',
			__( 'Spelling Bee Solver Data', 'spelling-bee-auto-solver' ),
			array( $this, 'render_meta_box' ),
			'post',
			'normal',
			'high'
		);
	}

	/**
	 * Enqueue styles on post edit screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_styles( $hook_suffix ) {
		if ( $hook_suffix !== 'post.php' && $hook_suffix !== 'post-new.php' ) {
			return;
		}
		wp_enqueue_style(
			'sbas-admin',
			SBAS_PLUGIN_URL . 'assets/css/style.css',
			array(),
			SBAS_VERSION
		);
	}

	/**
	 * Render meta box content.
	 *
	 * @param \WP_Post $post Current post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$letter_set  = get_post_meta( $post->ID, 'letter_set', true );
		$center      = get_post_meta( $post->ID, 'center_letter', true );
		$pangrams    = get_post_meta( $post->ID, 'pangrams', true );
		$valid_words = get_post_meta( $post->ID, 'valid_words', true );
		$sbas_date   = get_post_meta( $post->ID, 'sbas_date', true );

		$letters_value  = is_array( $letter_set ) ? implode( ', ', $letter_set ) : '';
		$center_value   = is_string( $center ) ? $center : '';
		$pangrams_value = is_array( $pangrams ) ? implode( "\n", $pangrams ) : '';
		$answers_value  = is_array( $valid_words ) ? implode( "\n", $valid_words ) : '';
		$date_value     = is_string( $sbas_date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $sbas_date ) ? $sbas_date : wp_date( 'Y-m-d', current_time( 'timestamp' ) );
		?>
		<div class="sbas-meta-box">
			<p class="sbas-meta-desc"><?php esc_html_e( 'Enter the puzzle letters, pangrams, and answers. The frontend shortcodes read this data from the post.', 'spelling-bee-auto-solver' ); ?></p>
			<table class="form-table sbas-meta-table">
				<tr>
					<th scope="row"><label for="sbas_meta_letters"><?php esc_html_e( '7 Letters (comma separated)', 'spelling-bee-auto-solver' ); ?></label></th>
					<td><input type="text" id="sbas_meta_letters" name="sbas_meta_letters" value="<?php echo esc_attr( $letters_value ); ?>" class="regular-text" placeholder="a, b, c, d, e, f, g" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="sbas_meta_center"><?php esc_html_e( 'Center Letter', 'spelling-bee-auto-solver' ); ?></label></th>
					<td><input type="text" id="sbas_meta_center" name="sbas_meta_center" value="<?php echo esc_attr( $center_value ); ?>" maxlength="1" size="2" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="sbas_meta_date"><?php esc_html_e( 'Puzzle Date', 'spelling-bee-auto-solver' ); ?></label></th>
					<td><input type="date" id="sbas_meta_date" name="sbas_meta_date" value="<?php echo esc_attr( $date_value ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="sbas_meta_pangrams"><?php esc_html_e( 'Pangrams (one per line)', 'spelling-bee-auto-solver' ); ?></label></th>
					<td><textarea id="sbas_meta_pangrams" name="sbas_meta_pangrams" rows="3" class="large-text"><?php echo esc_textarea( $pangrams_value ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><label for="sbas_meta_words"><?php esc_html_e( 'Answers (one per line)', 'spelling-bee-auto-solver' ); ?></label></th>
					<td><textarea id="sbas_meta_words" name="sbas_meta_words" rows="12" class="large-text code"><?php echo esc_textarea( $answers_value ); ?></textarea></td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Save meta box data.
	 *
	 * @param int     $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public function save_meta( $post_id, $post ) {
		if ( $post->post_type !== 'post' ) {
			return;
		}
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$letters  = isset( $_POST['sbas_meta_letters'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sbas_meta_letters'] ) ) : '';
		$center   = isset( $_POST['sbas_meta_center'] ) ? sanitize_text_field( wp_unslash( $_POST['sbas_meta_center'] ) ) : '';
		$pangrams = isset( $_POST['sbas_meta_pangrams'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sbas_meta_pangrams'] ) ) : '';
		$words    = isset( $_POST['sbas_meta_words'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sbas_meta_words'] ) ) : '';
		$date     = isset( $_POST['sbas_meta_date'] ) ? sanitize_text_field( wp_unslash( $_POST['sbas_meta_date'] ) ) : wp_date( 'Y-m-d', current_time( 'timestamp' ) );

		if ( $letters === '' && $center === '' && $pangrams === '' && $words === '' ) {
			delete_post_meta( $post_id, 'letter_set' );
			delete_post_meta( $post_id, 'center_letter' );
			delete_post_meta( $post_id, 'pangrams' );
			delete_post_meta( $post_id, 'valid_words' );
			delete_post_meta( $post_id, 'max_score' );
			delete_post_meta( $post_id, 'total_words' );
			delete_post_meta( $post_id, 'pangram_count' );
			delete_post_meta( $post_id, 'scoring_breakdown' );
			delete_post_meta( $post_id, 'sbas_date' );
			return;
		}

		$result = $this->generator->update_solver_meta( $post_id, array(
			'letters'       => $letters,
			'center_letter' => $center,
			'pangrams_raw'  => $pangrams,
			'words_raw'     => $words,
			'date'          => $date,
		) );

		if ( ! $result['success'] ) {
			add_filter( 'redirect_post_location', function ( $loc ) use ( $result ) {
				return add_query_arg( 'sbas_meta_error', rawurlencode( $result['error'] ), $loc );
			} );
		}
	}
}
