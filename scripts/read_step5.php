<?php

$f = fopen('C:/Users/OMENPC/.gemini/antigravity-ide/brain/b083b503-5534-4abc-aa0d-f224be13b8b1/.system_generated/logs/transcript_full.jsonl', 'r');
while (($line = fgets($f)) !== false) {
    $data = json_decode($line, true);
    if (isset($data['step_index']) && $data['step_index'] === 5) {
        file_put_contents('scripts/step5_full.txt', $data['content'] ?? '');
        echo 'Found Step 5! Length: '.strlen($data['content'] ?? '')."\n";
        break;
    }
}
fclose($f);
