<?php

return [
    'timeout' => max(1, (int) env('AI_CHAT_SESSION_TIMEOUT_MINUTES', 30)),
    'retention' => max(1, (int) env('AI_CHAT_RETENTION_DAYS', 30)),
];
