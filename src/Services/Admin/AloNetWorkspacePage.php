<?php

namespace VNSPO\Services\Admin;

defined('ABSPATH') || exit;

class AloNetWorkspacePage
{
	public function render()
	{
		return (new \VNSPO\Services\Integration\AloNetClient())->render();
	}
}
