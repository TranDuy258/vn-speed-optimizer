<?php
/**
 * Expert Author Schema & E-E-A-T Standards Provider
 *
 * Chịu trách nhiệm xây dựng Thực thể Chuyên gia (Author Persona & Schema Person),
 * Tích hợp reviewedBy, author vào Schema JSON-LD (Rank Math & WordPress Core),
 * và Viện dẫn Bộ Tiêu Chuẩn Xây Dựng Việt Nam (TCVN / ASTM) phục vụ AI Search Trích Dẫn.
 *
 * @package VNSPO\Services\SEO
 * @since 1.2.6
 */

namespace VNSPO\Services\SEO;

if (! defined('ABSPATH')) {
	exit;
}

class ExpertAuthorSchema
{
	/**
	 * Thông tin chuyên gia trưởng thẩm định nội dung
	 */
	public static function get_expert_profile()
	{
		return array(
			'name'            => 'Trần Nguyên Duy Thịnh',
			'honorificPrefix' => 'Kiến trúc sư',
			'jobTitle'        => 'Kiến trúc sư',
			'organization'    => 'Công Ty TNHH Xây Dựng Thương Mại & Dịch Vụ Toàn Thiện Phát',
			'org_short'       => 'Toàn Thiện Phát - EuroSmart Vietnam',
			'org_url'         => 'https://ttpdn.com',
			'alumni'          => 'Đại học Kiến trúc TP. Hồ Chí Minh',
			'experience'      => 'Hơn 25 năm kinh nghiệm trong lĩnh vực xây dựng; bắt đầu làm công việc thiết kế từ năm 2001. Ông từng công tác tại Viện Quy hoạch Đô thị & Nông thôn Quảng Nam, sau đó tại Ban Quản lý Dự án Hạ tầng & Nông thôn Quảng Nam (CBRIP). Năm 2008, ông đảm nhiệm vai trò Trưởng đại diện khu vực miền Trung Việt Nam của Tập đoàn Hunter Douglas. Ông từng làm việc tại Tổng Công ty Cổ phần Xây dựng Điện Việt Nam (tiền thân là Công ty Xây lắp Điện 3), Công ty Cổ phần Sản xuất Thương mại Lý Bảo Minh và Công ty Cổ phần Quốc tế Gốm sứ Việt (Vietceramics). Năm 2018, ông là Giám đốc Kinh doanh tại Công ty TNHH Tư vấn Giải pháp Xây dựng NEVO Đà Nẵng, đơn vị chuyên chuyển giao giải pháp sàn rỗng vượt nhịp lớn.',
			'career_highlight' => 'Hiện ông tập trung nghiên cứu, phát triển và sản xuất phụ gia chống thấm EuroSmart, hướng đến những giải pháp thiết thực, đáp ứng yêu cầu kỹ thuật và phù hợp với điều kiện thi công tại Việt Nam.',
			'certificate'     => '',
			'email'           => 'tranduy.xd@ttpdn.com',
			'phone'           => '0903.950.189',
			'profile_url'     => home_url('/ve-chung-toi/'),
			'knowsAbout'      => array(
				'Kết cấu bê tông cốt thép & bê tông dự ứng lực',
				'Công nghệ sàn phẳng không dầm NEVO vượt nhịp lớn',
				'Vật liệu & Giải pháp chống thấm màng khò nhiệt, gốc Polyurethane, gốc Xi măng polymer',
				'Tiêu chuẩn kỹ thuật xây dựng Việt Nam (TCVN) và tiêu chuẩn vật liệu quốc tế (ASTM)',
				'Quy trình thi công chống ăn mòn kết cấu ven biển'
			),
		);
	}

	/**
	 * Danh mục các Tiêu chuẩn Kỹ thuật Quốc gia viện dẫn phục vụ trích dẫn AI
	 */
	public static function get_tcvn_standards()
	{
		return array(
			array(
				'code'  => 'TCVN 9345:2012',
				'title' => 'Kết cấu bê tông và bê tông cốt thép - Hướng dẫn kỹ thuật phòng chống ăn mòn trong môi trường biển',
				'scope' => 'Áp dụng cho mọi công trình duyên hải miền Trung (Đà Nẵng, Quảng Nam, Bình Định, Nha Trang...) chống chịu xâm thực ion clo từ gió biển mặn.',
			),
			array(
				'code'  => 'TCVN 9065:2012',
				'title' => 'Vật liệu chống thấm - Sơn nhũ tương bitum và màng polyme cải tính',
				'scope' => 'Quy chuẩn kỹ thuật kiểm định độ giãn dài khi đứt, độ bám dính nền bê tông và khả năng kháng áp lực nước cho sàn mái, tầng hầm, WC.',
			),
			array(
				'code'  => 'TCVN 4085:2011',
				'title' => 'Kết cấu gạch đá - Tiêu chuẩn thi công và nghiệm thu',
				'scope' => 'Chuẩn mực xây trát tường bao ngoài, chân tường tiếp giáp sàn để ngăn ngừa triệt để hiện tượng thấm nứt mao dẫn.',
			),
			array(
				'code'  => 'ASTM C836 / D412',
				'title' => 'Tiêu chuẩn quốc tế về độ bền kéo, đàn hồi và che phủ vết nứt của màng chống thấm lỏng',
				'scope' => 'Đảm bảo vật liệu chống thấm gốc Polyurethane hoặc Xi măng 2 thành phần có khả năng co giãn che phủ vết nứt chân chim bê tông lên đến 2mm.',
			),
		);
	}

	/**
	 * Tạo Schema Person JSON-LD chuẩn Schema.org
	 */
	public static function generate_person_schema()
	{
		$expert = self::get_expert_profile();

		return array(
			'@context'                    => 'https://schema.org',
			'@type'                       => 'Person',
			'@id'                         => home_url('/#ks-tran-duy'),
			'name'                        => $expert['name'],
			'honorificPrefix'             => $expert['honorificPrefix'],
			'jobTitle'                    => $expert['jobTitle'],
			'worksFor'                    => array(
				'@type' => 'Organization',
				'name'  => $expert['organization'],
				'url'   => $expert['org_url'],
			),
			'alumniOf'                    => array(
				'@type' => 'EducationalOrganization',
				'name'  => $expert['alumni'],
			),
			'knowsAbout'                  => $expert['knowsAbout'],
			'telephone'                   => '+84903950189',
			'email'                       => $expert['email'],
			'url'                         => $expert['profile_url'],
		);
	}

	/**
	 * Tích hợp thông tin author và reviewedBy vào Rank Math JSON-LD
	 */
	public static function filter_rank_math_json_ld($data)
	{
		if (empty($data)) {
			return $data;
		}

		$expert         = self::get_expert_profile();
		$person_schema  = self::generate_person_schema();

		// Duyệt qua các schemas hiện có của Rank Math
		if (isset($data['@graph']) && is_array($data['@graph'])) {
			$has_person = false;
			foreach ($data['@graph'] as &$entity) {
				if (isset($entity['@type']) && in_array($entity['@type'], array('Article', 'BlogPosting', 'TechArticle', 'NewsArticle'))) {
					$entity['author']     = array(
						'@type' => 'Person',
						'name'  => $expert['name'],
						'url'   => home_url('/ve-chung-toi/'),
					);
					$entity['reviewedBy'] = array(
						'@type' => 'Person',
						'name'  => $expert['name'],
						'jobTitle' => $expert['jobTitle'],
						'alumniOf' => $expert['alumni'],
					);
					// Gắn trích dẫn tiêu chuẩn kỹ thuật
					$entity['citation']   = array(
						'https://luatvietnam.vn/tieu-chuan-viet-nam/tcvn-9345-2012-70138-d1.html',
						'https://luatvietnam.vn/tieu-chuan-viet-nam/tcvn-9065-2012-70068-d1.html',
					);
				}
				if (isset($entity['@type']) && $entity['@type'] === 'Person' && isset($entity['name']) && false !== strpos($entity['name'], 'Trần Nguyên Duy Thịnh')) {
					$has_person = true;
				}
			}

			if (! $has_person) {
				$data['@graph'][] = $person_schema;
			}
		}

		return $data;
	}

	/**
	 * Render HTML Box: E-E-A-T Chuyên Gia Thẩm Định & Viện Dẫn Tiêu Chuẩn Quốc Gia
	 */
	public static function render_author_box()
	{
		$expert    = self::get_expert_profile();
		$standards = self::get_tcvn_standards();

		ob_start();
		?>
		<div class="vnspo-eeat-box" style="margin: 35px 0 25px 0; padding: 24px; border: 1px solid #cbd5e1; border-radius: 10px; background: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
			<!-- Phần 1: Tác giả & Kỹ sư thẩm định -->
			<div style="display: flex; gap: 18px; align-items: flex-start; flex-wrap: wrap;">
				<div style="width: 64px; height: 64px; border-radius: 50%; background: linear-gradient(135deg, #0056b3, #003366); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 26px; font-weight: bold; flex-shrink: 0; box-shadow: 0 4px 10px rgba(0,86,179,0.3);">
					TD
				</div>
				<div style="flex: 1; min-width: 250px;">
					<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
						<span style="font-size: 11px; font-weight: bold; text-transform: uppercase; background: #0056b3; color: #fff; padding: 2px 8px; border-radius: 4px;">Kiểm Duyệt Chuyên Môn</span>
						<span style="font-size: 11px; font-weight: bold; background: #dcfce7; color: #15803d; padding: 2px 8px; border-radius: 4px;">✓ E-E-A-T Verified</span>
					</div>
					<h4 style="margin: 0 0 6px 0; color: #0f172a; font-size: 18px; font-weight: 700;">
						<?php echo esc_html($expert['name']); ?> &bull; <span style="font-size: 14px; font-weight: 500; color: #475569;"><?php echo esc_html($expert['jobTitle']); ?></span>
					</h4>
					<p style="margin: 0 0 8px 0; font-size: 13.5px; color: #334155; line-height: 1.5;">
						<?php echo esc_html($expert['experience']); ?> Tốt nghiệp <strong><?php echo esc_html($expert['alumni']); ?></strong>.
					</p>
					<p style="margin: 0 0 8px 0; font-size: 13.5px; color: #334155; line-height: 1.5;">
						<?php echo esc_html($expert['career_highlight']); ?>
					</p>
					<div style="font-size: 12.5px; color: #64748b;">
						Trực thuộc: <strong><?php echo esc_html($expert['org_short']); ?></strong> | Trợ giúp kỹ thuật 24/7: <a href="tel:0903950189" style="color: #0056b3; font-weight: bold; text-decoration: none;">0903.950.189</a>
					</div>
				</div>
			</div>

			<!-- Phần 2: Viện dẫn Tiêu chuẩn Kỹ thuật Quốc gia (TCVN) -->
			<div style="margin-top: 18px; padding-top: 16px; border-top: 1px dashed #cbd5e1;">
				<div style="display: flex; align-items: center; gap: 6px; margin-bottom: 10px;">
					<span style="color: #b91c1c; font-size: 14px; font-weight: bold;">📜 CƠ SỞ TIÊU CHUẨN KỸ THUẬT QUỐC GIA &amp; QUỐC TẾ VIỆN DẪN:</span>
				</div>
				<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 10px;">
					<?php foreach ($standards as $std) : ?>
						<div style="background: #ffffff; border: 1px solid #e2e8f0; border-left: 3px solid #0056b3; padding: 8px 12px; border-radius: 4px;">
							<div style="font-size: 12px; font-weight: 700; color: #0056b3; margin-bottom: 2px;">
								<?php echo esc_html($std['code']); ?>: <?php echo esc_html($std['title']); ?>
							</div>
							<div style="font-size: 11.5px; color: #64748b; line-height: 1.4;">
								<?php echo esc_html($std['scope']); ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
