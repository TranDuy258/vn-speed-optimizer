<?php /** * Base Component Class * * Abstract base class for all UI components in VN Speed Optimizer admin interface. * Provides common functionality for rendering, option handling, and escaping. * * @package VNSPO\Services\Admin\Views\Components * @since 1.1.0 */
 namespace VNSPO\Services\Admin\Views\Components;
 if ( ! defined( 'ABSPATH' ) ) { exit; }
 abstract class BaseComponent {
 /** * Plugin options array * * @var array */
 protected $options;
 /** * Whether user has PRO license * * @var bool */
 protected $is_pro;
 /** * Constructor * * @param array $options Plugin options from get_option('vnspo_options'). * @param bool $is_pro Whether user has PRO license. */
 public function __construct( $options, $is_pro ) {
 $this->options = $options;
 $this->is_pro = $is_pro;
 }
 /** * Render the component * * Must be implemented by child classes. * * @return string HTML output. */
 abstract public function render();
 /** * Get checked attribute for checkbox * * @param string $option_name Option key. * @param int $default Default value (0 or 1). * @return string Checked attribute or empty string. */
 protected function checked( $option_name, $default = 0 ) {
 $value = isset( $this->options[ $option_name ] ) ? $this->options[ $option_name ] : $default;
 return \checked( 1, $value, false );
 }
 /** * Get option value with escaping * * @param string $option_name Option key. * @param string $default Default value. * @return string Escaped value. */
 protected function getValue( $option_name, $default = '' ) {
 $value = isset( $this->options[ $option_name ] ) ? $this->options[ $option_name ] : $default;
 return \esc_attr( $value );
 }
 /** * Get textarea value with escaping * * @param string $option_name Option key. * @param string $default Default value. * @return string Escaped textarea content. */
 protected function getTextareaValue( $option_name, $default = '' ) {
 $value = isset( $this->options[ $option_name ] ) ? $this->options[ $option_name ] : $default;
 return \esc_textarea( $value );
 }
 /** * Check if option is enabled * * @param string $option_name Option key. * @return bool True if enabled. */
 protected function isEnabled( $option_name ) {
 return ! empty( $this->options[ $option_name ] );
 }
 /** * Render PRO badge * * @return string HTML for PRO badge. */
 protected function renderProBadge() {
 return '';
 // CRITICAL FIX v1.1.1: Only render badges in admin context
 // Prevents badge HTML from leaking into frontend pages
 if ( ! is_admin() ) {
 return '';
 }
 if ( $this->is_pro ) {
 return '';
 }
 return '';
 }
 }
 
