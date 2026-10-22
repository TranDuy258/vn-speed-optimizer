<?php

/**
 * Textarea Component
 *
 * Renders a textarea input with label and description.
 *
 * @package VNSPO\Services\Admin\Views\Components
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Components;

class Textarea extends BaseComponent
{


	/**
	 * Component configuration
	 *
	 * @var array
	 */
	private $config;

	/**
	 * Constructor
	 *
	 * @param array $options Plugin options.
	 * @param bool  $is_pro  PRO status.
	 * @param array $config  Component configuration.
	 */
	public function __construct($options, $is_pro, $config)
	{
		parent::__construct($options, $is_pro);

		$this->config = \wp_parse_args(
			$config,
			array(
				'name'        => '',
				'label'       => '',
				'description' => '',
				'placeholder' => '',
				'rows'        => 3,
				'monospace'   => false,
				'disabled'    => false,
			)
		);
	}

	/**
	 * Render textarea component
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		$name        = $this->config['name'];
		$label       = $this->config['label'];
		$description = $this->config['description'];
		$placeholder = $this->config['placeholder'];
		$rows        = $this->config['rows'];
		$disabled    = isset($this->config['disabled']) && $this->config['disabled'];
		$value       = $this->getTextareaValue($name);

		$font_style    = $this->config['monospace'] ? 'font-family:monospace;' : '';
		$disabled_attr = $disabled ? 'disabled' : '';
		$opacity_style = $disabled ? 'opacity:0.6; cursor:not-allowed;' : '';

		\ob_start();
?>
		<div class="vnspo-textarea-wrapper" style="margin-bottom:12px; <?php echo \esc_attr($opacity_style); ?>">
			<?php if ($label) : ?>
				<label class="vnspo-toggle-label" style="display:block; margin-bottom:8px;">
					<?php echo \esc_html($label); ?>
				</label>
			<?php endif; ?>

			<textarea
				name="vnspo_options[<?php echo \esc_attr($name); ?>]"
				rows="<?php echo \esc_attr($rows); ?>"
				placeholder="<?php echo \esc_attr($placeholder); ?>"
				<?php echo $disabled_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
				?>
				style="width:100%; <?php echo \esc_attr($font_style); ?> font-size:12px; background:var(--vnspo-bg); color:var(--vnspo-text); border:1px solid var(--vnspo-border); border-radius:4px; padding:8px;"><?php echo \esc_textarea($value); ?></textarea>

			<?php if ($description) : ?>
				<small style="color:var(--vnspo-desc); display:block; margin-top:4px;">
					<?php echo \esc_html($description); ?>
				</small>
			<?php endif; ?>
		</div>
<?php
		return \ob_get_clean();
	}
}
