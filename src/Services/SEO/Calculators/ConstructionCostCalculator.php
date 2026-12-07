<?php
/**
 * Công cụ Dự Toán Chi Phí Xây Nhà Trọn Gói Đà Nẵng (Interactive Cost Estimator)
 * 
 * Widget tương tác tăng Time-on-Site, giảm Bounce Rate, định vị Tổng Thầu Toàn Thiện Phát tại Đà Nẵng.
 *
 * @package VNSPO\Services\SEO\Calculators
 * @since 1.2.6
 */

namespace VNSPO\Services\SEO\Calculators;

if (! defined('ABSPATH')) {
	exit;
}

class ConstructionCostCalculator
{
	/**
	 * Render widget giao diện và logic tính toán
	 *
	 * @param array $atts Thuộc tính shortcode
	 * @return string Mã HTML/CSS/JS của widget
	 */
	public static function render($atts = array())
	{
		$defaults = array(
			'title'       => 'Dự Toán Chi Phí Xây Nhà Trọn Gói Tại Đà Nẵng',
			'subtitle'    => 'Ước tính kinh phí xây dựng phần thô & trọn gói chuẩn đơn giá thị trường Đà Nẵng 2026',
			'primary_color' => '#0056b3',
			'hotline'     => '0903.950.189',
		);
		$atts = shortcode_atts($defaults, $atts, 'vnspo_cost_estimator');

		$widget_id = 'vnspo-cost-calc-' . wp_rand(100, 999);

		ob_start();
		?>
		<div id="<?php echo esc_attr($widget_id); ?>" class="vnspo-cost-calculator" style="margin: 30px 0; padding: 28px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05); font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #1e293b;">
			<div style="border-bottom: 2px solid #f1f5f9; padding-bottom: 16px; margin-bottom: 22px;">
				<div style="display: inline-block; background: #e0f2fe; color: #0369a1; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 20px; text-transform: uppercase; margin-bottom: 8px;">
					Công Cụ Dự Toán Đà Nẵng
				</div>
				<h3 style="margin: 0 0 6px 0; color: #0f172a; font-size: 22px; font-weight: 700;">
					<?php echo esc_html($atts['title']); ?>
				</h3>
				<p style="margin: 0; color: #64748b; font-size: 14px;">
					<?php echo esc_html($atts['subtitle']); ?>
				</p>
			</div>

			<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; margin-bottom: 24px;">
				<!-- Loại công trình -->
				<div>
					<label style="display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
						Loại công trình
					</label>
					<select class="calc-type" style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; background: #f8fafc;">
						<option value="pho">Nhà phố liền kề (1-3 mặt tiền)</option>
						<option value="bietthu">Biệt thự phố / Biệt thự mini</option>
						<option value="canho">Căn hộ dịch vụ / Khách sạn mini</option>
						<option value="vanphong">Tòa nhà văn phòng cho thuê</option>
					</select>
				</div>

				<!-- Diện tích sàn -->
				<div>
					<label style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
						<span>Diện tích đất / sàn (m²)</span>
						<span class="calc-area-val" style="color: #0284c7; font-weight: 700;">100 m²</span>
					</label>
					<input type="range" class="calc-area" min="30" max="500" step="5" value="100" style="width: 100%; accent-color: #0284c7;">
				</div>

				<!-- Số tầng -->
				<div>
					<label style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
						<span>Số tầng (lầu)</span>
						<span class="calc-floors-val" style="color: #0284c7; font-weight: 700;">3 tầng</span>
					</label>
					<input type="range" class="calc-floors" min="1" max="7" step="1" value="3" style="width: 100%; accent-color: #0284c7;">
				</div>

				<!-- Loại móng -->
				<div>
					<label style="display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
						Giải pháp móng
					</label>
					<select class="calc-foundation" style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; background: #f8fafc;">
						<option value="0.4" selected>Móng cọc bê tông (40% diện tích)</option>
						<option value="0.2">Móng đơn (20% diện tích)</option>
						<option value="0.5">Móng băng (50% diện tích)</option>
						<option value="0.7">Móng bè (70% diện tích)</option>
					</select>
				</div>

				<!-- Loại mái -->
				<div>
					<label style="display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
						Kiểu mái công trình
					</label>
					<select class="calc-roof" style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; background: #f8fafc;">
						<option value="0.5" selected>Mái bằng BTCT + Chống thấm EuroSmart (50%)</option>
						<option value="0.15">Mái tôn cách nhiệt (15%)</option>
						<option value="0.7">Mái ngói kèo sắt (70%)</option>
						<option value="1.0">Mái ngói đúc bê tông (100%)</option>
					</select>
				</div>

				<!-- Gói hoàn thiện -->
				<div>
					<label style="display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">
						Gói vật tư hoàn thiện
					</label>
					<select class="calc-package" style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; background: #f8fafc;">
						<option value="standard" selected>Gói Tiêu Chuẩn (6.200.000 đ/m²)</option>
						<option value="eco">Gói Tiết Kiệm (5.500.000 đ/m²)</option>
						<option value="premium">Gói Cao Cấp (7.500.000 đ/m²)</option>
					</select>
				</div>
			</div>

			<!-- Kết quả tính toán trực tiếp -->
			<div style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #ffffff; padding: 22px; border-radius: 10px; margin-bottom: 20px;">
				<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; text-align: center;">
					<div style="border-right: 1px solid rgba(255,255,255,0.1); padding: 8px;">
						<span style="font-size: 12px; color: #94a3b8; display: block; margin-bottom: 4px;">Tổng diện tích xây dựng quy đổi</span>
						<strong class="calc-res-total-area" style="font-size: 24px; color: #38bdf8;">390 m²</strong>
					</div>
					<div style="border-right: 1px solid rgba(255,255,255,0.1); padding: 8px;">
						<span style="font-size: 12px; color: #94a3b8; display: block; margin-bottom: 4px;">Chi phí phần thô &amp; nhân công</span>
						<strong class="calc-res-rough" style="font-size: 24px; color: #facc15;">1.462.500.000 đ</strong>
					</div>
					<div style="padding: 8px;">
						<span style="font-size: 12px; color: #94a3b8; display: block; margin-bottom: 4px;">Dự toán trọn gói chìa khóa trao tay</span>
						<strong class="calc-res-full" style="font-size: 26px; color: #4ade80;">2.418.000.000 đ</strong>
					</div>
				</div>
			</div>

			<!-- Kêu gọi hành động (CTA & Zalo Router) -->
			<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; background: #f8fafc; padding: 14px 18px; border-radius: 8px; border: 1px solid #e2e8f0;">
				<div style="font-size: 13px; color: #475569;">
					<strong style="color: #0f172a;">* Lưu ý từ Kỹ sư Toàn Thiện Phát:</strong> Đơn giá trên đã bao gồm chống thấm bảo hành 5 năm &amp; vật tư kiểm định.
				</div>
				<div style="display: flex; gap: 10px; flex-wrap: wrap;">
					<a href="https://zalo.me/<?php echo esc_attr(preg_replace('/[^0-9]/', '', $atts['hotline'])); ?>?text=Chào%20Toàn%20Thiện%20Phát,%20tôi%20vừa%20tính%20dự%20toán%20xây%20nhà%20trên%20web,%20cần%20báo%20giá%20chi%20tiết" target="_blank" rel="noopener" style="display: inline-flex; align-items: center; gap: 6px; background: #0068ff; color: #ffffff; padding: 10px 18px; border-radius: 6px; font-size: 14px; font-weight: 600; text-decoration: none; box-shadow: 0 4px 6px -1px rgba(0, 104, 255, 0.2);">
						Nhận Báo Giá Chi Tiết Qua Zalo
					</a>
					<a href="tel:<?php echo esc_attr(preg_replace('/[^0-9]/', '', $atts['hotline'])); ?>" style="display: inline-flex; align-items: center; gap: 6px; background: #e11d48; color: #ffffff; padding: 10px 18px; border-radius: 6px; font-size: 14px; font-weight: 600; text-decoration: none;">
						Hotline: <?php echo esc_html($atts['hotline']); ?>
					</a>
				</div>
			</div>
		</div>

		<script>
		(function() {
			const container = document.getElementById('<?php echo esc_js($widget_id); ?>');
			if (!container) return;

			const inArea = container.querySelector('.calc-area');
			const inFloors = container.querySelector('.calc-floors');
			const selFoundation = container.querySelector('.calc-foundation');
			const selRoof = container.querySelector('.calc-roof');
			const selPackage = container.querySelector('.calc-package');

			const lblArea = container.querySelector('.calc-area-val');
			const lblFloors = container.querySelector('.calc-floors-val');
			const resTotalArea = container.querySelector('.calc-res-total-area');
			const resRough = container.querySelector('.calc-res-rough');
			const resFull = container.querySelector('.calc-res-full');

			const packagePrices = {
				'eco': 5500000,
				'standard': 6200000,
				'premium': 7500000
			};
			const roughPricePerM2 = 3750000;

			function updateCalc() {
				const area = parseFloat(inArea.value) || 100;
				const floors = parseInt(inFloors.value) || 3;
				const foundationCoeff = parseFloat(selFoundation.value) || 0.4;
				const roofCoeff = parseFloat(selRoof.value) || 0.5;
				const fullPricePerM2 = packagePrices[selPackage.value] || 6200000;

				lblArea.textContent = area + ' m²';
				lblFloors.textContent = floors + ' tầng';

				// Tổng diện tích quy đổi = (Diện tích đất * số tầng) + (Diện tích đất * móng) + (Diện tích đất * mái)
				const floorArea = area * floors;
				const foundationArea = area * foundationCoeff;
				const roofArea = area * roofCoeff;
				const totalArea = Math.round(floorArea + foundationArea + roofArea);

				const roughTotal = totalArea * roughPricePerM2;
				const fullTotal = totalArea * fullPricePerM2;

				resTotalArea.textContent = totalArea.toLocaleString('vi-VN') + ' m²';
				resRough.textContent = roughTotal.toLocaleString('vi-VN') + ' đ';
				resFull.textContent = fullTotal.toLocaleString('vi-VN') + ' đ';
			}

			inArea.addEventListener('input', updateCalc);
			inFloors.addEventListener('input', updateCalc);
			selFoundation.addEventListener('change', updateCalc);
			selRoof.addEventListener('change', updateCalc);
			selPackage.addEventListener('change', updateCalc);

			updateCalc();
		})();
		</script>
		<?php
		return ob_get_clean();
	}
}
