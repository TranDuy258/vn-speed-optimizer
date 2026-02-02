/**
 * VN-Nexus AI Image Optimizer
 * Client-side image optimization using Canvas API
 * 
 * NO external dependencies
 * NO tracking
 * NO data collection
 * 
 * @package VN-Nexus Edge
 * @license GPL-2.0-or-later
 */

(function ($) {
    'use strict';

    // Check if AI optimization is enabled
    if (typeof vnAI === 'undefined' || !vnAI.enabled) {
        return;
    }

    class ImageOptimizer {
        constructor() {
            this.maxDimension = vnAI.maxDimension || 2048;
            this.quality = vnAI.quality || 0.85;
            this.processing = false;
            this.init();
        }

        init() {
            console.log('[VN-Nexus AI] Image Optimizer initialized');
            this.hookMediaUploader();
        }

        hookMediaUploader() {
            const self = this;

            // Hook into all file inputs (more aggressive)
            $(document).on('change', 'input[type="file"]', async function (e) {
                // Check if it's an image input
                const accept = e.target.accept || '';
                if (!accept.includes('image')) {
                    return;
                }

                await self.handleFileInput(e.target);
            });

            console.log('[VN-Nexus AI] File input hooks initialized');
        }

        async handleFileInput(input) {
            if (this.processing) return;

            const files = Array.from(input.files);
            if (files.length === 0) return;

            this.processing = true;
            this.showProgress('Optimizing images...');

            try {
                const optimizedFiles = await this.processFiles(files);

                // Replace files
                const dataTransfer = new DataTransfer();
                optimizedFiles.forEach(f => dataTransfer.items.add(f));
                input.files = dataTransfer.files;

                this.showSuccess(`Optimized ${optimizedFiles.length} image(s)`);
            } catch (error) {
                console.error('[VN-Nexus AI] Optimization error:', error);
                this.showError('Optimization failed, using original files');
            } finally {
                this.processing = false;
                setTimeout(() => this.hideNotice(), 3000);
            }
        }

        async processFiles(files) {
            const optimizedFiles = [];

            for (const file of files) {
                if (file.type.startsWith('image/') && file.size > 10000) {
                    // Only optimize images > 10KB
                    const optimized = await this.optimizeImage(file);
                    optimizedFiles.push(optimized);
                } else {
                    optimizedFiles.push(file);
                }
            }

            return optimizedFiles;
        }

        async optimizeImage(file) {
            return new Promise((resolve, reject) => {
                const reader = new FileReader();

                reader.onerror = () => reject(new Error('Failed to read file'));

                reader.onload = (e) => {
                    const img = new Image();

                    img.onerror = () => reject(new Error('Failed to load image'));

                    img.onload = () => {
                        try {
                            const canvas = this.resizeImage(img);
                            canvas.toBlob((blob) => {
                                if (!blob) {
                                    reject(new Error('Failed to create blob'));
                                    return;
                                }

                                const optimizedFile = new File(
                                    [blob],
                                    file.name.replace(/\.[^.]+$/, '.webp'),
                                    { type: 'image/webp' }
                                );

                                console.log(`[VN-Nexus AI] Optimized: ${file.name} (${this.formatBytes(file.size)} → ${this.formatBytes(blob.size)})`);
                                resolve(optimizedFile);
                            }, 'image/webp', this.quality);
                        } catch (error) {
                            reject(error);
                        }
                    };

                    img.src = e.target.result;
                };

                reader.readAsDataURL(file);
            });
        }

        resizeImage(img) {
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');

            let { width, height } = img;

            // Calculate new dimensions
            if (width > this.maxDimension || height > this.maxDimension) {
                const ratio = Math.min(
                    this.maxDimension / width,
                    this.maxDimension / height
                );
                width = Math.floor(width * ratio);
                height = Math.floor(height * ratio);
            }

            canvas.width = width;
            canvas.height = height;

            // Use high-quality image smoothing
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';

            ctx.drawImage(img, 0, 0, width, height);

            return canvas;
        }

        formatBytes(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
        }

        showProgress(message) {
            this.removeNotice();
            const notice = $('<div class="notice notice-info vn-ai-notice"><p><span class="spinner is-active" style="float:left;margin:0 10px 0 0;"></span>' + message + '</p></div>');
            $('.wrap h1').after(notice);
        }

        showSuccess(message) {
            this.removeNotice();
            const notice = $('<div class="notice notice-success vn-ai-notice is-dismissible"><p>' + message + '</p></div>');
            $('.wrap h1').after(notice);
        }

        showError(message) {
            this.removeNotice();
            const notice = $('<div class="notice notice-error vn-ai-notice is-dismissible"><p>' + message + '</p></div>');
            $('.wrap h1').after(notice);
        }

        removeNotice() {
            $('.vn-ai-notice').remove();
        }

        hideNotice() {
            $('.vn-ai-notice').fadeOut(300, function () {
                $(this).remove();
            });
        }
    }

    // Initialize when DOM is ready
    $(document).ready(function () {
        new ImageOptimizer();
    });

})(jQuery);
