-- v33: herzieningsflow via WorkorderStatusService mogelijk maken.
-- Een revision zet de werkorder op WAITING_APPROVAL (ook vanuit
-- IN_PROGRESS/WAITING_PARTS, bv. extra schade tijdens het werk) en
-- approve/reject zet hem terug naar de oorspronkelijke status
-- (OPEN/IN_PROGRESS/WAITING_PARTS).
UPDATE status_definitions
SET can_transition_to = '["IN_PROGRESS","CANCELLED","OPEN"]'
WHERE status_code = 'WAITING_APPROVAL';

UPDATE status_definitions
SET can_transition_to = '["WAITING_PARTS","WAITING_APPROVAL","COMPLETED","CANCELLED"]'
WHERE status_code = 'IN_PROGRESS';

UPDATE status_definitions
SET can_transition_to = '["IN_PROGRESS","WAITING_APPROVAL","CANCELLED"]'
WHERE status_code = 'WAITING_PARTS';
