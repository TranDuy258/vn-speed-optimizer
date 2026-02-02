<?php

namespace VNSPO\Services;

if (!defined('ABSPATH')) {
    exit;
}

class YouTubeLazy
{
    public function __construct()
    {
        // Only hook if enabled
        $options = get_option('vnspo_options');
        if (!empty($options['youtube_lazy'])) {
            add_filter('the_content', [$this, 'replaceEmbeds']);
            add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
        }
    }

    public function replaceEmbeds($content)
    {
        // Regex to find YouTube iframes
        $pattern = '/<iframe[^>]+src=["\'](?:https?:)?\/\/(?:www\.)?(?:youtube\.com\/embed\/|youtube-nocookie\.com\/embed\/)([a-zA-Z0-9_-]+)([^"\']*)["\'][^>]*><\/iframe>/i';

        return preg_replace_callback($pattern, function ($matches) {
            $video_id = $matches[1];

            // High quality thumbnail
            $thumbnail = "https://i.ytimg.com/vi/{$video_id}/sddefault.jpg";

            // Return placeholder structure
            return sprintf(
                '<div class="vnspo-yt-lazy" data-vid="%s">
                    <img src="%s" alt="YouTube Video Preview" />
                    <button class="vnspo-yt-play" aria-label="Play Video">
                        <svg viewBox="0 0 68 48"><path d="M66.52,7.74c-0.78-2.93-2.49-5.41-5.42-6.19C55.79,.13,34,0,34,0S12.21,.13,6.9,1.55 C3.97,2.33,2.27,4.81,1.48,7.74C0.06,13.05,0,24,0,24s0.06,10.95,1.48,16.26c0.78,2.93,2.49,5.41,5.42-6.19 C12.21,47.87,34,48,34,48s21.79-0.13,27.1-1.55c2.93-0.78,4.64-3.26,5.42-6.19C67.94,34.95,68,24,68,24S67.94,13.05,66.52,7.74z M27,34V14l17,10L27,34z"></path></svg>
                    </button>
                 </div>',
                esc_attr($video_id),
                esc_url($thumbnail)
            );
        }, $content);
    }

    public function enqueueAssets()
    {
        wp_enqueue_script('vnspo-yt-lazy', VNSPO_URL . 'assets/js/youtube-lazy.js', [], VNSPO_VERSION, true);
        wp_enqueue_style('vnspo-yt-lazy', VNSPO_URL . 'assets/css/youtube-lazy.css', [], VNSPO_VERSION);
    }
}
