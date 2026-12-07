<?php namespace VNSPO\Services\Optimization;
 defined('ABSPATH') || exit;
 /** * PaintContainOptimizer — CSS contain/layout/paint optimization. * * Injects CSS contain rules to isolate component rendering, * preventing layout thrashing and reducing paint complexity: * 1. contain: layout — isolate layout recalculations * 2. contain: paint — prevent paint outside element bounds * 3. contain: content — shorthand for layout + paint * 4. contain: strict — full isolation (layout + paint + style + size) * * Reduces CLS and improves rendering performance. * * @since 1.2.1 */
 class PaintContainOptimizer {
 private $options;
 /** Known widget/component selectors */
 private static $default_targets = array( 'contain-layout' => array( '.widget', '.sidebar', '#secondary', '#comments', '.entry-content', '.post-content', 'article', '.navigation', '.site-footer', ), 'contain-paint' => array( '.hero', '.banner', '.featured', 'header', 'nav', '.social-icons', '.share-buttons', '.cookie-notice', ), 'contain-content' => array( '.sidebar .widget', '.widget-area .widget', '#comments .comment', '.comment-list .comment', '.products .product', '.woocommerce .product', ), );
 public function __construct() {
 $this->options = \get_option('vnspo_options', array());
 }
 public function boot() {
 if (! $this->is_enabled()) {
 return;
 }
 \add_action('wp_head', array($this, 'inject_contain_css'), 1);
 \add_filter('post_class', array($this, 'add_contain_to_posts'), 20, 3);
 \add_filter('body_class', array($this, 'add_contain_to_body'), 20);
 }
 public function is_enabled() {
 return $this->option('paint_contain_enabled', false);
 }
 /** * Inject contain CSS rules into <head>. */
 public function inject_contain_css() {
 $contain_type = $this->option('paint_contain_type', 'layout');
 $selectors = $this->get_target_selectors($contain_type);
 if (empty($selectors)) {
 return;
 }
 $rules = array();
 foreach ($selectors as $selector) {
 $selector = trim($selector);
 if (empty($selector) || strpos($selector, '#') === 0 || strpos($selector, '//') !== false) {
 continue;
 }
 $rules[] = $selector . ' { contain: ' . \esc_attr($contain_type) . '; }';
 }
 if (empty($rules)) {
 return;
 }
 $css = implode("\n", $rules);
 // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized via wp_strip_all_tags for inline CSS.
 printf( '<style id="vnspo-paint-contain" type="text/css">%s</style>' . "\n", \wp_strip_all_tags($css) );
 }
 /** * Add contain class to posts/articles. */
 public function add_contain_to_posts($classes, $class, $post_id) {
 if (! $this->option('paint_contain_posts', true)) {
 return $classes;
 }
 $classes[] = 'vnspo-contain-layout';
 return $classes;
 }
 /** * Add contain class to body. */
 public function add_contain_to_body($classes) {
 $body_contain = $this->option('paint_contain_body', 'none');
 if ($body_contain !== 'none') {
 $classes[] = 'vnspo-contain-' . $body_contain;
 }
 return $classes;
 }
 /** * Get target selectors based on contain type. */
 private function get_target_selectors($type) {
 // Check for custom selectors
 $custom_key = 'paint_contain_selectors_' . $type;
 $custom = $this->option($custom_key, '');
 if (! empty($custom)) {
 $lines = explode("\n", $custom);
 return array_filter(array_map('trim', $lines));
 }
 // Default selectors
 $default_key = 'paint_contain_targets_' . $type;
 $default = $this->option($default_key, '');
 if (! empty($default)) {
 $lines = explode("\n", $default);
 return array_filter(array_map('trim', $lines));
 }
 // Built-in defaults
 if (isset(self::$default_targets[$type])) {
 return self::$default_targets[$type];
 }
 return self::$default_targets['contain-layout'];
 }
 /** * Get all contain CSS for a page (for REST API). */
 public function get_contain_css() {
 $types = array('layout', 'paint', 'content', 'strict');
 $all_rules = array();
 foreach ($types as $type) {
 $selectors = $this->get_target_selectors($type);
 foreach ($selectors as $sel) {
 $all_rules[] = array( 'selector' => $sel, 'contain' => $type, 'rule' => $sel . ' { contain: ' . $type . '; }', );
 }
 }
 return $all_rules;
 }
 /** * Estimate performance improvement from contain rules. * Returns approximate reduction in style recalculations. */
 public function estimate_improvement() {
 $total_selectors = 0;
 $selectors = $this->get_target_selectors($this->option('paint_contain_type', 'layout'));
 $total_selectors = count($selectors);
 // Rough estimate: each selector eliminates ~2-5 style recalculations
 $saved_recalculations = $total_selectors * 3;
 $estimated_ms = round($saved_recalculations * 0.5, 1);
 // ~0.5ms per recalc
 return array( 'selectors_count' => $total_selectors, 'saved_recalculations'=> $saved_recalculations, 'estimated_ms' => $estimated_ms, 'cls_reduction' => 'medium', 'render_reduction' => 'low', );
 }
 /** * Register REST API. */
 public function register_rest_routes() {
 \register_rest_route('vnspo/v1', '/paint-contain-css', array( 'methods' => 'GET', 'callback' => array($this, 'get_contain_css_api'), 'permission_callback' => function () {
 return \current_user_can('manage_options');
 }, ));
 \register_rest_route('vnspo/v1', '/paint-contain-estimate', array( 'methods' => 'GET', 'callback' => array($this, 'get_contain_estimate'), 'permission_callback' => function () {
 return \current_user_can('manage_options');
 }, ));
 }
 /** * Get contain CSS via API. */
 public function get_contain_css_api($request) {
 $rules = $this->get_contain_css();
 return new \WP_REST_Response(array( 'success' => true, 'rules' => $rules, 'count' => count($rules), ), 200);
 }
 /** * Get performance estimate via API. */
 public function get_contain_estimate($request) {
 $estimate = $this->estimate_improvement();
 return new \WP_REST_Response(array( 'success' => true, 'estimate' => $estimate, ), 200);
 }
 private function option($key, $default = null) {
 return isset($this->options[$key]) ? $this->options[$key] : $default;
 }
 }
 