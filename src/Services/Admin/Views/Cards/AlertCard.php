<?php

namespace VNSPO\Services\Admin\Views\Cards;

use VNSPO\Services\Admin\Views\Components\BaseComponent;

class AlertCard extends BaseComponent
{


	private $alerts;

	public function __construct($alerts)
	{
		// Parent constructor expects options/pro status, but this card is data-driven
		// passing empty arrays as we don't rely on global options for rendering this specific card
		parent::__construct(array(), false);
		$this->alerts = $alerts;
	}

	public function render()
	{
		if (empty($this->alerts)) {
			return '';
		}

		ob_start();
?>
		<div class="vnspo-alerts-container" style="margin-bottom: 20px;">
			<?php foreach ($this->alerts as $alert) : ?>
				<?php
				$class = ('critical' === $alert['level']) ? 'notice-error' : ('info' === $alert['level'] ? 'notice-info' : 'notice-warning');
				$icon  = ('critical' === $alert['level']) ? '⛔' : ('info' === $alert['level'] ? '🤖' : '⚠️');
				?>
				<div class="notice <?php echo esc_attr($class); ?> notice-alt" style="padding:15px; border-left-width: 4px; box-shadow: 0 1px 1px rgba(0,0,0,0.04);">
					<p style="margin: 0; font-size: 14px;">
						<span style="font-size: 16px; margin-right: 5px;"><?php echo \esc_html($icon); ?></span>
						<?php echo wp_kses_post($alert['message']); ?>
					</p>
				</div>
			<?php endforeach; ?>
		</div>
<?php
		return ob_get_clean();
	}
}
