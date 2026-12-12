<?php
// AI assistant endpoint used by the chat window. Lives in pages/ (not api/) because
// InfinityFree's security filter blocks API-style requests; the logic is in api/ai-chat.php.
require __DIR__ . '/../api/ai-chat.php';
