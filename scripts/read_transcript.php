<?php

$f = fopen('C:/Users/OMENPC/.gemini/antigravity-ide/brain/b083b503-5534-4abc-aa0d-f224be13b8b1/.system_generated/logs/transcript.jsonl', 'r');
$inputs = [];
while (($line = fgets($f)) !== false) {
    $data = json_decode($line, true);
    if (isset($data['type']) && $data['type'] === 'USER_INPUT') {
        $inputs[] = [
            'step' => $data['step_index'] ?? null,
            'content' => $data['content'] ?? '',
        ];
    }
}
fclose($f);
foreach ($inputs as $in) {
    echo '=== STEP '.$in['step']." ===\n";
    echo $in['content']."\n\n";
}
