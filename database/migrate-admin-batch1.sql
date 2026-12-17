-- ============================================================
-- migrate-admin-batch1.sql
-- Catatan internal admin untuk semua vertikal booking.
-- Sebelumnya hanya ferry/flight/hotel/pelni yang punya admin_note,
-- sehingga tombol catatan di halaman Booking diam saja untuk vertikal lain.
-- Idempotent: cek tabel + kolom via information_schema.
-- ============================================================
DELIMITER $$

DROP PROCEDURE IF EXISTS tat_admin_note_cols $$
CREATE PROCEDURE tat_admin_note_cols()
BEGIN
    -- bookings (tour)
    IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'bookings')
       AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'bookings' AND column_name = 'admin_note') THEN
        ALTER TABLE bookings ADD COLUMN admin_note TEXT DEFAULT NULL AFTER status;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'attraction_bookings')
       AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'attraction_bookings' AND column_name = 'admin_note') THEN
        ALTER TABLE attraction_bookings ADD COLUMN admin_note TEXT DEFAULT NULL AFTER status;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'transfer_bookings')
       AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'transfer_bookings' AND column_name = 'admin_note') THEN
        ALTER TABLE transfer_bookings ADD COLUMN admin_note TEXT DEFAULT NULL AFTER status;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'train_bookings')
       AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'train_bookings' AND column_name = 'admin_note') THEN
        ALTER TABLE train_bookings ADD COLUMN admin_note TEXT DEFAULT NULL AFTER status;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'connectivity_bookings')
       AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'connectivity_bookings' AND column_name = 'admin_note') THEN
        ALTER TABLE connectivity_bookings ADD COLUMN admin_note TEXT DEFAULT NULL AFTER status;
    END IF;

    IF EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'rental_bookings')
       AND NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'rental_bookings' AND column_name = 'admin_note') THEN
        ALTER TABLE rental_bookings ADD COLUMN admin_note TEXT DEFAULT NULL AFTER status;
    END IF;
END $$

DELIMITER ;

CALL tat_admin_note_cols();
DROP PROCEDURE tat_admin_note_cols;
