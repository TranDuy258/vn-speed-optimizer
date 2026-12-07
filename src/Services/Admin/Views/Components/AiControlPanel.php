<?php

namespace VNSPO\Services\Admin\Views\Components;

defined('ABSPATH') || exit;

class AiControlPanel
{
    private $options;

    public function __construct($options = array())
    {
        $this->options = $options;
        // Fallback if empty options passed but exist in DB
        if (empty($this->options)) {
            $this->options = \get_option('vnspo_options', array());
        }
    }

    public function render()
    {
        ob_start();
?>
        <div class="vnspo-wrapper">
            <!-- Module 1: Smart Eyes -->
            <div class="vnspo-card" style="border-left: 4px solid #8e44ad;">
                <h3 style="color:#8e44ad;">👁️ Smart Eyes (Thị Giác AI)</h3>
                <p><strong>"Mỏ vàng" SEO & Trải nghiệm người dùng.</strong> Module này sử dụng Computer Vision để "nhìn" website của bạn như mắt người thật.</p>

                <table class="form-table">
                    <tr valign="top">
                        <td colspan="2">
                            <label class="vnspo-switch">
                                <input type="checkbox" name="vnspo_options[vnspo_smart_eyes_enabled]" value="1" <?php \checked(1, isset($this->options['vnspo_smart_eyes_enabled']) && $this->options['vnspo_smart_eyes_enabled'], true); ?> />
                                <span class="vnspo-slider round"></span>
                            </label>
                            <strong>Kích hoạt Smart Eyes</strong>
                            <ul style="margin-top:10px; list-style:disc; padding-left:20px; color:#666;">
                                <li><strong>AI Vision SEO:</strong> Tự động nhận diện nội dung ảnh và điền thẻ <code>Alt Text</code> chuẩn SEO.</li>
                                <li><strong>Visual AI Optimizer:</strong> Tự động phát hiện và sửa các lỗi vỡ giao diện (CLS) mà code thường không thấy.</li>
                            </ul>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Module 2: Neural Core -->
            <div class="vnspo-card" style="margin-top:20px; border-left: 4px solid #2980b9;">
                <h3 style="color:#2980b9;">🧠 Neural Core (Lõi Thần Kinh)</h3>
                <p><strong>"Lá chắn" bảo vệ & Tốc độ tuyệt đối.</strong> Bộ não trung tâm quản lý Database, dự đoán hành vi và tự sửa lỗi.</p>

                <table class="form-table">
                    <tr valign="top">
                        <td colspan="2">
                            <label class="vnspo-switch">
                                <input type="checkbox" name="vnspo_options[vnspo_neural_core_enabled]" value="1" <?php \checked(1, isset($this->options['vnspo_neural_core_enabled']) && $this->options['vnspo_neural_core_enabled'], true); ?> />
                                <span class="vnspo-slider round"></span>
                            </label>
                            <strong>Kích hoạt Neural Core</strong>
                            <ul style="margin-top:10px; list-style:disc; padding-left:20px; color:#666;">
                                <li><strong>Self-Healing:</strong> Web "bất tử". Tự động Rollback nếu cấu hình mới gây lỗi.</li>
                                <li><strong>Database Auto-Pilot:</strong> Tự động Index SQL để tăng tốc Database.</li>
                                <li><strong>Predictive Behavior:</strong> "Tiên tri" hành vi, load trang trước khi khách bấm (Zero Latency).</li>
                            </ul>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Module 3: VNSPO_Guardian (Bảo vệ Shell) -->
            <div class="vnspo-card" style="margin-top:20px; border-left: 4px solid #c0392b;">
                <h3 style="color:#c0392b;">🛡️ VNSPO_Guardian (Giáp Bảo vệ)</h3>
                <p><strong>Bảo mật thực thi hệ thống.</strong> Lớp giáp này kiểm soát mọi lệnh shell mà AI hoặc Plugin thực thi.</p>

                <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; border: 1px solid #ddd;">
                    <p style="margin-top:0;"><strong>Trạng thái:</strong> <span style="color: #27ae60;">🟢 Đang bảo vệ (Active)</span></p>
                    <p><strong>Chế độ:</strong> <code>Dry Run Mode</code> (Phê duyệt thủ công trước khi chạy)</p>
                    <p><strong>Whitelist:</strong> <code>wp, convert, jpegoptim, optipng, pngquant, ls, du</code></p>
                </div>

                <div style="margin-top:15px; font-size: 13px; color: #666;">
                    <em>"Security Strictness: Đã kích hoạt bộ quy tắc từ claw-code."</em>
                </div>
            </div>
        </div>
<?php
        return ob_get_clean();
    }
}
