-- 3.55: an enquiry can wait for the customer (Core\EnquiryWaiting). waiting_since = when the waiting started, on the
-- site's clock; NULL = not waiting, so every existing enquiry stays as it was after the update. The key serves the
-- Waiting tab, its count and the clearing on a new enquiry from the same address. Each statement is skipped when it
-- already ran (Migration::ALREADY_APPLIED – 1060 the column exists, 1061 the key exists), so the migration can run again.
ALTER TABLE ka_poptavky ADD COLUMN waiting_since DATETIME NULL;
ALTER TABLE ka_poptavky ADD KEY ix_poptavky_waiting (waiting_since);
