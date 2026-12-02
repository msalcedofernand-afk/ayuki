-- Selecciona la base de Ayuki en el cliente antes de ejecutar este archivo.
-- Si existen cobros sin un destino válido, corrígelos antes de reintentar.
ALTER TABLE payments
    ADD CONSTRAINT IF NOT EXISTS chk_payment_single_target
    CHECK ((order_id IS NULL) <> (reservation_id IS NULL));
