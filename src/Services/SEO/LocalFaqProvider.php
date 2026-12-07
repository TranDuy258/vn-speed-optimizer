<?php
/**
 * Local Proof, FAQ Provider & Conversion Funnel Engine (63 Provinces)
 *
 * Chịu trách nhiệm:
 * 1. Cung cấp dữ liệu nhà xe, chành xe đối tác logistics thực tế theo từng tỉnh/vùng miền.
 * 2. Tự động sinh 3 câu hỏi FAQ chuyên sâu theo khí hậu địa phương chống lỗi Doorway Pages.
 * 3. Xuất Schema JSON-LD FAQPage chuẩn Google Search Rich Results.
 * 4. Tạo Phễu chuyển đổi thông minh: Zalo Smart Routing prefill theo ngữ cảnh tỉnh thành & Tải Báo Giá.
 *
 * @package VNSPO\Services\SEO
 * @since 1.2.6
 */

namespace VNSPO\Services\SEO;

if (! defined('ABSPATH')) {
	exit;
}

class LocalFaqProvider
{
	/**
	 * Bản đồ dữ liệu Chành xe & Hub Logistics thực tế chuyển phát từ Đà Nẵng đi các tỉnh
	 */
	public static function get_logistics_hub($province_slug, $province_name)
	{
		$logistics_map = array(
			// Miền Bắc
			'ha-noi'         => array('depot' => 'Bến xe Nước Ngầm, Bến xe Giáp Bát & Kho Chành Xe Trọng Tấn (Hoàng Mai)', 'carrier' => 'Nhà xe Hiền Phước, Camel Travel, Vận tải Á Châu', 'lead_time' => '24 - 36 giờ'),
			'hai-phong'      => array('depot' => 'Bến xe Vĩnh Niệm & Cảng Đình Vũ (Hải An)', 'carrier' => 'Vận tải Bắc Nam Hoàng Long, Hưng Long', 'lead_time' => '28 - 36 giờ'),
			'quang-ninh'     => array('depot' => 'Bến xe Bãi Cháy (Hạ Long) & Bến xe Mông Dương', 'carrier' => 'Tuyến xe khách Bắc Nam Phúc Xuyên, Vận tải Hải Vân', 'lead_time' => '32 - 40 giờ'),
			'bac-ninh'       => array('depot' => 'Khu Công Nghiệp Yên Phong & Tiên Sơn', 'carrier' => 'Chành xe Trọng Tấn, Chuyển phát Viettel Post Logistics', 'lead_time' => '24 - 36 giờ'),
			'hai-duong'      => array('depot' => 'Bến xe Hải Tân, TP. Hải Dương', 'carrier' => 'Xe tải ghép tuyến QL5, Vận tải Bắc Nam Á Châu', 'lead_time' => '24 - 36 giờ'),
			'hung-yen'       => array('depot' => 'Khu Công Nghiệp Phố Nối A & TP. Hưng Yên', 'carrier' => 'Xe tải liên tỉnh tuyến Bắc Nam, Viettel Post', 'lead_time' => '24 - 36 giờ'),
			'nam-dinh'       => array('depot' => 'Bến xe Nam Định & Cầu Đò Quan', 'carrier' => 'Nhà xe Phương Trang, Xe khách tuyến Đà Nẵng - Nam Định', 'lead_time' => '20 - 30 giờ'),
			'thai-binh'      => array('depot' => 'Bến xe Thái Bình, TP. Thái Bình', 'carrier' => 'Xe tải ghép hàng tuyến Duyên Hải, Chành xe Á Châu', 'lead_time' => '22 - 32 giờ'),
			'thanh-hoa'      => array('depot' => 'Bến xe Phía Nam TP. Thanh Hóa & Ga Thanh Hóa', 'carrier' => 'Nhà xe Vĩnh Quang, Tiến Phương, Chành xe Trọng Tấn', 'lead_time' => '16 - 22 giờ'),
			'nghe-an'        => array('depot' => 'Bến xe Bắc Vinh & Bến xe Chợ Vinh (TP. Vinh)', 'carrier' => 'Nhà xe Kim Chi, Cúc Mừng, Vạn Xuân, Vận tải Đà Vinh', 'lead_time' => '12 - 16 giờ'),
			'ha-tinh'        => array('depot' => 'Bến xe Hà Tĩnh (TP. Hà Tĩnh) & TX. Kỳ Anh', 'carrier' => 'Nhà xe Mãng Loan, Trần Anh, Xe tải tuyến QL1A', 'lead_time' => '10 - 14 giờ'),

			// Miền Trung & Lân Cận
			'thua-thien-hue' => array('depot' => 'Bến xe Phía Nam TP. Huế (An Cựu) & Hương Thủy', 'carrier' => 'Đội xe giao hàng nội bộ EuroSmart / Xe tải tuyến trong ngày', 'lead_time' => '3 - 6 giờ'),
			'quang-tri'      => array('depot' => 'Bến xe Đông Hà & TX. Quảng Trị', 'carrier' => 'Nhà xe Quang Dũng, Xe tải tuyến Đà Nẵng - Lao Bảo', 'lead_time' => '4 - 8 giờ'),
			'quang-binh'     => array('depot' => 'Bến xe Nam Lý (Đồng Hới) & TX. Ba Đồn', 'carrier' => 'Nhà xe Hoàng Long, Lâm Huệ, Xe tải tuyến hằng ngày', 'lead_time' => '6 - 10 giờ'),
			'quang-nam'      => array('depot' => 'TP. Tam Kỳ, TX. Điện Bàn, KCN Điện Nam Điện Ngọc & Núi Thành', 'carrier' => 'Đội xe tải hỏa tốc giao tận chân công trình của EuroSmart', 'lead_time' => '2 - 4 giờ'),
			'quang-ngai'     => array('depot' => 'Bến xe Chín Nghĩa (TP. Quảng Ngãi) & KKT Dung Quất', 'carrier' => 'Nhà xe Chín Nghĩa, Ba Tín, Vận tải Quảng Ngãi', 'lead_time' => '4 - 7 giờ'),
			'binh-dinh'      => array('depot' => 'Bến xe Quy Nhơn & Bến xe Bồng Sơn', 'carrier' => 'Nhà xe Thuận Thảo, Sơn Tùng, Chành xe Trọng Tấn', 'lead_time' => '6 - 10 giờ'),
			'phu-yen'        => array('depot' => 'Bến xe Tuy Hòa & TX. Sông Cầu', 'carrier' => 'Nhà xe Phúc Thuận Thảo, Vận tải Nam Trung Bộ', 'lead_time' => '8 - 12 giờ'),
			'khanh-hoa'      => array('depot' => 'Bến xe Phía Nam Nha Trang & Cam Ranh', 'carrier' => 'Nhà xe Phương Trang, Cúc Tùng, Chành xe Hưng Thịnh', 'lead_time' => '10 - 16 giờ'),
			'ninh-thuan'     => array('depot' => 'Bến xe Phan Rang - Tháp Chàm', 'carrier' => 'Nhà xe Như Quỳnh, Quốc Trung, Tuyến xe tải Bắc Nam', 'lead_time' => '14 - 18 giờ'),
			'binh-thuan'     => array('depot' => 'Bến xe Phan Thiết & TX. La Gi', 'carrier' => 'Nhà xe Phương Trang, Hạnh Cafe, Chành xe Trọng Tấn', 'lead_time' => '16 - 22 giờ'),

			// Tây Nguyên
			'gia-lai'        => array('depot' => 'Bến xe Đức Long Pleiku & TX. An Khê', 'carrier' => 'Nhà xe Mai Linh, Quốc Đạt, Thuận Hưng (Tuyến QL19)', 'lead_time' => '8 - 12 giờ'),
			'kon-tum'        => array('depot' => 'Bến xe Kon Tum & Huyện Đắk Hà', 'carrier' => 'Nhà xe Việt Tân, Quốc Đạt (Tuyến QL14)', 'lead_time' => '6 - 10 giờ'),
			'dak-lak'        => array('depot' => 'Bến xe Phía Bắc Buôn Ma Thuột & TX. Buôn Hồ', 'carrier' => 'Nhà xe Mai Linh, Thuận Thảo, Quốc Đạt', 'lead_time' => '12 - 16 giờ'),
			'lam-dong'       => array('depot' => 'Bến xe Liên Tỉnh Đà Lạt & Bến xe Bảo Lộc', 'carrier' => 'Nhà xe Phương Trang, Thành Bưởi, Chành xe Á Châu', 'lead_time' => '14 - 20 giờ'),

			// Miền Nam & Tây Nam Bộ
			'ho-chi-minh'    => array('depot' => 'Kho Chành Xe Trọng Tấn (Q.12), Bến xe Miền Đông mới & Bến xe An Sương', 'carrier' => 'Vận tải Á Châu, Nhà xe Phương Trang, Vận tải Phượng Hoàng', 'lead_time' => '18 - 24 giờ'),
			'binh-duong'     => array('depot' => 'KCN VSIP 1, KCN Sóng Thần (Dĩ An, Thuận An)', 'carrier' => 'Chành xe Trọng Tấn, Viettel Post Logistics, Xe ghép liên tỉnh', 'lead_time' => '20 - 26 giờ'),
			'dong-nai'       => array('depot' => 'KCN Biên Hòa 2 & Bến xe Tam Hiệp (Biên Hòa)', 'carrier' => 'Vận tải Nam Trung, Chành xe Á Châu', 'lead_time' => '20 - 26 giờ'),
			'ba-ria-vung-tau'=> array('depot' => 'Bến xe Vũng Tàu & TX. Phú Mỹ', 'carrier' => 'Nhà xe Hoa Mai, Toàn Thắng, Xe ghép vật liệu', 'lead_time' => '22 - 28 giờ'),
			'long-an'        => array('depot' => 'Bến xe Long An (TP. Tân An) & KCN Đức Hòa', 'carrier' => 'Xe tải trung chuyển từ Tổng kho TP.HCM, Viettel Post', 'lead_time' => '22 - 30 giờ'),
			'can-tho'        => array('depot' => 'Bến xe Trung Tâm Cần Thơ (Cái Răng)', 'carrier' => 'Nhà xe Phương Trang, Vận tải Trọng Tấn Tây Nam Bộ', 'lead_time' => '26 - 36 giờ'),
			'kien-giang'     => array('depot' => 'Bến xe Rạch Giá & Cảng Tàu Phú Quốc', 'carrier' => 'Nhà xe Phương Trang + Tuyến sà lan / tàu cao tốc Phú Quốc', 'lead_time' => '30 - 44 giờ'),
		);

		if (isset($logistics_map[$province_slug])) {
			return $logistics_map[$province_slug];
		}

		// Fallback mặc định cho các tỉnh thành còn lại
		return array(
			'depot'     => 'Bến xe trung tâm Tỉnh / Điểm tập kết hàng hóa TP. ' . $province_name,
			'carrier'   => 'Mạng lưới xe tải chuyển phát liên tỉnh & Viettel Post Logistics',
			'lead_time' => '24 - 48 giờ',
		);
	}

	/**
	 * Tạo danh sách 3 câu hỏi FAQ chi tiết mang tính kỹ thuật & logistics theo từng tỉnh
	 */
	public static function generate_local_faqs($province_slug, $province_name, $climate_desc)
	{
		$logistics = self::get_logistics_hub($province_slug, $province_name);

		return array(
			array(
				'question' => "Phương thức giao nhận và thời gian vận chuyển vật tư chống thấm từ tổng kho về {$province_name} như thế nào?",
				'answer'   => "EuroSmart - Toàn Thiện Phát liên kết trực tiếp với các đơn vị vận tải chuyên tuyến như: {$logistics['carrier']} và trả hàng tại {$logistics['depot']}. Thời gian giao hàng cam kết từ {$logistics['lead_time']}. Đơn hàng số lượng lớn cho công trình hoặc đại lý được hỗ trợ cước xe tải và giao tận chân công trình tại {$province_name}.",
			),
			array(
				'question' => "Với đặc thù khí hậu tại {$province_name}, nên ưu tiên giải pháp chống thấm nào theo tiêu chuẩn kỹ thuật?",
				'answer'   => "Dựa trên điều kiện thực tế ({$climate_desc}), chúng tôi khuyến nghị áp dụng tiêu chuẩn TCVN 9065:2012 và ASTM C836: Đối với sàn mái bê tông ngoài trời nên sử dụng Màng khò nóng bitum 3mm kết hợp quét lót Primer hoặc Hệ sơn chống thấm Polyurethane (PU) siêu đàn hồi kháng tia UV. Đối với khu vực sàn vệ sinh, bể nước ngầm thì Hóa chất gốc xi măng 2 thành phần đàn hồi cao là giải pháp tối ưu ngăn ngừa rò rỉ triệt để.",
			),
			array(
				'question' => "Chính sách chiết khấu giá sỉ và hỗ trợ kỹ thuật tận nơi tại {$province_name} được áp dụng ra sao?",
				'answer'   => "Chúng tôi áp dụng mức chiết khấu đại lý & thầu thợ tốt nhất thị trường (từ 15% - 35% tùy khối lượng đơn hàng), 100% hàng hóa có đầy đủ chứng chỉ chất lượng CO/CQ. Đội ngũ kỹ sư do KS. Trần Duy chỉ đạo sẵn sàng hỗ trợ bóc tách bản vẽ, tính toán định mức và tư vấn kỹ thuật trực tuyến 24/7 hoặc cử kỹ sư hỗ trợ trực tiếp tại công trình {$province_name} với dự án trên 500m².",
			),
		);
	}

	/**
	 * Tạo Schema JSON-LD FAQPage cho từng tỉnh thành
	 */
	public static function generate_faq_schema($province_slug, $province_name, $climate_desc)
	{
		$faqs = self::generate_local_faqs($province_slug, $province_name, $climate_desc);

		$main_entity = array();
		foreach ($faqs as $item) {
			$main_entity[] = array(
				'@type'          => 'Question',
				'name'           => $item['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $item['answer'],
				),
			);
		}

		return array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $main_entity,
		);
	}

	/**
	 * Render Khối Giao diện FAQ Địa Phương trên trang Landing Page
	 */
	public static function render_local_faq_html($province_slug, $province_name, $climate_desc)
	{
		$faqs      = self::generate_local_faqs($province_slug, $province_name, $climate_desc);
		$logistics = self::get_logistics_hub($province_slug, $province_name);

		ob_start();
		?>
		<!-- Khối Thông Tin Logistics & Chành Xe Địa Phương -->
		<div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 25px; margin-bottom: 30px;">
			<h3 style="color: #003366; font-size: 19px; margin-top: 0; display: flex; align-items: center; gap: 8px;">
				<span>🚚 Mạng Lưới Vận Tải &amp; Điểm Trả Hàng Tại <?php echo esc_html($province_name); ?></span>
			</h3>
			<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; margin-top: 15px;">
				<div style="background: #f8fafc; border-left: 3px solid #0056b3; padding: 12px; border-radius: 4px;">
					<strong style="color: #0056b3; font-size: 13px; display: block; margin-bottom: 4px;">Điểm Tập Kết / Bến Bãi:</strong>
					<span style="font-size: 13.5px; color: #334155;"><?php echo esc_html($logistics['depot']); ?></span>
				</div>
				<div style="background: #f8fafc; border-left: 3px solid #16a34a; padding: 12px; border-radius: 4px;">
					<strong style="color: #16a34a; font-size: 13px; display: block; margin-bottom: 4px;">Đơn Vị / Chành Xe Vận Chuyển:</strong>
					<span style="font-size: 13.5px; color: #334155;"><?php echo esc_html($logistics['carrier']); ?></span>
				</div>
				<div style="background: #f8fafc; border-left: 3px solid #d97706; padding: 12px; border-radius: 4px;">
					<strong style="color: #d97706; font-size: 13px; display: block; margin-bottom: 4px;">Thời Gian Giao Tận Nơi:</strong>
					<span style="font-size: 13.5px; color: #334155; font-weight: bold;"><?php echo esc_html($logistics['lead_time']); ?></span>
				</div>
			</div>
		</div>

		<!-- Khối Hỏi & Đáp Thực Tế Địa Phương (Local Q&A) -->
		<div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 25px; margin-bottom: 30px;">
			<div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; margin-bottom: 15px;">
				<h3 style="color: #003366; font-size: 19px; margin: 0;">
					❓ Câu Hỏi Thường Gặp Của Khách Hàng Tại <?php echo esc_html($province_name); ?>
				</h3>
				<span style="font-size: 12px; background: #e0f2fe; color: #0369a1; padding: 3px 8px; border-radius: 4px; font-weight: 600;">Kỹ Sư Trưởng Giải Đáp</span>
			</div>
			
			<div class="vnspo-faq-list" style="display: flex; flex-direction: column; gap: 14px;">
				<?php foreach ($faqs as $idx => $faq) : ?>
					<div style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 16px; background: #fafafa;">
						<h4 style="margin: 0 0 8px 0; color: #0f172a; font-size: 15.5px; font-weight: 700; line-height: 1.4;">
							<span style="color: #0056b3; margin-right: 4px;">Q<?php echo (int) ($idx + 1); ?>:</span> <?php echo esc_html($faq['question']); ?>
						</h4>
						<p style="margin: 0; color: #475569; font-size: 14px; line-height: 1.6;">
							<?php echo esc_html($faq['answer']); ?>
						</p>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render Phễu Chuyển Đổi Zalo Định Tuyến Thông Minh & Tải Báo Giá PDF
	 */
	public static function render_conversion_funnel($province_name)
	{
		$hotline   = '0903.950.189';
		$hotline_raw = '0903950189';
		$zalo_msg  = rawurlencode("Chào Kỹ Sư Toàn Thiện Phát, tôi đang ở {$province_name} cần tư vấn báo giá vật tư chống thấm & chính sách chiết khấu thầu thợ.");
		$zalo_url  = "https://zalo.me/{$hotline_raw}?text={$zalo_msg}";

		ob_start();
		?>
		<!-- Conversion Funnel: Zalo Router & Tải Báo Giá -->
		<div style="background: linear-gradient(135deg, #1e3a8a, #0284c7); color: #fff; padding: 30px; border-radius: 12px; margin: 30px 0; box-shadow: 0 8px 25px rgba(2,132,199,0.25); text-align: center;">
			<span style="background: rgba(255,255,255,0.2); color: #fff; font-size: 12px; font-weight: bold; padding: 4px 12px; border-radius: 20px; display: inline-block; margin-bottom: 12px;">
				🚀 HỖ TRỢ NHANH TRONG 15 PHÚT
			</span>
			<h3 style="color: #ffffff; font-size: 22px; font-weight: 800; margin: 0 0 10px 0;">
				NHẬN BẢNG GIÁ ĐẠI LÝ &amp; CATALOG KỸ THUẬT TẠI <?php echo esc_html(mb_strtoupper($province_name, 'UTF-8')); ?>
			</h3>
			<p style="color: #e0f2fe; font-size: 15px; max-width: 650px; margin: 0 auto 22px auto; line-height: 1.5;">
				Gửi bảng chiết khấu sỉ theo khối lượng công trình, chứng chỉ kiểm định CO/CQ và phương án tối ưu chi phí trực tiếp qua Zalo của Quý khách.
			</p>
			
			<div style="display: flex; gap: 14px; justify-content: center; flex-wrap: wrap; align-items: center;">
				<a href="<?php echo esc_url($zalo_url); ?>" target="_blank" rel="noopener noreferrer" style="background: #22c55e; color: #fff; padding: 14px 26px; border-radius: 8px; font-weight: 700; font-size: 15px; text-decoration: none; box-shadow: 0 4px 12px rgba(34,197,94,0.4); display: inline-flex; align-items: center; gap: 8px;">
					<span>💬 Chat Zalo Báo Giá Ngay</span>
				</a>
				<a href="tel:<?php echo esc_attr($hotline_raw); ?>" style="background: #ef4444; color: #fff; padding: 14px 24px; border-radius: 8px; font-weight: 700; font-size: 15px; text-decoration: none; box-shadow: 0 4px 12px rgba(239,68,68,0.4); display: inline-flex; align-items: center; gap: 8px;">
					<span>📞 Hotline Kỹ Thuật: <?php echo esc_html($hotline); ?></span>
				</a>
			</div>
			
			<div style="margin-top: 18px; font-size: 13px; color: #cbd5e1;">
				✓ Cam kết bảo mật số điện thoại &bull; Báo giá trong 15 phút &bull; Giao mẫu vật liệu tận nơi
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
