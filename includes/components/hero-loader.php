<?php
/**
 * Loader hero slides per fokus website.
 * - Query hero_slides: aktif, (focus = $siteFocus ATAU focus = 'all'), urut sort_order.
 * - Kosong → fallback array bawaan (3 slide unsplash) agar homepage tak pernah polos.
 * - Return array ['image', 'alt', 'title', 'subtitle', 'cta_text', 'cta_link'].
 */
function getHeroSlides($siteFocus) {
    // Fallback per moda — JANGAN pakai gambar pesawat untuk ferry/PELNI/kereta.
    $perMode = [
        'tour'   => 'https://images.unsplash.com/photo-1488085061387-422e29b40080?w=1920&q=80',
        'hotel'  => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?w=1920&q=80',
        'flight' => 'https://images.unsplash.com/photo-1436491865332-7a61a109cc05?w=1920&q=80',
        'ferry'  => 'assets/img/ferry/batam.jpg',
        'pelni'  => 'https://images.unsplash.com/photo-1544551763-46a013bb70d5?auto=format&fit=crop&w=2070&q=80',
        'train'  => 'assets/img/train.svg',
    ];
    $default = [
        ['image' => $perMode['tour'], 'alt' => 'Bali Beach', 'title' => null, 'subtitle' => null, 'cta_text' => null, 'cta_link' => null],
        ['image' => $perMode['tour'], 'alt' => 'Beach Paradise', 'title' => null, 'subtitle' => null, 'cta_text' => null, 'cta_link' => null],
        ['image' => $perMode['tour'], 'alt' => 'Travel Destination', 'title' => null, 'subtitle' => null, 'cta_text' => null, 'cta_link' => null],
    ];

    try {
        $stmt = db()->prepare("SELECT * FROM hero_slides WHERE is_active = 1 AND (focus = ? OR focus = 'all') ORDER BY sort_order ASC, id ASC");
        $stmt->execute([$siteFocus]);
        $rows = $stmt->fetchAll();
        if (!count($rows)) {
            $img = $perMode[$siteFocus] ?? ($perMode['tour'] ?? $default[0]['image']);
            return [['image' => $img, 'alt' => $siteFocus, 'title' => null, 'subtitle' => null, 'cta_text' => null, 'cta_link' => null]] + $default;
        }
        return array_map(fn($s) => [
            'image'     => $s['image_url'],
            'alt'       => $s['title'] ?? '',
            'title'     => $s['title'] ?? null,
            'subtitle'  => $s['subtitle'] ?? null,
            'cta_text'  => $s['cta_text'] ?? null,
            'cta_link'  => $s['cta_link'] ?? null,
        ], $rows);
    } catch (Throwable $e) {
        return $default;
    }
}
