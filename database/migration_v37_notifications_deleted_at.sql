-- v37: notifications.deleted_at — de kolom die InAppNotificationService
-- al gebruikte (soft-delete, unread-count, mark-all-read, dedup), maar die
-- nooit in het schema terechtkwam. Daardoor gaven alle app-notifications
-- endpoints 500 (Unknown column 'deleted_at'). Gevonden bij de strict
-- unknown-fields verificatie van batch 3.
ALTER TABLE notifications
  ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL DEFAULT NULL AFTER read_at;
