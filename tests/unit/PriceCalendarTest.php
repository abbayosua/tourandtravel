<?php
/**
 * PriceCalendarTest — helper getPriceForDate().
 * Happy: harga dari price_calendar; fallback ke default/base.
 * Sad: tanggal invalid, item tak dikenal → default/null.
 *
 * Fixture memakai item_id khusus (bukan tour nyata) supaya tidak bergantung
 * seed 90 hari yang bisa kedaluwarsa dan tidak menimpa data asli.
 */

const PRICE_CAL_TEST_ID = 987654321;

function priceCalendarFixtureSetUp(): array {
    $today = date('Y-m-d');
    $weekend = null;
    for ($i = 0; $i < 7; $i++) {
        $d = date('Y-m-d', strtotime("+{$i} day"));
        if (in_array((int)date('N', strtotime($d)), [6, 7], true)) { $weekend = $d; break; }
    }
    $base = (float)db()->query("SELECT COALESCE(MAX(price), 1000) FROM tours")->fetchColumn();
    if ($base <= 0) $base = 1000.0;

    db()->prepare("DELETE FROM price_calendar WHERE item_type='tour' AND item_id=?")->execute([PRICE_CAL_TEST_ID]);
    $ins = db()->prepare("INSERT INTO price_calendar (item_type,item_id,date,price) VALUES ('tour',?,?,?)");
    $ins->execute([PRICE_CAL_TEST_ID, $today, 1234.0]);
    if ($weekend) $ins->execute([PRICE_CAL_TEST_ID, $weekend, $base * 1.2]);
    return [$today, $weekend, $base];
}

function priceCalendarFixtureTearDown(): void {
    db()->prepare("DELETE FROM price_calendar WHERE item_type='tour' AND item_id=?")->execute([PRICE_CAL_TEST_ID]);
}

function testPriceForDateFromCalendar() {
    [$today] = priceCalendarFixtureSetUp();
    try {
        $price = getPriceForDate('tour', PRICE_CAL_TEST_ID, $today, 1.0);
        assertEquals(1234.0, $price, 'harga dari kalender');
    } finally { priceCalendarFixtureTearDown(); }
}

function testPriceForDateFallbackToDefault() {
    priceCalendarFixtureTearDown();
    assertEquals(777.0, getPriceForDate('tour', PRICE_CAL_TEST_ID, '2030-01-01', 777.0));
}

function testPriceForDateInvalidDateReturnsDefault() {
    assertEquals(55.0, getPriceForDate('tour', PRICE_CAL_TEST_ID, 'bukan-tanggal', 55.0));
    assertEquals(66.0, getPriceForDate('tour', PRICE_CAL_TEST_ID, '2026-13-99', 66.0));
}

function testPriceForDateUnknownItemReturnsNull() {
    assertEquals(null, getPriceForDate('tour', 99999998, '2026-01-01', null));
}

function testPriceForDateWeekendHigherThanBase() {
    [, $weekend, $base] = priceCalendarFixtureSetUp();
    try {
        assertTrue($weekend !== null, 'minimal ada 1 weekend dalam 7 hari');
        $p = getPriceForDate('tour', PRICE_CAL_TEST_ID, $weekend, 0.0);
        assertTrue($p > $base, "weekend $weekend ($p) harus > base ($base)");
    } finally { priceCalendarFixtureTearDown(); }
}
