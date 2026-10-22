<?php

/**
 * Toggle Component
 *
 * Renders a checkbox toggle with label and description.
 *
 * @package VNSPO\Services\Admin\Views\Components
 * @since 1.1.0
 */

namespace VNSPO\Services\Admin\Views\Components;

class Toggle extends BaseComponent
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
				'disabled'    => false,
				'pro_only'    => false,
				'show_border' => true,
				'badge'       => '',
			)
		);
	}

	/**
	 * Render toggle component
	 *
	 * @return string HTML output.
	 */
	public function render()
	{
		$name        = $this->config['name'];
		$label       = $this->config['label'];
		$description = $this->config['description'];
		$disabled    = $this->config['disabled'] || ($this->config['pro_only'] && ! $this->is_pro);
		$show_border = $this->config['show_border'];
		$badge       = isset($this->config['badge']) ? $this->config['badge'] : '';

		$checked       = $this->checked($name);
		$disabled_attr = $disabled ? 'disabled' : '';
		$opacity_style = $disabled ? 'opacity:0.5;' : ''; // Value only
		$border_style  = $show_border ? '' : 'border:none;'; // Value only

		\ob_start();
?>
		<div class="vnspo-toggle-wrapper" style="<?php echo \esc_attr($border_style); ?>">
			<div>
				<div class="vnspo-toggle-label">
					<?php echo \esc_html($label); ?>
					<?php
					if ($badge) {
						echo $badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Badge contains safe HTML 
					}
					?>
					<?php if ($this->config['pro_only']) : ?>
						<?php echo $this->renderProBadge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
						?>
					<?php endif; ?>
				</div>
				<?php if ($description) : ?>
					<p class="vnspo-toggle-desc"><?php echo \wp_kses_post($description); ?></p>
				<?php endif; ?>
			</div>
			<label class="vnspo-switch" style="<?php echo \esc_attr($opacity_style); ?>">
				<input type="checkbox"
					name="vnspo_options[<?php echo \esc_attr($name); ?>]"
					value="1"
					<?php
					echo $checked; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
					<?php
					echo $disabled_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>>
				<span class="vnspo-slider"></span>
			</label>
		</div>
<?php
		return \ob_get_clean();
	}
}
