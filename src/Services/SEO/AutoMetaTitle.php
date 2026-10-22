<?php

/**
 * AutoMetaTitle Service
 *
 * Automatically optimizes meta titles with %variables% support
 * Inspired by Rank Math Pro title optimization
 *
 * @package VNSPO
 */

namespace VNSPO\Services\SEO;

defined('ABSPATH') || exit;

class AutoMetaTitle
{

	/**
	 * Boot the service
	 */
	public function boot()
	{
		$options = get_option('vnspo_options', array());

		if (empty($options['auto_meta_title'])) {
			return;
		}

		// Modify title tag
		add_filter('wp_title', array($this, 'optimize_title'), 999, 3);
		add_filter('document_title_parts', array($this, 'optimize_title_parts'), 999);
	}

	/**
	 * Optimize title parts (WP 4.4+)
	 *
	 * @param array $title Title parts.
	 * @return array Modified title parts.
	 */
	public function optimize_title_parts($title)
	{
		$options = get_option('vnspo_options', array());
		$format  = isset($options['title_format']) ? $options['title_format'] : '%title% %sep% %sitename%';

		// Get current title
		$current_title = isset($title['title']) ? $title['title'] : '';

		if (empty($current_title)) {
			return $title;
		}

		// Replace variables
		$optimized = $this->replace_vars($format, $current_title);

		// Truncate if too long
		if (strlen($optimized) > 60) {
			$optimized = substr($optimized, 0, 57) . '...';
		}

		// Override title
		$title['title'] = $optimized;
		unset($title['site']); // Remove site from being appended again
		unset($title['tagline']);

		return $title;
	}

	/**
	 * Optimize legacy title
	 *
	 * @param string $title    Title.
	 * @param string $sep      Separator.
	 * @param string $seplocation Location of separator.
	 * @return string Modified title.
	 */
	public function optimize_title($title, $sep = '', $seplocation = '')
	{
		$options = get_option('vnspo_options', array());
		$format  = isset($options['title_format']) ? $options['title_format'] : '%title% %sep% %sitename%';

		return $this->replace_vars($format, $title);
	}

	/**
	 * Replace %variables% in format
	 *
	 * @param string $format Format string.
	 * @param string $title  Current title.
	 * @return string Processed title.
	 */
	private function replace_vars($format, $title)
	{
		$replacements = array(
			'%title%'    => $title,
			'%sitename%' => get_bloginfo('name'),
			'%sep%'      => '|',
			'%tagline%'  => get_bloginfo('description'),
		);

		// Add post-specific variables if applicable
		if (is_singular()) {
			$post = get_post();

			if ($post) {
				$replacements['%post_title%'] = get_the_title($post);
				$replacements['%author%']     = get_the_author_meta('display_name', $post->post_author);
				$replacements['%date%']       = get_the_date('', $post);
			}
		}

		return trim(str_replace(array_keys($replacements), array_values($replacements), $format));
	}
}
