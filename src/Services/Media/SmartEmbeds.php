<?php

namespace VNSPO\Services\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SmartEmbeds
 *
 * "Facade Pattern" for YouTube embeds.
 * Replaces heavy iframes with static thumbnails and a fake play button.
 * Loads the actual iframe only on user interaction.
 *
 * @package VNSPO\Services\Media
 * @since 1.2.0
 */
class SmartEmbeds {


	public function __construct() {
		$options = \get_option( 'vnspo_options', array() );

		// Check if enabled (Default: Disabled)
		if ( empty( $options['smart_embeds'] ) ) {
			return;
		}

		\add_filter( 'the_content', array( $this, 'replace_youtube_embeds' ), 999 );
		\add_action( 'wp_footer', array( $this, 'output_facade_script' ) );
		\add_action( 'wp_head', array( $this, 'output_facade_css' ) );
	}

	/**
	 * Replace YouTube iframes with Facade
	 */
	public function replace_youtube_embeds( $content ) {
		if ( ! is_string( $content ) || strpos( $content, 'youtu' ) === false ) {
			return $content;
		}

		// Pattern for youtube.com/embed/VIDEO_ID
		$pattern_embed = '/<iframe[^>]*src=["\'](?:https?:)?\/\/(?:www\.)?youtube\.com\/embed\/([a-zA-Z0-9_-]{11})["\'][^>]*><\/iframe>/i';

		// Pattern for youtu.be (less common in iframes but possible in oEmbeds)
		// Usually WP oEmbeds result in youtube.com/embed regex above.

		return preg_replace_callback( $pattern_embed, array( $this, 'build_facade' ), $content );
	}

	/**
	 * Build the HTML Facade
	 */
	public function build_facade( $matches ) {
		$video_id  = $matches[1];
		$thumbnail = "https://i.ytimg.com/vi/{$video_id}/hqdefault.jpg";

		// Preserving width/height would be ideal, but regex above catches whole tag.
		// For simplicity/responsiveness, we use a 16:9 aspect ratio container.

		ob_start();
		?>
		<div class="vnspo-smart-embed" data-vid="<?php echo \esc_attr( $video_id ); ?>" style="background-image: url('<?php echo \esc_url( $thumbnail ); ?>');">
			<div class="vnspo-play-btn"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * CSS for Facade
	 */
	public function output_facade_css() {
		?>
		<style>
			.vnspo-smart-embed {
				position: relative;
				width: 100%;
				height: 0;
				padding-bottom: 56.25%;
				/* 16:9 Aspect Ratio */
				background-size: cover;
				background-position: center;
				cursor: pointer;
				background-color: #000;
			}

			.vnspo-smart-embed iframe {
				position: absolute;
				top: 0;
				left: 0;
				width: 100%;
				height: 100%;
				border: 0;
			}

			.vnspo-play-btn {
				position: absolute;
				top: 50%;
				left: 50%;
				width: 68px;
				height: 48px;
				transform: translate(-50%, -50%);
				background-color: transparent;
				background-image: url('data:image/svg+xml;base64,PHN2ZyBoZWlnaHQ9IjEwMCUiIHZlcnNpb249IjEuMSIgdmlld0JveD0iMCAwIDY4IDQ4IiB3aWR0aD0iMTAwJSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cGF0aCBjbGFzcz0ieXRwLWxhcmdlLXBsYXktYnV0dG9uLWJnIiBkPSJNmDc2LjUzLDcwLjk2YzAtMi4xOS0xLjY1LTMuOTktMy42OC00LjAyQzM3LjY1LDY2LjkxLDIyLjQyLDY2LjksOC45Myw2Ni45NGMtMi4wMywwLjAzLTMuNjgsMS44My0zLjY4LDQuMDJ2NjcuNzhjMCwyLjE5LDEuNjUsMy45OSwzLjY4LDQuMDJjMTMuNDksMC4wMywyOC43MiwwLjAzLDQzLjkyLDAuMDFjMi4wMy0wLjAzLDMuNjgtMS44MywzLjY4LTQuMDJWOjAuOTZ6IiBmaWxsPSIjMWYxZjFmIiBmaWxsLW9wYWNpdHk9Ii44Ii8+PHBhdGggZD0iTTI3LjQsMTA0LjN2LTQwLjZMNjMsODRMMjcuNCwxMDQuM3oiIGZpbGw9IiNmZmYiLz48L3N2Zz4=');
				/* Encoded standard YouTube play button SVG for performance */
				background-size: contain;
				background-repeat: no-repeat;
				transition: all 0.2s ease;
			}

			.vnspo-smart-embed:hover .vnspo-play-btn {
				background-color: red;
				/* Basic hover effect (filter based or swapping SVG is better but this is simple) */
				filter: brightness(1.2);
			}
		</style>
		<?php
	}

	/**
	 * JS for Facade Interaction
	 */
	public function output_facade_script() {
		?>
		<script>
			document.addEventListener('DOMContentLoaded', function() {
				var embeds = document.querySelectorAll('.vnspo-smart-embed');
				embeds.forEach(function(embed) {
					embed.addEventListener('click', function() {
						var vid = this.getAttribute('data-vid');
						var iframe = document.createElement('iframe');
						iframe.setAttribute('src', 'https://www.youtube.com/embed/' + vid + '?autoplay=1');
						iframe.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture');
						iframe.setAttribute('allowfullscreen', 'true');
						this.innerHTML = '';
						this.appendChild(iframe);
					});
				});
			});
		</script>
		<?php
	}
}
