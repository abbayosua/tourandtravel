<!-- Destinasi Populer -->
<section class="py-4">
    <div class="container">
        <h2 class="h5 fw-bold mb-3"><?= t('Destinasi Populer') ?></h5>
        <?php
        require_once __DIR__ . '/../components/dest-card.php';
        $cityDests = [];
        try {
            // Hitungan kartu HARUS hitungan tour di kota itu (bukan jumlah hotel).
            // Kandidat = kategori tour distinct (sama persis chip Kategori Wisata & hasil klik category=)
            $cityRows = db()->query("SELECT DISTINCT category FROM tours WHERE is_active=1 AND category IS NOT NULL AND category<>'' ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($cityRows as $cn) {
                $tc = countToursByCategoryOrTitle((string)$cn);
                if ($tc > 0) $cityDests[] = ['city' => (string)$cn, 'n' => $tc];
            }
            usort($cityDests, fn($a,$bb) => $bb['n'] <=> $a['n']);
            $cityDests = array_slice($cityDests, 0, 8);
            if (!$cityDests) {
                $tourCities = db()->query("SELECT DISTINCT location_city FROM tours WHERE is_active = 1 AND location_city IS NOT NULL AND location_city <> ''")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($tourCities as $cn) { $tc = countToursByCity((string)$cn); if ($tc > 0) $cityDests[] = ['city' => (string)$cn, 'n' => $tc]; }
            }
        } catch (Throwable $e) {}
        ?>
        <?php if (!$cityDests): ?><p class="text-muted small mb-0"><?= t('Belum ada destinasi dengan paket tour saat ini.') ?></p><?php endif; ?>
        <div class="row g-2">
            <?php foreach ($cityDests as $dest): $cityName = $dest['city'] ?? ''; $cnt = (int)($dest['n'] ?? 0); ?>
                <?php if ($cityName !== '' && $cnt > 0) renderDestCard(['city' => $cityName, 'count' => $cnt], ['link' => 'tours.php?search=' . urlencode($cityName)]); ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>

