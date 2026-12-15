<!-- Destinasi Populer -->
<section class="py-4">
    <div class="container">
        <h5 class="fw-bold mb-3"><?= t('Destinasi Populer') ?></h5>
        <?php
        require_once __DIR__ . '/../components/dest-card.php';
        $cityDests = [];
        try {
            $cityDests = db()->query("SELECT city, COUNT(*) AS n FROM hotels WHERE is_active = 1 GROUP BY city ORDER BY n DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {}
        if (!$cityDests) { $cityDests = getCityDestinations(); }
        ?>
        <div class="row g-2">
            <?php foreach ($cityDests as $dest): $cityName = $dest['city'] ?? ''; $cnt = (int)($dest['n'] ?? countToursByCity($cityName)); ?>
                <?php if ($cityName !== '') renderDestCard(['city' => $cityName, 'count' => $cnt]); ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>

