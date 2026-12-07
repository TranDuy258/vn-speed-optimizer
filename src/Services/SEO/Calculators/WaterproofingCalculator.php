<?php
/**
 * Công cụ Tính Định Mức & Chi Phí Vật Tư Chống Thấm (Waterproofing Material Estimator)
 * 
 * Widget tương tác giữ chân người dùng cho 63 tỉnh thành & bài viết giải pháp kỹ thuật.
 *
 * @package VNSPO\Services\SEO\Calculators
 * @since 1.2.6
 */

namespace VNSPO\Services\SEO\Calculators;

if (! defined('ABSPATH')) {
	exit;
}

class WaterproofingCalculator
{
	/**
	 * Render widget tính toán vật tư chống thấm
	 *
	 * @param array $atts Thuộc tính shortcode
	 * @return string Mã HTML/CSS/JS của widget
	 */
	public static function render($atts = array())
	{
		$defaults = array(
			'title'       => 'Công Cụ Tính Định Mức &amp; Chi Phí Vật Tư Chống Thấm',
			'subtitle'    => 'Tự động tính toán số lượng thùng/bộ vật tư và chi phí theo diện tích thực tế',
			'province'    => 'Toàn Quốc',
			'hotline'     => '0903.950.189',
		);
		$atts = shortcode_atts($defaults, $atts, 'vnspo_waterproofing_calculator');

		$widget_id = 'vnspo-wp-calc-' . wp_rand(100, 999);

		ob_start();
		?>
		<div id="<?php echo esc_attr($widget_id); ?>" class="vnspo-waterproofing-calculator" style="margin: 30px 0; padding: 26px; background: #ffffff; border: 1px solid #cbd5e1; border-top: 5px solid #0284c7; border-radius: 12px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05); font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #1e293b;">
			<div style="border-bottom: 1px solid #f1f5f9; padding-bottom: 14px; margin-bottom: 20px;">
				<div style="display: inline-flex; align-items: center; gap: 6px; background: #f0fdf4; color: #16a34a; font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 20px; text-transform: uppercase; margin-bottom: 6px;">
					<span>Vật Liệu EuroSmart - Cung Cấp <?php echo esc_html($atts['province']); ?></span>
				</div>
				<h3 style="margin: 0 0 6px 0; color: #0f172a; font-size: 20px; font-weight: 700;">
					<?php echo esc_html($atts['title']); ?>
				</h3>
				<p style="margin: 0; color: #64748b; font-size: 14px;">
					<?php echo esc_html($atts['subtitle']); ?>
				</p>
			</div>

			<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 18px; margin-bottom: 22px;">
				<!-- Hạng mục thi công -->
				<div>
					<label style="display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
						Hạng mục chống thấm
					</label>
					<select class="wp-category" style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; background: #f8fafc;">
						<option value="san_mai" selected>Sàn Mái / Sân Thượng Lộ Thiên</option>
						<option value="nha_ve_sinh">Nhà Vệ Sinh / Ban Công / Cổ Ống</option>
						<option value="tang_ham">Tầng Hầm / Hố Pít Thang Máy</option>
						<option value="ho_boi">Hồ Cá Koi / Bể Nước Sinh Hoạt</option>
					</select>
				</div>

				<!-- Diện tích thi công -->
				<div>
					<label style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
						<span>Diện tích bề mặt (m²)</span>
						<span class="wp-area-val" style="color: #0284c7; font-weight: 700;">50 m²</span>
					</label>
					<input type="range" class="wp-area" min="5" max="500" step="5" value="50" style="width: 100%; accent-color: #0284c7;">
				</div>

				<!-- Loại vật tư -->
				<div>
					<label style="display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
						Dòng sản phẩm đề xuất
					</label>
					<select class="wp-product" style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; background: #f8fafc;">
						<option value="eurosmart_poly">EuroSmart Polyurethane Siêu Co Giãn</option>
						<option value="eurosmart_2k" selected>EuroSmart Flex 2 Thành Phần (Gốc Xi Măng Polymer)</option>
						<option value="eurosmart_crystal">EuroSmart Crystal Thẩm Thấu Kết Tinh</option>
					</select>
				</div>
			</div>

			<!-- Bảng thông số bóc tách chi tiết -->
			<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px; margin-bottom: 20px;">
				<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px;">
					<div style="background: #ffffff; padding: 12px; border-radius: 6px; border: 1px solid #e2e8f0;">
						<span style="font-size: 12px; color: #64748b; display: block;">Định mức tiêu chuẩn</span>
						<strong class="wp-res-rate" style="font-size: 16px; color: #0f172a;">1.8 kg/m² (quét 2 lớp)</strong>
					</div>
					<div style="background: #ffffff; padding: 12px; border-radius: 6px; border: 1px solid #e2e8f0;">
						<span style="font-size: 12px; color: #64748b; display: block;">Số lượng thùng/bộ cần dùng</span>
						<strong class="wp-res-kits" style="font-size: 16px; color: #0284c7;">5 bộ (bộ 20kg)</strong>
					</div>
					<div style="background: #ffffff; padding: 12px; border-radius: 6px; border: 1px solid #e2e8f0;">
						<span style="font-size: 12px; color: #64748b; display: block;">Lưới thủy tinh gia cố góc</span>
						<strong class="wp-res-mesh" style="font-size: 16px; color: #0f172a;">1 cuộn (khổ 1m x 50m)</strong>
					</div>
					<div style="background: #ffffff; padding: 12px; border-radius: 6px; border: 1px solid #e2e8f0;">
						<span style="font-size: 12px; color: #64748b; display: block;">Giá vật tư tại tổng kho</span>
						<strong class="wp-res-cost" style="font-size: 18px; color: #16a34a;">Liên hệ báo giá theo bao/bộ</strong>
					</div>
				</div>
				<div style="margin-top: 12px; font-size: 12px; color: #64748b; display: flex; align-items: center; gap: 8px;">
					<span style="color: #eab308;">⏱️</span>
					<span>Thời gian khô: <strong>2 - 4h</strong> giữa các lớp. Tiêu chuẩn nghiệm thu: <strong>Ngâm thử nước 24h - 48h</strong> trước khi lát gạch.</span>
				</div>
				<p style="margin: 10px 0 0; font-size: 12px; color: #64748b; line-height: 1.5;">Giá vật tư tính theo giá mua tại tổng kho và quy cách bao/bộ; chưa gồm vận chuyển, nhân công và lợi nhuận của nhà thầu. Liên hệ tổng kho để xác nhận giá hiện hành của sản phẩm.</p>
			</div>

			<!-- CTA đặt hàng chành xe toàn quốc -->
			<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; background: #e0f2fe; padding: 12px 18px; border-radius: 8px;">
				<div style="font-size: 13px; color: #0369a1;">
					<strong>Giao Chành Xe Toàn Quốc:</strong> Nhận hàng từ 8h - 36h tùy tỉnh thành. Miễn phí gửi mẫu công trình.
				</div>
				<div style="display: flex; gap: 8px;">
					<a href="https://zalo.me/<?php echo esc_attr(preg_replace('/[^0-9]/', '', $atts['hotline'])); ?>?text=Chào%20Tổng%20Kho,%20tôi%20ở%20<?php echo esc_attr(rawurlencode($atts['province'])); ?>%20cần%20báo%20giá%20sỉ%20vật%20tư%20chống%20thấm" target="_blank" rel="noopener" style="display: inline-flex; align-items: center; background: #0068ff; color: #ffffff; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; text-decoration: none;">
						Báo Giá Sỉ Đại Lý Qua Zalo
					</a>
				</div>
			</div>
		</div>

		<script>
		(function() {
			const container = document.getElementById('<?php echo esc_js($widget_id); ?>');
			if (!container) return;

			const inCategory = container.querySelector('.wp-category');
			const inArea = container.querySelector('.wp-area');
			const inProduct = container.querySelector('.wp-product');
			const lblArea = container.querySelector('.wp-area-val');

			const resRate = container.querySelector('.wp-res-rate');
			const resKits = container.querySelector('.wp-res-kits');
			const resMesh = container.querySelector('.wp-res-mesh');
			const resCost = container.querySelector('.wp-res-cost');

			const rates = {
				'san_mai': { rate: 1.8, kitWeight: 20, desc: '1.8 kg/m² (quét 2-3 lớp)' },
				'nha_ve_sinh': { rate: 1.5, kitWeight: 20, desc: '1.5 kg/m² (quét 2 lớp vén chân 30cm)' },
				'tang_ham': { rate: 2.2, kitWeight: 25, desc: '2.2 kg/m² (chống áp lực nước cao)' },
				'ho_boi': { rate: 2.0, kitWeight: 20, desc: '2.0 kg/m² (an toàn vi sinh thực phẩm)' }
			};

			function updateCalc() {
				const cat = inCategory.value;
				const area = parseFloat(inArea.value) || 50;
				const cfg = rates[cat] || rates['san_mai'];

				lblArea.textContent = area + ' m²';

				const totalKg = area * cfg.rate;
				const totalKits = Math.ceil(totalKg / cfg.kitWeight);
				const meshRolls = Math.max(1, Math.ceil(area / 40));

				resRate.textContent = cfg.desc;
				resKits.textContent = totalKits + ' bộ (' + cfg.kitWeight + 'kg/bộ)';
				resMesh.textContent = meshRolls + ' cuộn (khổ 1m x 50m)';
				resCost.textContent = 'Liên hệ báo giá theo bao/bộ';
			}

			inCategory.addEventListener('change', updateCalc);
			inArea.addEventListener('input', updateCalc);
			inProduct.addEventListener('change', updateCalc);

			updateCalc();
		})();
		</script>
		<?php
		return ob_get_clean();
	}
}
