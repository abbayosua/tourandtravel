<?php
/**
 * migrate-faq-i18n-batch3.php
 *
 * Empat FAQ aktif masih hanya berbahasa Indonesia (I18nContentTest gagal).
 * Isi terjemahan en/zh tanpa menimpa yang sudah ada. Idempotent.
 *
 * Jalankan: php database/migrate-faq-i18n-batch3.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$rows = [
    [
        'id' => 70,
        'en' => [
            'q' => 'Where do refunds go?',
            'a' => 'Refunds are returned to your TravelPoints balance or the original payment method after approval, within 3-7 business days. Request it from my bookings page.',
        ],
        'zh' => [
            'q' => '退款退到哪里？',
            'a' => '退款获批后将退回 TravelPoints 余额或原支付方式，最多 3-7 个工作日。请在“我的预订”页面申请。',
        ],
    ],
    [
        'id' => 71,
        'en' => [
            'q' => 'How do I cancel a booking?',
            'a' => 'Open My Bookings, choose the booking, then Request Refund/Cancel. Status and remaining refund appear in Track Booking with your code.',
        ],
        'zh' => [
            'q' => '如何取消预订？',
            'a' => '打开“我的预订”，选择预订，然后申请退款/取消。状态和剩余退款可在“查询预订”中输入代码查看。',
        ],
    ],
    [
        'id' => 72,
        'en' => [
            'q' => 'Does the price include tax?',
            'a' => 'The price shown is the final price per item; subtotal, service charge, discount and total are always shown in the summary before payment.',
        ],
        'zh' => [
            'q' => '价格是否含税？',
            'a' => '显示的是每项最终价格；小计、服务费、折扣和总计都会在付款前的摘要中展示。',
        ],
    ],
    [
        'id' => 73,
        'en' => [
            'q' => 'What is your data privacy policy?',
            'a' => 'Data is used only to process orders, provide support and meet legal obligations; retention details and your rights are in the Privacy Policy.',
        ],
        'zh' => [
            'q' => '你们的数据隐私政策是什么？',
            'a' => '数据仅用于处理订单、提供支持和履行法律义务；保留期限和您的权利详见隐私政策。',
        ],
    ],
];

$stmt = db()->prepare("UPDATE faq_items SET
    question_en = COALESCE(NULLIF(question_en, ''), ?),
    answer_en   = COALESCE(NULLIF(answer_en, ''), ?),
    question_zh = COALESCE(NULLIF(question_zh, ''), ?),
    answer_zh   = COALESCE(NULLIF(answer_zh, ''), ?)
    WHERE id = ?");
$n = 0;
foreach ($rows as $r) {
    $stmt->execute([$r['en']['q'], $r['en']['a'], $r['zh']['q'], $r['zh']['a'], $r['id']]);
    $n += $stmt->rowCount();
}
echo "Updated $n FAQ i18n rows.\n";
