<?php
/**
 * migrate-translations-batch5.php
 *
 * Seed en/zh untuk string frontend yang dilaporkan I18nKeysTest tanpa
 * terjemahan (setelah rebase ke main terbaru). Idempotent (upsert).
 *
 * Jalankan: php database/migrate-translations-batch5.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$dict = [
    'en' => [
        'Booking diterima (menunggu pembayaran). Kode:' => 'Booking received (awaiting payment). Code:',
        'Centang persetujuan syarat & kebijakan sebelum memesan.' => 'Check the terms & policy consent before booking.',
        'Email wajib diisi dengan format valid.' => 'Email is required in a valid format.',
        'Nama minimal 3 huruf dan hanya boleh huruf/spasi.' => 'Name must be at least 3 letters, letters/spaces only.',
        'No. telepon tidak valid (contoh 0812xxxx atau +62812xxxx).' => 'Invalid phone number (e.g. 0812xxxx or +62812xxxx).',
        'Pelabuhan asal dan tujuan wajib diisi.' => 'Origin and destination ports are required.',
        'Pesan Hotel Lain' => 'Book Another Hotel',
        'Pilih metode pembayaran.' => 'Choose a payment method.',
        'Saya menyetujui' => 'I agree to',
        'Selesaikan pembayaran untuk mengonfirmasi.' => 'Complete payment to confirm.',
        'Syarat' => 'Terms',
        'dan' => 'and',
        'Instruksi pembayaran belum tersedia dari penyedia. Simpan kode booking dan lacak status di halaman Lacak Booking.' => 'Payment instructions are not yet available from the provider. Save your booking code and track the status on the Track Booking page.',
        'Alamat kantor:' => 'Office address:',
        'Anda berhak mengakses, memperbaiki, atau meminta penghapusan data pribadi Anda dengan menghubungi kanal di bawah. Kami merespons maksimal 14 hari kerja.' => 'You have the right to access, correct, or request deletion of your personal data by contacting the channels below. We respond within 14 business days.',
        'Cookie' => 'Cookie',
        'Data pesanan disimpan selama diperlukan untuk layanan, akuntansi, dan kewajiban hukum; data akun dihapus atau dianonimkan setelah permintaan yang sah diverifikasi.' => 'Order data is kept as long as needed for service, accounting and legal obligations; account data is deleted or anonymized after a verified valid request.',
        'Hak Anda' => 'Your Rights',
        'Jam layanan:' => 'Service hours:',
        'Kami memakai cookie sesi untuk login dan keranjang, serta cookie preferensi bahasa/mata uang. Cookie analitik hanya agregat; Anda dapat menghapusnya dari pengaturan browser kapan saja.' => 'We use session cookies for login and cart, plus language/currency preference cookies. Analytics cookies are aggregate only; you can clear them in your browser settings anytime.',
        'Kebijakan refund mengikuti halaman Kebijakan Refund: refund ke TravelPoints atau metode pembayaran asal setelah disetujui.' => 'The refund policy follows the Refund Policy page: refunds to TravelPoints or the original payment method after approval.',
        'Kirim ulang tautan' => 'Resend link',
        'Metode pembayaran yang diterima: Transfer Bank, Virtual Account, QRIS, dan Bayar di Tempat (produk terpilih).' => 'Accepted payment methods: Bank Transfer, Virtual Account, QRIS, and Pay at Location (selected products).',
        'Mitra' => 'Partners',
        'Mitra Maskapai' => 'Airline Partners',
        'Retensi Data' => 'Data Retention',
        'Sumber tiket live nonaktif.' => 'Live ticket source is inactive.',
        'Sumber tiket live tidak terjangkau' => 'Live ticket source unreachable',
        'Tim & Dukungan' => 'Team & Support',
        'Tim dukungan pelanggan melayani pemesanan, perubahan, dan refund melalui WhatsApp, telepon, dan email pada jam operasional yang tertera di footer.' => 'Customer support handles bookings, changes and refunds via WhatsApp, phone and email during the operating hours shown in the footer.',
        'Tarif dasar' => 'Base fare',
        'Biaya platform' => 'Platform fee',
        'Biaya kartu' => 'Card fee',
        'Total tervalidasi' => 'Validated total',
        'Termasuk pajak' => 'Tax included',
        'Aturan tiket (refund & perubahan)' => 'Ticket rules (refund & changes)',
        'QR ditampilkan setelah menekan Bayar.' => 'QR is shown after you press Pay.',
        'Nomor VA tampil setelah menekan Bayar.' => 'VA number appears after you press Pay.',
        'Metode mengikuti penyedia NusaTrip; QRIS hanya tampil bila penyedia menyediakannya.' => 'Methods follow the NusaTrip provider; QRIS appears only if the provider offers it.',
        'Data kartu wajib diisi dengan benar.' => 'Card details must be filled in correctly.',
        'Kelas tidak disebutkan' => 'Class not specified',
        'Dicek saat booking' => 'Checked at booking',
        'Ditetapkan penyedia KAI' => 'Assigned by KAI provider',
        'Nama penumpang %d minimal 3 huruf (huruf/spasi).' => 'Passenger %d name must be at least 3 letters (letters/spaces).',
        'Nomor identitas penumpang %d wajib diisi' => 'Passenger %d identity number is required',
        'NIK penumpang %d harus 16 digit' => 'Passenger %d NIK must be 16 digits',
        'Nomor paspor penumpang %d harus 6-12 karakter' => 'Passenger %d passport number must be 6-12 characters',
        'Format email tidak valid' => 'Invalid email format',
        'Total' => 'Total',
        'penumpang' => 'passengers',
        'Sisa kursi' => 'Remaining seats',
        'Nomor kursi' => 'Seat number',
    ],
    'zh' => [
        'Booking diterima (menunggu pembayaran). Kode:' => '预订已收到（等待付款）。代码：',
        'Centang persetujuan syarat & kebijakan sebelum memesan.' => '预订前请勾选同意条款与政策。',
        'Email wajib diisi dengan format valid.' => '请填写有效的电子邮箱。',
        'Nama minimal 3 huruf dan hanya boleh huruf/spasi.' => '姓名至少 3 个字母，且只能包含字母/空格。',
        'No. telepon tidak valid (contoh 0812xxxx atau +62812xxxx).' => '电话号码无效（例如 0812xxxx 或 +62812xxxx）。',
        'Pelabuhan asal dan tujuan wajib diisi.' => '请填写出发港和目的港。',
        'Pesan Hotel Lain' => '预订其他酒店',
        'Pilih metode pembayaran.' => '请选择付款方式。',
        'Saya menyetujui' => '我同意',
        'Selesaikan pembayaran untuk mengonfirmasi.' => '完成付款以确认。',
        'Syarat' => '条款',
        'dan' => '和',
        'Instruksi pembayaran belum tersedia dari penyedia. Simpan kode booking dan lacak status di halaman Lacak Booking.' => '支付说明尚未从支付提供商处获取。请保存预订代码，并在“查询预订”页面查看状态。',
        'Alamat kantor:' => '办公地址：',
        'Anda berhak mengakses, memperbaiki, atau meminta penghapusan data pribadi Anda dengan menghubungi kanal di bawah. Kami merespons maksimal 14 hari kerja.' => '您有权通过下方渠道访问、更正或请求删除您的个人数据。我们将在 14 个工作日内回复。',
        'Cookie' => 'Cookie',
        'Data pesanan disimpan selama diperlukan untuk layanan, akuntansi, dan kewajiban hukum; data akun dihapus atau dianonimkan setelah permintaan yang sah diverifikasi.' => '订单数据在服务、会计和法律义务所需的期限内保存；账户数据在合法请求核实后被删除或匿名化。',
        'Hak Anda' => '您的权利',
        'Jam layanan:' => '服务时间：',
        'Kami memakai cookie sesi untuk login dan keranjang, serta cookie preferensi bahasa/mata uang. Cookie analitik hanya agregat; Anda dapat menghapusnya dari pengaturan browser kapan saja.' => '我们使用会话 Cookie 用于登录和购物车，以及语言/货币偏好 Cookie。分析 Cookie 仅为汇总数据；您可随时在浏览器设置中清除。',
        'Kebijakan refund mengikuti halaman Kebijakan Refund: refund ke TravelPoints atau metode pembayaran asal setelah disetujui.' => '退款政策以“退款政策”页面为准：获批后退至 TravelPoints 或原支付方式。',
        'Kirim ulang tautan' => '重新发送链接',
        'Metode pembayaran yang diterima: Transfer Bank, Virtual Account, QRIS, dan Bayar di Tempat (produk terpilih).' => '接受的付款方式：银行转账、虚拟账户、QRIS 和现场付款（部分产品）。',
        'Mitra' => '合作伙伴',
        'Mitra Maskapai' => '航空公司合作伙伴',
        'Retensi Data' => '数据保留',
        'Sumber tiket live nonaktif.' => '实时票务来源未启用。',
        'Sumber tiket live tidak terjangkau' => '实时票务来源无法访问',
        'Tim & Dukungan' => '团队与支持',
        'Tim dukungan pelanggan melayani pemesanan, perubahan, dan refund melalui WhatsApp, telepon, dan email pada jam operasional yang tertera di footer.' => '客户支持团队在页脚所示的服务时间内通过 WhatsApp、电话和电子邮件处理预订、变更和退款。',
        'Tarif dasar' => '基础票价',
        'Biaya platform' => '平台费',
        'Biaya kartu' => '银行卡手续费',
        'Total tervalidasi' => '已核实总额',
        'Termasuk pajak' => '含税',
        'Aturan tiket (refund & perubahan)' => '机票规则（退款与改签）',
        'QR ditampilkan setelah menekan Bayar.' => '按下“支付”后显示二维码。',
        'Nomor VA tampil setelah menekan Bayar.' => '按下“支付”后显示虚拟账户号码。',
        'Metode mengikuti penyedia NusaTrip; QRIS hanya tampil bila penyedia menyediakannya.' => '付款方式以 NusaTrip 提供商为准；仅在其支持时显示 QRIS。',
        'Data kartu wajib diisi dengan benar.' => '请正确填写银行卡信息。',
        'Kelas tidak disebutkan' => '未注明舱位',
        'Dicek saat booking' => '预订时查询',
        'Ditetapkan penyedia KAI' => '由 KAI 提供商分配',
        'Nama penumpang %d minimal 3 huruf (huruf/spasi).' => '第 %d 位乘客姓名至少 3 个字母（字母/空格）。',
        'Nomor identitas penumpang %d wajib diisi' => '第 %d 位乘客证件号码必填',
        'NIK penumpang %d harus 16 digit' => '第 %d 位乘客 NIK 必须为 16 位数字',
        'Nomor paspor penumpang %d harus 6-12 karakter' => '第 %d 位乘客护照号码必须为 6-12 个字符',
        'Format email tidak valid' => '电子邮箱格式无效',
        'Total' => '总计',
        'penumpang' => '位乘客',
        'Sisa kursi' => '剩余座位',
        'Nomor kursi' => '座位号',
    ],
];

$stmt = db()->prepare("INSERT INTO translations (`key`, lang, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
$count = 0;
foreach ($dict as $lang => $rows) {
    foreach ($rows as $key => $value) {
        $stmt->execute([$key, $lang, $value]);
        $count++;
    }
}
echo "Upserted $count batch5 translation rows.\n";
