jQuery(document).ready(function($) {
    const btn = $('#vnspo-analyze-aeo');
    const container = $('#aeo-results-box');
    const scoreText = $('.aeo-score-text');
    const gaugeValue = $('.gauge-value');

    // Mặc định cung tròn là 125, offset 125 -> 0 (đầy kim)
    const MAX_DASHARRAY = 125;

    function getColorForScore(score) {
        if (score < 40) return '#ef4444'; // Đỏ (Yếu)
        if (score <= 70) return '#eab308'; // Vàng (Cần cố gắng)
        return '#22c55e'; // Xanh (Sẵn sàng húp traffic)
    }

    function setGauge(score) {
        const offset = MAX_DASHARRAY - (score / 100) * MAX_DASHARRAY;
        gaugeValue.css({
            'stroke-dashoffset': offset,
            'stroke': getColorForScore(score)
        });
        
        // Hiệu ứng nhảy số
        $({ countNum: parseInt(scoreText.text()) || 0 }).animate({ countNum: score }, {
            duration: 1000,
            easing: 'swing',
            step: function() {
                scoreText.text(Math.floor(this.countNum));
            },
            complete: function() {
                scoreText.text(score);
            }
        });
    }

    btn.on('click', function(e) {
        e.preventDefault();

        // 1. Thu thập nội dung bài viết hiện tại
        let postContent = '';
        
        // Hỗ trợ Gutenberg Editor (WordPress >= 5.0)
        if (typeof wp !== 'undefined' && wp.data && wp.data.select('core/editor')) {
            postContent = wp.data.select('core/editor').getEditedPostContent();
        } 
        // Hỗ trợ Classic Editor (TinyMCE)
        else if (typeof tinyMCE !== 'undefined' && tinyMCE.activeEditor) {
            postContent = tinyMCE.activeEditor.getContent();
        } 
        // Dự phòng (Textarea thuần)
        else {
            postContent = $('#content').val();
        }

        if (!postContent || postContent.trim().length < 50) {
            alert('Bài viết quá ngắn. Vui lòng viết ít nhất 1-2 đoạn văn trước khi kiểm tra AEO.');
            return;
        }

        // 2. Thay đổi trạng thái nút (Loading)
        const originalText = btn.html();
        btn.html('<span class="dashicons dashicons-update vnspo-spin"></span> Phân tích bằng Cloudflare AI...');
        btn.prop('disabled', true);

        // 3. Gọi Backend PHP (An toàn tuyệt đối, không lộ Secret Key)
        $.ajax({
            url: vnspoAeo.ajax_url,
            type: 'POST',
            data: {
                action: 'vnspo_aeo_check',
                security: vnspoAeo.nonce,
                content: postContent
            },
            success: function(response) {
                if (response.success && response.data) {
                    const data = response.data;
                    
                    // Render Gauge
                    setGauge(data.aeo_score);

                    // Render Checklist
                    $('#aeo-quick-answer').text(data.quick_answer || 'Không tìm thấy câu trả lời tóm tắt.');
                    
                    const missingList = $('#aeo-missing');
                    missingList.empty();
                    if (data.missing_elements && data.missing_elements.length > 0) {
                        data.missing_elements.forEach(item => {
                            missingList.append('<li>' + item + '</li>');
                        });
                    } else {
                        missingList.append('<li style="color: #15803d;">Cấu trúc bài hoàn hảo!</li>');
                    }

                    $('#aeo-entity').text(data.entity_density || 'N/A');

                    // Hiển thị Schema JSON-LD (Format cho người đọc)
                    if (data.generated_schema) {
                        $('#aeo-schema-code').text(JSON.stringify(data.generated_schema, null, 2));
                        $('#aeo-schema-section').slideDown();
                        
                        // Gắn dữ liệu thô vào nút Apply để dùng sau
                        $('#vnspo-apply-schema').data('schema', JSON.stringify(data.generated_schema));
                    } else {
                        $('#aeo-schema-section').slideUp();
                    }

                    // Hiện box kết quả tổng
                    container.slideDown();
                } else {
                    alert('Lỗi: ' + (response.data ? response.data.message : 'Phản hồi không hợp lệ từ máy chủ.'));
                }
            },
            error: function() {
                alert('Lỗi kết nối đến WordPress Server. Vui lòng thử lại.');
            },
            complete: function() {
                // Khôi phục nút
                btn.html(originalText);
                btn.prop('disabled', false);
            }
        });
    });

    // 4. Sự kiện nhấn nút Apply All Schema
    $('#vnspo-apply-schema').on('click', function(e) {
        e.preventDefault();
        const schemaBtn = $(this);
        const rawSchema = schemaBtn.data('schema');
        const statusDiv = $('#vnspo-schema-status');

        if (!rawSchema) return;

        const originalBtnText = schemaBtn.html();
        schemaBtn.html('<span class="dashicons dashicons-update vnspo-spin"></span> Đang nén & Lưu...');
        schemaBtn.prop('disabled', true);
        statusDiv.html('');

        $.ajax({
            url: vnspoAeo.ajax_url,
            type: 'POST',
            data: {
                action: 'vnspo_apply_schema',
                security: vnspoAeo.nonce,
                post_id: vnspoAeo.post_id,
                schema: rawSchema
            },
            success: function(response) {
                if (response.success) {
                    statusDiv.css('color', '#10b981').text(response.data.message);
                    schemaBtn.html('✅ Đã lưu (Minified)');
                } else {
                    statusDiv.css('color', '#ef4444').text(response.data.message);
                    schemaBtn.html(originalBtnText).prop('disabled', false);
                }
            },
            error: function() {
                statusDiv.css('color', '#ef4444').text('Lỗi kết nối khi lưu.');
                schemaBtn.html(originalBtnText).prop('disabled', false);
            }
        });
    });
});
