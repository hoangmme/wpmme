<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Thông tin chính" (Key Info) box for blog posts.
 *
 * Stored in post content as:
 *   <div class="mme-key-info">
 *   <p class="mme-key-info__title">Thông tin chính</p>
 *   <ul><li>...</li></ul>
 *   </div>
 *
 * Rendered on the front end as a collapsible <details open> box with check icons.
 * Also renders the older markdown/Obsidian form:
 *   <blockquote><strong>Tóm tắt nhanh:</strong><ul>...</ul></blockquote>
 *   <blockquote><strong>Thông tin chính</strong><ul>...</ul></blockquote>
 * Other blockquotes ("Lưu ý", "Xem thêm"...) are left untouched.
 */
class WPMME_Key_Info {
    const DEFAULT_TITLE = 'Thông tin chính';

    /** Titles that turn a blockquote + list into a Key Info box. */
    const LEGACY_TITLES = array('Thông tin chính', 'Tóm tắt nhanh');

    private $css_printed = false;

    public function __construct() {
        add_filter('the_content', array($this, 'render'), 20);
        add_action('wp_head', array($this, 'maybe_print_css'), 20);
        add_shortcode('mme_key_info', array($this, 'shortcode'));

        if (is_admin()) {
            add_filter('mce_external_plugins', array($this, 'register_tinymce_plugin'));
            add_filter('mce_css', array($this, 'add_editor_css'));
            // Run after TinyMCE Advanced, which rewrites the toolbars.
            add_filter('mce_buttons', array($this, 'add_tinymce_button'), PHP_INT_MAX);
        }
    }

    /* ---------- Detection ---------- */

    private static function canonical_regex() {
        return '#<div\b[^>]*\bclass="[^"]*\bmme-key-info\b[^"]*"[^>]*>(.*?)</div>#su';
    }

    private static function legacy_regex() {
        $titles = implode('|', array_map(function ($t) {
            return preg_quote($t, '#');
        }, self::LEGACY_TITLES));

        return '#<blockquote\b[^>]*>\s*(?:<p\b[^>]*>)?\s*<(?:strong|b)>\s*(' . $titles . ')\s*:?\s*</(?:strong|b)>\s*:?\s*(?:</p>|<br\s*/?>)?\s*(<(ul|ol)\b.*?</\3>)\s*</blockquote>#siu';
    }

    /**
     * Does this HTML contain a box (stored or legacy form)?
     */
    public static function has_box($html) {
        if (!is_string($html) || $html === '') {
            return false;
        }
        if (strpos($html, 'mme-key-info') !== false || strpos($html, '[mme_key_info') !== false) {
            return true;
        }
        foreach (self::LEGACY_TITLES as $t) {
            if (strpos($html, $t) !== false && stripos($html, '<blockquote') !== false) {
                return (bool) preg_match(self::legacy_regex(), $html);
            }
        }
        return false;
    }

    /* ---------- Front end ---------- */

    public function render($content) {
        if (is_admin() || !self::has_box($content) || is_feed()) {
            return $content;
        }

        $self     = $this;
        $original = $content;

        // Stored form.
        $content = preg_replace_callback(self::canonical_regex(), function ($m) use ($self) {
            $inner = $m[1];
            if (!preg_match('#<(ul|ol)\b.*?</\1>#su', $inner, $list)) {
                return $m[0];
            }
            $title = '';
            if (preg_match('#<p\b[^>]*\bmme-key-info__title\b[^>]*>(.*?)</p>#su', $inner, $t)) {
                $title = $t[1];
            }
            return $self->build_box($title, $list[0]);
        }, $content);

        // Legacy blockquote form.
        $content = preg_replace_callback(self::legacy_regex(), function ($m) use ($self) {
            return $self->build_box(self::DEFAULT_TITLE, $m[2]);
        }, (string) $content);

        // preg_* returns null on invalid UTF-8: never blank the post.
        return is_string($content) && $content !== '' ? $content : $original;
    }

    /**
     * [mme_key_info title="..."]<ul>...</ul>[/mme_key_info]
     */
    public function shortcode($atts, $content = '') {
        $atts = shortcode_atts(array('title' => self::DEFAULT_TITLE), $atts, 'mme_key_info');
        if (!preg_match('#<(ul|ol)\b.*?</\1>#su', (string) $content, $list)) {
            return $content;
        }
        return $this->build_box(esc_html($atts['title']), $list[0]);
    }

    public function build_box($title, $list_html) {
        $title = trim(preg_replace('#\s*:\s*$#u', '', wp_strip_all_tags($title)));
        if ($title === '') {
            $title = self::DEFAULT_TITLE;
        }

        $css = '';
        if (!$this->css_printed) {
            // Fallback when the box comes from somewhere wp_head did not see (widgets, AJAX).
            $css = $this->css_tag();
            $this->css_printed = true;
        }

        return $css
            . '<details class="mme-key-info" open>'
            . '<summary class="mme-key-info__title">' . esc_html($title) . '</summary>'
            . '<div class="mme-key-info__body">' . $list_html . '</div>'
            . '</details>';
    }

    public function maybe_print_css() {
        if ($this->css_printed || !is_singular()) {
            return;
        }
        $post = get_queried_object();
        if (!($post instanceof WP_Post) || !self::has_box($post->post_content)) {
            return;
        }
        echo $this->css_tag() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
        $this->css_printed = true;
    }

    private function css_tag() {
        $file = WPMME_DIR . 'assets/css/key-info.css';
        if (!file_exists($file)) {
            return '';
        }
        $css = file_get_contents($file);
        // Minify: drop comments and extra whitespace (about 1.5 KB inline, no extra request).
        $css = preg_replace('#/\*.*?\*/#s', '', $css);
        $css = preg_replace('#\s+#', ' ', $css);
        $css = str_replace(array(' {', '{ ', ' }', '; ', ': ', ', '), array('{', '{', '}', ';', ':', ','), $css);
        return '<style id="wpmme-key-info">' . trim($css) . '</style>';
    }

    /* ---------- Classic editor ---------- */

    public function register_tinymce_plugin($plugins) {
        $plugins['mme_key_info'] = WPMME_URL . 'assets/js/tinymce/keyinfo/plugin.js?ver=' . wpmme_asset_ver('assets/js/tinymce/keyinfo/plugin.js');
        return $plugins;
    }

    public function add_editor_css($mce_css) {
        $url = WPMME_URL . 'assets/css/key-info-editor.css?ver=' . wpmme_asset_ver('assets/css/key-info-editor.css');
        return $mce_css ? $mce_css . ',' . $url : $url;
    }

    public function add_tinymce_button($buttons) {
        if (!in_array('mme_key_info', $buttons, true)) {
            $pos = array_search('blockquote', $buttons, true);
            if ($pos === false) {
                $buttons[] = 'mme_key_info';
            } else {
                array_splice($buttons, $pos + 1, 0, array('mme_key_info'));
            }
        }
        return $buttons;
    }

    /* ---------- Conversion of old posts (used by WP-CLI) ---------- */

    /**
     * Rewrite legacy blockquote boxes to the stored form. Returns the new content
     * (unchanged when nothing matched).
     */
    public static function convert_legacy($content) {
        $new = preg_replace_callback(self::legacy_regex(), function ($m) {
            $list = preg_replace('#<!--\s*obsidian\s*-->#', '', $m[2]);
            return '<div class="mme-key-info">' . "\n"
                . '<p class="mme-key-info__title">' . self::DEFAULT_TITLE . '</p>' . "\n"
                . $list . "\n"
                . '</div>';
        }, $content);

        return is_string($new) ? $new : $content;
    }
}
