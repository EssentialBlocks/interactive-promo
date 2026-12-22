<?php

/**
 * Load google fonts.
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

class Interactive_Promo_Helper
{

    private static $instance;

    /**
     * Registers the plugin.
     */
    public static function register()
    {
        if (null === self::$instance) {
            self::$instance = new self;
        }
        return self::$instance;
    }

    /**
     * The Constructor.
     */
    public function __construct()
    {
        add_action('admin_enqueue_scripts', array($this, 'enqueues'));
    }

    /**
     * Load fonts.
     *
     * @access public
     */
    public function enqueues($hook)
    {
        global $pagenow;

        /**
         * Only for admin add/edit pages/posts
         */
        $query_string = isset($_SERVER['QUERY_STRING']) ? sanitize_text_field(wp_unslash($_SERVER['QUERY_STRING'])) : '';

        if ($pagenow == 'post-new.php' || $pagenow == 'post.php' || $pagenow == 'site-editor.php' || ($pagenow == 'themes.php' && !empty($query_string) && str_contains($query_string, 'gutenberg-edit-site'))) {

            $controls_asset_path = INTERACTIVE_PROMO_BLOCKS_ADMIN_PATH . '/dist/modules.asset.php';
            if (!file_exists($controls_asset_path)) {
                return;
            }

            // NOTE: `require`, not `include_once` — an *_once include returns bool `true`
            // on a repeat include, and indexing that bool is a TypeError on PHP 8.
            $controls_dependencies = require $controls_asset_path;
            $controls_dependencies = is_array($controls_dependencies) ? $controls_dependencies : [];
            $controls_deps         = isset($controls_dependencies['dependencies']) ? (array) $controls_dependencies['dependencies'] : [];
            $controls_version      = isset($controls_dependencies['version']) ? $controls_dependencies['version'] : INTERACTIVE_PROMO_BLOCKS_VERSION;

            wp_register_script(
                "interactive-promo-blocks-controls-util",
                INTERACTIVE_PROMO_BLOCKS_ADMIN_URL . 'dist/modules.js',
                array_merge($controls_deps, ['lodash']),
                $controls_version,
                true
            );

            /*
             * `InteractivePromoLocalize`, not `EssentialBlocksLocalize`.
             *
             * wp_localize_script() prints a plain global `var`. Every Essential
             * Blocks plugin printed the same name, so the last one printed replaced
             * everyone else's data, and the controls bundles read it lazily, long
             * after every `-js-extra` block has run. The build rebinds the bundle's
             * free `EssentialBlocksLocalize` / `eb_conditional_localize` references
             * onto `InteractivePromoLocalize` / `InteractivePromoConditionalLocalize`
             * (config/localize.js, config/modules.webpack.config.js); keep the
             * names in sync.
             */
            wp_localize_script('interactive-promo-blocks-controls-util', 'InteractivePromoLocalize', array(
                // `eb_wp_version` stays a float for backward compatibility with existing
                // controls JS. It is lossy ("6.10" -> 6.1); prefer the raw string below
                // with a version_compare-style check for anything new.
                'eb_wp_version'        => (float) get_bloginfo('version'),
                'eb_wp_version_string' => get_bloginfo('version'),
                'rest_rootURL' => get_rest_url(),
                // Base URL of the bundled images; the block's inserter preview reads it.
                'image_url'    => INTERACTIVE_PROMO_BLOCKS_ADMIN_URL . 'assets/images',
                // Consumed by the controls' StyleComponent to build the editor's
                // tab/mobile media queries. Without these the editor emits
                // "max-width: undefinedpx" and silently drops every responsive
                // rule. Values MUST stay in sync with the breakpoints hardcoded
                // in style-handler's EbStyleHandlerParseCss::build_css(), which
                // generates the frontend CSS (1024px tab / 767px mobile).
                'responsiveBreakpoints' => array(
                    'tablet' => 1024,
                    'mobile' => 767,
                ),
                // The controls bundle builds image and asset paths from this.
                'eb_plugins_url'        => INTERACTIVE_PROMO_BLOCKS_ADMIN_URL,
                // typography-control-v2 hides the Google font list only on "false".
                'googleFont'            => 'true',
                // ebConditionalRegisterBlockType() destructures `all_blocks` and
                // supportPanel indexes `all_blocks_default`; both must be objects.
                'all_blocks'            => (object) array(),
                'all_blocks_default'    => (object) array(),
            ));

            if ($pagenow == 'post-new.php' || $pagenow == 'post.php') {
                wp_localize_script('interactive-promo-blocks-controls-util', 'InteractivePromoConditionalLocalize', array(
                    'editor_type' => 'edit-post'
                ));
            } else if ($pagenow == 'site-editor.php' || $pagenow == 'themes.php') {
                wp_localize_script('interactive-promo-blocks-controls-util', 'InteractivePromoConditionalLocalize', array(
                    'editor_type' => 'edit-site'
                ));
            }

            wp_enqueue_style(
                'interactive-promo-controls-css',
                INTERACTIVE_PROMO_BLOCKS_ADMIN_URL . 'dist/modules.css',
                array('essential-blocks-animation'),
                $controls_version,
                'all'
            );
        }
    }
    public static function get_block_register_path($blockname, $blockPath)
    {
        if ((float) get_bloginfo('version') <= 5.6) {
            return $blockname;
        } else {
            return $blockPath;
        }
    }

    /**
     * Replace link targets that would run script (javascript:, vbscript:, data:) with "#".
     *
     * Other links are left byte for byte as saved. Needs the HTML API
     * (WordPress 6.2+); on older versions the markup is returned as is.
     *
     * @param string $content Saved block markup.
     * @return string
     */
    public static function sanitize_links($content)
    {
        if (!is_string($content) || false === stripos($content, '<a') || !class_exists('WP_HTML_Tag_Processor')) {
            return $content;
        }

        $tags    = new WP_HTML_Tag_Processor($content);
        // Only schemes that run script are dropped; app links such as whatsapp: are kept.
        $blocked = array('javascript', 'vbscript', 'data');
        while ($tags->next_tag('a')) {
            $href = $tags->get_attribute('href');
            if (!is_string($href)) {
                continue;
            }
            // Browsers ignore leading/trailing control characters and spaces,
            // and tabs or newlines anywhere, when they read a URL's scheme.
            $normalised = preg_replace('/[\t\n\r]/', '', trim($href, "\x00..\x20"));
            if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $normalised, $scheme) && in_array(strtolower($scheme[1]), $blocked, true)) {
                $tags->set_attribute('href', '#');
            }
        }

        return $tags->get_updated_html();
    }

    /**
     * Give the promo's overlay link an accessible name.
     *
     * The saved `<a>` has no text, so screen readers announce it as an unnamed
     * link. Done at render time rather than in save() so blocks saved before
     * this change get the label too, without a block deprecation. Needs the
     * HTML API (WordPress 6.2+); on older versions the markup is returned as is.
     *
     * @param string $content Saved block markup.
     * @return string
     */
    public static function label_links($content)
    {
        if (!is_string($content) || false === stripos($content, '<a') || !class_exists('WP_HTML_Tag_Processor')) {
            return $content;
        }

        if (!preg_match('/<h2 class="eb-interactive-promo-header">(.*?)<\/h2>/s', $content, $match)) {
            return $content;
        }
        $label = trim(html_entity_decode(wp_strip_all_tags($match[1]), ENT_QUOTES, 'UTF-8'));
        if ('' === $label) {
            return $content;
        }

        $tags = new WP_HTML_Tag_Processor($content);
        while ($tags->next_tag('a')) {
            if (null === $tags->get_attribute('aria-label')) {
                $tags->set_attribute('aria-label', $label);
            }
        }

        return $tags->get_updated_html();
    }
}
Interactive_Promo_Helper::register();
