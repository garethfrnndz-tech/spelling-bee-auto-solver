<?php
/**
 * Admin settings and puzzle data form for Spelling Bee Solver.
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SBAS_Admin
 */
class SBAS_Admin {

	const NONCE_ACTION = 'sbas_save_puzzle';
	const NONCE_NAME   = 'sbas_save_puzzle_nonce';

	/**
	 * @var SBAS_Generator
	 */
	private $generator;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->generator = new SBAS_Generator();
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_submit' ) );
		add_action( 'admin_init', array( $this, 'handle_fetch_definitions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register plugin settings (accent color).
	 */
	public function register_settings() {
		register_setting(
			'sbas_settings',
			'sbas_accent_color',
			array(
				'type'              => 'string',
				'default'           => defined( 'SBAS_ACCENT_COLOR_DEFAULT' ) ? SBAS_ACCENT_COLOR_DEFAULT : '#c99200',
				'sanitize_callback' => function( $value ) {
					$value = is_string( $value ) ? trim( $value ) : '';
					$sanitized = sbas_sanitize_hex_color( $value );
					return $sanitized !== '' ? $sanitized : ( defined( 'SBAS_ACCENT_COLOR_DEFAULT' ) ? SBAS_ACCENT_COLOR_DEFAULT : '#c99200' );
				},
			)
		);
		register_setting(
			'sbas_settings',
			'sbas_hex_border_color',
			array(
				'type'              => 'string',
				'default'           => defined( 'SBAS_HEX_BORDER_COLOR_DEFAULT' ) ? SBAS_HEX_BORDER_COLOR_DEFAULT : '#c99200',
				'sanitize_callback' => function( $value ) {
					$value = is_string( $value ) ? trim( $value ) : '';
					$sanitized = sbas_sanitize_hex_color( $value );
					return $sanitized !== '' ? $sanitized : ( defined( 'SBAS_HEX_BORDER_COLOR_DEFAULT' ) ? SBAS_HEX_BORDER_COLOR_DEFAULT : '#c99200' );
				},
			)
		);
		register_setting(
			'sbas_settings',
			'sbas_text_color',
			array(
				'type'              => 'string',
				'default'           => defined( 'SBAS_TEXT_COLOR' ) ? SBAS_TEXT_COLOR : '#1a1800',
				'sanitize_callback' => function( $value ) {
					$value = is_string( $value ) ? trim( $value ) : '';
					$sanitized = sbas_sanitize_hex_color( $value );
					return $sanitized !== '' ? $sanitized : ( defined( 'SBAS_TEXT_COLOR' ) ? SBAS_TEXT_COLOR : '#1a1800' );
				},
			)
		);
		register_setting(
			'sbas_settings',
			'sbas_background_color',
			array(
				'type'              => 'string',
				'default'           => defined( 'SBAS_BACKGROUND_COLOR_DEFAULT' ) ? SBAS_BACKGROUND_COLOR_DEFAULT : '#ffffff',
				'sanitize_callback' => function( $value ) {
					$value = is_string( $value ) ? trim( $value ) : '';
					$sanitized = sbas_sanitize_hex_color( $value );
					return $sanitized !== '' ? $sanitized : ( defined( 'SBAS_BACKGROUND_COLOR_DEFAULT' ) ? SBAS_BACKGROUND_COLOR_DEFAULT : '#ffffff' );
				},
			)
		);
		add_settings_section(
			'sbas_appearance',
			__( 'Appearance', 'spelling-bee-auto-solver' ),
			array( $this, 'render_appearance_section_callback' ),
			'spelling-bee-solver'
		);
		add_settings_field(
			'sbas_accent_color',
			__( 'Main color', 'spelling-bee-auto-solver' ),
			array( $this, 'render_accent_color_field' ),
			'spelling-bee-solver',
			'sbas_appearance',
			array( 'label_for' => 'sbas_accent_color' )
		);
		add_settings_field(
			'sbas_hex_border_color',
			__( 'Secondary color', 'spelling-bee-auto-solver' ),
			array( $this, 'render_hex_border_color_field' ),
			'spelling-bee-solver',
			'sbas_appearance',
			array( 'label_for' => 'sbas_hex_border_color' )
		);
		add_settings_field(
			'sbas_text_color',
			__( 'Text color', 'spelling-bee-auto-solver' ),
			array( $this, 'render_text_color_field' ),
			'spelling-bee-solver',
			'sbas_appearance',
			array( 'label_for' => 'sbas_text_color' )
		);
		add_settings_field(
			'sbas_background_color',
			__( 'Background color', 'spelling-bee-auto-solver' ),
			array( $this, 'render_background_color_field' ),
			'spelling-bee-solver',
			'sbas_appearance',
			array( 'label_for' => 'sbas_background_color' )
		);
		add_settings_section(
			'sbas_dictionary_section',
			__( 'Dictionary', 'spelling-bee-auto-solver' ),
			array( $this, 'render_dictionary_section_callback' ),
			'spelling-bee-solver'
		);
	}

	/**
	 * Section description for Dictionary (file-based; no form field).
	 */
	public function render_dictionary_section_callback() {
		$path = apply_filters( 'sbas_dictionary_file_path', SBAS_DICTIONARY_FILE );
		$path_display = str_replace( array( ABSPATH, '\\' ), array( '', '/' ), $path );
		echo '<p class="description">' . esc_html__( 'The dictionary is loaded from a file in the plugin. It is used to find "valid dictionary words not in today\'s official answers" (words that match the puzzle letters and center but are not in the official list).', 'spelling-bee-auto-solver' ) . '</p>';
		echo '<p class="description"><strong>' . esc_html__( 'File path:', 'spelling-bee-auto-solver' ) . '</strong> <code>' . esc_html( $path_display ) . '</code></p>';
		echo '<p class="description">' . esc_html__( 'Add one word per line. Lines starting with # are ignored. Edit or replace this file via FTP or your host file manager to use your own word list — no pasting in the admin, so large lists will not hang the server.', 'spelling-bee-auto-solver' ) . '</p>';
	}

	/**
	 * Section description for Appearance.
	 */
	public function render_appearance_section_callback() {
		echo '<p class="description">' . esc_html__( 'Brand colors for shortcodes and charts. Main color: highlights, bars, pangram pills. Secondary color: borders, tabs, hive strokes. Text color: body text and dark backgrounds. Background color: cards, sections, and hive outer circles. Use 6-digit hex (#RRGGBB) or 8-digit with alpha (#RRGGBBAA).', 'spelling-bee-auto-solver' ) . '</p>';
	}

	/**
	 * Render accent color field (text input for 6- or 8-digit hex).
	 */
	public function render_accent_color_field() {
		$value = get_option( 'sbas_accent_color', defined( 'SBAS_ACCENT_COLOR_DEFAULT' ) ? SBAS_ACCENT_COLOR_DEFAULT : '#c99200' );
		$value = sbas_sanitize_hex_color( $value ) !== '' ? $value : ( defined( 'SBAS_ACCENT_COLOR_DEFAULT' ) ? SBAS_ACCENT_COLOR_DEFAULT : '#c99200' );
		$this->render_color_field( 'sbas_accent_color', $value, '#c99200' );
	}

	/**
	 * Render secondary (border / interactive) color field.
	 */
	public function render_hex_border_color_field() {
		$value = get_option( 'sbas_hex_border_color', defined( 'SBAS_HEX_BORDER_COLOR_DEFAULT' ) ? SBAS_HEX_BORDER_COLOR_DEFAULT : '#c99200' );
		$value = sbas_sanitize_hex_color( $value ) !== '' ? $value : ( defined( 'SBAS_HEX_BORDER_COLOR_DEFAULT' ) ? SBAS_HEX_BORDER_COLOR_DEFAULT : '#c99200' );
		$this->render_color_field( 'sbas_hex_border_color', $value, '#c99200' );
	}

	/**
	 * Render text / dark color field.
	 */
	public function render_text_color_field() {
		$value = get_option( 'sbas_text_color', defined( 'SBAS_TEXT_COLOR' ) ? SBAS_TEXT_COLOR : '#1a1800' );
		$value = sbas_sanitize_hex_color( $value ) !== '' ? $value : ( defined( 'SBAS_TEXT_COLOR' ) ? SBAS_TEXT_COLOR : '#1a1800' );
		$this->render_color_field( 'sbas_text_color', $value, '#1a1800' );
	}

	/**
	 * Render background color field.
	 */
	public function render_background_color_field() {
		$value = get_option( 'sbas_background_color', defined( 'SBAS_BACKGROUND_COLOR_DEFAULT' ) ? SBAS_BACKGROUND_COLOR_DEFAULT : '#ffffff' );
		$value = sbas_sanitize_hex_color( $value ) !== '' ? $value : ( defined( 'SBAS_BACKGROUND_COLOR_DEFAULT' ) ? SBAS_BACKGROUND_COLOR_DEFAULT : '#ffffff' );
		$this->render_color_field( 'sbas_background_color', $value, '#ffffff' );
	}

	/**
	 * Shared color input (picker + hex text).
	 *
	 * @param string $id          Field id/name.
	 * @param string $value       Current hex value.
	 * @param string $placeholder Placeholder hex.
	 */
	private function render_color_field( $id, $value, $placeholder ) {
		$picker = strlen( $value ) >= 7 ? substr( $value, 0, 7 ) : $placeholder;
		?>
		<input type="color" id="<?php echo esc_attr( $id ); ?>_picker" value="<?php echo esc_attr( $picker ); ?>" aria-label="<?php esc_attr_e( 'Color picker', 'spelling-bee-auto-solver' ); ?>" />
		<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $placeholder ); ?>" maxlength="9" pattern="^#[0-9A-Fa-f]{6}([0-9A-Fa-f]{2})?$" autocomplete="off" style="margin-left:8px;vertical-align:middle;" />
		<script>
		(function(){
			var picker = document.getElementById('<?php echo esc_js( $id ); ?>_picker');
			var text = document.getElementById('<?php echo esc_js( $id ); ?>');
			if (!picker || !text) return;
			picker.addEventListener('input', function(){ text.value = picker.value; });
			text.addEventListener('input', function(){
				if (/^#[0-9A-Fa-f]{6}$/.test(text.value)) picker.value = text.value;
			});
		})();
		</script>
		<?php
	}

	/**
	 * Add menu page.
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Spelling Bee Solver', 'spelling-bee-auto-solver' ),
			__( 'Spelling Bee Solver', 'spelling-bee-auto-solver' ),
			'edit_posts',
			'spelling-bee-solver',
			array( $this, 'render_page' ),
			'dashicons-editor-spellcheck',
			30
		);
	}

	/**
	 * Enqueue admin CSS if on our page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( strpos( $hook_suffix, 'spelling-bee-solver' ) === false ) {
			return;
		}
		wp_enqueue_style(
			'sbas-admin',
			SBAS_PLUGIN_URL . 'assets/css/style.css',
			array(),
			SBAS_VERSION
		);
		wp_enqueue_script(
			'sbas-admin-puzzle',
			SBAS_PLUGIN_URL . 'assets/js/admin-puzzle.js',
			array( 'jquery' ),
			SBAS_VERSION,
			true
		);
		wp_localize_script(
			'sbas-admin-puzzle',
			'sbasAdminPuzzle',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'sbas_admin_puzzle' ),
				'loadingText' => __( 'Loading puzzle data...', 'spelling-bee-auto-solver' ),
				'emptyText'  => __( 'No saved data for this date yet.', 'spelling-bee-auto-solver' ),
				'errorText'  => __( 'Could not load puzzle data.', 'spelling-bee-auto-solver' ),
			)
		);
	}

	/**
	 * Handle puzzle data form submission (saved in plugin storage, no post created).
	 */
	public function handle_submit() {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! isset( $_POST['sbas_action'] ) ) {
			return;
		}
		if ( $_POST['sbas_action'] !== 'save_puzzle' ) {
			return;
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Security check failed.', 'spelling-bee-auto-solver' ) );
		}

		$letters  = isset( $_POST['sbas_letters'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sbas_letters'] ) ) : '';
		$center   = isset( $_POST['sbas_center'] ) ? sanitize_text_field( wp_unslash( $_POST['sbas_center'] ) ) : '';
		$pangrams = isset( $_POST['sbas_pangrams'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sbas_pangrams'] ) ) : '';
		$words    = isset( $_POST['sbas_words'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sbas_words'] ) ) : '';
		$date     = isset( $_POST['sbas_date'] ) ? sanitize_text_field( wp_unslash( $_POST['sbas_date'] ) ) : wp_date( 'Y-m-d', current_time( 'timestamp' ) );

		$result = $this->generator->save_puzzle( array(
			'letters'       => $letters,
			'center_letter' => $center,
			'pangrams_raw'  => $pangrams,
			'words_raw'     => $words,
			'date'          => $date,
		) );

		if ( $result['success'] ) {
			wp_safe_redirect( add_query_arg( array(
				'sbas_saved' => 1,
				'sbas_date'  => $result['date'],
			), admin_url( 'admin.php?page=spelling-bee-solver' ) ) );
			exit;
		}

		wp_safe_redirect( add_query_arg( array(
			'sbas_error' => rawurlencode( $result['error'] ),
			'sbas_date'  => $date,
		), admin_url( 'admin.php?page=spelling-bee-solver' ) ) );
		exit;
	}

	/**
	 * Manually fetch definitions/synonyms for a saved puzzle date.
	 */
	public function handle_fetch_definitions() {
		if ( ! isset( $_GET['sbas_fetch_definitions'], $_GET['sbas_date'], $_GET['_wpnonce'] ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$date = sanitize_text_field( wp_unslash( $_GET['sbas_date'] ) );
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'sbas_fetch_definitions_' . $date ) ) {
			wp_die( esc_html__( 'Security check failed.', 'spelling-bee-auto-solver' ) );
		}
		if ( ! SBAS_Puzzle_Storage::is_allowed_save_date( $date ) && ! SBAS_Puzzle_Storage::get_by_key( $date ) ) {
			wp_safe_redirect( add_query_arg( 'sbas_error', rawurlencode( __( 'Could not fetch definitions for that date.', 'spelling-bee-auto-solver' ) ), admin_url( 'admin.php?page=spelling-bee-solver' ) ) );
			exit;
		}

		sbas_fetch_puzzle_dictionary( $date );

		wp_safe_redirect( add_query_arg( array(
			'sbas_defs_fetched' => 1,
			'sbas_date'         => $date,
		), admin_url( 'admin.php?page=spelling-bee-solver' ) ) );
		exit;
	}

	/**
	 * Render admin page.
	 */
	public function render_page() {
		$selected_date = isset( $_GET['sbas_date'] ) ? sanitize_text_field( wp_unslash( $_GET['sbas_date'] ) ) : SBAS_Puzzle_Storage::get_today();
		$form_values   = SBAS_Puzzle_Storage::get_form_values( $selected_date );

		$message = '';
		$error   = '';

		if ( isset( $_GET['sbas_saved'] ) && isset( $_GET['sbas_date'] ) ) {
			$saved_date = sanitize_text_field( wp_unslash( $_GET['sbas_date'] ) );
			$label      = $saved_date === SBAS_Puzzle_Storage::get_today()
				? __( 'today', 'spelling-bee-auto-solver' )
				: ( $saved_date === SBAS_Puzzle_Storage::get_yesterday() ? __( 'yesterday', 'spelling-bee-auto-solver' ) : $saved_date );
			$message = sprintf(
				/* translators: %s: today, yesterday, or a date */
				__( 'Puzzle data saved for %s. No WordPress post was created.', 'spelling-bee-auto-solver' ),
				'<strong>' . esc_html( $label ) . '</strong>'
			);
		}
		if ( isset( $_GET['sbas_error'] ) ) {
			$error = sanitize_text_field( wp_unslash( $_GET['sbas_error'] ) );
		}
		if ( isset( $_GET['sbas_defs_fetched'] ) && isset( $_GET['sbas_date'] ) ) {
			$fetched_date = sanitize_text_field( wp_unslash( $_GET['sbas_date'] ) );
			$message      = sprintf(
				/* translators: %s: puzzle date */
				__( 'Definitions and synonyms fetched for %s. Clear your site cache, then reload the puzzle page.', 'spelling-bee-auto-solver' ),
				'<strong>' . esc_html( $fetched_date ) . '</strong>'
			);
		}

		$today          = SBAS_Puzzle_Storage::get_today();
		$yesterday      = SBAS_Puzzle_Storage::get_yesterday();
		$allowed_dates  = SBAS_Puzzle_Storage::get_allowed_save_dates();
		$selected_resolved = SBAS_Puzzle_Storage::resolve_date( $selected_date );
		if ( ! in_array( $selected_resolved, $allowed_dates, true ) ) {
			$selected_resolved = $today;
			$form_values       = SBAS_Puzzle_Storage::get_form_values( $today );
		}
		$stored_dates   = SBAS_Puzzle_Storage::get_ranked_dates();
		$saved_summaries = SBAS_Puzzle_Storage::get_saved_summaries();
		$min_date       = ! empty( $allowed_dates ) ? $allowed_dates[ count( $allowed_dates ) - 1 ] : $yesterday;
		$max_date       = $today;
		?>
		<div class="wrap sbas-admin-wrap">
			<h1><?php esc_html_e( 'Spelling Bee Solver', 'spelling-bee-auto-solver' ); ?></h1>

			<?php if ( $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo wp_kses_post( $message ); ?></p></div>
			<?php endif; ?>
			<?php if ( $error ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Add Puzzle Data', 'spelling-bee-auto-solver' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Save puzzle data here. Data is stored in the plugin — no WordPress post is created. Use shortcodes on any page to display it.', 'spelling-bee-auto-solver' ); ?></p>

			<form method="post" action="" class="sbas-admin-form">
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>
				<input type="hidden" name="sbas_action" value="save_puzzle" />
				<table class="form-table">
					<tr>
						<th scope="row"><label for="sbas_date"><?php esc_html_e( 'Puzzle Date', 'spelling-bee-auto-solver' ); ?></label></th>
						<td>
							<input type="date" id="sbas_date" name="sbas_date" value="<?php echo esc_attr( $selected_resolved ); ?>" min="<?php echo esc_attr( $min_date ); ?>" max="<?php echo esc_attr( $max_date ); ?>" required />
							<p id="sbas-admin-load-status" class="description sbas-admin-load-status" aria-live="polite"></p>
							<p class="description"><?php esc_html_e( 'Pick a date to load or save puzzle data. Changing the date auto-loads saved letters, pangrams, and answers.', 'spelling-bee-auto-solver' ); ?></p>
							<p>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=spelling-bee-solver&sbas_date=' . $today ) ); ?>"><?php esc_html_e( 'Load today', 'spelling-bee-auto-solver' ); ?></a>
								|
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=spelling-bee-solver&sbas_date=' . $yesterday ) ); ?>"><?php esc_html_e( 'Load yesterday', 'spelling-bee-auto-solver' ); ?></a>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sbas_letters"><?php esc_html_e( '7 Letters (comma separated)', 'spelling-bee-auto-solver' ); ?></label></th>
						<td><input type="text" id="sbas_letters" name="sbas_letters" value="<?php echo esc_attr( $form_values['letters'] ); ?>" class="regular-text" placeholder="a, b, c, d, e, f, g" required /></td>
					</tr>
					<tr>
						<th scope="row"><label for="sbas_center"><?php esc_html_e( 'Center Letter', 'spelling-bee-auto-solver' ); ?></label></th>
						<td><input type="text" id="sbas_center" name="sbas_center" value="<?php echo esc_attr( $form_values['center'] ); ?>" maxlength="1" size="2" required /></td>
					</tr>
					<tr>
						<th scope="row"><label for="sbas_pangrams"><?php esc_html_e( 'Pangrams (one per line)', 'spelling-bee-auto-solver' ); ?></label></th>
						<td><textarea id="sbas_pangrams" name="sbas_pangrams" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'One pangram per line', 'spelling-bee-auto-solver' ); ?>"><?php echo esc_textarea( $form_values['pangrams'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="sbas_words"><?php esc_html_e( 'Answers (one per line)', 'spelling-bee-auto-solver' ); ?></label></th>
						<td><textarea id="sbas_words" name="sbas_words" rows="15" class="large-text code" placeholder="<?php esc_attr_e( 'One word per line, min 4 letters, only allowed letters, must include center letter', 'spelling-bee-auto-solver' ); ?>" required><?php echo esc_textarea( $form_values['words'] ); ?></textarea></td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Puzzle Data', 'spelling-bee-auto-solver' ); ?></button>
				</p>
			</form>

			<?php if ( ! empty( $saved_summaries ) ) : ?>
				<h2 style="margin-top: 2em;"><?php esc_html_e( 'Saved Puzzles (by date)', 'spelling-bee-auto-solver' ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date', 'spelling-bee-auto-solver' ); ?></th>
							<th><?php esc_html_e( 'Letters', 'spelling-bee-auto-solver' ); ?></th>
							<th><?php esc_html_e( 'Center', 'spelling-bee-auto-solver' ); ?></th>
							<th><?php esc_html_e( 'Answers', 'spelling-bee-auto-solver' ); ?></th>
							<th><?php esc_html_e( 'Pangrams', 'spelling-bee-auto-solver' ); ?></th>
							<th><?php esc_html_e( 'Action', 'spelling-bee-auto-solver' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $saved_summaries as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row['label'] ); ?></td>
								<td><code><?php echo esc_html( $row['letters'] ); ?></code></td>
								<td><?php echo esc_html( strtoupper( $row['center'] ) ); ?></td>
								<td><?php echo esc_html( (string) $row['total_words'] ); ?></td>
								<td><?php echo esc_html( (string) $row['pangram_count'] ); ?></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=spelling-bee-solver&sbas_date=' . rawurlencode( $row['date'] ) ) ); ?>">
										<?php esc_html_e( 'Load', 'spelling-bee-auto-solver' ); ?>
									</a>
									|
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=spelling-bee-solver&sbas_fetch_definitions=1&sbas_date=' . rawurlencode( $row['date'] ) ), 'sbas_fetch_definitions_' . $row['date'] ) ); ?>">
										<?php esc_html_e( 'Fetch definitions', 'spelling-bee-auto-solver' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<hr style="margin: 2em 0;" />

			<h2><?php esc_html_e( 'Settings', 'spelling-bee-auto-solver' ); ?></h2>
			<form method="post" action="options.php" id="sbas-settings-form">
				<?php
				settings_fields( 'sbas_settings' );
				do_settings_sections( 'spelling-bee-solver' );
				?>
				<p class="submit">
					<?php submit_button( __( 'Save settings', 'spelling-bee-auto-solver' ), 'primary', 'submit', false ); ?>
				</p>
			</form>
		</div>
		<?php
	}
}
