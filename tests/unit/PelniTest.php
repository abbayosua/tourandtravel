<?php
/**
 * PelniTest — parser jadwal (kursi) + tanda tangan harga server-side.
 */

require_once __DIR__ . '/../../includes/pelni.php';

function testPelniParseTripsSeatFromHiddenInput() {
    $html = '<form method="POST" action="/form_pelni_result_detailorder">
        <input type="hidden" name="ship_name" value="KM Test">
        <input type="hidden" name="ship_code" value="TS1">
        <input type="hidden" name="ship_date" value="2026-12-20">
        <input type="hidden" name="ship_class" value="Ekonomi">
        <input type="hidden" name="ship_price" value="100.000">
        <input type="hidden" name="ship_seat" value="42">
    </form>';
    $trips = pelniParseTrips($html, '2026-12-20');
    assertEquals(1, count($trips));
    assertEquals('42', $trips[0]['ship_seat']);
}

function testPelniParseTripsSeatFromText() {
    $html = '<form method="POST" action="/form_pelni_result_detailorder">
        <input type="hidden" name="ship_name" value="KM Test">
        <input type="hidden" name="ship_code" value="TS1">
        <input type="hidden" name="ship_price" value="100.000">
        <div class="small">Sisa Kursi: 7</div>
    </form>';
    $trips = pelniParseTrips($html, '2026-12-20');
    assertEquals('7', $trips[0]['ship_seat']);
}

function testPelniParseTripsSeatUnknownStaysEmpty() {
    $html = '<form method="POST" action="/form_pelni_result_detailorder">
        <input type="hidden" name="ship_name" value="KM Test">
        <input type="hidden" name="ship_code" value="TS1">
        <input type="hidden" name="ship_price" value="100.000">
    </form>';
    $trips = pelniParseTrips($html, '2026-12-20');
    assertEquals('', $trips[0]['ship_seat'], 'tanpa data kursi harus kosong (tidak mengarang)');
}

function testPelniPriceSignatureBindsPriceAndRoute() {
    $trip = [
        'ship_code' => 'TS1', 'ship_date' => '2026-12-20', 'ship_class' => 'Ekonomi',
        'ship_price' => 100000.0, 'ship_from_code' => 'BTM', 'ship_to_code' => 'JKT',
    ];
    $sig = pelniPriceSignature($trip, 2);
    assertEquals($sig, pelniPriceSignature($trip, 2), 'payload sama -> sig sama');
    assertTrue($sig !== pelniPriceSignature(array_merge($trip, ['ship_price' => 1.0]), 2), 'harga berubah -> sig beda');
    assertTrue($sig !== pelniPriceSignature($trip, 3), 'jumlah penumpang berubah -> sig beda');
    assertTrue($sig !== pelniPriceSignature(array_merge($trip, ['ship_from_code' => 'XXX']), 2), 'rute berubah -> sig beda');
}
