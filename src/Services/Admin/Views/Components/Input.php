<?php

/**
 * Input Component
 *
 * Renders a text input field with label and description.
 *
 * @package VNSPO\Services\Admin\Views\Components
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Components;

class Input extends BaseComponent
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
				'type'        => 'text',
				'default'     => '',
			)
		);
	}

	/**
	 * Render input component
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		$name        = $this->config['name'];
		$label       = $this->config['label'];
		$description = $this->config['description'];
		$placeholder = $this->config['placeholder'];
		$type        = $this->config['type'];
		$value       = $this->getValue($name, $this->config['default']);

		\ob_start();
?>
		<div class="vnspo-input-wrapper" style="margin-bottom:12px;">
			<?php if ($label) : ?>
				<label class="vnspo-toggle-label" style="display:block; margin-bottom:8px;">
					<?php echo \esc_html($label); ?>
				</label>
			<?php endif; ?>

			<input
				type="<?php echo \esc_attr($type); ?>"
				name="vnspo_options[<?php echo \esc_attr($name); ?>]"
				value="<?php echo \esc_attr($value); ?>"
				placeholder="<?php echo \esc_attr($placeholder); ?>"
				style="width:100%; background:var(--vnspo-bg); color:var(--vnspo-text); border:1px solid var(--vnspo-border); border-radius:4px; padding:8px;">

			<?php if ($description) : ?>
				<small style="color:var(--vnspo-desc); display:block; margin-top:4px;">
					<?php echo \wp_kses_post($description); ?>
				</small>
			<?php endif; ?>
		</div>
<?php
		return \ob_get_clean();
	}
}
