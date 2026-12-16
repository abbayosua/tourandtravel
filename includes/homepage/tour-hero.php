<?php

function voyageProofLine($kind) {
    try {
        $avg = (float)(db()->query("SELECT COALESCE(AVG(rating),0) FROM tours WHERE is_active=1 AND rating>0")->fetchColumn() ?: 0);
        return number_format($avg, 1) . ' • ' . voyageProofCount($kind);
    } catch (Throwable $e) { return '—'; }
}
function voyageProofCount($kind) {
    try {
        if ($kind === 'hotel') return number_format((int)db()->query("SELECT COUNT(*) FROM hotels WHERE is_active=1")->fetchColumn()) . ' ' . t('hotel');
        if ($kind === 'transport') return number_format((int)db()->query("SELECT COUNT(DISTINCT COALESCE(NULLIF(user_id,0), email)) FROM bookings WHERE status IN ('confirmed','paid')")->fetchColumn()) . ' ' . t('pelanggan');
        return number_format((int)db()->query("SELECT COUNT(*) FROM tours WHERE is_active=1")->fetchColumn()) . ' ' . t('paket tour');
    } catch (Throwable $e) { return ''; }
}

/**
 * Tour Hero — Voyage style (dark premium, serif headline, pill search).
 * Fokus TOUR: cari destinasi + tanggal keberangkatan + peserta → submit GET ke tours.php.
 * Data: $heroSlides, $heroHeadline, $heroSub, $categories, $featuredTours (dari index.php).
 */
require_once __DIR__ . '/../tripay.php';
$voyageBg = $heroSlides[0]['image'] ?? 'https://images.unsplash.com/photo-1488646953014-85cb44e25828?auto=format&fit=crop&w=2070&q=80';
$voyageTitle = !empty($heroSlides[0]['title']) ? $heroSlides[0]['title'] : $heroHeadline;
$voyageSub = !empty($heroSlides[0]['subtitle']) ? $heroSlides[0]['subtitle'] : $heroSub;
$voyageCats = array_slice($categories ?? [], 0, 6);
$voyageRecent = array_slice($featuredTours ?? [], 0, 3);
$voyageCards = array_slice($featuredTours ?? [], 0, 6);
// Trending: flatten getCityDestinations → 6 kartu
$voyageTrend = [];
try {
    foreach (getCityDestinations() as $catGroup) {
        foreach ($catGroup as $d) {
            $voyageTrend[] = $d;
            if (count($voyageTrend) >= 6) break 2;
        }
    }
} catch (Throwable $e) {}
$voyageToday = date('Y-m-d');
require_once __DIR__ . '/../components/date-picker.php';
?>
<section class="voyage-hero">
    <div class="voyage-bg">
        <div class="voyage-bg-img" style="background-image:url('<?= e($voyageBg) ?>')"></div>
        <div class="voyage-bg-grad"></div>
        <div class="voyage-bg-glow"></div>
    </div>

    <div class="voyage-inner">
        <h1 class="voyage-title"><?= t('Temukan') ?><br><span class="serif voyage-title-accent"><?= t('Perfect') ?></span> <?= t('Trip') ?></h1>
        <p class="voyage-sub"><?= t('Paket tour pilihan, villa & pengalaman — booking instan, harga terbaik.') ?></p>

        <form class="voyage-search" method="GET" action="tours.php" id="voyageSearchForm">
            <div class="voyage-field">
                <span class="voyage-m-ico" aria-hidden="true"><i class="bi bi-send"></i></span>
                <div style="min-width:0;flex:1">
                <label><?= t('Destinasi') ?></label>
                <input type="text" name="search" id="voyageWhere" placeholder="<?= t('Cari destinasi atau aktivitas...') ?>" autocomplete="off">
                </div>
            </div>
            <div class="voyage-div"></div>
            <div class="voyage-field voyage-click" id="voyageWhenBtn" tabindex="0">
                <span class="voyage-m-ico" aria-hidden="true"><i class="bi bi-calendar3"></i></span>
                <div style="min-width:0;flex:1">
                <label><?= t('Tanggal') ?></label>
                <span class="voyage-val" id="voyageWhenVal"><?= t('Pilih tanggal') ?></span>
                </div>
                <?php renderDatePicker(['name' => 'departure', 'id' => 'voyageDate', 'min' => $voyageToday, 'bare' => true, 'noName' => true, 'cls' => 'd-none', 'positionEl' => '#voyageWhenBtn']); ?>
                <input type="hidden" name="departure" id="voyageDateHidden" value="">
            </div>
            <div class="voyage-div"></div>
            <div class="voyage-field voyage-click" id="voyageWhoBtn" tabindex="0">
                <span class="voyage-m-ico" aria-hidden="true"><i class="bi bi-people"></i></span>
                <div style="min-width:0;flex:1">
                <label><?= t('Peserta') ?></label>
                <span class="voyage-val" id="voyageWhoVal">2 <?= t('Peserta') ?></span>
                </div>
            </div>
            <button type="submit" class="voyage-go" aria-label="<?= t('Cari') ?>">
                <i class="bi bi-search"></i><span class="voyage-go-txt"><?= t('Cari Tour') ?></span>
            </button>

            <div class="voyage-pop voyage-pop-right" id="voyageWhoPop">
                <?php $whoRows = [['k' => 'adults', 'l' => t('Dewasa'), 's' => '13+'], ['k' => 'children', 'l' => t('Anak'), 's' => '2-12']]; ?>
                <?php foreach ($whoRows as $wr): ?>
                <div class="voyage-who-row">
                    <div><div class="voyage-who-l"><?= e($wr['l']) ?></div><div class="voyage-who-s"><?= e($wr['s']) ?></div></div>
                    <div class="voyage-step">
                        <button type="button" data-who="<?= $wr['k'] ?>" data-d="-1">−</button>
                        <span id="voyage-<?= $wr['k'] ?>"> <?= $wr['k'] === 'adults' ? '2' : '0' ?></span>
                        <button type="button" data-who="<?= $wr['k'] ?>" data-d="1">+</button>
                    </div>
                </div>
                <?php endforeach; ?>
                <div class="voyage-pop-foot">
                    <span><?= t('Total peserta') ?></span>
                    <button type="button" id="voyageWhoOk"><?= t('Pilih') ?></button>
                </div>
            </div>
        </form>
        <div class="voyage-proof"><span class="voyage-proof-rate"><i>★</i> <?= e(voyageProofLine('tour')) ?></span><span class="voyage-proof-sub"><?= t('Dipercaya traveler') ?></span></div>

        <?php if (!empty($voyageCats)): ?>
        <div class="voyage-chips">
            <a href="tours.php" class="on"><?= t('Semua') ?></a>
            <?php foreach ($voyageCats as $vc): ?>
            <a href="tours.php?category=<?= urlencode($vc) ?>"><?= e($vc) ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="voyage-list">
            <?php if (!empty($voyageCards)): ?>
            <div class="voyage-list-head">
                <div class="voyage-list-title"><h2><?= t('Top experiences') ?></h2><span class="voyage-count"><?= count($voyageCards) ?> <?= t('tour') ?></span></div>
                <div class="voyage-sort"><span><?= t('Urut:') ?></span><a href="tours.php" class="on"><?= t('Rekomendasi') ?></a><a href="tours.php?sort=termurah"><?= t('Harga') ?></a><a href="tours.php?sort=rating"><?= t('Rating') ?></a></div>
            </div>
            <div class="voyage-tgrid">
                <?php foreach ($voyageCards as $vc):
                    $vSlug = $vc['slug'] ?? $vc['id'];
                    $vTitle = tContent($vc, 'title');
                    $vLoc = trim(tContent($vc, 'location_city') ?: tContent($vc, 'category'));
                    $vRating = number_format(function_exists('getRealRating') ? getRealRating((int)$vc['id']) : (float)($vc['rating'] ?? 0), 1);
                    $vRev = function_exists('getReviewCount') ? getReviewCount((int)$vc['id']) : (int)($vc['total_reviews'] ?? 0);
                    $vDays = (int)($vc['duration_days'] ?? 0);
                    if ($vDays <= 0) { try { $vDays = (int)db()->query("SELECT COUNT(*) FROM itineraries WHERE tour_id=".(int)$vc['id'])->fetchColumn(); } catch (Throwable $e) {} }
                    $vDur = $vDays > 0 ? $vDays . 'D' . (!empty($vc['duration_nights']) ? (int)$vc['duration_nights'] . 'N' : ($vDays > 1 ? ($vDays - 1) . 'N' : '')) : t('Tour');
                    try { $vDisc = function_exists('getDiskonPersen') ? (int)getDiskonPersen($vc) : 0; } catch (Throwable $e) { $vDisc = 0; }
                    $vHi = [];
                    if (!empty(tContent($vc, 'highlights'))) {
                        foreach (preg_split("/[\r\n]+/", (string)tContent($vc, 'highlights')) as $hx) {
                            $hx = trim($hx);
                            $hx = trim($hx, "-\xe2\x80\xa2\xe2\x80\xa3*0123456789. ");
                            if ($hx !== '') $vHi[] = $hx;
                            if (count($vHi) >= 2) break;
                        }
                    }
                ?>
                <div class="voyage-tcard">
                    <div class="position-relative">
                    <a class="voyage-tcard-media" href="tour-detail.php?slug=<?= urlencode($vSlug) ?>" aria-label="<?= e($vTitle) ?>">
                        <img src="<?= e(getTourImage($vc, 'medium')) ?>" alt="<?= e($vTitle) ?>" loading="lazy" onerror="this.src='<?= e(getTourImageFallback($vc, 'medium')) ?>'">
                        <span class="voyage-tcard-shade"></span>
                        <span class="voyage-tcard-badges">
                            <?php if ($vDisc > 0): ?><span class="voyage-badge voyage-badge-disc">-<?= $vDisc ?>%</span><?php endif; ?>
                            <?php if (!empty($vc['best_seller'])): ?><span class="voyage-badge voyage-badge-best"><?= t('Bestseller') ?></span><?php endif; ?>
                            <?php if (!empty($vc['instant_confirmation']) && tripayInstantEnabled()): ?><span class="voyage-badge voyage-badge-instant">&#9889; <?= t('Instan') ?></span><?php endif; ?>
                        </span>
                        <span class="voyage-tcard-pills">
                            <?php if ($vRev > 0): ?><span class="voyage-pill">&#9733; <?= e($vRating) ?> <em>&bull; <?= number_format($vRev) ?></em></span><?php endif; ?>
                            <span class="voyage-pill"><?= e($vDur) ?></span>
                        </span>
                    </a>
                        <?php if (function_exists('isLoggedIn')): ?>
                        <button type="button" class="voyage-wish wishlist-btn <?= (!empty($wishlistIds) && in_array($vc['id'] ?? 0, $wishlistIds)) ? 'on' : '' ?>" data-tour-id="<?= (int)($vc['id'] ?? 0) ?>" onclick="return toggleWishlist(this, <?= (int)($vc['id'] ?? 0) ?>, 'tour', event)" aria-label="<?= e(t('Wishlist')) ?>"><i class="bi bi-heart<?= (!empty($wishlistIds) && in_array($vc['id'] ?? 0, $wishlistIds)) ? '-fill' : '' ?>"></i></button>
                        <?php endif; ?>
                    </div>
                    <div class="voyage-tcard-b">
                        <a class="voyage-tcard-t" href="tour-detail.php?slug=<?= urlencode($vSlug) ?>"><?= e(mb_strimwidth($vTitle, 0, 64, '...')) ?></a>
                        <?php if ($vLoc !== ''): ?><div class="voyage-tcard-loc"><i class="bi bi-geo-alt"></i> <?= e(mb_strimwidth($vLoc, 0, 40, '...')) ?></div><?php endif; ?>
                        <?php if (!empty($vHi)): ?>
                        <div class="voyage-tcard-hi"><?php foreach ($vHi as $hx): ?><span><i class="bi bi-check"></i><?= e(mb_strimwidth($hx, 0, 52, '...')) ?></span><?php endforeach; ?></div>
                        <?php endif; ?>
                        <div class="voyage-tcard-foot">
                            <div class="voyage-tcard-price">
                                <span class="voyage-tcard-now"><?= formatCurrencySpan($vc['price'], $vc['price_currency'] ?? 'IDR') ?></span>
                                <?php if (!empty($vc['original_price']) && $vc['original_price'] > $vc['price']): ?><span class="voyage-tcard-was"><?= formatCurrencySpan($vc['original_price'], $vc['price_currency'] ?? 'IDR') ?></span><?php endif; ?>
                                <span class="voyage-tcard-per">/<?= t('orang') ?> &bull; <?= !empty($vc['free_cancellation']) ? t('Batal gratis') : t('Konfirmasi instan') ?></span>
                            </div>
                            <a class="voyage-tcard-add" href="tour-detail.php?slug=<?= urlencode($vSlug) ?>"><?= t('Detail') ?> <i class="bi bi-arrow-right"></i></a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="voyage-trustrow"><span><i class="dot g"></i><?= t('Konfirmasi instan') ?></span><span><i class="dot o"></i><?= t('Harga terbaik') ?></span><span class="hide-m"><i class="dot w"></i><?= t('Batal gratis') ?></span></div>
            <?php endif; ?>
        </div>
    </div>
</section>



<script>
(function(){
var dateBtn=document.getElementById('voyageWhenBtn'),
datePick=document.getElementById('voyageDate'),dateHidden=document.getElementById('voyageDateHidden'),
dateVal=document.getElementById('voyageWhenVal'),
whoBtn=document.getElementById('voyageWhoBtn'),whoPop=document.getElementById('voyageWhoPop'),
whoVal=document.getElementById('voyageWhoVal'),whoOk=document.getElementById('voyageWhoOk');
var adults=2,children=0;
function fmt(d){try{return new Date(d+'T00:00:00').toLocaleDateString((window.I18N && window.I18N.locale) || 'id-ID',{day:'numeric',month:'short',year:'numeric'})}catch(e){return d}}
function closeAll(){whoPop.classList.remove('show')}
function syncDate(v){if(!v)return;dateHidden.value=v;dateVal.textContent=fmt(v);}
dateBtn.addEventListener('click',function(e){e.stopPropagation();whoPop.classList.remove('show');if(datePick&&datePick._flatpickr){datePick._flatpickr.open();}else if(datePick){datePick.focus();}});
whoBtn.addEventListener('click',function(e){e.stopPropagation();whoPop.classList.toggle('show')});
document.addEventListener('click',function(e){if(!e.target.closest('.voyage-search'))closeAll()});
if(datePick){datePick.addEventListener('dp:change',function(ev){syncDate(ev.detail&&ev.detail.date);});datePick.addEventListener('change',function(){syncDate(datePick.value);});}
whoPop.querySelectorAll('button[data-who]').forEach(function(b){b.addEventListener('click',function(){
var k=b.getAttribute('data-who'),d=parseInt(b.getAttribute('data-d'),10);
if(k==='adults')adults=Math.max(1,adults+d);else children=Math.max(0,children+d);
document.getElementById('voyage-adults').textContent=adults;
document.getElementById('voyage-children').textContent=children;
whoVal.textContent=(adults+children)+' <?= t('Peserta') ?>';
})});
whoOk.addEventListener('click',closeAll);
})();
</script>
