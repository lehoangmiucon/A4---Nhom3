<?php

return [
    'retention_days' => max(1, (int) env('TICKET_EVIDENCE_RETENTION_DAYS', 180)),
    // Operations can temporarily hold closed tickets during a dispute or review.
    'hold_ticket_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('TICKET_EVIDENCE_HOLD_IDS', ''))))),
];
