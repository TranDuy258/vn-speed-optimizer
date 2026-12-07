<?php namespace VNSPO\Services\Admin\Views\Components;
 if (! defined('ABSPATH')) {
 exit;
 }
 /** * Badge Component * * Renders status badges for auto features in admin UI. * * @package VNSPO * @since 1.1.0 */
 class Badge {
 /** * Render PRO badge (for inline use in Cards) * * @param bool $is_pro Whether pro version is active * @param bool $is_active Whether the feature is currently active * @return string Badge HTML or empty string */
 public static function renderProBadge($is_pro = false, $is_active = false) {
 return '';
 // CRITICAL FIX v1.1.1: Only render badges in admin context
 if (! is_admin()) {
 return '';
 }
 if ($is_pro) {
 if ($is_active) {
 return '';
 }
 return '';
 }
 // Compatibility path: no locked badge in the WordPress.org build
 return '';
 }
 /** * Render feature badge * * @param string $feature_key Option key (e.g., 'db_optimizer') * @param array $options Plugin options array * @param bool $is_pro_feature Whether feature is PRO-only * @return string HTML badge or empty string */
 public static function render($feature_key, $options, $is_pro_feature = false) {
 // CRITICAL FIX v1.1.1: Only render badges in admin context
 if (! is_admin()) {
 return '';
 }
 $is_enabled = isset($options[$feature_key]) && $options[$feature_key];
 if (! $is_enabled) {
 return '';
 }
 $badge_class = 'vnspo-badge-auto-active';
 $badge_text = 'ACTIVE';
 return sprintf( '<span class="%s">%s</span>', \esc_attr($badge_class), \esc_html($badge_text) );
 }
 }
 
