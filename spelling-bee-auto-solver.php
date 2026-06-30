<?php
/**
 * Plugin Name: Spelling Bee Solver
 * Description: Store puzzle letters, pangrams, and answers on posts and display them with shortcodes.
 * Version: 1.0.0
 * Author: Spelling Bee Solver
 * Text Domain: spelling-bee-auto-solver
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SBAS_VERSION', '1.0.4' );
define( 'SBAS_TAILWIND_VERSION', '3.4.17' );
define( 'SBAS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SBAS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SBAS_ACCENT_COLOR_DEFAULT', '#c99200' );
define( 'SBAS_HEX_BORDER_COLOR_DEFAULT', '#c99200' );
define( 'SBAS_PRIMARY_COLOR', '#c99200' );
define( 'SBAS_INTERACTIVE_COLOR', '#c99200' );
define( 'SBAS_TEXT_COLOR', '#1a1800' );
define( 'SBAS_BACKGROUND_COLOR_DEFAULT', '#ffffff' );
define( 'SBAS_DICTIONARY_FILE', SBAS_PLUGIN_DIR . 'assets/dictionary.txt' );

/**
 * Sanitize hex color (supports 6-digit #RRGGBB and 8-digit #RRGGBBAA with alpha).
 *
 * @param string $color Input color value.
 * @return string Sanitized hex or empty string if invalid.
 */
function sbas_sanitize_hex_color( $color ) {
	if ( ! is_string( $color ) || $color === '' ) {
		return '';
	}
	$color = trim( $color );
	if ( $color[0] !== '#' ) {
		return '';
	}
	$hex = substr( $color, 1 );
	if ( preg_match( '/^[0-9A-Fa-f]{6}$/', $hex ) ) {
		return '#' . $hex;
	}
	if ( preg_match( '/^[0-9A-Fa-f]{8}$/', $hex ) ) {
		return '#' . $hex;
	}
	return '';
}

/**
 * Get the plugin accent color (customizable via admin).
 *
 * @return string Sanitized hex color (6 or 8 digit).
 */
function sbas_get_accent_color() {
	$color = get_option( 'sbas_accent_color', SBAS_ACCENT_COLOR_DEFAULT );
	$color = sbas_sanitize_hex_color( $color );
	return $color !== '' ? $color : SBAS_ACCENT_COLOR_DEFAULT;
}

/**
 * Get the hexagon border color (customizable via admin).
 *
 * @return string Sanitized hex color (6 or 8 digit).
 */
function sbas_get_hex_border_color() {
	$color = get_option( 'sbas_hex_border_color', SBAS_HEX_BORDER_COLOR_DEFAULT );
	$color = sbas_sanitize_hex_color( $color );
	return $color !== '' ? $color : SBAS_HEX_BORDER_COLOR_DEFAULT;
}

/**
 * Get the plugin text/dark color (customizable via admin).
 *
 * @return string Sanitized hex color (6 or 8 digit).
 */
function sbas_get_text_color() {
	$color = get_option( 'sbas_text_color', SBAS_TEXT_COLOR );
	$color = sbas_sanitize_hex_color( $color );
	return $color !== '' ? $color : SBAS_TEXT_COLOR;
}

/**
 * Get the plugin background color (customizable via admin).
 *
 * @return string Sanitized hex color (6 or 8 digit).
 */
function sbas_get_background_color() {
	$color = get_option( 'sbas_background_color', SBAS_BACKGROUND_COLOR_DEFAULT );
	$color = sbas_sanitize_hex_color( $color );
	return $color !== '' ? $color : SBAS_BACKGROUND_COLOR_DEFAULT;
}

/**
 * Build :root CSS custom properties for brand colors.
 *
 * @return string CSS :root { ... } block (unescaped color values).
 */
function sbas_get_brand_colors_css_root() {
	$primary    = sbas_get_accent_color();
	$secondary  = sbas_get_hex_border_color();
	$dark       = sbas_get_text_color();
	$background = sbas_get_background_color();

	return ':root { --sbas-primary: ' . $primary . '; --sbas-secondary: ' . $secondary . '; --sbas-dark: ' . $dark . '; --sbas-background: ' . $background . '; --sbas-accent-interactive: ' . $secondary . '; --sbas-text: ' . $dark . '; --sbas-font-size: 17px; --sbas-accent: ' . $primary . '; --sbas-hex-border: ' . $secondary . '; }';
}

/**
 * Enqueue local Tailwind (via loader that disables preflight / heading reset).
 */
function sbas_enqueue_tailwind() {
	static $footer_hook_added = false;

	wp_enqueue_script(
		'sbas-tailwind-loader',
		SBAS_PLUGIN_URL . 'assets/js/sbas-tailwind-loader.js',
		array(),
		SBAS_VERSION,
		true
	);
	wp_add_inline_script(
		'sbas-tailwind-loader',
		'window.sbasTailwindSrc=' . wp_json_encode( SBAS_PLUGIN_URL . 'assets/js/tailwindcss.js' ) . ';',
		'before'
	);
	if ( ! $footer_hook_added ) {
		add_action( 'wp_footer', 'sbas_print_heading_typography_fix', 9999 );
		$footer_hook_added = true;
	}
}

/**
 * Override Tailwind preflight heading reset after its runtime CSS is injected.
 */
function sbas_print_heading_typography_fix() {
	if ( ! wp_script_is( 'sbas-tailwind-loader', 'enqueued' ) && ! wp_script_is( 'sbas-tailwind-loader', 'done' ) ) {
		return;
	}
	echo "<style id=\"sbas-heading-typography-fix\">h1,h2,h3,h4,h5,h6{font-size:revert-layer!important;font-weight:revert-layer!important}</style>\n";
}

/**
 * Enqueue plugin frontend stylesheet.
 */
function sbas_enqueue_frontend_style() {
	sbas_enqueue_accent_css();
	wp_enqueue_style(
		'sbas-frontend',
		SBAS_PLUGIN_URL . 'assets/css/style.css',
		array( 'sbas-accent' ),
		SBAS_VERSION
	);
	wp_add_inline_style( 'sbas-frontend', sbas_get_brand_colors_css_root() );
}

/**
 * Enqueue accent utilities + frontend stylesheet with admin color variables.
 */
function sbas_enqueue_brand_styles() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	sbas_enqueue_frontend_style();
}

/**
 * Enqueue Tailwind + plugin frontend styles for shortcodes and solver pages.
 */
function sbas_enqueue_frontend_assets() {
	sbas_enqueue_tailwind();
	sbas_enqueue_brand_styles();
}

/**
 * Apply chart bar heights from data attributes (avoids inline style on bar elements).
 */
function sbas_apply_dynamic_bar_heights() {
	?>
	<script>
	(function () {
		document.querySelectorAll('[data-sbas-bar-h]').forEach(function (el) {
			var h = el.getAttribute('data-sbas-bar-h');
			if (h !== null && h !== '') {
				el.style.setProperty('--sbas-bar-h', h + 'px');
			}
		});
	})();
	</script>
	<?php
}
add_action( 'wp_footer', 'sbas_apply_dynamic_bar_heights', 20 );

require_once SBAS_PLUGIN_DIR . 'includes/class-scoring.php';
require_once SBAS_PLUGIN_DIR . 'includes/class-dictionary-api.php';
require_once SBAS_PLUGIN_DIR . 'includes/class-generator.php';
require_once SBAS_PLUGIN_DIR . 'includes/class-puzzle-storage.php';
require_once SBAS_PLUGIN_DIR . 'includes/class-admin.php';
require_once SBAS_PLUGIN_DIR . 'includes/class-post-meta.php';
require_once SBAS_PLUGIN_DIR . 'includes/class-shortcode.php';
require_once SBAS_PLUGIN_DIR . 'includes/class-puzzle-api.php';
require_once SBAS_PLUGIN_DIR . 'includes/class-frontend.php';
register_activation_hook( __FILE__, 'sbas_activation' );

/**
 * Set default options on activation.
 */
function sbas_activation() {
	if ( get_option( 'sbas_accent_color', '' ) === '' ) {
		update_option( 'sbas_accent_color', SBAS_ACCENT_COLOR_DEFAULT );
	}
	if ( get_option( 'sbas_hex_border_color', '' ) === '' ) {
		update_option( 'sbas_hex_border_color', SBAS_HEX_BORDER_COLOR_DEFAULT );
	}
	if ( get_option( 'sbas_text_color', '' ) === '' ) {
		update_option( 'sbas_text_color', SBAS_TEXT_COLOR );
	}
	if ( get_option( 'sbas_background_color', '' ) === '' ) {
		update_option( 'sbas_background_color', SBAS_BACKGROUND_COLOR_DEFAULT );
	}
}

add_action( 'plugins_loaded', 'sbas_init' );
add_action( 'wp_enqueue_scripts', 'sbas_enqueue_accent_css', 5 );
add_action( 'sbas_fetch_puzzle_dictionary', 'sbas_fetch_puzzle_dictionary', 10, 1 );

/**
 * Purge common WordPress page-cache plugins after puzzle data changes.
 */
function sbas_purge_frontend_caches() {
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
	}
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all();
	}
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	if ( function_exists( 'ce_clear_cache' ) ) {
		ce_clear_cache();
	}
	if ( has_action( 'litespeed_purge_all' ) ) {
		do_action( 'litespeed_purge_all' );
	}
}

/**
 * Current puzzle data version (changes whenever admin saves new puzzle data).
 *
 * @return int
 */
function sbas_get_puzzle_cache_version() {
	return (int) get_option( 'sbas_puzzles_version', 0 );
}

/**
 * Output accent color CSS variable and utility classes on the front end.
 */
function sbas_enqueue_accent_css() {
	if ( is_admin() ) {
		return;
	}
	$accent = sbas_get_accent_color();
	$hex_border = sbas_get_hex_border_color();
	$css = sbas_get_brand_colors_css_root() . "\n";
	$css .= ".sbas-accent-bg { background-color: var(--sbas-accent) !important; }\n";
	$css .= ".sbas-accent-border { border-color: var(--sbas-accent) !important; }\n";
	$css .= ".sbas-accent-ring { box-shadow: 0 0 0 1px var(--sbas-accent); }\n";
	$css .= ".sbas-accent-fill { fill: var(--sbas-accent); }\n";
	$css .= ".sbas-accent-stroke { stroke: var(--sbas-accent); stroke-width: 3px; }\n";
	$css .= ".sbas-hex-border-stroke { stroke: var(--sbas-hex-border); stroke-width: 3px; }\n";
	$css .= ".sbas-accent-chip { background-color: color-mix(in srgb, var(--sbas-accent) 70%, transparent); border-color: color-mix(in srgb, var(--sbas-accent) 50%, transparent); }\n";
	$css .= ".sbas-hints-tw .sbas-p2-btn:hover { background-color: var(--sbas-secondary) !important; color: var(--sbas-dark) !important; border-color: var(--sbas-secondary) !important; }\n";
	wp_register_style( 'sbas-accent', false, array(), SBAS_VERSION );
	wp_enqueue_style( 'sbas-accent' );
	wp_add_inline_style( 'sbas-accent', $css );
}

/**
 * Get dictionary content from the plugin file (one word per line). Uses in-request cache.
 * Lines starting with # or empty are skipped. Filter sbas_dictionary_file_path to use a custom file.
 *
 * @return string Raw content for parse_and_validate_words, or empty string if file missing/unreadable.
 */
function sbas_get_dictionary_content() {
	static $cached = null;
	if ( $cached !== null ) {
		return $cached;
	}
	$path = apply_filters( 'sbas_dictionary_file_path', SBAS_DICTIONARY_FILE );
	if ( ! is_readable( $path ) || ! is_file( $path ) ) {
		$cached = '';
		return '';
	}
	$raw = file_get_contents( $path );
	if ( $raw === false ) {
		$cached = '';
		return '';
	}
	$lines = preg_split( '/\r\n|\r|\n/', $raw );
	$out = array();
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( $line === '' || ( isset( $line[0] ) && $line[0] === '#' ) ) {
			continue;
		}
		$out[] = $line;
	}
	$cached = implode( "\n", $out );
	return $cached;
}

/**
 * Get HTML for "valid dictionary words not in today's official answers" block for a puzzle post.
 *
 * @param int $post_id Puzzle post ID.
 * @return string HTML fragment or empty string if no dictionary or no other words.
 */
function sbas_get_other_answers_html( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || ! isset( $post->ID ) ) {
		return '';
	}
	$letter_set   = get_post_meta( $post->ID, 'letter_set', true );
	$center       = get_post_meta( $post->ID, 'center_letter', true );
	$valid_words  = get_post_meta( $post->ID, 'valid_words', true );
	if ( ! is_array( $letter_set ) || count( $letter_set ) !== 7 || ! is_string( $center ) || strlen( $center ) !== 1 ) {
		return '';
	}
	$letter_set   = array_map( 'mb_strtolower', array_map( 'trim', $letter_set ) );
	$center       = strtolower( trim( $center ) );
	$dictionary   = sbas_get_dictionary_content();
	if ( $dictionary === '' ) {
		return '';
	}
	$generator = new SBAS_Generator();
	$valid_from_dict = $generator->parse_and_validate_words( $dictionary, $letter_set, $center );
	$official = array_flip( array_map( 'mb_strtolower', is_array( $valid_words ) ? $valid_words : array() ) );
	$others = array();
	foreach ( $valid_from_dict as $word ) {
		$w = mb_strtolower( trim( $word ) );
		if ( $w !== '' && ! isset( $official[ $w ] ) ) {
			$others[] = $w;
		}
	}
	if ( empty( $others ) ) {
		return '';
	}
	$others = array_values( array_unique( $others ) );
	sort( $others );
	$half  = (int) ceil( count( $others ) / 2 );
	$col1  = array_slice( $others, 0, $half );
	$col2  = array_slice( $others, $half );
	$out  = '<div class="sbas-theme-inherit sbas-other-answers">';
	$out .= '<div class="sbas-other-answers-columns">';
	$out .= '<div class="sbas-other-answers-col"><ul class="sbas-other-answers-list">';
	foreach ( $col1 as $w ) {
		$out .= '<li>' . esc_html( $w ) . '</li>';
	}
	$out .= '</ul></div>';
	$out .= '<div class="sbas-other-answers-col"><ul class="sbas-other-answers-list">';
	foreach ( $col2 as $w ) {
		$out .= '<li>' . esc_html( $w ) . '</li>';
	}
	$out .= '</ul></div>';
	$out .= '</div>';
	$out .= '</div>';
	return $out;
}

/**
 * Initialize plugin classes.
 */
function sbas_init() {
	SBAS_Puzzle_Storage::maybe_sync_calendar();

	if ( is_admin() ) {
		new SBAS_Admin();
		new SBAS_Post_Meta();
	}
	new SBAS_Frontend();
	new SBAS_Shortcode();
	new SBAS_Puzzle_API();
}
