<?php

/**
 * Plugin Name:     Interactive Promo
 * Plugin URI:      https://essential-blocks.com
 * Description:     Engage your potential audience with an exciting promo.
 * Version:         1.3.4
 * Author:          WPDeveloper
 * Author URI:      https://wpdeveloper.net
 * License:         GPL-3.0-or-later
 * License URI:     https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:     interactive-promo
 * Requires at least: 6.0
 * Tested up to:    7.0.4
 * Requires PHP:    7.4
 *
 * @package         interactive-promo
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registers all block assets so that they can be enqueued through the block editor
 * in the corresponding context.
 *
 * @see https://developer.wordpress.org/block-editor/tutorials/block-tutorial/applying-styles-with-stylesheets/
 */
define( 'INTERACTIVE_PROMO_DIR', dirname( __FILE__ ) );

require_once __DIR__ . '/includes/font-loader.php';
require_once __DIR__ . '/includes/admin-enqueue.php';
require_once __DIR__ . '/includes/helpers.php';

// `lib/style-handler` is a git submodule; guard the include so an uninitialised
// submodule degrades instead of fataling the whole site.
if ( file_exists( __DIR__ . '/lib/style-handler/style-handler.php' ) ) {
    require_once __DIR__ . '/lib/style-handler/style-handler.php';
}

function create_block_interactive_promo_block_init() {
    define( 'INTERACTIVE_PROMO_BLOCKS_VERSION', "1.3.4" );
    define( 'INTERACTIVE_PROMO_BLOCKS_ADMIN_URL', plugin_dir_url( __FILE__ ) );
    define( 'INTERACTIVE_PROMO_BLOCKS_ADMIN_PATH', dirname( __FILE__ ) );

    $script_asset_path = INTERACTIVE_PROMO_BLOCKS_ADMIN_PATH . "/dist/index.asset.php";
    if ( ! file_exists( $script_asset_path ) ) {
        // This used to `throw`, which is an uncaught fatal on `init` — it takes
        // down the front end *and* wp-admin, leaving no way to deactivate the
        // plugin. Degrade instead: skip registration and tell an administrator.
        add_action( 'admin_notices', 'interactive_promo_missing_build_notice' );
        return;
    }
    $index_js         = INTERACTIVE_PROMO_BLOCKS_ADMIN_URL . 'dist/index.js';
    $script_asset     = require $script_asset_path;
    $script_asset     = is_array( $script_asset ) ? $script_asset : [];
    $all_dependencies = array_merge( isset( $script_asset['dependencies'] ) ? (array) $script_asset['dependencies'] : [], [
        'wp-blocks',
        'wp-i18n',
        'wp-element',
        'wp-block-editor',
        'interactive-promo-blocks-controls-util',
        'essential-blocks-eb-animation'
    ] );

    wp_register_script(
        'interactive-promo-block-editor-js',
        $index_js,
        $all_dependencies,
        isset( $script_asset['version'] ) ? $script_asset['version'] : INTERACTIVE_PROMO_BLOCKS_VERSION
    );
    wp_set_script_translations( 'interactive-promo-block-editor-js', 'interactive-promo' );

    $load_animation_js = INTERACTIVE_PROMO_BLOCKS_ADMIN_URL . 'assets/js/eb-animation-load.js';
    wp_register_script(
        'essential-blocks-eb-animation',
        $load_animation_js,
        [],
        INTERACTIVE_PROMO_BLOCKS_VERSION,
        true
    );

    $animate_css = INTERACTIVE_PROMO_BLOCKS_ADMIN_URL . 'assets/css/animate.min.css';
    wp_register_style(
        'essential-blocks-animation',
        $animate_css,
        [],
        INTERACTIVE_PROMO_BLOCKS_VERSION
    );

    $hover_style      = 'assets/css/hover-effects.css';
    $hover_style_path = INTERACTIVE_PROMO_BLOCKS_ADMIN_PATH . "/$hover_style";
    wp_register_style(
        'hover-effects-style',
        plugins_url( $hover_style, __FILE__ ),
        [],
        file_exists( $hover_style_path ) ? filemtime( $hover_style_path ) : INTERACTIVE_PROMO_BLOCKS_VERSION,
        'all'
    );

    $eb_has_block = WP_Block_Type_Registry::get_instance()->is_registered( 'essential-blocks/interactive-promo' );
    $block_args   = [
        'editor_script'   => 'interactive-promo-block-editor-js',
        'render_callback' => function ( $attributes, $content ) {
            if ( ! is_admin() ) {
                wp_enqueue_style( 'hover-effects-style' );
                wp_enqueue_style( 'essential-blocks-animation' );
                wp_enqueue_script( 'essential-blocks-eb-animation' );
                // Google fonts are derived from this block's own typography
                // attributes, so published posts work without a re-save.
                Interactive_Font_Loader::enqueue_for_attributes( $attributes );
            }
            return Interactive_Promo_Helper::label_links( Interactive_Promo_Helper::sanitize_links( $content ) );
        }
    ];

    // Essential Blocks has its own version of this block under another name. Posts saved
    // with this one still need its render callback and front-end assets, so keep it
    // registered, but leave out the editor bundle, which can't run beside Essential Blocks.
    if ( $eb_has_block ) {
        unset( $block_args['editor_script'] );
    }

    register_block_type(
        Interactive_Promo_Helper::get_block_register_path( 'interactive-promo/interactive-promo', INTERACTIVE_PROMO_BLOCKS_ADMIN_PATH ),
        $block_args
    );
}

add_action( 'init', 'create_block_interactive_promo_block_init', 99 );

/**
 * Block icons are filled #6C3BFF, which almost disappears on the highlighted row of
 * the "/" inserter, a selected List View row and the drag chip. Recolour them there,
 * as Essential Blocks does. The handle is shared, so the stylesheet prints once when
 * several of these plugins are active.
 */
function interactive_promo_block_icon_selected_style() {
    wp_enqueue_style(
        'eb-block-icon-selected',
        plugins_url( 'assets/css/block-icon-selected.css', __FILE__ ),
        [],
        INTERACTIVE_PROMO_BLOCKS_VERSION
    );
}
add_action( 'enqueue_block_editor_assets', 'interactive_promo_block_icon_selected_style' );

/**
 * Admin notice shown when the compiled block assets are missing.
 *
 * Only reachable when `dist/index.asset.php` is absent, i.e. a source checkout
 * that was never built, or a broken/partial install.
 */
function interactive_promo_missing_build_notice() {
    if ( ! current_user_can( 'activate_plugins' ) ) {
        return;
    }

    printf(
        '<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
        esc_html__( 'Interactive Promo:', 'interactive-promo' ),
        esc_html__( 'the compiled block assets are missing, so the block was not registered. Run `npm ci && npm run build` in the plugin directory, or reinstall the plugin.', 'interactive-promo' )
    );
}

/**
 * Let Essential Blocks' animation assets win on the front end when it is active.
 *
 * Both plugins register these handles and the first registration wins. This
 * plugin's loader doesn't set `window.ebAnimationLoaded`, so Essential Blocks'
 * failsafe would reveal every animated block without playing it. Essential Blocks
 * registers its own at priority 20 and handles the same `.eb___animated` classes.
 */
function interactive_promo_use_essential_blocks_animation() {
    if ( defined( 'ESSENTIAL_BLOCKS_VERSION' ) ) {
        wp_deregister_script( 'essential-blocks-eb-animation' );
        wp_deregister_style( 'essential-blocks-animation' );
    }
}
add_action( 'wp_enqueue_scripts', 'interactive_promo_use_essential_blocks_animation', 19 );
